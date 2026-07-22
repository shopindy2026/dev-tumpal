<?php

namespace App\Services;

use App\Jobs\ProvisionManagedDomainDnsJob;
use App\Jobs\VerifyExternalDomainReadinessJob;
use App\Jobs\VerifyManagedDomainReadinessJob;
use App\Models\ManagedDomain;
use App\Models\NotificationOutbox;
use App\Models\StoreDomain;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use RuntimeException;

class DomainOperationsService
{
    private const MANAGED_READY_LIFECYCLE_STATUSES = [
        'active',
        'expiring_soon',
        'grace_period',
        'redemption_period',
    ];

    public function __construct(
        private readonly ResellerCampApiClient $resellerCampApiClient,
    ) {}

    /**
     * @return array{
     *   infrastructure: array{storefront_hostname:?string, apex_ipv4_count:int, apex_ipv6_count:int, requires_repair:bool},
     *   reseller_balance: array{is_configured:bool, status:string, status_color:string, status_label:string, current_balance:?int, current_balance_label:string, currency:string, warning_threshold:int, warning_threshold_label:string, critical_threshold:int, critical_threshold_label:string, message:?string},
     *   managed: array{total:int, ready_count:int, queue_count:int, attention_count:int},
     *   external: array{total:int, active_count:int, queue_count:int, attention_count:int},
     *   managed_groups: array<string, array{label:string, description:string, count:int, domains:Collection<int, ManagedDomain>}>,
     *   managed_attention: Collection<int, ManagedDomain>,
     *   external_attention: Collection<int, StoreDomain>
     * }
     */
    public function dashboard(int $attentionLimit = 8): array
    {
        $managedGroups = [
            'pending_review' => $this->managedSupportGroup(
                label: 'Pending review',
                description: 'Registrar review is still blocking activation and may need support follow-up.',
                attentionLimit: $attentionLimit,
                lifecycleStatuses: ['pending_review'],
            ),
            'dns_drift' => $this->managedSupportGroup(
                label: 'DNS drift detected',
                description: 'Storefront DNS or readiness has drifted away from the expected Shopindy targets.',
                attentionLimit: $attentionLimit,
                managedDomainIds: $this->dnsDriftManagedDomainIds(),
            ),
            'renewal_failed' => $this->managedSupportGroup(
                label: 'Renewal failed',
                description: 'Renewal collection or registrar renewal work failed and still needs intervention.',
                attentionLimit: $attentionLimit,
                lifecycleStatuses: ['renewal_failed'],
            ),
            'fallback_restored' => $this->managedSupportGroup(
                label: 'Identity fallback restored',
                description: 'Traffic is currently flowing through the identity fallback and needs recovery work.',
                attentionLimit: $attentionLimit,
                managedDomainIds: $this->identityFallbackManagedDomainIds(),
            ),
        ];

        $managedAttention = $this->managedAttentionQuery()
            ->with('store')
            ->orderByRaw('case when is_storefront_ready = 0 then 0 else 1 end')
            ->orderByDesc('updated_at')
            ->limit($attentionLimit)
            ->get();

        $externalAttention = $this->externalAttentionQuery()
            ->with('store')
            ->orderByRaw('case when status = ? then 0 when status = ? then 1 else 2 end', [
                StoreDomain::STATUS_FAILED,
                StoreDomain::STATUS_PENDING_SSL,
            ])
            ->orderByDesc('updated_at')
            ->limit($attentionLimit)
            ->get();

        return [
            'infrastructure' => [
                'storefront_hostname' => app(ManagedDomainInfrastructureSettingsService::class)->storedStorefrontHostname(),
                'apex_ipv4_count' => count(app(ManagedDomainInfrastructureSettingsService::class)->apexIpv4Targets()),
                'apex_ipv6_count' => count(app(ManagedDomainInfrastructureSettingsService::class)->apexIpv6Targets()),
                'requires_repair' => app(ManagedDomainInfrastructureSettingsService::class)->requiresRepair(),
            ],
            'reseller_balance' => $this->resellerBalanceSummary(),
            'managed' => [
                'total' => ManagedDomain::query()->count(),
                'ready_count' => ManagedDomain::query()->where('is_storefront_ready', true)->count(),
                'queue_count' => (clone $this->managedReadinessDispatchQuery())->count(),
                'attention_count' => (clone $this->managedAttentionQuery())->count(),
            ],
            'external' => [
                'total' => StoreDomain::query()
                    ->where('type', StoreDomain::TYPE_CUSTOM)
                    ->whereNull('managed_domain_id')
                    ->count(),
                'active_count' => StoreDomain::query()
                    ->where('type', StoreDomain::TYPE_CUSTOM)
                    ->whereNull('managed_domain_id')
                    ->where('status', StoreDomain::STATUS_ACTIVE)
                    ->count(),
                'queue_count' => (clone $this->externalReadinessDispatchQuery())->count(),
                'attention_count' => (clone $this->externalAttentionQuery())->count(),
            ],
            'managed_groups' => $managedGroups,
            'managed_attention' => $managedAttention,
            'external_attention' => $externalAttention,
        ];
    }

