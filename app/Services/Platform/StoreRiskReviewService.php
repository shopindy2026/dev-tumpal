<?php

namespace App\Services\Platform;

use App\Models\PlatformAuditLog;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreRiskAction;
use App\Models\StoreRiskFlag;
use App\Models\StoreRiskNote;
use App\Models\StoreRiskState;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;

class StoreRiskReviewService
{
    public function __construct(
        private readonly StoreRiskSignalService $storeRiskSignalService,
        private readonly StoreRiskScoringService $storeRiskScoringService,
        private readonly PlatformAuditService $platformAuditService,
    ) {
    }

    public function refreshStore(Store $store, ?User $actor = null): StoreRiskState
    {
        $previousFlagKeys = StoreRiskFlag::query()
            ->where('store_id', $store->id)
            ->where('status', StoreRiskFlag::STATUS_ACTIVE)
            ->pluck('signal_key')
            ->sort()
            ->values()
            ->all();
        $flags = $this->storeRiskSignalService->refresh($store);
        $summary = $this->storeRiskScoringService->summarize($flags);

        $state = StoreRiskState::query()->firstOrNew([
            'store_id' => $store->id,
        ]);

        $previousScore = (int) ($state->score ?? 0);
        $previousLevel = (string) ($state->risk_level ?? StoreRiskState::LEVEL_LOW);
        $currentFlagKeys = $flags->where('status', StoreRiskFlag::STATUS_ACTIVE)->pluck('signal_key')->sort()->values()->all();

        $state->score = $summary['score'];
        $state->risk_level = $summary['risk_level'];
        $state->operator_state = $state->operator_state ?: StoreRiskState::STATE_MONITORING;

        if ($summary['score'] > 0 && $previousScore === 0) {
            $state->last_flagged_at = now();
        }

        $state->save();

        if (
            $previousScore !== (int) $state->score
            || $previousLevel !== (string) $state->risk_level
            || $previousFlagKeys !== $currentFlagKeys
        ) {
            $this->platformAuditService->logRiskStateRecalculated($store, [
                'actor_user_id' => $actor?->id,
                'old_score' => $previousScore,
                'new_score' => (int) $state->score,
                'old_risk_level' => $previousLevel,
                'new_risk_level' => (string) $state->risk_level,
                'active_signal_keys' => $currentFlagKeys,
            ]);
        }

        return $state->fresh(['reviewer']) ?? $state;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{summary:array<string,int>,filters:array<string,mixed>,stores:LengthAwarePaginator,recentActions:Collection<int, StoreRiskAction>,storeOptions:Collection<int, Store>}
     */
    public function queue(array $filters, ?User $actor = null): array
    {
        $stores = Store::query()->with(['storeUsers.user', 'domains'])->orderBy('name')->get();
        $stores->each(fn (Store $store) => $this->refreshStore($store, $actor));

        $states = StoreRiskState::query()
            ->with([
                'store.storeUsers.user',
                'store.domains',
                'reviewer',
            ])
            ->get();

        $allFlagged = $states->filter(function (StoreRiskState $state): bool {
            return $state->score > 0 || $state->operator_state !== StoreRiskState::STATE_MONITORING;
        })->map(function (StoreRiskState $state): array {
            $store = $state->store;
            $activeFlags = StoreRiskFlag::query()
                ->where('store_id', $state->store_id)
                ->where('status', StoreRiskFlag::STATUS_ACTIVE)
                ->orderByDesc('points')
                ->get();
            $latestAction = StoreRiskAction::query()
                ->with('actor')
                ->where('store_id', $state->store_id)
                ->latest('created_at')
                ->first();
            $owner = $store?->storeUsers
                ?->first(fn ($membership) => $membership->role === 'admin')
                ?->user;

            return [
                'state' => $state,
                'store' => $store,
                'owner_email' => $owner?->email ?? $store?->contact_email,
                'top_reasons' => $activeFlags->take(3)->pluck('signal_label')->values()->all(),
                'active_categories' => $activeFlags->pluck('category')->unique()->values()->all(),
                'has_unresolved_flags' => $activeFlags->isNotEmpty(),
                'latest_action' => $latestAction,
                'primary_domain' => $store?->domains?->firstWhere('is_primary', true)?->hostname,
            ];
        });
        $filtered = $allFlagged
            ->filter(fn (array $row): bool => $this->matchesQueueFilters($row, $filters))
            ->values();

        $sorted = $this->sortQueueRows($filtered, (string) ($filters['sort'] ?? 'score_desc'));

        return [
            'summary' => $this->summaryCounts($allFlagged->values()),
            'filters' => $filters,
            'stores' => $this->paginate($sorted, 15),
            'recentActions' => StoreRiskAction::query()->with(['store', 'actor'])->latest('created_at')->limit(8)->get(),
            'storeOptions' => $stores->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function review(Store $store, ?User $actor = null): array
    {
        $store->loadMissing(['domains', 'storeUsers.user']);
        $state = $this->refreshStore($store, $actor);
        $flags = StoreRiskFlag::query()
            ->where('store_id', $store->id)
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('points')
            ->get();
        $activeFlags = $flags->where('status', StoreRiskFlag::STATUS_ACTIVE)->values();
        $summary = $this->storeRiskScoringService->summarize($flags);
        $owner = $store->storeUsers->first(fn ($membership) => $membership->role === 'admin')?->user;
        $latestSuspendAction = StoreRiskAction::query()
            ->where('store_id', $store->id)
            ->where('new_operator_state', StoreRiskState::STATE_SUSPENDED)
            ->latest('created_at')
            ->first();

        return [
            'store' => $store,
            'state' => $state,
            'thresholds' => $summary['thresholds'],
            'scoreContributors' => $activeFlags->take(5),
            'signals' => $flags,
            'identity' => [
                'primary_domain' => $store->domains->firstWhere('is_primary', true)?->hostname,
                'identity_domain' => $store->domains->firstWhere('type', StoreDomain::TYPE_IDENTITY)?->hostname,
                'owner_email' => $owner?->email ?? $store->contact_email,
                'owner_name' => $owner?->name,
                'storefront_status' => ucfirst(str_replace('_', ' ', (string) $store->status)),
            ],
            'operationalSummary' => $this->operationalSummary($store),
            'notes' => StoreRiskNote::query()->with('author')->where('store_id', $store->id)->latest('created_at')->get(),
            'actions' => [
                'can_set_monitoring' => $state->operator_state !== StoreRiskState::STATE_MONITORING,
                'can_checkout_block' => $state->operator_state !== StoreRiskState::STATE_CHECKOUT_BLOCKED && $state->operator_state !== StoreRiskState::STATE_SUSPENDED,
                'can_suspend' => $state->operator_state !== StoreRiskState::STATE_SUSPENDED,
                'can_restore_from_suspended' => $state->operator_state === StoreRiskState::STATE_SUSPENDED
                    && filled(data_get($latestSuspendAction?->context_json, 'previous_store_status')),
            ],
            'recentActions' => StoreRiskAction::query()->with('actor')->where('store_id', $store->id)->latest('created_at')->limit(10)->get(),
            'auditContext' => PlatformAuditLog::query()
                ->with('actor')
                ->where('store_id', $store->id)
                ->where('action', 'like', 'risk.%')
                ->latest('created_at')
                ->limit(10)
                ->get(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{filters:array<string,mixed>,flags:LengthAwarePaginator,storeOptions:Collection<int, Store>}
     */
    public function flags(array $filters, ?User $actor = null): array
    {
        $stores = Store::query()->orderBy('name')->get();
        $stores->each(fn (Store $store) => $this->refreshStore($store, $actor));

        $rows = StoreRiskFlag::query()
            ->with('store')
            ->latest('last_detected_at')
            ->get()
            ->filter(function (StoreRiskFlag $flag) use ($filters): bool {
                if (filled($filters['store'] ?? null) && (int) $filters['store'] !== (int) $flag->store_id) {
                    return false;
                }

                if (filled($filters['category'] ?? null) && $filters['category'] !== $flag->category) {
                    return false;
                }

                if (filled($filters['status'] ?? null) && $filters['status'] !== $flag->status) {
                    return false;
                }

                if (filled($filters['timeframe'] ?? null) && in_array((string) $filters['timeframe'], ['1', '7', '30'], true)) {
                    $cutoff = now()->subDays((int) $filters['timeframe']);

                    if (($flag->last_detected_at ?? $flag->created_at)?->lt($cutoff)) {
                        return false;
                    }
                }

                $search = trim((string) ($filters['search'] ?? ''));

                if ($search !== '') {
                    $haystack = collect([
                        $flag->signal_label,
                        $flag->signal_key,
                        $flag->store?->name,
                        $flag->store?->handle,
                    ])->filter()->implode(' ');

                    if (! str_contains(strtolower($haystack), strtolower($search))) {
                        return false;
                    }
                }

                return true;
            })
            ->values();

        return [
            'filters' => $filters,
            'flags' => $this->paginate($rows, 20),
            'storeOptions' => $stores,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function summaryCounts(Collection $rows): array
    {
        return [
            'total_flagged_stores' => $rows->count(),
            'low_risk_stores' => $rows->where('state.risk_level', StoreRiskState::LEVEL_LOW)->count(),
            'medium_risk_stores' => $rows->where('state.risk_level', StoreRiskState::LEVEL_MEDIUM)->count(),
            'high_risk_stores' => $rows->where('state.risk_level', StoreRiskState::LEVEL_HIGH)->count(),
            'monitoring_stores' => $rows->where('state.operator_state', StoreRiskState::STATE_MONITORING)->count(),
            'restricted_stores' => $rows->where('state.operator_state', StoreRiskState::STATE_RESTRICTED)->count(),
            'checkout_blocked_stores' => $rows->where('state.operator_state', StoreRiskState::STATE_CHECKOUT_BLOCKED)->count(),
            'suspended_stores' => $rows->where('state.operator_state', StoreRiskState::STATE_SUSPENDED)->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $filters
     */
    private function matchesQueueFilters(array $row, array $filters): bool
    {
        $state = $row['state'];
        $store = $row['store'];
        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $haystack = strtolower(collect([
                $store?->name,
                $store?->handle,
                $row['owner_email'],
            ])->filter()->implode(' '));

            if (! str_contains($haystack, strtolower($search))) {
                return false;
            }
        }

        if (filled($filters['risk_level'] ?? null) && $filters['risk_level'] !== $state->risk_level) {
            return false;
        }

        if (filled($filters['operator_state'] ?? null) && $filters['operator_state'] !== $state->operator_state) {
            return false;
        }

        if (filled($filters['category'] ?? null) && ! in_array($filters['category'], $row['active_categories'], true)) {
            return false;
        }

        if (filled($filters['recency'] ?? null) && in_array((string) $filters['recency'], ['1', '7', '30'], true)) {
            $lastFlaggedAt = $state->last_flagged_at;

            if ($lastFlaggedAt === null || $lastFlaggedAt->lt(now()->subDays((int) $filters['recency']))) {
                return false;
            }
        }

        if (($filters['unresolved'] ?? '') === 'yes' && ! $row['has_unresolved_flags']) {
            return false;
        }

        if (($filters['unresolved'] ?? '') === 'no' && $row['has_unresolved_flags']) {
            return false;
        }

        return true;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return Collection<int, array<string, mixed>>
     */
    private function sortQueueRows(Collection $rows, string $sort): Collection
    {
        return match ($sort) {
            'last_flagged_desc' => $rows->sortByDesc(fn (array $row) => optional($row['state']->last_flagged_at)->timestamp ?? 0)->values(),
            'last_action_desc' => $rows->sortByDesc(fn (array $row) => optional($row['latest_action']?->created_at)->timestamp ?? 0)->values(),
            default => $rows->sortByDesc(fn (array $row) => (int) $row['state']->score)->values(),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function operationalSummary(Store $store): array
    {
        $windowStartsAt = now()->subDays(30);
        $recentAttempts = \App\Models\PaymentAttempt::query()
            ->whereHas('paymentIntent', fn ($query) => $query->where('store_id', $store->id))
            ->where('created_at', '>=', $windowStartsAt)
            ->whereIn('status', [
                \App\Models\PaymentAttempt::STATUS_PENDING,
                \App\Models\PaymentAttempt::STATUS_PAID,
                \App\Models\PaymentAttempt::STATUS_EXPIRED,
                \App\Models\PaymentAttempt::STATUS_FAILED,
            ])
            ->get(['status']);
        $failedAttemptCount = $recentAttempts->whereIn('status', [\App\Models\PaymentAttempt::STATUS_FAILED, \App\Models\PaymentAttempt::STATUS_EXPIRED])->count();
        $recentPaidTransactions = \App\Models\Transaction::query()
            ->where('store_id', $store->id)
            ->whereIn('status', [\App\Models\Transaction::STATUS_PAID, \App\Models\Transaction::STATUS_PARTIALLY_REFUNDED, \App\Models\Transaction::STATUS_REFUNDED])
            ->where(function ($query) use ($windowStartsAt): void {
                $query->where('paid_at', '>=', $windowStartsAt)
                    ->orWhere('created_at', '>=', $windowStartsAt);
            })
            ->count();
        $recentRefunds = \App\Models\Refund::query()
            ->where('store_id', $store->id)
            ->whereNotIn('status', [\App\Models\Refund::STATUS_FAILED, \App\Models\Refund::STATUS_REJECTED])
            ->where(function ($query) use ($windowStartsAt): void {
                $query->where('requested_at', '>=', $windowStartsAt)
                    ->orWhere('created_at', '>=', $windowStartsAt);
            })
            ->count();
        $unshippedPaidOrders = \App\Models\Order::query()
            ->where('store_id', $store->id)
            ->whereIn('payment_status', [\App\Models\Order::PAYMENT_STATUS_PAID, \App\Models\Order::PAYMENT_STATUS_PARTIALLY_REFUNDED])
            ->where(function ($query): void {
                $query->whereDoesntHave('shipment')
                    ->orWhereHas('shipment', fn ($shipmentQuery) => $shipmentQuery->where('status', '!=', 'shipped'));
            })
            ->count();

        return [
            'recent_payment_attempt_count' => $recentAttempts->count(),
            'failed_payment_attempt_count' => $failedAttemptCount,
            'payment_failure_rate' => $recentAttempts->count() > 0 ? round($failedAttemptCount / $recentAttempts->count(), 2) : 0.0,
            'recent_paid_transaction_count' => $recentPaidTransactions,
            'recent_refund_count' => $recentRefunds,
            'refund_rate' => $recentPaidTransactions > 0 ? round($recentRefunds / $recentPaidTransactions, 2) : 0.0,
            'unshipped_paid_orders_count' => $unshippedPaidOrders,
            'recent_order_volume' => \App\Models\Order::query()->where('store_id', $store->id)->where('created_at', '>=', $windowStartsAt)->count(),
            'billing_blocked' => (bool) data_get(app(\App\Services\MerchantBillingService::class)->checkoutState($store), 'blocked', false),
            'storefront_status' => (string) $store->status,
        ];
    }

    /**
     * @template TItem
     * @param  Collection<int, TItem>  $rows
     * @return LengthAwarePaginator<int, TItem>
     */
    private function paginate(Collection $rows, int $perPage): LengthAwarePaginator
    {
        $page = max(1, (int) request()->integer('page', 1));
        $slice = $rows->forPage($page, $perPage)->values();

        return new Paginator(
            $slice,
            $rows->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }
}
