<?php

namespace App\Services;

use App\Models\ManagedDomain;
use App\Models\StoreDomain;
use Illuminate\Support\Facades\DB;
use LogicException;

class ManagedDomainActivationService
{
    public function __construct(
        private readonly EnqueueDomainNotificationOutboxService $enqueueDomainNotificationOutboxService,
    ) {}

    public function activate(ManagedDomain $managedDomain): StoreDomain
    {
        return DB::transaction(function () use ($managedDomain): StoreDomain {
            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedManagedDomain->lifecycle_status, ['active', 'expiring_soon', 'grace_period', 'redemption_period'], true)) {
                throw new LogicException('Managed domain must be active and storefront-ready before activation.');
            }

            if (! $lockedManagedDomain->is_storefront_ready) {
                throw new LogicException('Managed domain must be active and storefront-ready before activation.');
            }

            /** @var StoreDomain|null $currentPrimaryDomain */
            $currentPrimaryDomain = StoreDomain::query()
                ->where('store_id', $lockedManagedDomain->store_id)
                ->where('is_primary', true)
                ->where('status', StoreDomain::STATUS_ACTIVE)
                ->lockForUpdate()
                ->orderBy('id')
                ->first();

            StoreDomain::query()
                ->where('store_id', $lockedManagedDomain->store_id)
                ->update(['is_primary' => false]);

            $storeDomain = $this->upsertManagedHost(
                managedDomain: $lockedManagedDomain,
                hostname: $lockedManagedDomain->domain_name,
                isPrimary: false,
                isApex: true,
            );

            $this->upsertManagedHost(
                managedDomain: $lockedManagedDomain,
                hostname: 'www.'.$lockedManagedDomain->domain_name,
                isPrimary: false,
                isApex: false,
            );

            $lockedManagedDomain->forceFill([
                'activated_at' => $lockedManagedDomain->activated_at ?? now(),
            ])->save();

            if ($currentPrimaryDomain instanceof StoreDomain) {
                StoreDomain::query()
                    ->whereKey($currentPrimaryDomain->id)
                    ->update([
                        'is_primary' => true,
                    ]);

                return $currentPrimaryDomain->fresh();
            }

            StoreDomain::query()
                ->whereKey($storeDomain->id)
                ->update([
                    'is_primary' => true,
                ]);

            return $storeDomain->fresh();
        });
    }

    public function restoreIdentityFallback(ManagedDomain $managedDomain): ?StoreDomain
    {
        $identityDomain = DB::transaction(function () use ($managedDomain): ?StoreDomain {
            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            StoreDomain::query()
                ->where('store_id', $lockedManagedDomain->store_id)
                ->where('managed_domain_id', $lockedManagedDomain->id)
                ->update([
                    'is_primary' => false,
                    'status' => $this->fallbackStatusFor($lockedManagedDomain),
                ]);

            if ($this->hasActiveCustomPrimaryDomainExcludingManagedDomain($lockedManagedDomain)) {
                return null;
            }

            /** @var StoreDomain|null $identityDomain */
            $identityDomain = StoreDomain::query()
                ->where('store_id', $lockedManagedDomain->store_id)
                ->where('type', StoreDomain::TYPE_IDENTITY)
                ->where('status', StoreDomain::STATUS_ACTIVE)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $identityDomain instanceof StoreDomain) {
                return null;
            }

            StoreDomain::query()
                ->where('store_id', $lockedManagedDomain->store_id)
                ->where('id', '<>', $identityDomain->id)
                ->where('is_primary', true)
                ->update([
                    'is_primary' => false,
                ]);

            $identityDomain->forceFill([
                'is_primary' => true,
                'status' => StoreDomain::STATUS_ACTIVE,
            ])->save();

            return $identityDomain->fresh();
        });

        if ($identityDomain instanceof StoreDomain) {
            $this->enqueueDomainNotificationOutboxService->identityFallbackRestored(
                $managedDomain->fresh(),
                $identityDomain->hostname,
            );
        }

        return $identityDomain;
    }

    private function upsertManagedHost(
        ManagedDomain $managedDomain,
        string $hostname,
        bool $isPrimary,
        bool $isApex,
    ): StoreDomain {
        /** @var StoreDomain $storeDomain */
        $storeDomain = StoreDomain::query()
            ->where('managed_domain_id', $managedDomain->id)
            ->where('hostname', $hostname)
            ->first()
            ?? new StoreDomain;

        $storeDomain->forceFill([
            'store_id' => $managedDomain->store_id,
            'managed_domain_id' => $managedDomain->id,
            'hostname' => $hostname,
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => $isPrimary,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => $isApex,
        ])->save();

        return $storeDomain;
    }

    private function hasActiveCustomPrimaryDomainExcludingManagedDomain(ManagedDomain $managedDomain): bool
    {
        return StoreDomain::query()
            ->where('store_id', $managedDomain->store_id)
            ->where('type', StoreDomain::TYPE_CUSTOM)
            ->where('status', StoreDomain::STATUS_ACTIVE)
            ->where('is_primary', true)
            ->where(function ($query) use ($managedDomain): void {
                $query
                    ->whereNull('managed_domain_id')
                    ->orWhere('managed_domain_id', '<>', $managedDomain->id);
            })
            ->exists();
    }

    private function fallbackStatusFor(ManagedDomain $managedDomain): string
    {
        if ($this->isInvalidLifecycle($managedDomain)) {
            return StoreDomain::STATUS_FAILED;
        }

        return StoreDomain::STATUS_PENDING_SSL;
    }

    private function isInvalidLifecycle(ManagedDomain $managedDomain): bool
    {
        $normalizedLifecycleStatus = strtolower(trim($managedDomain->lifecycle_status));
        $normalizedExpiryStatus = is_string($managedDomain->expiry_status)
            ? strtolower(trim($managedDomain->expiry_status))
            : null;

        return in_array($normalizedLifecycleStatus, ['failed', 'cancelled', 'expired', 'transferred_out', 'transfer_out', 'transferred'], true)
            || in_array($normalizedExpiryStatus, ['expired', 'transferred_out', 'transfer_out', 'transferred'], true);
    }
}
