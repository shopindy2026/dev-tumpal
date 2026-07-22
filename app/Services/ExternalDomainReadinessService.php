<?php

namespace App\Services;

use App\Models\StoreDomain;
use Illuminate\Support\Facades\DB;

class ExternalDomainReadinessService
{
    public function __construct(
        private readonly ManagedDomainReadinessService $readinessService,
    ) {}

    public function verify(StoreDomain $domain): StoreDomain
    {
        /** @var StoreDomain $freshDomain */
        $freshDomain = StoreDomain::query()->whereKey($domain->id)->firstOrFail();

        if ($freshDomain->type === StoreDomain::TYPE_IDENTITY || $freshDomain->managed_domain_id !== null) {
            return $freshDomain;
        }

        $wwwHostname = $freshDomain->is_apex
            ? 'www.'.$freshDomain->hostname
            : $freshDomain->hostname;

        $result = $this->readinessService->evaluate($freshDomain->hostname, $wwwHostname);

        return DB::transaction(function () use ($freshDomain, $result, $wwwHostname): StoreDomain {
            /** @var StoreDomain $lockedDomain */
            $lockedDomain = StoreDomain::query()
                ->whereKey($freshDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($result['overall_status'] !== 'ready') {
                return $this->syncPendingState($lockedDomain, (string) $result['overall_status'], $wwwHostname);
            }

            return $this->syncReadyState($lockedDomain, $wwwHostname);
        });
    }

    private function syncReadyState(StoreDomain $domain, string $wwwHostname): StoreDomain
    {
        $checkedAt = now();

        $domain->forceFill([
            'status' => StoreDomain::STATUS_ACTIVE,
            'updated_at' => $checkedAt,
        ])->save();

        if ($domain->is_apex) {
            StoreDomain::query()->updateOrCreate(
                [
                    'store_id' => $domain->store_id,
                    'hostname' => $wwwHostname,
                ],
                [
                    'type' => StoreDomain::TYPE_CUSTOM,
                    'managed_domain_id' => null,
                    'is_primary' => false,
                    'status' => StoreDomain::STATUS_ACTIVE,
                    'is_apex' => false,
                    'updated_at' => $checkedAt,
                ],
            );
        }

        $this->promoteToPrimaryIfUsingIdentityFallback($domain);

        return $domain->fresh();
    }

    private function syncPendingState(StoreDomain $domain, string $overallStatus, string $wwwHostname): StoreDomain
    {
        $checkedAt = now();
        $pendingStatus = $overallStatus === 'pending_ssl'
            ? StoreDomain::STATUS_PENDING_SSL
            : StoreDomain::STATUS_PENDING_DNS;

        $domain->forceFill([
            'status' => $pendingStatus,
            'is_primary' => false,
            'updated_at' => $checkedAt,
        ])->save();

        if ($domain->is_apex) {
            StoreDomain::query()
                ->where('store_id', $domain->store_id)
                ->where('hostname', $wwwHostname)
                ->update([
                    'status' => $pendingStatus,
                    'is_primary' => false,
                    'updated_at' => $checkedAt,
                ]);
        }

        $this->restoreIdentityPrimaryDomainIfNeeded((int) $domain->store_id);

        return $domain->fresh();
    }

    private function restoreIdentityPrimaryDomainIfNeeded(int $storeId): void
    {
        $hasActiveCustomPrimary = StoreDomain::query()
            ->where('store_id', $storeId)
            ->where('type', StoreDomain::TYPE_CUSTOM)
            ->where('status', StoreDomain::STATUS_ACTIVE)
            ->where('is_primary', true)
            ->exists();

        if ($hasActiveCustomPrimary) {
            return;
        }

        $hasActiveIdentityPrimary = StoreDomain::query()
            ->where('store_id', $storeId)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->where('status', StoreDomain::STATUS_ACTIVE)
            ->where('is_primary', true)
            ->exists();

        if ($hasActiveIdentityPrimary) {
            return;
        }

        /** @var StoreDomain|null $identityDomain */
        $identityDomain = StoreDomain::query()
            ->where('store_id', $storeId)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->where('status', StoreDomain::STATUS_ACTIVE)
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if (! $identityDomain instanceof StoreDomain) {
            return;
        }

        $identityDomain->forceFill([
            'is_primary' => true,
        ])->save();
    }

    private function promoteToPrimaryIfUsingIdentityFallback(StoreDomain $domain): void
    {
        /** @var StoreDomain|null $currentPrimaryDomain */
        $currentPrimaryDomain = StoreDomain::query()
            ->where('store_id', $domain->store_id)
            ->where('is_primary', true)
            ->where('status', StoreDomain::STATUS_ACTIVE)
            ->lockForUpdate()
            ->orderBy('id')
            ->first();

        if (! $currentPrimaryDomain instanceof StoreDomain || $currentPrimaryDomain->type !== StoreDomain::TYPE_IDENTITY) {
            return;
        }

        StoreDomain::query()
            ->where('store_id', $domain->store_id)
            ->update(['is_primary' => false]);

        StoreDomain::query()
            ->whereKey($domain->id)
            ->update(['is_primary' => true]);
    }
}
