<?php

namespace App\Services;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class ManagedDomainLifecycleSyncService
{
    private const READY_LIKE_LIFECYCLE_STATUSES = [
        'active',
        'expiring_soon',
        'grace_period',
        'redemption_period',
    ];

    public function __construct(
        private readonly RegistrarGateway $gateway,
        private readonly ManagedDomainActivationService $activationService,
        private readonly ManagedDomainLifecycleTransitionService $transitionService,
    ) {}

    public function sync(ManagedDomain $managedDomain): ManagedDomain
    {
        /** @var ManagedDomain $freshManagedDomain */
        $freshManagedDomain = ManagedDomain::query()
            ->whereKey($managedDomain->id)
            ->firstOrFail();

        if (! filled($freshManagedDomain->registrar_domain_id)) {
            return $freshManagedDomain;
        }

        $result = $this->gateway->getDomainInfo(
            registrarDomainId: $freshManagedDomain->registrar_domain_id,
            domainName: $freshManagedDomain->domain_name,
        );

        $transitionAttributes = $this->buildTransitionAttributes($freshManagedDomain, $result);

        $transitionedManagedDomain = $this->transitionService->transition($freshManagedDomain, $transitionAttributes);

        if ((bool) $transitionedManagedDomain->is_storefront_ready === true) {
            $this->activationService->activate($transitionedManagedDomain);
        }

        return $transitionedManagedDomain->fresh();
    }

    public function syncLifecycleStatuses(): int
    {
        return $this->syncMatchingDomains(function (Builder $query): void {
            $query->where(function (Builder $lifecycleQuery): void {
                $lifecycleQuery
                    ->where('is_storefront_ready', true)
                    ->orWhereIn('lifecycle_status', [
                        'active',
                        'expiring_soon',
                        'grace_period',
                        'redemption_period',
                        'expired',
                        'transferred_out',
                        'pending_review',
                        'pending_documents',
                        'provisioning',
                    ]);
            });
        });
    }

    public function syncRenewalStatuses(): int
    {
        return $this->syncMatchingDomains(function (Builder $query): void {
            $query->where(function (Builder $renewalQuery): void {
                $renewalQuery
                    ->where('is_storefront_ready', true)
                    ->orWhereIn('expiry_status', [
                        'expiring_soon',
                        'grace_period',
                        'redemption_period',
                        'expired',
                    ])
                    ->orWhereIn('lifecycle_status', [
                        'active',
                        'expiring_soon',
                        'grace_period',
                        'redemption_period',
                        'expired',
                        'pending_review',
                        'pending_documents',
                        'provisioning',
                    ]);
            });
        });
    }

    /**
     * @param  callable(Builder): void  $scope
     */
    private function syncMatchingDomains(callable $scope): int
    {
        $count = 0;

        ManagedDomain::query()
            ->whereNotNull('registrar_domain_id')
            ->tap($scope)
            ->orderBy('id')
            ->each(function (ManagedDomain $managedDomain) use (&$count): void {
                $this->sync($managedDomain);
                $count++;
            });

        return $count;
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function buildTransitionAttributes(ManagedDomain $managedDomain, array $result): array
    {
        $normalizedStatus = $this->normalizeLifecycleStatus((string) Arr::get($result, 'status', $managedDomain->lifecycle_status));
        $normalizedExpiryStatus = $this->normalizeExpiryStatus(
            Arr::get($result, 'expiry_status', Arr::get($result, 'renewal_status'))
        );
        $lifecycleStatus = $this->effectiveLifecycleStatus($normalizedStatus, $normalizedExpiryStatus);
        $isStorefrontReady = $this->isStorefrontReady($managedDomain, $lifecycleStatus, $normalizedExpiryStatus);

        return [
            'lifecycle_status' => $lifecycleStatus,
            'expiry_status' => $normalizedExpiryStatus,
            'is_storefront_ready' => $isStorefrontReady,
            'registration_expires_at' => $this->parseDateValue(
                Arr::get($result, 'registration_expires_at', Arr::get($result, 'expires_at'))
            ),
            'expiring_soon_at' => $this->parseDateValue(Arr::get($result, 'expiring_soon_at')),
            'grace_period_ends_at' => $this->parseDateValue(Arr::get($result, 'grace_period_ends_at')),
            'redemption_ends_at' => $this->parseDateValue(Arr::get($result, 'redemption_ends_at')),
            'last_synced_at' => now(),
            'failure_reason' => $isStorefrontReady
                ? null
                : Arr::get($result, 'failure_reason', Arr::get($result, 'message')),
        ];
    }

    private function effectiveLifecycleStatus(string $lifecycleStatus, ?string $expiryStatus): string
    {
        if ($expiryStatus === null) {
            return $lifecycleStatus;
        }

        return match ($expiryStatus) {
            'expiring_soon' => 'expiring_soon',
            'grace_period' => 'grace_period',
            'redemption_period' => 'redemption_period',
            'expired' => 'expired',
            'transferred_out' => 'transferred_out',
            default => $lifecycleStatus,
        };
    }

    private function isStorefrontReady(ManagedDomain $managedDomain, string $lifecycleStatus, ?string $expiryStatus): bool
    {
        if (in_array($expiryStatus, ['expired', 'transferred_out'], true)) {
            return false;
        }

        if (
            in_array($lifecycleStatus, self::READY_LIKE_LIFECYCLE_STATUSES, true)
            && ! $managedDomain->is_storefront_ready
            && $managedDomain->activated_at === null
        ) {
            return false;
        }

        return in_array($lifecycleStatus, self::READY_LIKE_LIFECYCLE_STATUSES, true);
    }

    private function normalizeLifecycleStatus(string $status): string
    {
        return match (strtolower(trim($status))) {
            'active', 'registered', 'live' => 'active',
            'expiring_soon' => 'expiring_soon',
            'grace_period', 'grace', 'auto_renew_grace' => 'grace_period',
            'redemption_period', 'redemption', 'restore_required' => 'redemption_period',
            'transferred_out', 'transfer_out', 'transferred' => 'transferred_out',
            'pending_documents', 'document_required', 'documents_required' => 'pending_documents',
            'provisioning', 'pending_ssl', 'configuring' => 'provisioning',
            'cancelled' => 'cancelled',
            'failed', 'rejected', 'error' => 'failed',
            'expired' => 'expired',
            default => 'pending_review',
        };
    }

    private function normalizeExpiryStatus(mixed $status): ?string
    {
        if (! is_string($status) || trim($status) === '') {
            return null;
        }

        return match (strtolower(trim($status))) {
            'active', 'current', 'ok' => 'active',
            'expiring_soon' => 'expiring_soon',
            'grace_period', 'grace', 'auto_renew_grace' => 'grace_period',
            'redemption_period', 'redemption', 'restore_required' => 'redemption_period',
            'expired' => 'expired',
            'transferred_out', 'transfer_out', 'transferred' => 'transferred_out',
            default => null,
        };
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
