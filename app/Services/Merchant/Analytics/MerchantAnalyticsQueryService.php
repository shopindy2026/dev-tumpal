<?php

namespace App\Services\Merchant\Analytics;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\PaymentAttempt;
use App\Models\Refund;
use App\Models\Store;
use App\Models\Transaction;
use App\Services\StorefrontVisitorTrackingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MerchantAnalyticsQueryService
{
    /**
     * @var list<string>
     */
    private const SUCCESSFUL_TRANSACTION_STATUSES = [
        Transaction::STATUS_PAID,
        Transaction::STATUS_PARTIALLY_REFUNDED,
        Transaction::STATUS_REFUNDED,
    ];

    /**
     * @return array{current:array<string,int|float|null>,previous:?array<string,int|float|null>}
     */
    public function summary(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        return [
            'current' => $this->metrics($storeId, $period),
            'previous' => $period->hasComparison()
                ? $this->metrics($storeId, $period->previous())
                : null,
        ];
    }

    /**
     * @return array{current:array<string,int|float|null>,previous:?array<string,int|float|null>}
     */
    public function storeSummary(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        return [
            'current' => $this->storeMetrics($storeId, $period),
            'previous' => $period->hasComparison()
                ? $this->storeMetrics($storeId, $period->previous())
                : null,
        ];
    }

    /**
     * @return array<string, int|float|null>
     */
    public function storeMetrics(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $payments = $this->successfulTransactions($storeId, $period)
            ->selectRaw('COUNT(*) as successful_payments, COALESCE(SUM(gross_amount), 0) as gross_paid')
            ->first();
        $successfulPayments = (int) ($payments->successful_payments ?? 0);
        $grossPaid = (int) ($payments->gross_paid ?? 0);
        $refunds = (int) $this->successfulRefunds($storeId, $period)->sum('succeeded_amount');
        $netSales = $grossPaid - $refunds;
        $costOfGoods = $this->costOfGoods($storeId, $period);
        $orders = Order::query()
            ->where('store_id', $storeId)
            ->where('created_at', '>=', $period->start)
            ->where('created_at', '<', $period->endExclusive);
        $orderTotals = $orders
            ->selectRaw('COUNT(*) as total_orders, COALESCE(SUM(total_amount), 0) as order_value')
            ->first();
        $totalOrders = (int) ($orderTotals->total_orders ?? 0);
        $orderValue = (int) ($orderTotals->order_value ?? 0);
        $traffic = $this->trafficMetrics($storeId, $period);

        return [
            'successful_payments' => $successfulPayments,
            'net_sales' => $netSales,
            'gross_profit' => $costOfGoods === null ? null : $netSales - $costOfGoods,
            'total_expenses' => $costOfGoods,
            'visitors' => $traffic['visitors'],
            'purchase_rate' => $traffic['purchase_rate'],
            'total_orders' => $totalOrders,
            'order_value' => $orderValue,
        ];
    }

    /**
     * @return array<string, int|float|null>
     */
    public function metrics(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $paymentTotals = $this->successfulTransactions($storeId, $period)
            ->selectRaw('COALESCE(SUM(gross_amount), 0) as gross_paid, COUNT(DISTINCT order_id) as paid_orders')
            ->first();
        $grossPaid = (int) ($paymentTotals->gross_paid ?? 0);
        $paidOrders = (int) ($paymentTotals->paid_orders ?? 0);
        $refunds = (int) $this->successfulRefunds($storeId, $period)->sum('succeeded_amount');
        $itemsSold = (int) DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.store_id', $storeId)
            ->whereIn('orders.id', $this->qualifyingOrderIds($storeId, $period))
            ->sum('order_items.quantity');
        $customers = $this->customerCounts($storeId, $period);
        $paymentAttempts = $this->paymentAttemptTotals($storeId, $period);

        return [
            'net_sales' => $grossPaid - $refunds,
            'gross_paid' => $grossPaid,
            'paid_orders' => $paidOrders,
            'average_order_value' => $paidOrders > 0 ? (int) round($grossPaid / $paidOrders) : 0,
            'items_sold' => $itemsSold,
            'new_customers' => $customers['new'],
            'returning_customers' => $customers['returning'],
            'refunds' => $refunds,
            'payment_success_rate' => $paymentAttempts['completed'] > 0
                ? round(($paymentAttempts['paid'] / $paymentAttempts['completed']) * 100, 1)
                : null,
        ];
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>,borderColor:string,backgroundColor:string}>}
     */
    public function salesTrend(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $buckets = $this->emptyBuckets($period);
        $bucketExpression = $this->bucketExpression('paid_at', $period);

        $this->successfulTransactions($storeId, $period)
            ->selectRaw("{$bucketExpression} as bucket_key, COALESCE(SUM(gross_amount), 0) as gross")
            ->groupByRaw($bucketExpression)
            ->get()
            ->each(function (object $row) use (&$buckets): void {
                $key = (string) $row->bucket_key;
                $buckets[$key]['gross'] += (int) $row->gross;
                $buckets[$key]['net'] += (int) $row->gross;
            });

        $refundBucketExpression = $this->bucketExpression('refunds.processed_at', $period);
        $this->successfulRefunds($storeId, $period)
            ->selectRaw("{$refundBucketExpression} as bucket_key, COALESCE(SUM(refunds.succeeded_amount), 0) as refunds")
            ->groupByRaw($refundBucketExpression)
            ->get()
            ->each(function (object $row) use (&$buckets): void {
                $buckets[(string) $row->bucket_key]['net'] -= (int) $row->refunds;
            });

        return [
            'labels' => array_values(array_column($buckets, 'label')),
            'fullLabels' => array_values(array_column($buckets, 'full_label')),
            'datasets' => [
                [
                    'label' => __('merchant.analytics.datasets.successful_payments'),
                    'data' => array_values(array_column($buckets, 'gross')),
                    'borderColor' => '#6366f1',
                    'backgroundColor' => 'rgba(99, 102, 241, 0.12)',
                ],
                [
                    'label' => __('merchant.analytics.metrics.net_sales'),
                    'data' => array_values(array_column($buckets, 'net')),
                    'borderColor' => '#10b981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.12)',
                ],
            ],
        ];
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>,borderColor:string,backgroundColor:string}>}
     */
    public function orderVolumeTrend(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $buckets = $this->emptyBuckets($period);
        $paymentBucketExpression = $this->bucketExpression('paid_at', $period);

        $this->successfulTransactions($storeId, $period)
            ->selectRaw("{$paymentBucketExpression} as bucket_key, COUNT(*) as payments")
            ->groupByRaw($paymentBucketExpression)
            ->get()
            ->each(function (object $row) use (&$buckets): void {
                $buckets[(string) $row->bucket_key]['payments'] = (int) $row->payments;
            });

        $orderBucketExpression = $this->bucketExpression('created_at', $period);
        Order::query()
            ->where('store_id', $storeId)
            ->where('created_at', '>=', $period->start)
            ->where('created_at', '<', $period->endExclusive)
            ->selectRaw("{$orderBucketExpression} as bucket_key, COUNT(*) as orders")
            ->groupByRaw($orderBucketExpression)
            ->get()
            ->each(function (Order $order) use (&$buckets): void {
                $buckets[(string) $order->bucket_key]['orders'] = (int) $order->orders;
            });

        return [
            'labels' => array_values(array_column($buckets, 'label')),
            'fullLabels' => array_values(array_column($buckets, 'full_label')),
            'datasets' => [
                [
                    'label' => __('merchant.analytics.metrics.successful_payments'),
                    'data' => array_values(array_map(fn (array $bucket): int => (int) ($bucket['payments'] ?? 0), $buckets)),
                    'borderColor' => '#10b981',
                    'backgroundColor' => '#10b981',
                ],
                [
                    'label' => __('merchant.analytics.metrics.total_orders'),
                    'data' => array_values(array_map(fn (array $bucket): int => (int) ($bucket['orders'] ?? 0), $buckets)),
                    'borderColor' => '#6366f1',
                    'backgroundColor' => '#6366f1',
                ],
            ],
        ];
    }

    /**
     * @return array{current:array<string,int|null>,previous:?array<string,int|null>}
     */
    public function trafficSummary(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        return [
            'current' => $this->trafficFunnelMetrics($storeId, $period),
            'previous' => $period->hasComparison()
                ? $this->trafficFunnelMetrics($storeId, $period->previous())
                : null,
        ];
    }

    /** @return array<string, int|null> */
    public function trafficFunnelMetrics(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $empty = [
            'visitors' => null,
            'product_views' => null,
            'add_to_cart' => null,
            'checkout_started' => null,
            'checkout_completed' => null,
        ];

        if (! $this->hasFunnelCoverage($storeId, $period)) {
            return $empty;
        }

        $metrics = [
            'visitors' => DB::table('storefront_visit_sessions')
                ->where('store_id', $storeId)
                ->where('started_at', '<', $period->endExclusive)
                ->where('last_seen_at', '>=', $period->start)
                ->distinct()
                ->count('visitor_hash'),
        ];

        $eventTypes = $this->funnelEventMetricMap();
        $eventQuery = DB::table('storefront_analytics_events')
            ->where('store_id', $storeId)
            ->whereIn('event_type', array_values($eventTypes))
            ->where('occurred_at', '>=', $period->start)
            ->where('occurred_at', '<', $period->endExclusive);

        foreach ($eventTypes as $metric => $eventType) {
            $eventQuery->selectRaw(
                "COUNT(DISTINCT CASE WHEN event_type = ? THEN visitor_hash END) as {$metric}",
                [$eventType],
            );
        }

        $eventCounts = $eventQuery->first();

        foreach (array_keys($eventTypes) as $metric) {
            $metrics[$metric] = (int) ($eventCounts->{$metric} ?? 0);
        }

        return $metrics;
    }

    /**
     * @return array{labels:list<string>,fullLabels:list<string>,datasets:list<array{label:string,data:list<int|null>,borderColor:string,backgroundColor:string}>}
     */
    public function trafficTrend(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $buckets = $this->emptyBuckets($period);
        $metricTypes = ['visitors' => null] + $this->funnelEventMetricMap();
        $visitorCounts = [];

        foreach (array_keys($buckets) as $key) {
            foreach (array_keys($metricTypes) as $metric) {
                $visitorCounts[$key][$metric] = 0;
            }
        }

        $covered = $this->hasFunnelCoverage($storeId, $period);

        if ($covered) {
            $sessionTimestamp = 'CASE WHEN started_at < ? THEN ? ELSE started_at END';
            $sessionBucketExpression = $this->bucketExpression($sessionTimestamp, $period);
            $sessionBuckets = DB::table('storefront_visit_sessions')
                ->where('store_id', $storeId)
                ->where('started_at', '<', $period->endExclusive)
                ->where('last_seen_at', '>=', $period->start)
                ->select('visitor_hash')
                ->selectRaw("{$sessionBucketExpression} as bucket_key", [$period->start, $period->start]);

            DB::query()
                ->fromSub($sessionBuckets, 'session_buckets')
                ->selectRaw('bucket_key, COUNT(DISTINCT visitor_hash) as visitors')
                ->groupBy('bucket_key')
                ->get()
                ->each(function (object $row) use (&$visitorCounts): void {
                    $visitorCounts[(string) $row->bucket_key]['visitors'] = (int) $row->visitors;
                });

            $eventBucketExpression = $this->bucketExpression('occurred_at', $period);
            DB::table('storefront_analytics_events')
                ->where('store_id', $storeId)
                ->whereIn('event_type', array_values($this->funnelEventMetricMap()))
                ->where('occurred_at', '>=', $period->start)
                ->where('occurred_at', '<', $period->endExclusive)
                ->select('event_type')
                ->selectRaw("{$eventBucketExpression} as bucket_key, COUNT(DISTINCT visitor_hash) as visitors")
                ->groupBy('event_type')
                ->groupByRaw($eventBucketExpression)
                ->get()
                ->each(function (object $row) use (&$visitorCounts): void {
                    $metric = array_search((string) $row->event_type, $this->funnelEventMetricMap(), true);

                    if (! is_string($metric)) {
                        return;
                    }

                    $visitorCounts[(string) $row->bucket_key][$metric] = (int) $row->visitors;
                });
        }

        $colors = [
            'visitors' => '#64748b',
            'product_views' => '#6366f1',
            'add_to_cart' => '#3b82f6',
            'checkout_started' => '#14b8a6',
            'checkout_completed' => '#10b981',
        ];

        return [
            'labels' => array_values(array_column($buckets, 'label')),
            'fullLabels' => array_values(array_column($buckets, 'full_label')),
            'datasets' => collect(array_keys($metricTypes))->map(function (string $metric) use ($covered, $visitorCounts, $colors): array {
                return [
                    'label' => __('merchant.analytics.metrics.'.$metric),
                    'data' => array_values(array_map(
                        fn (array $counts): ?int => $covered ? $counts[$metric] : null,
                        $visitorCounts,
                    )),
                    'borderColor' => $colors[$metric],
                    'backgroundColor' => $colors[$metric],
                ];
            })->all(),
        ];
    }

    /**
     * @return array{labels:list<string>,fullLabels:list<string>,datasets:list<array{label:string,data:list<int|null>,borderColor:string,backgroundColor:string}>}
     */
    public function salesValueTrend(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $buckets = $this->emptyBuckets($period);

        foreach ($buckets as &$bucket) {
            $bucket['order_value'] = 0;
            $bucket['gross_profit'] = 0;
            $bucket['missing_cost'] = false;
        }
        unset($bucket);

        $paymentBucketExpression = $this->bucketExpression('paid_at', $period);
        $this->successfulTransactions($storeId, $period)
            ->selectRaw("{$paymentBucketExpression} as bucket_key, COALESCE(SUM(gross_amount), 0) as gross")
            ->groupByRaw($paymentBucketExpression)
            ->get()
            ->each(function (object $row) use (&$buckets): void {
                $key = (string) $row->bucket_key;
                $buckets[$key]['net'] += (int) $row->gross;
                $buckets[$key]['gross_profit'] += (int) $row->gross;
            });

        $refundBucketExpression = $this->bucketExpression('refunds.processed_at', $period);
        $this->successfulRefunds($storeId, $period)
            ->selectRaw("{$refundBucketExpression} as bucket_key, COALESCE(SUM(refunds.succeeded_amount), 0) as refunds")
            ->groupByRaw($refundBucketExpression)
            ->get()
            ->each(function (object $row) use (&$buckets): void {
                $key = (string) $row->bucket_key;
                $buckets[$key]['net'] -= (int) $row->refunds;
                $buckets[$key]['gross_profit'] -= (int) $row->refunds;
            });

        $orderBucketExpression = $this->bucketExpression('created_at', $period);
        Order::query()
            ->where('store_id', $storeId)
            ->where('created_at', '>=', $period->start)
            ->where('created_at', '<', $period->endExclusive)
            ->selectRaw("{$orderBucketExpression} as bucket_key, COALESCE(SUM(total_amount), 0) as order_value")
            ->groupByRaw($orderBucketExpression)
            ->get()
            ->each(function (Order $order) use (&$buckets): void {
                $buckets[(string) $order->bucket_key]['order_value'] += (int) $order->order_value;
            });

        $firstPayments = DB::table('transactions')
            ->where('store_id', $storeId)
            ->whereIn('status', self::SUCCESSFUL_TRANSACTION_STATUSES)
            ->whereNotNull('paid_at')
            ->selectRaw('order_id, MIN(paid_at) as first_paid_at')
            ->groupBy('order_id');

        $costBucketExpression = $this->bucketExpression('first_payments.first_paid_at', $period);
        DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->joinSub($firstPayments, 'first_payments', function ($join): void {
                $join->on('first_payments.order_id', '=', 'orders.id');
            })
            ->where('orders.store_id', $storeId)
            ->where('first_paid_at', '>=', $period->start)
            ->where('first_paid_at', '<', $period->endExclusive)
            ->selectRaw("{$costBucketExpression} as bucket_key")
            ->selectRaw('SUM(CASE WHEN order_items.unit_cost_amount_snapshot IS NULL THEN 1 ELSE 0 END) as missing_costs')
            ->selectRaw('COALESCE(SUM(order_items.unit_cost_amount_snapshot * order_items.quantity), 0) as cost_of_goods')
            ->groupByRaw($costBucketExpression)
            ->get()
            ->each(function (object $row) use (&$buckets): void {
                $key = (string) $row->bucket_key;

                if ((int) $row->missing_costs > 0) {
                    $buckets[$key]['missing_cost'] = true;

                    return;
                }

                $buckets[$key]['gross_profit'] -= (int) $row->cost_of_goods;
            });

        return [
            'labels' => array_values(array_column($buckets, 'label')),
            'fullLabels' => array_values(array_column($buckets, 'full_label')),
            'datasets' => [
                [
                    'label' => __('merchant.analytics.metrics.net_sales'),
                    'data' => array_values(array_column($buckets, 'net')),
                    'borderColor' => '#10b981',
                    'backgroundColor' => '#10b981',
                ],
                [
                    'label' => __('merchant.analytics.metrics.order_value'),
                    'data' => array_values(array_column($buckets, 'order_value')),
                    'borderColor' => '#6366f1',
                    'backgroundColor' => '#6366f1',
                ],
                [
                    'label' => __('merchant.analytics.metrics.gross_profit'),
                    'data' => array_values(array_map(
                        fn (array $bucket): ?int => $bucket['missing_cost'] ? null : (int) $bucket['gross_profit'],
                        $buckets,
                    )),
                    'borderColor' => '#475569',
                    'backgroundColor' => '#475569',
                ],
            ],
        ];
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>,backgroundColor:list<string>}>}
     */
    public function orderPaymentStatus(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $counts = Order::query()
            ->where('store_id', $storeId)
            ->where('created_at', '>=', $period->start)
            ->where('created_at', '<', $period->endExclusive)
            ->selectRaw('payment_status, COUNT(*) as aggregate')
            ->groupBy('payment_status')
            ->pluck('aggregate', 'payment_status');

        return [
            'labels' => [
                __('merchant.analytics.datasets.paid'),
                __('merchant.analytics.datasets.pending'),
                __('merchant.analytics.datasets.unpaid'),
                __('merchant.analytics.datasets.expired'),
            ],
            'datasets' => [[
                'label' => __('merchant.analytics.datasets.orders'),
                'data' => [
                    (int) collect([
                        Order::PAYMENT_STATUS_PAID,
                        Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
                        Order::PAYMENT_STATUS_REFUNDED,
                    ])->sum(fn (string $status): int => (int) ($counts[$status] ?? 0)),
                    (int) ($counts[Order::PAYMENT_STATUS_PENDING] ?? 0),
                    (int) ($counts[Order::PAYMENT_STATUS_UNPAID] ?? 0),
                    (int) ($counts[Order::PAYMENT_STATUS_EXPIRED] ?? 0),
                ],
                'backgroundColor' => ['#10b981', '#f59e0b', '#94a3b8', '#ef4444'],
            ]],
        ];
    }

    /**
     * @return array{labels:list<string>,datasets:list<array{label:string,data:list<int>,backgroundColor:string}>}
     */
    public function customerTrend(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $buckets = $this->emptyBuckets($period);
        $buyersByBucket = [];
        $activeCustomerIds = DB::table('orders')
            ->joinSub($this->qualifyingOrders($storeId, $period), 'active_orders', function ($join): void {
                $join->on('active_orders.order_id', '=', 'orders.id');
            })
            ->where('orders.store_id', $storeId)
            ->whereNotNull('orders.customer_id')
            ->select('orders.customer_id')
            ->distinct();
        $firstPaidAt = $this->lifetimeFirstPaidAtByCustomer($storeId, $activeCustomerIds);
        $bucketExpression = $this->bucketExpression('qualified_orders.recognized_paid_at', $period);

        DB::table('orders')
            ->joinSub($this->qualifyingOrders($storeId, $period), 'qualified_orders', function ($join): void {
                $join->on('qualified_orders.order_id', '=', 'orders.id');
            })
            ->where('orders.store_id', $storeId)
            ->whereNotNull('orders.customer_id')
            ->select('orders.customer_id')
            ->selectRaw("{$bucketExpression} as bucket_key")
            ->groupBy('orders.customer_id')
            ->groupByRaw($bucketExpression)
            ->get()
            ->each(function (object $row) use (&$buyersByBucket): void {
                $buyersByBucket[(string) $row->bucket_key][(int) $row->customer_id] = true;
            });

        foreach ($buyersByBucket as $key => $buyerIds) {
            $bucketStart = $buckets[$key]['start'];
            $bucketEnd = $buckets[$key]['end'];

            foreach (array_keys($buyerIds) as $customerId) {
                $first = $firstPaidAt[$customerId] ?? null;

                if ($first instanceof CarbonImmutable && $first->greaterThanOrEqualTo($bucketStart) && $first->lessThan($bucketEnd)) {
                    $buckets[$key]['new']++;
                } else {
                    $buckets[$key]['returning']++;
                }
            }
        }

        return [
            'labels' => array_values(array_column($buckets, 'label')),
            'datasets' => [
                [
                    'label' => __('merchant.analytics.datasets.new'),
                    'data' => array_values(array_column($buckets, 'new')),
                    'backgroundColor' => '#6366f1',
                ],
                [
                    'label' => __('merchant.analytics.datasets.returning'),
                    'data' => array_values(array_column($buckets, 'returning')),
                    'backgroundColor' => '#14b8a6',
                ],
            ],
        ];
    }

    /**
     * @return Collection<int, array{rank:int,location:string,total_customers:int,successful_payments:int,net_sales:int,customer_percentage:float,is_unknown:bool}>
     */
    public function customerGeographyRows(int $storeId, MerchantAnalyticsPeriod $period, string $level): Collection
    {
        $level = in_array($level, ['province', 'city'], true) ? $level : 'province';
        $locationIdColumn = 'order_addresses.'.$level.'_id';
        $locationNameColumn = 'order_addresses.'.$level.'_name';
        $shippingAddressIds = DB::table('order_addresses')
            ->where('type', 'shipping')
            ->selectRaw('order_id, MIN(id) as address_id')
            ->groupBy('order_id');
        $rows = [];

        $payments = DB::table('transactions')
            ->join('orders', function (JoinClause $join): void {
                $join->on('orders.id', '=', 'transactions.order_id')
                    ->on('orders.store_id', '=', 'transactions.store_id');
            })
            ->leftJoinSub($shippingAddressIds, 'shipping_addresses', function (JoinClause $join): void {
                $join->on('shipping_addresses.order_id', '=', 'orders.id');
            })
            ->leftJoin('order_addresses', function (JoinClause $join): void {
                $join->on('order_addresses.id', '=', 'shipping_addresses.address_id');
            })
            ->where('transactions.store_id', $storeId)
            ->where('orders.store_id', $storeId)
            ->whereIn('transactions.status', self::SUCCESSFUL_TRANSACTION_STATUSES)
            ->whereNotNull('transactions.paid_at')
            ->where('transactions.paid_at', '>=', $period->start)
            ->where('transactions.paid_at', '<', $period->endExclusive)
            ->select([
                DB::raw($locationIdColumn.' as location_id'),
                DB::raw($locationNameColumn.' as location_name'),
                'order_addresses.province_id',
                'order_addresses.province_name',
            ])
            ->selectRaw('COUNT(DISTINCT orders.customer_id) as total_customers')
            ->selectRaw('COUNT(DISTINCT transactions.id) as successful_payments')
            ->selectRaw('COALESCE(SUM(transactions.gross_amount), 0) as gross_sales')
            ->groupBy($locationIdColumn, $locationNameColumn, 'order_addresses.province_id', 'order_addresses.province_name')
            ->get();

        foreach ($payments as $payment) {
            $key = $this->geographyLocationKey($payment, $level);
            $rows[$key] ??= $this->emptyGeographyRow($payment, $level);
            $rows[$key]['total_customers'] += (int) $payment->total_customers;
            $rows[$key]['successful_payments'] += (int) $payment->successful_payments;
            $rows[$key]['net_sales'] += (int) $payment->gross_sales;
        }

        $refunds = DB::table('refunds')
            ->join('transactions', function (JoinClause $join): void {
                $join->on('transactions.id', '=', 'refunds.transaction_id')
                    ->on('transactions.store_id', '=', 'refunds.store_id');
            })
            ->join('orders', function (JoinClause $join): void {
                $join->on('orders.id', '=', 'transactions.order_id')
                    ->on('orders.store_id', '=', 'transactions.store_id');
            })
            ->leftJoinSub($shippingAddressIds, 'shipping_addresses', function (JoinClause $join): void {
                $join->on('shipping_addresses.order_id', '=', 'orders.id');
            })
            ->leftJoin('order_addresses', function (JoinClause $join): void {
                $join->on('order_addresses.id', '=', 'shipping_addresses.address_id');
            })
            ->where('refunds.store_id', $storeId)
            ->where('transactions.store_id', $storeId)
            ->where('orders.store_id', $storeId)
            ->where('refunds.status', Refund::STATUS_SUCCEEDED)
            ->whereNotNull('refunds.processed_at')
            ->whereNotNull('refunds.succeeded_amount')
            ->where('refunds.processed_at', '>=', $period->start)
            ->where('refunds.processed_at', '<', $period->endExclusive)
            ->select([
                DB::raw($locationIdColumn.' as location_id'),
                DB::raw($locationNameColumn.' as location_name'),
                'order_addresses.province_id',
                'order_addresses.province_name',
            ])
            ->selectRaw('COALESCE(SUM(refunds.succeeded_amount), 0) as refunds')
            ->groupBy($locationIdColumn, $locationNameColumn, 'order_addresses.province_id', 'order_addresses.province_name')
            ->get();

        foreach ($refunds as $refund) {
            $key = $this->geographyLocationKey($refund, $level);
            $rows[$key] ??= $this->emptyGeographyRow($refund, $level);
            $rows[$key]['net_sales'] -= (int) $refund->refunds;
        }

        $totalCustomerLocations = array_sum(array_column($rows, 'total_customers'));

        return collect($rows)
            ->sort(function (array $left, array $right): int {
                return $right['total_customers'] <=> $left['total_customers']
                    ?: $right['net_sales'] <=> $left['net_sales']
                    ?: strnatcasecmp($left['location'], $right['location']);
            })
            ->values()
            ->map(function (array $row, int $index) use ($totalCustomerLocations): array {
                $row['rank'] = $index + 1;
                $row['customer_percentage'] = $totalCustomerLocations > 0
                    ? round(($row['total_customers'] / $totalCustomerLocations) * 100, 1)
                    : 0.0;

                return $row;
            });
    }

    /**
     * @return Collection<string, array<string, int|string>>
     */
    public function productRows(int $storeId, MerchantAnalyticsPeriod $period, ?int $limit = null): Collection
    {
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.store_id', $storeId)
            ->whereNotNull('order_items.product_id_snapshot')
            ->whereIn('orders.id', $this->firstPaidOrderIds($storeId, $period))
            ->select([
                'order_items.product_id_snapshot',
                'order_items.variant_snapshot',
                'order_items.sku_snapshot',
            ])
            ->selectRaw('MAX(order_items.title_snapshot) as title_snapshot')
            ->selectRaw('COUNT(DISTINCT order_items.order_id) as orders')
            ->selectRaw('COALESCE(SUM(order_items.quantity), 0) as units')
            ->selectRaw('COALESCE(SUM(order_items.line_subtotal_amount), 0) as gross_item_sales')
            ->groupBy([
                'order_items.product_id_snapshot',
                'order_items.variant_snapshot',
                'order_items.sku_snapshot',
            ])
            ->orderByDesc('units')
            ->when($limit !== null, fn (Builder $query): Builder => $query->limit(max(1, $limit)))
            ->get();

        return $rows
            ->map(function (object $row): array {
                $key = implode('|', [
                    (string) $row->product_id_snapshot,
                    (string) $row->variant_snapshot,
                    (string) $row->sku_snapshot,
                ]);
                $units = (int) $row->units;
                $grossItemSales = (int) $row->gross_item_sales;

                return [
                    'id' => hash('sha256', $key),
                    'product' => (string) $row->title_snapshot,
                    'variant' => filled($row->variant_snapshot) ? (string) $row->variant_snapshot : __('merchant.analytics.common.no_variant'),
                    'sku' => filled($row->sku_snapshot) ? (string) $row->sku_snapshot : '—',
                    'orders' => (int) $row->orders,
                    'units' => $units,
                    'gross_item_sales' => $grossItemSales,
                    'average_price' => $units > 0 ? (int) round($grossItemSales / $units) : 0,
                ];
            })
            ->mapWithKeys(fn (array $row): array => [$row['id'] => $row]);
    }

    /**
     * @return LengthAwarePaginator<int, array<string, int|float|string|null>>
     */
    public function productPerformanceRows(
        int $storeId,
        MerchantAnalyticsPeriod $period,
        ?string $search,
        ?string $status,
        ?string $sortColumn,
        ?string $sortDirection,
        int $page,
        int $perPage,
    ): LengthAwarePaginator {
        $firstPayments = DB::table('transactions')
            ->where('store_id', $storeId)
            ->whereIn('status', self::SUCCESSFUL_TRANSACTION_STATUSES)
            ->whereNotNull('paid_at')
            ->selectRaw('order_id, MIN(paid_at) as first_paid_at')
            ->groupBy('order_id');

        $paidItems = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->joinSub($firstPayments, 'first_payments', fn (JoinClause $join) => $join->on('first_payments.order_id', '=', 'orders.id'))
            ->where('orders.store_id', $storeId)
            ->whereNotNull('order_items.product_id_snapshot')
            ->where('first_payments.first_paid_at', '>=', $period->start)
            ->where('first_payments.first_paid_at', '<', $period->endExclusive);

        $sales = (clone $paidItems)
            ->selectRaw('order_items.product_id_snapshot as product_key')
            ->selectRaw('MAX(order_items.title_snapshot) as snapshot_title')
            ->selectRaw('COUNT(DISTINCT orders.id) as paid_orders')
            ->selectRaw('COALESCE(SUM(order_items.quantity), 0) as units_sold')
            ->selectRaw('COALESCE(SUM(order_items.line_subtotal_amount), 0) as gross_item_sales')
            ->groupBy('order_items.product_id_snapshot');

        $views = $this->productEventAggregate($storeId, $period, StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 'product_viewers');
        $carts = $this->productEventAggregate($storeId, $period, StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART, 'cart_visitors');

        $conversions = DB::table('storefront_analytics_events as product_events')
            ->join('orders', function (JoinClause $join): void {
                $join->on('orders.analytics_visitor_hash_snapshot', '=', 'product_events.visitor_hash')
                    ->on('orders.store_id', '=', 'product_events.store_id');
            })
            ->join('order_items', function (JoinClause $join): void {
                $join->on('order_items.order_id', '=', 'orders.id')
                    ->on('order_items.product_id_snapshot', '=', 'product_events.subject_id');
            })
            ->joinSub($firstPayments, 'conversion_first_payments', fn (JoinClause $join) => $join->on('conversion_first_payments.order_id', '=', 'orders.id'))
            ->where('product_events.store_id', $storeId)
            ->where('orders.store_id', $storeId)
            ->whereIn('product_events.event_type', [
                StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED,
                StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART,
            ])
            ->where('product_events.occurred_at', '>=', $period->start)
            ->where('product_events.occurred_at', '<', $period->endExclusive)
            ->where('conversion_first_payments.first_paid_at', '>=', $period->start)
            ->where('conversion_first_payments.first_paid_at', '<', $period->endExclusive)
            ->whereColumn('product_events.occurred_at', '<=', 'conversion_first_payments.first_paid_at')
            ->selectRaw('product_events.subject_id as product_key')
            ->selectRaw('COUNT(DISTINCT CASE WHEN product_events.event_type = ? THEN product_events.visitor_hash END) as converted_viewers', [StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED])
            ->selectRaw('COUNT(DISTINCT CASE WHEN product_events.event_type = ? THEN product_events.visitor_hash END) as converted_cart_visitors', [StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART])
            ->groupBy('product_events.subject_id');

        $returns = DB::table('return_items')
            ->join('returns', 'returns.id', '=', 'return_items.return_id')
            ->join('order_items', 'order_items.id', '=', 'return_items.order_item_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->joinSub($firstPayments, 'return_first_payments', fn (JoinClause $join) => $join->on('return_first_payments.order_id', '=', 'orders.id'))
            ->where('returns.store_id', $storeId)
            ->where('orders.store_id', $storeId)
            ->where('returns.status', OrderReturn::STATUS_COMPLETED)
            ->whereNotNull('order_items.product_id_snapshot')
            ->where('return_first_payments.first_paid_at', '>=', $period->start)
            ->where('return_first_payments.first_paid_at', '<', $period->endExclusive)
            ->where('returns.closed_at', '<', $period->endExclusive)
            ->selectRaw('order_items.product_id_snapshot as product_key')
            ->selectRaw('COALESCE(SUM(return_items.quantity), 0) as returned_units')
            ->groupBy('order_items.product_id_snapshot');

        $identities = DB::table('products')
            ->where('store_id', $storeId)
            ->selectRaw('id as product_key')
            ->union(DB::table('storefront_analytics_events')
                ->where('store_id', $storeId)
                ->whereIn('event_type', [StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART])
                ->where('occurred_at', '>=', $period->start)
                ->where('occurred_at', '<', $period->endExclusive)
                ->whereNotNull('subject_id')
                ->selectRaw('subject_id as product_key'))
            ->union((clone $paidItems)->selectRaw('order_items.product_id_snapshot as product_key')->distinct());

        $query = DB::query()
            ->fromSub($identities, 'product_identities')
            ->leftJoin('products', function (JoinClause $join) use ($storeId): void {
                $join->on('products.id', '=', 'product_identities.product_key')
                    ->where('products.store_id', '=', $storeId);
            })
            ->leftJoinSub($views, 'product_views', fn (JoinClause $join) => $join->on('product_views.product_key', '=', 'product_identities.product_key'))
            ->leftJoinSub($carts, 'product_carts', fn (JoinClause $join) => $join->on('product_carts.product_key', '=', 'product_identities.product_key'))
            ->leftJoinSub($sales, 'product_sales', fn (JoinClause $join) => $join->on('product_sales.product_key', '=', 'product_identities.product_key'))
            ->leftJoinSub($conversions, 'product_conversions', fn (JoinClause $join) => $join->on('product_conversions.product_key', '=', 'product_identities.product_key'))
            ->leftJoinSub($returns, 'product_returns', fn (JoinClause $join) => $join->on('product_returns.product_key', '=', 'product_identities.product_key'))
            ->select([
                'product_identities.product_key',
                'products.title as current_title',
                'products.kode_barang',
                'products.status',
                'product_sales.snapshot_title',
            ])
            ->selectRaw('COALESCE(product_views.product_viewers, 0) as product_viewers')
            ->selectRaw('COALESCE(product_carts.cart_visitors, 0) as cart_visitors')
            ->selectRaw('COALESCE(product_conversions.converted_viewers, 0) as converted_viewers')
            ->selectRaw('COALESCE(product_conversions.converted_cart_visitors, 0) as converted_cart_visitors')
            ->selectRaw('COALESCE(product_sales.paid_orders, 0) as paid_orders')
            ->selectRaw('COALESCE(product_sales.units_sold, 0) as units_sold')
            ->selectRaw('COALESCE(product_sales.gross_item_sales, 0) as gross_item_sales')
            ->selectRaw('COALESCE(product_returns.returned_units, 0) as returned_units');

        $search = trim((string) $search);

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $builder) use ($like): void {
                $builder
                    ->where('products.title', 'like', $like)
                    ->orWhere('products.kode_barang', 'like', $like)
                    ->orWhere('product_sales.snapshot_title', 'like', $like);
            });
        }

        if (in_array($status, ['draft', 'active', 'archived'], true)) {
            $query->where('products.status', $status);
        } elseif ($status === 'deleted') {
            $query->whereNull('products.id');
        }

        $sorts = [
            'product' => 'current_title',
            'product_viewers' => 'product_viewers',
            'cart_visitors' => 'cart_visitors',
            'paid_orders' => 'paid_orders',
            'units_sold' => 'units_sold',
            'gross_item_sales' => 'gross_item_sales',
            'returned_units' => 'returned_units',
        ];
        $sort = $sorts[$sortColumn ?? ''] ?? 'gross_item_sales';
        $direction = $sortDirection === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sort, $direction)->orderBy('product_identities.product_key');

        $paginator = $query->paginate(
            perPage: max(1, min(50, $perPage)),
            page: max(1, $page),
        );
        $trafficCovered = $this->hasFunnelCoverage($storeId, $period);

        $paginator->setCollection($paginator->getCollection()->map(function (object $row) use ($trafficCovered): array {
            $viewers = $trafficCovered ? (int) $row->product_viewers : null;
            $cartVisitors = $trafficCovered ? (int) $row->cart_visitors : null;

            return [
                'id' => (string) $row->product_key,
                'product' => filled($row->current_title)
                    ? (string) $row->current_title
                    : (filled($row->snapshot_title)
                        ? (string) $row->snapshot_title
                        : __('merchant.analytics.product_performance.deleted_product', ['id' => $row->product_key])),
                'code' => filled($row->kode_barang) ? (string) $row->kode_barang : '—',
                'status' => filled($row->status) ? (string) $row->status : 'deleted',
                'product_viewers' => $viewers,
                'cart_visitors' => $cartVisitors,
                'paid_orders' => (int) $row->paid_orders,
                'units_sold' => (int) $row->units_sold,
                'product_conversion' => $viewers === null || $viewers === 0
                    ? null
                    : round(((int) $row->converted_viewers / $viewers) * 100, 1),
                'cart_conversion' => $cartVisitors === null || $cartVisitors === 0
                    ? null
                    : round(((int) $row->converted_cart_visitors / $cartVisitors) * 100, 1),
                'gross_item_sales' => (int) $row->gross_item_sales,
                'returned_units' => (int) $row->returned_units,
            ];
        }));

        return $paginator;
    }

    /**
     * @return Collection<string, array<string, int|float|string|null>>
     */
    public function paymentMethodRows(int $storeId, MerchantAnalyticsPeriod $period): Collection
    {
        return $this->terminalPaymentAttempts($storeId, $period)
            ->get()
            ->groupBy(fn (object $row): string => filled($row->payment_method_code) ? (string) $row->payment_method_code : 'unknown')
            ->map(function (Collection $attempts, string $method): array {
                $paid = $attempts->where('status', PaymentAttempt::STATUS_PAID);
                $completed = $attempts->count();

                return [
                    'id' => $method,
                    'method_code' => $method,
                    'method' => $this->paymentMethodLabel($method),
                    'completed' => $completed,
                    'paid' => $paid->count(),
                    'expired' => $attempts->where('status', PaymentAttempt::STATUS_EXPIRED)->count(),
                    'failed' => $attempts->where('status', PaymentAttempt::STATUS_FAILED)->count(),
                    'success_rate' => $completed > 0 ? round(($paid->count() / $completed) * 100, 1) : null,
                    'paid_amount' => (int) $paid->sum(fn (object $attempt): int => (int) ($attempt->gross_paid_amount ?? $attempt->requested_amount ?? 0)),
                ];
            })
            ->sortByDesc('completed')
            ->mapWithKeys(fn (array $row): array => [$row['id'] => $row]);
    }

    /**
     * @return Collection<int, Refund>
     */
    public function refundRows(int $storeId, MerchantAnalyticsPeriod $period): Collection
    {
        return Refund::query()
            ->with(['transaction.order'])
            ->where('store_id', $storeId)
            ->where('status', Refund::STATUS_SUCCEEDED)
            ->whereNotNull('processed_at')
            ->whereNotNull('succeeded_amount')
            ->where('processed_at', '>=', $period->start)
            ->where('processed_at', '<', $period->endExclusive)
            ->whereHas('transaction', fn ($query) => $query->where('store_id', $storeId))
            ->latest('processed_at')
            ->get();
    }

    /**
     * @return Collection<int, array{date:string,gross_paid:int,refunds:int,net_sales:int}>
     */
    public function dailySummaryRows(int $storeId, MerchantAnalyticsPeriod $period): Collection
    {
        $buckets = [];
        $cursor = $period->localStart;

        while ($cursor->lessThan($period->localEndExclusive)) {
            $key = $cursor->toDateString();
            $buckets[$key] = ['date' => $key, 'gross_paid' => 0, 'refunds' => 0, 'net_sales' => 0];
            $cursor = $cursor->addDay();
        }

        $this->successfulTransactions($storeId, $period)
            ->select(['paid_at', 'gross_amount'])
            ->get()
            ->each(function (object $row) use (&$buckets, $period): void {
                $key = $period->localize(CarbonImmutable::parse((string) $row->paid_at, 'UTC'))->toDateString();
                $buckets[$key]['gross_paid'] += (int) $row->gross_amount;
                $buckets[$key]['net_sales'] += (int) $row->gross_amount;
            });

        $this->successfulRefunds($storeId, $period)
            ->select(['processed_at', 'succeeded_amount'])
            ->get()
            ->each(function (object $row) use (&$buckets, $period): void {
                $key = $period->localize(CarbonImmutable::parse((string) $row->processed_at, 'UTC'))->toDateString();
                $buckets[$key]['refunds'] += (int) $row->succeeded_amount;
                $buckets[$key]['net_sales'] -= (int) $row->succeeded_amount;
            });

        return collect(array_values($buckets));
    }

    private function successfulTransactions(int $storeId, MerchantAnalyticsPeriod $period): Builder
    {
        return DB::table('transactions')
            ->where('store_id', $storeId)
            ->whereIn('status', self::SUCCESSFUL_TRANSACTION_STATUSES)
            ->whereNotNull('paid_at')
            ->where('paid_at', '>=', $period->start)
            ->where('paid_at', '<', $period->endExclusive);
    }

    private function costOfGoods(int $storeId, MerchantAnalyticsPeriod $period): ?int
    {
        $items = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.store_id', $storeId)
            ->whereIn('orders.id', $this->firstPaidOrderIds($storeId, $period));

        if (! (clone $items)->exists()) {
            return 0;
        }

        if ((clone $items)->whereNull('order_items.unit_cost_amount_snapshot')->exists()) {
            return null;
        }

        return (int) $items->sum(DB::raw('order_items.unit_cost_amount_snapshot * order_items.quantity'));
    }

    /**
     * @return array{visitors:?int,purchase_rate:?float}
     */
    private function trafficMetrics(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $trackingStartedAt = Store::query()
            ->whereKey($storeId)
            ->value('analytics_tracking_started_at');

        if ($trackingStartedAt === null) {
            return ['visitors' => null, 'purchase_rate' => null];
        }

        $trackingStartedAt = CarbonImmutable::parse((string) $trackingStartedAt, 'UTC');

        if ($trackingStartedAt->greaterThan($period->start)) {
            return ['visitors' => null, 'purchase_rate' => null];
        }

        $periodVisitorHashes = DB::table('storefront_visit_sessions')
            ->where('store_id', $storeId)
            ->where('started_at', '<', $period->endExclusive)
            ->where('last_seen_at', '>=', $period->start)
            ->select('visitor_hash')
            ->distinct();
        $visitors = DB::query()->fromSub(clone $periodVisitorHashes, 'period_visitors')->count();

        if ($visitors === 0) {
            return ['visitors' => 0, 'purchase_rate' => 0.0];
        }

        $purchasers = Order::query()
            ->where('store_id', $storeId)
            ->whereNotNull('analytics_visitor_hash_snapshot')
            ->whereIn('id', $this->firstPaidOrderIds($storeId, $period))
            ->whereIn('analytics_visitor_hash_snapshot', $periodVisitorHashes)
            ->distinct()
            ->count('analytics_visitor_hash_snapshot');

        return [
            'visitors' => $visitors,
            'purchase_rate' => round(min(100, ($purchasers / $visitors) * 100), 1),
        ];
    }

    private function hasFunnelCoverage(int $storeId, MerchantAnalyticsPeriod $period): bool
    {
        $startedAt = Store::query()
            ->whereKey($storeId)
            ->value('analytics_funnel_tracking_started_at');

        return $startedAt !== null
            && CarbonImmutable::parse((string) $startedAt, 'UTC')->lessThanOrEqualTo($period->start);
    }

    /** @return array<string, string> */
    private function funnelEventMetricMap(): array
    {
        return [
            'product_views' => StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED,
            'add_to_cart' => StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART,
            'checkout_started' => StorefrontVisitorTrackingService::EVENT_CHECKOUT_STARTED,
            'checkout_completed' => StorefrontVisitorTrackingService::EVENT_CHECKOUT_COMPLETED,
        ];
    }

    private function productEventAggregate(
        int $storeId,
        MerchantAnalyticsPeriod $period,
        string $eventType,
        string $aggregateAlias,
    ): Builder {
        return DB::table('storefront_analytics_events')
            ->where('store_id', $storeId)
            ->where('event_type', $eventType)
            ->where('occurred_at', '>=', $period->start)
            ->where('occurred_at', '<', $period->endExclusive)
            ->whereNotNull('subject_id')
            ->selectRaw('subject_id as product_key')
            ->selectRaw("COUNT(DISTINCT visitor_hash) as {$aggregateAlias}")
            ->groupBy('subject_id');
    }

    private function geographyLocationKey(object $row, string $level): string
    {
        $locationId = (int) ($row->location_id ?? 0);
        $locationName = trim((string) ($row->location_name ?? ''));

        if ($locationId > 0) {
            return $level === 'city'
                ? 'id:'.(int) ($row->province_id ?? 0).':'.$locationId
                : 'id:'.$locationId;
        }

        if ($locationName === '') {
            return 'unknown';
        }

        if ($level === 'city') {
            $provinceKey = (int) ($row->province_id ?? 0) > 0
                ? (string) (int) $row->province_id
                : Str::lower(trim((string) ($row->province_name ?? '')));

            return 'name:'.$provinceKey.':'.Str::lower($locationName);
        }

        return 'name:'.Str::lower($locationName);
    }

    /**
     * @return array{rank:int,location:string,total_customers:int,successful_payments:int,net_sales:int,customer_percentage:float,is_unknown:bool}
     */
    private function emptyGeographyRow(object $row, string $level): array
    {
        $locationId = (int) ($row->location_id ?? 0);
        $locationName = trim((string) ($row->location_name ?? ''));
        $provinceName = trim((string) ($row->province_name ?? ''));
        $unknown = $locationId < 1 && $locationName === '';
        $resolvedName = $locationName !== ''
            ? $locationName
            : __('merchant.analytics.geography.'.$level.'_fallback', ['id' => $locationId]);

        if ($level === 'city' && ! $unknown && $provinceName !== '') {
            $resolvedName .= ', '.$provinceName;
        }

        return [
            'rank' => 0,
            'location' => $unknown
                ? __('merchant.analytics.geography.unknown_location')
                : $resolvedName,
            'total_customers' => 0,
            'successful_payments' => 0,
            'net_sales' => 0,
            'customer_percentage' => 0.0,
            'is_unknown' => $unknown,
        ];
    }

    private function firstPaidOrderIds(int $storeId, MerchantAnalyticsPeriod $period): Builder
    {
        $lifetimeFirstPayments = DB::table('transactions')
            ->where('store_id', $storeId)
            ->whereIn('status', self::SUCCESSFUL_TRANSACTION_STATUSES)
            ->whereNotNull('paid_at')
            ->selectRaw('order_id, MIN(paid_at) as first_paid_at')
            ->groupBy('order_id');

        return DB::query()
            ->fromSub($lifetimeFirstPayments, 'first_paid_orders')
            ->where('first_paid_at', '>=', $period->start)
            ->where('first_paid_at', '<', $period->endExclusive)
            ->select('order_id');
    }

    private function successfulRefunds(int $storeId, MerchantAnalyticsPeriod $period): Builder
    {
        return DB::table('refunds')
            ->join('transactions', 'transactions.id', '=', 'refunds.transaction_id')
            ->where('refunds.store_id', $storeId)
            ->where('transactions.store_id', $storeId)
            ->whereColumn('refunds.store_id', 'transactions.store_id')
            ->where('refunds.status', Refund::STATUS_SUCCEEDED)
            ->whereNotNull('refunds.processed_at')
            ->whereNotNull('refunds.succeeded_amount')
            ->where('refunds.processed_at', '>=', $period->start)
            ->where('refunds.processed_at', '<', $period->endExclusive);
    }

    private function qualifyingOrderIds(int $storeId, MerchantAnalyticsPeriod $period): Builder
    {
        return $this->successfulTransactions($storeId, $period)
            ->select('order_id')
            ->distinct();
    }

    private function qualifyingOrders(int $storeId, MerchantAnalyticsPeriod $period): Builder
    {
        return $this->successfulTransactions($storeId, $period)
            ->selectRaw('order_id, MIN(paid_at) as recognized_paid_at')
            ->groupBy('order_id');
    }

    /**
     * @return array{new:int,returning:int}
     */
    private function customerCounts(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $activeCustomerIds = DB::table('orders')
            ->where('store_id', $storeId)
            ->whereNotNull('customer_id')
            ->whereIn('id', $this->qualifyingOrderIds($storeId, $period))
            ->pluck('customer_id')
            ->unique()
            ->map(fn (mixed $id): int => (int) $id);

        if ($activeCustomerIds->isEmpty()) {
            return ['new' => 0, 'returning' => 0];
        }

        $firstPaidAt = $this->lifetimeFirstPaidAtByCustomer($storeId, $activeCustomerIds->all());
        $new = 0;
        $returning = 0;

        foreach ($activeCustomerIds as $customerId) {
            $first = $firstPaidAt[$customerId] ?? null;

            if (! $first instanceof CarbonImmutable) {
                continue;
            }

            if ($first->lessThan($period->start)) {
                $returning++;
            } elseif ($first->lessThan($period->endExclusive)) {
                $new++;
            }
        }

        return ['new' => $new, 'returning' => $returning];
    }

    /**
     * @param  list<int>|Builder|null  $customerIds
     * @return array<int, CarbonImmutable>
     */
    private function lifetimeFirstPaidAtByCustomer(int $storeId, array|Builder|null $customerIds = null): array
    {
        return DB::table('orders')
            ->join('transactions', function ($join): void {
                $join->on('transactions.order_id', '=', 'orders.id')
                    ->on('transactions.store_id', '=', 'orders.store_id');
            })
            ->where('orders.store_id', $storeId)
            ->where('transactions.store_id', $storeId)
            ->whereNotNull('orders.customer_id')
            ->whereIn('transactions.status', self::SUCCESSFUL_TRANSACTION_STATUSES)
            ->whereNotNull('transactions.paid_at')
            ->when($customerIds !== null, fn (Builder $query) => $query->whereIn('orders.customer_id', $customerIds))
            ->selectRaw('orders.customer_id, MIN(transactions.paid_at) as first_paid_at')
            ->groupBy('orders.customer_id')
            ->get()
            ->mapWithKeys(fn (object $row): array => [
                (int) $row->customer_id => CarbonImmutable::parse((string) $row->first_paid_at, 'UTC'),
            ])
            ->all();
    }

    /**
     * @return array{paid:int,completed:int}
     */
    private function paymentAttemptTotals(int $storeId, MerchantAnalyticsPeriod $period): array
    {
        $attempts = $this->terminalPaymentAttempts($storeId, $period)
            ->select([])
            ->selectRaw('COUNT(*) as completed')
            ->selectRaw('SUM(CASE WHEN payment_attempts.status = ? THEN 1 ELSE 0 END) as paid', [PaymentAttempt::STATUS_PAID])
            ->first();

        return [
            'paid' => (int) ($attempts->paid ?? 0),
            'completed' => (int) ($attempts->completed ?? 0),
        ];
    }

    private function terminalPaymentAttempts(int $storeId, MerchantAnalyticsPeriod $period): Builder
    {
        return DB::table('payment_attempts')
            ->join('payment_intents', 'payment_intents.id', '=', 'payment_attempts.payment_intent_id')
            ->where('payment_intents.store_id', $storeId)
            ->where(function (Builder $query) use ($period): void {
                $query
                    ->where(function (Builder $paid) use ($period): void {
                        $paid->where('payment_attempts.status', PaymentAttempt::STATUS_PAID)
                            ->where('payment_attempts.paid_at', '>=', $period->start)
                            ->where('payment_attempts.paid_at', '<', $period->endExclusive);
                    })
                    ->orWhere(function (Builder $expired) use ($period): void {
                        $expired->where('payment_attempts.status', PaymentAttempt::STATUS_EXPIRED)
                            ->where('payment_attempts.expired_at', '>=', $period->start)
                            ->where('payment_attempts.expired_at', '<', $period->endExclusive);
                    })
                    ->orWhere(function (Builder $failed) use ($period): void {
                        $failed->where('payment_attempts.status', PaymentAttempt::STATUS_FAILED)
                            ->where('payment_attempts.failed_at', '>=', $period->start)
                            ->where('payment_attempts.failed_at', '<', $period->endExclusive);
                    });
            })
            ->select([
                'payment_attempts.id',
                'payment_attempts.payment_method_code',
                'payment_attempts.status',
                'payment_attempts.requested_amount',
                'payment_attempts.gross_paid_amount',
            ]);
    }

    private function paymentMethodLabel(string $method): string
    {
        if ($method === 'unknown') {
            return __('merchant.analytics.common.unknown_method');
        }

        return match ($method) {
            PaymentAttempt::METHOD_XENDIT_PAYMENT_LINK => __('merchant.analytics.common.hosted_checkout'),
            PaymentAttempt::METHOD_XENDIT_PAYMENT_REQUEST => __('merchant.analytics.common.payment_request'),
            default => str($method)->replace('_', ' ')->title()->toString(),
        };
    }

    /**
     * @return array<string, array{label:string,full_label:string,start:CarbonImmutable,end:CarbonImmutable,gross:int,net:int,new:int,returning:int}>
     */
    private function emptyBuckets(MerchantAnalyticsPeriod $period): array
    {
        $monthly = $period->dayCount() > 90;
        $cursor = $period->localStart;
        $buckets = [];

        while ($cursor->lessThan($period->localEndExclusive)) {
            $bucketStart = $cursor;
            $bucketEnd = $monthly
                ? $cursor->addMonth()->startOfMonth()->min($period->localEndExclusive)
                : $cursor->addDay()->min($period->localEndExclusive);
            $key = $monthly ? $cursor->format('Y-m') : $cursor->toDateString();

            $buckets[$key] = [
                'label' => $monthly ? $cursor->format('M Y') : $cursor->format('d M'),
                'full_label' => $monthly ? $cursor->format('M Y') : $cursor->format('d M Y'),
                'start' => $bucketStart,
                'end' => $bucketEnd,
                'gross' => 0,
                'net' => 0,
                'new' => 0,
                'returning' => 0,
            ];
            $cursor = $bucketEnd;
        }

        return $buckets;
    }

    private function bucketExpression(string $column, MerchantAnalyticsPeriod $period): string
    {
        $format = $period->dayCount() > 90 ? '%Y-%m' : '%Y-%m-%d';
        $offsetHours = intdiv($period->localStart->utcOffset(), 60);

        if (DB::connection()->getDriverName() === 'sqlite') {
            $modifier = sprintf('%+d hours', $offsetHours);

            return "strftime('{$format}', datetime({$column}, '{$modifier}'))";
        }

        return "DATE_FORMAT(DATE_ADD({$column}, INTERVAL {$offsetHours} HOUR), '{$format}')";
    }

    private function bucketKey(CarbonImmutable $timestamp, MerchantAnalyticsPeriod $period): string
    {
        $timestamp = $period->localize($timestamp);

        return $period->dayCount() > 90 ? $timestamp->format('Y-m') : $timestamp->toDateString();
    }
}