    public function dispatchManagedReadinessChecks(): int
    {
        $dispatched = 0;

        $this->managedReadinessDispatchQuery()
            ->orderBy('id')
            ->chunkById(100, function (Collection $managedDomains) use (&$dispatched): void {
                foreach ($managedDomains as $managedDomain) {
                    VerifyManagedDomainReadinessJob::dispatch($managedDomain->id)->afterCommit();
                    $dispatched++;
                }
            });

        return $dispatched;
    }

    public function dispatchExternalReadinessChecks(): int
    {
        $dispatched = 0;

        $this->externalReadinessDispatchQuery()
            ->orderBy('id')
            ->chunkById(100, function (Collection $storeDomains) use (&$dispatched): void {
                foreach ($storeDomains as $storeDomain) {
                    VerifyExternalDomainReadinessJob::dispatch($storeDomain->id)->afterCommit();
                    $dispatched++;
                }
            });

        return $dispatched;
    }

    public function dispatchManagedReadinessCheck(ManagedDomain $managedDomain): bool
    {
        /** @var ManagedDomain|null $freshManagedDomain */
        $freshManagedDomain = ManagedDomain::query()->find($managedDomain->id);

        if (! $freshManagedDomain instanceof ManagedDomain || ! $this->canDispatchManagedReadinessCheck($freshManagedDomain)) {
            return false;
        }

        VerifyManagedDomainReadinessJob::dispatch($freshManagedDomain->id)->afterCommit();

        return true;
    }

    public function dispatchManagedDnsProvisioning(ManagedDomain $managedDomain): bool
    {
        /** @var ManagedDomain|null $freshManagedDomain */
        $freshManagedDomain = ManagedDomain::query()->find($managedDomain->id);

        if (! $freshManagedDomain instanceof ManagedDomain || ! $this->canDispatchManagedDnsProvisioning($freshManagedDomain)) {
            return false;
        }

        ProvisionManagedDomainDnsJob::dispatch($freshManagedDomain->id)->afterCommit();

        return true;
    }

    public function dispatchExternalReadinessCheck(StoreDomain $storeDomain): bool
    {
        /** @var StoreDomain|null $freshStoreDomain */
        $freshStoreDomain = StoreDomain::query()->find($storeDomain->id);

        if (! $freshStoreDomain instanceof StoreDomain || ! $this->canDispatchExternalReadinessCheck($freshStoreDomain)) {
            return false;
        }

        VerifyExternalDomainReadinessJob::dispatch($freshStoreDomain->id)->afterCommit();

        return true;
    }

    public function canDispatchManagedReadinessCheck(ManagedDomain $managedDomain): bool
    {
        if (! filled($managedDomain->registrar_domain_id)) {
            return false;
        }

        if (! in_array($managedDomain->lifecycle_status, self::MANAGED_READY_LIFECYCLE_STATUSES, true)) {
            return false;
        }

        return ! in_array($managedDomain->expiry_status, ['expired', 'transferred_out'], true);
    }

