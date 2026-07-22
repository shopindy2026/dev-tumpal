<?php

namespace App\Services;

use App\Contracts\RegistrarGateway;
use App\Jobs\ProvisionManagedDomainDnsJob;
use App\Models\ManagedDomain;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class ManagedDomainStatusSyncService
{
    private const READY_LIKE_LIFECYCLE_STATUSES = [
        'active',
        'expiring_soon',
        'grace_period',
        'redemption_period',
    ];

    private const INITIAL_PROVISIONING_STATUS_TRANSITIONS = [
        'pending_registration',
        'pending_documents',
        'pending_review',
        'provisioning',
        'failed',
    ];

    public function __construct(
        private readonly RegistrarGateway $gateway,
        private readonly EnqueueDomainNotificationOutboxService $enqueueDomainNotificationOutboxService,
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

        $previousLifecycleStatus = $freshManagedDomain->lifecycle_status;
        $status = $this->normalizeLifecycleStatus((string) Arr::get($result, 'status', $freshManagedDomain->lifecycle_status));
        $normalizedExpiryStatus = $this->normalizeExpiryStatus(
            Arr::get($result, 'expiry_status', Arr::get($result, 'renewal_status'))
        );
        $expiryStatus = $normalizedExpiryStatus ?? $freshManagedDomain->expiry_status;
        $isStorefrontReady = in_array($status, self::READY_LIKE_LIFECYCLE_STATUSES, true)
            ? (bool) $freshManagedDomain->is_storefront_ready
            : false;

        $freshManagedDomain->forceFill([
            'lifecycle_status' => $status,
            'expiry_status' => $expiryStatus,
            'is_storefront_ready' => $isStorefrontReady,
            'registration_expires_at' => $this->resolveDateValue($result, 'registration_expires_at', $freshManagedDomain->registration_expires_at, 'expires_at'),
            'expiring_soon_at' => $this->resolveDateValue($result, 'expiring_soon_at', $freshManagedDomain->expiring_soon_at),
            'grace_period_ends_at' => $this->resolveDateValue($result, 'grace_period_ends_at', $freshManagedDomain->grace_period_ends_at),
            'redemption_ends_at' => $this->resolveDateValue($result, 'redemption_ends_at', $freshManagedDomain->redemption_ends_at),
            'last_synced_at' => now(),
            'failure_reason' => in_array($status, ['failed', 'cancelled'], true)
                ? (string) Arr::get($result, 'failure_reason', Arr::get($result, 'message', 'Managed domain sync failed.'))
                : null,
        ])->save();

        if ($this->shouldQueueInitialProvisioning($freshManagedDomain, $previousLifecycleStatus, $status)) {
            ProvisionManagedDomainDnsJob::dispatch($freshManagedDomain->id)->afterCommit();
        }

        $this->enqueueLifecycleNotifications($freshManagedDomain, $status, $expiryStatus);

        return $freshManagedDomain->fresh();
    }

    public function syncPending(): int
    {
        $count = 0;

        ManagedDomain::query()
            ->whereNotNull('registrar_domain_id')
            ->where(function ($query): void {
                $query
                    ->whereIn('lifecycle_status', [
                        'pending_registration',
                        'pending_documents',
                        'pending_review',
                        'provisioning',
                        'expiring_soon',
                    ])
                    ->orWhere(function ($nestedQuery): void {
                        $nestedQuery
                            ->where('lifecycle_status', 'active')
                            ->where('is_storefront_ready', false);
                    });
            })
            ->orderBy('id')
            ->each(function (ManagedDomain $managedDomain) use (&$count): void {
                $this->sync($managedDomain);
                $count++;
            });

        return $count;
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

    private function enqueueLifecycleNotifications(
        ManagedDomain $managedDomain,
        string $status,
        ?string $expiryStatus,
    ): void {
        if ($status === 'pending_review') {
            $this->enqueueDomainNotificationOutboxService->pendingReview($managedDomain, $status);
        }

        if ($status === 'expiring_soon' || $expiryStatus === 'expiring_soon') {
            $this->enqueueDomainNotificationOutboxService->expiringSoon(
                $managedDomain,
                (string) ($managedDomain->registration_expires_at?->format('d M Y') ?? $managedDomain->expiring_soon_at?->format('d M Y') ?? '-'),
            );
        }
    }

    private function shouldQueueInitialProvisioning(
        ManagedDomain $managedDomain,
        string $previousLifecycleStatus,
        string $nextLifecycleStatus,
    ): bool {
        if ($nextLifecycleStatus !== 'active') {
            return false;
        }

        if ($managedDomain->activated_at !== null || $managedDomain->is_storefront_ready) {
            return false;
        }

        return in_array($previousLifecycleStatus, self::INITIAL_PROVISIONING_STATUS_TRANSITIONS, true);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function resolveDateValue(array $result, string $key, mixed $currentValue, ?string $fallbackKey = null): ?Carbon
    {
        if (Arr::has($result, $key)) {
            $resolvedValue = Arr::get($result, $key);

            if ($resolvedValue !== null && $resolvedValue !== '') {
                return $this->parseDateValue($resolvedValue);
            }
        }

        if ($fallbackKey !== null && Arr::has($result, $fallbackKey)) {
            $fallbackValue = Arr::get($result, $fallbackKey);

            if ($fallbackValue !== null && $fallbackValue !== '') {
                return $this->parseDateValue($fallbackValue);
            }
        }

        return $this->parseDateValue($currentValue);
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
