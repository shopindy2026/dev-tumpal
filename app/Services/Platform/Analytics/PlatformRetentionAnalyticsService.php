<?php

namespace App\Services\Platform\Analytics;

use App\Models\StoreSubscription;
use App\Models\SubscriptionInvoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PlatformRetentionAnalyticsService
{
    public function __construct(
        private readonly PlatformAnalyticsFilterService $filterService,
        private readonly PlatformRevenueAnalyticsService $platformRevenueAnalyticsService,
    ) {
    }

    public function churnedStoresCount(array $filters): int
    {
        $normalized = $this->filterService->normalize($filters);

        return StoreSubscription::query()
            ->whereNotNull('blocked_at')
            ->whereBetween('blocked_at', [$normalized['start'], $normalized['end']])
            ->count();
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>}>}
     */
    public function churnTrend(array $filters): array
    {
        $normalized = $this->filterService->normalize($filters);
        $buckets = $this->filterService->buckets($filters);
        $dates = StoreSubscription::query()
            ->whereNotNull('blocked_at')
            ->whereBetween('blocked_at', [$normalized['start'], $normalized['end']])
            ->pluck('blocked_at')
            ->map(fn ($value): Carbon => Carbon::parse($value));

        return [
            'labels' => $buckets->pluck('label')->all(),
            'datasets' => [
                [
                    'label' => 'Churned stores',
                    'data' => $buckets->map(fn (array $bucket): int => $dates->filter(fn (Carbon $date): bool => $date->betweenIncluded($bucket['start'], $bucket['end']))->count())->all(),
                    'borderWidth' => 2,
                    'tension' => 0.25,
                ],
            ],
        ];
    }

    /**
     * @return array{eligible:int,retained:int,churned:int,rate:float,label:string}
     */
    public function retentionSummary(array $filters): array
    {
        $normalized = $this->filterService->normalize($filters);
        $reportEnd = $normalized['end']->copy();
        $cohortCutoff = $reportEnd->copy()->subDays(30);

        $eligibleStoreIds = SubscriptionInvoice::query()
            ->selectRaw('store_id, MIN(COALESCE(paid_at, issued_at)) as first_paid_coverage_at')
            ->where('status', SubscriptionInvoice::STATUS_PAID)
            ->groupBy('store_id')
            ->havingRaw('MIN(COALESCE(paid_at, issued_at)) <= ?', [$cohortCutoff])
            ->pluck('store_id')
            ->map(fn ($value): int => (int) $value)
            ->values();

        $retainedStoreIds = $this->platformRevenueAnalyticsService
            ->activeCoverageInvoicesAt($reportEnd)
            ->pluck('store_id')
            ->map(fn ($value): int => (int) $value)
            ->intersect($eligibleStoreIds)
            ->values();

        $eligible = $eligibleStoreIds->count();
        $retained = $retainedStoreIds->count();
        $churned = max(0, $eligible - $retained);
        $rate = $eligible > 0 ? round(($retained / $eligible) * 100, 1) : 0.0;

        return [
            'eligible' => $eligible,
            'retained' => $retained,
            'churned' => $churned,
            'rate' => $rate,
            'label' => '30-day paid retention',
        ];
    }
}