    public function canDispatchManagedDnsProvisioning(ManagedDomain $managedDomain): bool
    {
        if (! $this->canDispatchManagedReadinessCheck($managedDomain)) {
            return false;
        }

        return $managedDomain->activated_at === null && ! $managedDomain->is_storefront_ready;
    }

    public function canDispatchExternalReadinessCheck(StoreDomain $storeDomain): bool
    {
        return $storeDomain->type === StoreDomain::TYPE_CUSTOM
            && $storeDomain->managed_domain_id === null
            && in_array($storeDomain->status, [
                StoreDomain::STATUS_PENDING_DNS,
                StoreDomain::STATUS_PENDING_SSL,
                StoreDomain::STATUS_ACTIVE,
            ], true);
    }

    private function managedReadinessDispatchQuery(): Builder
    {
        return ManagedDomain::query()
            ->whereNotNull('registrar_domain_id')
            ->whereIn('lifecycle_status', self::MANAGED_READY_LIFECYCLE_STATUSES)
            ->where(function (Builder $query): void {
                $query
                    ->whereNull('expiry_status')
                    ->orWhereNotIn('expiry_status', ['expired', 'transferred_out']);
            });
    }

    /**
     * @return array{is_configured:bool, status:string, status_color:string, status_label:string, current_balance:?int, current_balance_label:string, currency:string, warning_threshold:int, warning_threshold_label:string, critical_threshold:int, critical_threshold_label:string, message:?string}
     */
    private function resellerBalanceSummary(): array
    {
        $warningThreshold = max(0, (int) config('services.resellercamp.warning_balance'));
        $criticalThreshold = max(0, (int) config('services.resellercamp.critical_balance'));

        $summary = [
            'is_configured' => $this->resellerCampApiClient->isConfigured(),
            'status' => 'unavailable',
            'status_color' => 'gray',
            'status_label' => 'Unavailable',
            'current_balance' => null,
            'current_balance_label' => 'Unavailable',
            'currency' => 'IDR',
            'warning_threshold' => $warningThreshold,
            'warning_threshold_label' => $this->formatCurrency($warningThreshold, 'IDR'),
            'critical_threshold' => $criticalThreshold,
            'critical_threshold_label' => $this->formatCurrency($criticalThreshold, 'IDR'),
            'message' => null,
        ];

        if (! $summary['is_configured']) {
            $summary['message'] = 'ResellerCamp credentials are not configured yet.';

            return $summary;
        }

        try {
            $payload = $this->resellerCampApiClient->ensureSuccessful(
                $this->resellerCampApiClient->get('/account/balance'),
                'balance lookup',
            );
        } catch (ConnectionException|RuntimeException $exception) {
            $summary['message'] = 'ResellerCamp balance is temporarily unavailable.';

            return $summary;
        }

        $currency = strtoupper((string) data_get($payload, 'data.currency', data_get($payload, 'currency', 'IDR')));
        $currentBalance = (int) data_get($payload, 'data.balance', data_get($payload, 'balance', 0));
        $status = $this->balanceStatus($currentBalance, $warningThreshold, $criticalThreshold);

        return [
            ...$summary,
            'status' => $status,
            'status_color' => match ($status) {
                'healthy' => 'success',
                'warning' => 'warning',
                'critical' => 'danger',
                default => 'gray',
            },
            'status_label' => ucfirst($status),
            'current_balance' => $currentBalance,
            'current_balance_label' => $this->formatCurrency($currentBalance, $currency),
            'currency' => $currency,
        ];
    }

    private function balanceStatus(int $currentBalance, int $warningThreshold, int $criticalThreshold): string
    {
        if ($currentBalance <= $criticalThreshold) {
            return 'critical';
        }

        if ($currentBalance <= $warningThreshold) {
            return 'warning';
        }

        return 'healthy';
    }

    private function formatCurrency(int $amount, string $currency): string
    {
        return strtoupper($currency).' '.number_format($amount);
    }

    private function externalReadinessDispatchQuery(): Builder
    {
        return StoreDomain::query()
            ->where('type', StoreDomain::TYPE_CUSTOM)
            ->whereNull('managed_domain_id')
            ->whereIn('status', [
                StoreDomain::STATUS_PENDING_DNS,
                StoreDomain::STATUS_PENDING_SSL,
                StoreDomain::STATUS_ACTIVE,
            ]);
    }

