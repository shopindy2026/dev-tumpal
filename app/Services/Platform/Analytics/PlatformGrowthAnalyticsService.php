<?php

namespace App\Services\Platform\Analytics;

use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PlatformGrowthAnalyticsService
{
    public function __construct(
        private readonly PlatformAnalyticsFilterService $filterService,
    ) {
    }

    public function storesCreatedCount(array $filters): int
    {
        $normalized = $this->filterService->normalize($filters);

        return Store::query()
            ->whereBetween('created_at', [$normalized['start'], $normalized['end']])
            ->count();
    }

    public function publishedStoresCount(array $filters): int
    {
        $normalized = $this->filterService->normalize($filters);

        return Store::query()
            ->where('status', 'published')
            ->whereBetween('created_at', [$normalized['start'], $normalized['end']])
            ->count();
    }

    public function firstProductStoresCount(array $filters): int
    {
        return $this->firstProductDates()
            ->filter(fn (Carbon $date): bool => $this->dateFallsWithin($date, $filters))
            ->count();
    }

    public function firstOrderStoresCount(array $filters): int
    {
        return $this->firstPaidOrderDates()
            ->filter(fn (Carbon $date): bool => $this->dateFallsWithin($date, $filters))
            ->count();
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>}>}
     */
    public function storeCreationTrend(array $filters): array
    {
        $dates = Store::query()
            ->whereBetween('created_at', $this->betweenRange($filters))
            ->orderBy('created_at')
            ->pluck('created_at')
            ->map(fn ($value): Carbon => Carbon::parse($value));

        return $this->singleDatasetChart($filters, 'Stores created', $dates);
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>}>}
     */
    public function publishedStoreTrend(array $filters): array
    {
        $dates = Store::query()
            ->where('status', 'published')
            ->whereBetween('created_at', $this->betweenRange($filters))
            ->orderBy('created_at')
            ->pluck('created_at')
            ->map(fn ($value): Carbon => Carbon::parse($value));

        return $this->singleDatasetChart($filters, 'Published stores', $dates);
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>}>}
     */
    public function firstOrderTrend(array $filters): array
    {
        return $this->singleDatasetChart($filters, 'First-order stores', $this->firstPaidOrderDates()->values());
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>}>}
     */
    public function funnelSummary(array $filters): array
    {
        $normalized = $this->filterService->normalize($filters);
        $cohort = Store::query()
            ->whereBetween('created_at', [$normalized['start'], $normalized['end']])
            ->get(['id', 'status']);
        $storeIds = $cohort->pluck('id');

        $storesWithFirstProduct = Product::query()
            ->selectRaw('store_id, MIN(created_at) as first_product_at')
            ->whereIn('store_id', $storeIds)
            ->groupBy('store_id')
            ->get()
            ->filter(fn (object $row): bool => Carbon::parse((string) $row->first_product_at)->lte($normalized['end']))
            ->count();

        $storesWithFirstPaidOrder = Order::query()
            ->selectRaw('store_id, MIN(created_at) as first_paid_at')
            ->whereIn('store_id', $storeIds)
            ->whereIn('payment_status', $this->paidOrderStatuses())
            ->groupBy('store_id')
            ->get()
            ->filter(fn (object $row): bool => Carbon::parse((string) $row->first_paid_at)->lte($normalized['end']))
            ->count();

        return [
            'labels' => ['Stores created', 'Published stores', 'First-product stores', 'First-order stores'],
            'datasets' => [
                [
                    'label' => 'Store funnel',
                    'data' => [
                        $cohort->count(),
                        $cohort->where('status', 'published')->count(),
                        $storesWithFirstProduct,
                        $storesWithFirstPaidOrder,
                    ],
                    'backgroundColor' => ['#f59e0b', '#f97316', '#0ea5e9', '#16a34a'],
                    'borderWidth' => 0,
                ],
            ],
        ];
    }

    public function recentStoresQuery(array $filters): Builder
    {
        $normalized = $this->filterService->normalize($filters);
        $paidStatuses = $this->paidOrderStatuses();

        return Store::query()
            ->with([
                'storeUsers.user',
                'subscription.subscriptionPlan',
            ])
            ->withMin([
                'orders as first_paid_order_at' => fn (Builder $query) => $query->whereIn('payment_status', $paidStatuses),
            ], 'created_at')
            ->whereBetween('created_at', [$normalized['start'], $normalized['end']])
            ->latest('created_at');
    }

    /**
     * @return Collection<int, Carbon>
     */
    public function firstProductDates(): Collection
    {
        return Product::query()
            ->selectRaw('store_id, MIN(created_at) as first_product_at')
            ->groupBy('store_id')
            ->get()
            ->pluck('first_product_at')
            ->filter()
            ->map(fn ($value): Carbon => Carbon::parse($value))
            ->values();
    }

    /**
     * @return Collection<int, Carbon>
     */
    public function firstPaidOrderDates(): Collection
    {
        return Order::query()
            ->selectRaw('store_id, MIN(created_at) as first_paid_at')
            ->whereIn('payment_status', $this->paidOrderStatuses())
            ->groupBy('store_id')
            ->get()
            ->pluck('first_paid_at')
            ->filter()
            ->map(fn ($value): Carbon => Carbon::parse($value))
            ->values();
    }

    public function ownerLabel(Store $store): string
    {
        $owner = $store->storeUsers->first(fn (StoreUser $membership): bool => $membership->role === StoreUser::ROLE_ADMIN)?->user;

        return $owner?->email
            ?? $store->contact_email
            ?? 'No owner contact recorded';
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0:Carbon,1:Carbon}
     */
    private function betweenRange(array $filters): array
    {
        $normalized = $this->filterService->normalize($filters);

        return [$normalized['start'], $normalized['end']];
    }

    /**
     * @param  Collection<int, Carbon>  $dates
     * @param  array<string, mixed>  $filters
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>}>}
     */
    private function singleDatasetChart(array $filters, string $label, Collection $dates): array
    {
        $buckets = $this->filterService->buckets($filters);
        $data = $buckets->map(function (array $bucket) use ($dates): int {
            return $dates->filter(fn (Carbon $date): bool => $date->betweenIncluded($bucket['start'], $bucket['end']))->count();
        })->values();

        return [
            'labels' => $buckets->pluck('label')->all(),
            'datasets' => [
                [
                    'label' => $label,
                    'data' => $data->all(),
                    'borderWidth' => 2,
                    'tension' => 0.25,
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function dateFallsWithin(Carbon $date, array $filters): bool
    {
        $normalized = $this->filterService->normalize($filters);

        return $date->betweenIncluded($normalized['start'], $normalized['end']);
    }

    /**
     * @return list<string>
     */
    private function paidOrderStatuses(): array
    {
        return [
            Order::PAYMENT_STATUS_PAID,
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            Order::PAYMENT_STATUS_REFUNDED,
        ];
    }
}
