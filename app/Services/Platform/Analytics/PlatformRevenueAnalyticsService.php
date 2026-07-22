<?php

namespace App\Services\Platform\Analytics;

use App\Models\StoreSubscription;
use App\Models\SubscriptionInvoice;
use App\Services\MerchantBillingLifecycleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PlatformRevenueAnalyticsService
{
    public function __construct(
        private readonly PlatformAnalyticsFilterService $filterService,
        private readonly MerchantBillingLifecycleService $merchantBillingLifecycleService,
    ) {
    }

    public function currentMonthlyRunRate(array $filters): int
    {
        $normalized = $this->filterService->normalize($filters);

        return $this->monthlyRunRateAt($normalized['end']);
    }

    public function activePayingStoreCount(array $filters): int
    {
        $normalized = $this->filterService->normalize($filters);

        return $this->activeCoverageInvoicesAt($normalized['end'])->count();
    }

    public function overdueInvoiceEventsCount(array $filters): int
    {
        $normalized = $this->filterService->normalize($filters);

        return $this->overdueInvoiceEvents($normalized['start'], $normalized['end'])->count();
    }

    public function blockedStoresInRangeCount(array $filters): int
    {
        $normalized = $this->filterService->normalize($filters);

        return StoreSubscription::query()
            ->whereNotNull('blocked_at')
            ->whereBetween('blocked_at', [$normalized['start'], $normalized['end']])
            ->count();
    }

    public function paidBillingAmountInRange(array $filters): int
    {
        $normalized = $this->filterService->normalize($filters);

        return (int) SubscriptionInvoice::query()
            ->where('status', SubscriptionInvoice::STATUS_PAID)
            ->whereBetween('paid_at', [$normalized['start'], $normalized['end']])
            ->sum('total_amount');
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>}>}
     */
    public function runRateTrend(array $filters): array
    {
        $buckets = $this->filterService->buckets($filters);

        return [
            'labels' => $buckets->pluck('label')->all(),
            'datasets' => [
                [
                    'label' => 'Monthly billing run-rate',
                    'data' => $buckets->map(fn (array $bucket): int => $this->monthlyRunRateAt($bucket['end']))->all(),
                    'borderWidth' => 2,
                    'tension' => 0.25,
                ],
            ],
        ];
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>}>}
     */
    public function activePayingTrend(array $filters): array
    {
        $buckets = $this->filterService->buckets($filters);

        return [
            'labels' => $buckets->pluck('label')->all(),
            'datasets' => [
                [
                    'label' => 'Active paying stores',
                    'data' => $buckets->map(fn (array $bucket): int => $this->activeCoverageInvoicesAt($bucket['end'])->count())->all(),
                    'borderWidth' => 2,
                    'tension' => 0.25,
                ],
            ],
        ];
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>}>}
     */
    public function overdueBlockedTrend(array $filters): array
    {
        $normalized = $this->filterService->normalize($filters);
        $buckets = $this->filterService->buckets($filters);
        $overdueEvents = $this->overdueInvoiceEvents($normalized['start'], $normalized['end']);
        $blockedDates = StoreSubscription::query()
            ->whereNotNull('blocked_at')
            ->whereBetween('blocked_at', [$normalized['start'], $normalized['end']])
            ->pluck('blocked_at')
            ->map(fn ($value): Carbon => Carbon::parse($value));

        return [
            'labels' => $buckets->pluck('label')->all(),
            'datasets' => [
                [
                    'label' => 'Overdue invoice events',
                    'data' => $buckets->map(fn (array $bucket): int => $overdueEvents->filter(fn (Carbon $date): bool => $date->betweenIncluded($bucket['start'], $bucket['end']))->count())->all(),
                    'borderWidth' => 2,
                    'tension' => 0.25,
                ],
                [
                    'label' => 'Checkout-blocked stores',
                    'data' => $buckets->map(fn (array $bucket): int => $blockedDates->filter(fn (Carbon $date): bool => $date->betweenIncluded($bucket['start'], $bucket['end']))->count())->all(),
                    'borderWidth' => 2,
                    'tension' => 0.25,
                ],
            ],
        ];
    }

    public function recentBillingQuery(array $filters): Builder
    {
        $normalized = $this->filterService->normalize($filters);

        return SubscriptionInvoice::query()
            ->with(['store', 'storeSubscription.subscriptionPlan'])
            ->where(function (Builder $query) use ($normalized): void {
                $query->whereBetween('issued_at', [$normalized['start'], $normalized['end']])
                    ->orWhereBetween('paid_at', [$normalized['start'], $normalized['end']])
                    ->orWhereBetween('due_at', [$normalized['start'], $normalized['end']]);
            })
            ->latest('issued_at');
    }

    /**
     * @return Collection<int, SubscriptionInvoice>
     */
    public function activeCoverageInvoicesAt(Carbon $date): Collection
    {
        return SubscriptionInvoice::query()
            ->with(['storeSubscription.subscriptionPlan', 'store'])
            ->where('status', SubscriptionInvoice::STATUS_PAID)
            ->where('billing_period_starts_at', '<=', $date)
            ->where('billing_period_ends_at', '>', $date)
            ->orderByDesc('billing_period_starts_at')
            ->get()
            ->unique('store_id')
            ->values();
    }

    public function monthlyRunRateAt(Carbon $date): int
    {
        return $this->activeCoverageInvoicesAt($date)
            ->sum(function (SubscriptionInvoice $invoice) use ($date): int {
                $subscription = $invoice->storeSubscription;
                $plan = $subscription?->subscriptionPlan;

                if (! $subscription instanceof StoreSubscription || $plan === null) {
                    return 0;
                }

                $phase = $this->merchantBillingLifecycleService->phaseAt($subscription, $date->copy());

                if ($phase === StoreSubscription::PHASE_TRIAL) {
                    return 0;
                }

                return (int) $plan->monthlyAmountForPhase($phase);
            });
    }

    /**
     * @return Collection<int, Carbon>
     */
    private function overdueInvoiceEvents(Carbon $start, Carbon $end): Collection
    {
        return SubscriptionInvoice::query()
            ->whereNotNull('due_at')
            ->whereBetween('due_at', [$start, $end])
            ->where(function (Builder $query): void {
                $query->where('status', SubscriptionInvoice::STATUS_PAST_DUE)
                    ->orWhere(function (Builder $nested): void {
                        $nested->whereNotNull('paid_at')
                            ->whereColumn('paid_at', '>', 'due_at');
                    })
                    ->orWhere(function (Builder $nested): void {
                        $nested->whereNull('paid_at')
                            ->whereIn('status', [
                                SubscriptionInvoice::STATUS_UNPAID,
                                SubscriptionInvoice::STATUS_EXPIRED,
                            ]);
                    });
            })
            ->pluck('due_at')
            ->map(fn ($value): Carbon => Carbon::parse($value));
    }
}