    private function managedAttentionQuery(): Builder
    {
        return ManagedDomain::query()
            ->where(function (Builder $query): void {
                $query
                    ->where('is_storefront_ready', false)
                    ->orWhereNotNull('failure_reason')
                    ->orWhereIn('lifecycle_status', [
                        'pending_registration',
                        'pending_documents',
                        'pending_review',
                        'provisioning',
                        'renewal_failed',
                        'grace_period',
                        'redemption_period',
                        'failed',
                    ]);
            });
    }

    private function externalAttentionQuery(): Builder
    {
        return StoreDomain::query()
            ->where('type', StoreDomain::TYPE_CUSTOM)
            ->whereNull('managed_domain_id')
            ->whereIn('status', [
                StoreDomain::STATUS_PENDING_DNS,
                StoreDomain::STATUS_PENDING_SSL,
                StoreDomain::STATUS_FAILED,
            ]);
    }

    /**
     * @param  list<string>  $lifecycleStatuses
     * @param  Collection<int, int>|null  $managedDomainIds
     * @return array{label:string, description:string, count:int, domains:Collection<int, ManagedDomain>}
     */
    private function managedSupportGroup(
        string $label,
        string $description,
        int $attentionLimit,
        array $lifecycleStatuses = [],
        ?Collection $managedDomainIds = null,
    ): array {
        $managedDomainIds = $managedDomainIds ?? collect();

        if ($lifecycleStatuses !== []) {
            $managedDomainIds = $managedDomainIds->merge(
                ManagedDomain::query()
                    ->whereIn('lifecycle_status', $lifecycleStatuses)
                    ->pluck('id')
            );
        }

        $managedDomainIds = $managedDomainIds
            ->filter(fn (mixed $id): bool => filled($id))
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values();

        if ($managedDomainIds->isEmpty()) {
            return [
                'label' => $label,
                'description' => $description,
                'count' => 0,
                'domains' => collect(),
            ];
        }

        /** @var Collection<int, ManagedDomain> $domains */
        $domains = ManagedDomain::query()
            ->with('store')
            ->whereIn('id', $managedDomainIds->all())
            ->orderByDesc('updated_at')
            ->limit($attentionLimit)
            ->get();

        return [
            'label' => $label,
            'description' => $description,
            'count' => $managedDomainIds->count(),
            'domains' => $domains,
        ];
    }

    /**
     * @param  list<string>  $eventKeys
     * @return Collection<int, int>
     */
    private function managedNotificationTargetIds(array $eventKeys): Collection
    {
        return NotificationOutbox::query()
            ->where('audience', NotificationOutbox::AUDIENCE_MERCHANT)
            ->where('target_type', ManagedDomain::class)
            ->whereIn('event_key', $eventKeys)
            ->whereNotIn('status', [
                NotificationOutbox::STATUS_CANCELLED,
                NotificationOutbox::STATUS_FAILED,
            ])
            ->whereNotNull('target_id')
            ->pluck('target_id')
            ->map(fn (mixed $targetId): int => (int) $targetId);
    }

    /**
     * @return Collection<int, int>
     */
    private function dnsDriftManagedDomainIds(): Collection
    {
        $notReadyManagedDomainIds = ManagedDomain::query()
            ->where(function (Builder $query): void {
                $query
                    ->where('is_storefront_ready', false)
                    ->orWhereNotNull('failure_reason');
            })
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id);

        return $this->managedNotificationTargetIds([
            NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED,
        ])->intersect($notReadyManagedDomainIds);
    }

    /**
     * @return Collection<int, int>
     */
    private function identityFallbackManagedDomainIds(): Collection
    {
        $currentlyDegradedManagedDomainIds = ManagedDomain::query()
            ->whereNotNull('activated_at')
            ->where('is_storefront_ready', false)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id);

        return $this->managedNotificationTargetIds([
            NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED,
        ])->intersect($currentlyDegradedManagedDomainIds);
    }
}
