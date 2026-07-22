<?php

namespace App\Services;

use App\Models\MerchantWallet;
use App\Models\Order;
use App\Models\Store;
use App\Services\Merchant\Analytics\MerchantAnalyticsPeriod;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MerchantDashboardQueryService
{
    public function __construct(
        private readonly MerchantAnalyticsQueryService $analytics,
    ) {}

    /**
     * @param  array<string, mixed>|null  $filters
     */
    public function period(Store $store, ?array $filters = null): MerchantAnalyticsPeriod
    {
        return MerchantAnalyticsPeriod::fromFilters(
            $filters ?? MerchantAnalyticsPeriod::defaultFilterInput(),
            timezone: $store->reportingTimezone(),
        );
    }

    /**
     * @return array{
     *     current:array<string,int|float|null>,
     *     previous:?array<string,int|float|null>,
     *     available_balance:int
     * }
     */
    public function summary(Store $store): array
    {
        $summary = $this->analytics->storeSummary($store->id, $this->period($store));

        return [
            ...$summary,
            'available_balance' => (int) MerchantWallet::query()
                ->where('store_id', $store->id)
                ->value('available_balance'),
        ];
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>,borderColor:string,backgroundColor:string}>}
     */
    public function salesTrend(Store $store, ?MerchantAnalyticsPeriod $period = null): array
    {
        $trend = $this->analytics->salesTrend($store->id, $period ?? $this->period($store));

        if (isset($trend['datasets'][0])) {
            $trend['datasets'][0]['borderColor'] = '#94a3b8';
            $trend['datasets'][0]['backgroundColor'] = 'rgba(148, 163, 184, 0.08)';
        }

        if (isset($trend['datasets'][1])) {
            $trend['datasets'][1]['borderColor'] = '#4f46e5';
            $trend['datasets'][1]['backgroundColor'] = 'rgba(79, 70, 229, 0.08)';
        }

        return $trend;
    }

    /**
     * @return Collection<string, array{id:int,order_number:string,customer:string,total_amount:int,status:string,created_at:string}>
     */
    public function processingOrders(Store $store, int $limit = 5): Collection
    {
        return DB::table('orders')
            ->leftJoin('customers', function ($join): void {
                $join->on('customers.id', '=', 'orders.customer_id')
                    ->on('customers.store_id', '=', 'orders.store_id');
            })
            ->where('orders.store_id', $store->id)
            ->where('orders.status', 'open')
            ->whereIn('orders.payment_status', [
                Order::PAYMENT_STATUS_PAID,
                Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            ])
            ->whereIn('orders.fulfillment_status', ['unfulfilled', 'packed'])
            ->select([
                'orders.id',
                'orders.order_number',
                'orders.customer_email_snapshot',
                'orders.total_amount',
                'orders.fulfillment_status',
                'orders.created_at',
                'customers.name as customer_name',
            ])
            ->oldest('orders.created_at')
            ->limit(max(1, min(10, $limit)))
            ->get()
            ->map(function (object $order): array {
                $customer = trim((string) ($order->customer_name ?? ''));

                return [
                    'id' => (int) $order->id,
                    'order_number' => (string) $order->order_number,
                    'customer' => $customer !== ''
                        ? $customer
                        : (filled($order->customer_email_snapshot) ? (string) $order->customer_email_snapshot : __('merchant.dashboard.fallback_customer')),
                    'total_amount' => (int) $order->total_amount,
                    'status' => $order->fulfillment_status === 'packed'
                        ? __('merchant.dashboard.statuses.packed')
                        : __('merchant.dashboard.statuses.unfulfilled'),
                    'created_at' => (string) $order->created_at,
                ];
            })
            ->mapWithKeys(fn (array $order): array => [(string) $order['id'] => $order]);
    }

    /**
     * @return Collection<string, array<string, int|string>>
     */
    public function topProducts(Store $store, int $limit = 5): Collection
    {
        return $this->analytics->productRows(
            $store->id,
            $this->period($store),
            max(1, min(10, $limit)),
        );
    }

    /**
     * @return Collection<string, array{id:int,product:string,variant:string,sku:string,available_quantity:int}>
     */
    public function lowStock(Store $store, int $limit = 5): Collection
    {
        return DB::table('product_variants')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->where('products.store_id', $store->id)
            ->where('products.track_inventory', true)
            ->whereIn('products.status', ['active', 'draft'])
            ->whereRaw('(product_variants.stock_on_hand - product_variants.reserved_quantity) <= ?', [5])
            ->select([
                'product_variants.id',
                'product_variants.sku',
                'product_variants.option1_value',
                'product_variants.option2_value',
                'product_variants.option3_value',
                'product_variants.stock_on_hand',
                'product_variants.reserved_quantity',
                'products.title as product_title',
            ])
            ->orderByRaw('(product_variants.stock_on_hand - product_variants.reserved_quantity) asc')
            ->orderBy('product_variants.id')
            ->limit(max(1, min(10, $limit)))
            ->get()
            ->map(function (object $variant): array {
                $options = collect([
                    $variant->option1_value,
                    $variant->option2_value,
                    $variant->option3_value,
                ])->filter(fn (mixed $value): bool => filled($value))->implode(' / ');

                return [
                    'id' => (int) $variant->id,
                    'product' => (string) $variant->product_title,
                    'variant' => $options !== '' ? $options : __('merchant.analytics.common.no_variant'),
                    'sku' => filled($variant->sku) ? (string) $variant->sku : '—',
                    'available_quantity' => max(0, (int) $variant->stock_on_hand - (int) $variant->reserved_quantity),
                ];
            })
            ->mapWithKeys(fn (array $variant): array => [(string) $variant['id'] => $variant]);
    }
}
