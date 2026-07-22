<?php

namespace App\Services;

use App\Models\ManagedDomain;
use App\Models\StoreDomain;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ManagedDomainLifecycleTransitionService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function transition(ManagedDomain $managedDomain, array $attributes): ManagedDomain
    {
        return DB::transaction(function () use ($managedDomain, $attributes): ManagedDomain {
            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedManagedDomain->forceFill($this->normalizeAttributes($lockedManagedDomain, $attributes))->save();

            /** @var Collection<int, StoreDomain> $storeDomains */
            $storeDomains = StoreDomain::query()
                ->where('managed_domain_id', $lockedManagedDomain->id)
                ->lockForUpdate()
                ->get();

            if ($storeDomains->isNotEmpty()) {
                foreach ($storeDomains as $storeDomain) {
                    $this->syncStoreDomainState($lockedManagedDomain, $storeDomain);
                }

                if (
                    (! $lockedManagedDomain->is_storefront_ready || $this->isInvalid($lockedManagedDomain->lifecycle_status, $lockedManagedDomain->expiry_status))
                    && ! $this->hasActiveCustomPrimaryDomain($lockedManagedDomain->store_id)
                ) {
                    $this->restoreIdentityPrimaryDomain($lockedManagedDomain->store_id);
                }
            }

            return $lockedManagedDomain->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalizeAttributes(ManagedDomain $managedDomain, array $attributes): array
    {
        $lifecycleStatus = (string) ($attributes['lifecycle_status'] ?? $managedDomain->lifecycle_status);
        $expiryStatus = $attributes['expiry_status'] ?? $managedDomain->expiry_status;
        $isStorefrontReady = (bool) ($attributes['is_storefront_ready'] ?? $managedDomain->is_storefront_ready);

        return [
            'lifecycle_status' => $lifecycleStatus,
            'expiry_status' => $expiryStatus,
            'is_storefront_ready' => $isStorefrontReady,
            'registration_expires_at' => $this->parseDateValue($attributes['registration_expires_at'] ?? $managedDomain->registration_expires_at),
            'expiring_soon_at' => $this->parseDateValue($attributes['expiring_soon_at'] ?? $managedDomain->expiring_soon_at),
            'grace_period_ends_at' => $this->parseDateValue($attributes['grace_period_ends_at'] ?? $managedDomain->grace_period_ends_at),
            'redemption_ends_at' => $this->parseDateValue($attributes['redemption_ends_at'] ?? $managedDomain->redemption_ends_at),
            'last_synced_at' => $this->parseDateValue($attributes['last_synced_at'] ?? now()),
            'failure_reason' => $attributes['failure_reason']
                ?? ($this->isInvalid($lifecycleStatus, $expiryStatus) ? $managedDomain->failure_reason : null),
        ];
    }

    private function syncStoreDomainState(ManagedDomain $managedDomain, StoreDomain $storeDomain): void
    {
        if (! $managedDomain->is_storefront_ready) {
            $storeDomain->forceFill([
                'status' => $this->isInvalid($managedDomain->lifecycle_status, $managedDomain->expiry_status)
                    ? StoreDomain::STATUS_FAILED
                    : StoreDomain::STATUS_PENDING_SSL,
                'is_primary' => false,
            ])->save();

            return;
        }

        if ($this->isInvalid($managedDomain->lifecycle_status, $managedDomain->expiry_status)) {
            $storeDomain->forceFill([
                'status' => StoreDomain::STATUS_FAILED,
                'is_primary' => false,
            ])->save();

            return;
        }

        if ($managedDomain->is_storefront_ready) {
            $storeDomain->forceFill([
                'status' => StoreDomain::STATUS_ACTIVE,
            ])->save();
        }
    }

    private function restoreIdentityPrimaryDomain(int $storeId): void
    {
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

        StoreDomain::query()
            ->where('store_id', $storeId)
            ->where('id', '<>', $identityDomain->id)
            ->where('is_primary', true)
            ->update([
                'is_primary' => false,
            ]);

        $identityDomain->forceFill([
            'is_primary' => true,
        ])->save();
    }

    private function hasActiveCustomPrimaryDomain(int $storeId): bool
    {
        return StoreDomain::query()
            ->where('store_id', $storeId)
            ->where('type', StoreDomain::TYPE_CUSTOM)
            ->where('status', StoreDomain::STATUS_ACTIVE)
            ->where('is_primary', true)
            ->exists();
    }

    private function isInvalid(string $lifecycleStatus, mixed $expiryStatus): bool
    {
        $normalizedLifecycleStatus = strtolower(trim($lifecycleStatus));
        $normalizedExpiryStatus = is_string($expiryStatus) ? strtolower(trim($expiryStatus)) : null;

        return in_array($normalizedLifecycleStatus, ['failed', 'cancelled', 'expired', 'transferred_out', 'transfer_out', 'transferred'], true)
            || in_array($normalizedExpiryStatus, ['expired', 'transferred_out', 'transfer_out', 'transferred'], true);
    }

    private function parseDateValue(mixed $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value;
        }

        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse((string) $value);
    }
}
