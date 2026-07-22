<?php

namespace Tests\Feature;

use App\Filament\Pages\Analytics;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\StoreSettings;
use App\Filament\Widgets\AnalyticsCustomerGeography;
use App\Filament\Widgets\AnalyticsOverviewStats;
use App\Filament\Widgets\MerchantDashboardLowStock;
use App\Filament\Widgets\MerchantDashboardSalesChart;
use App\Filament\Widgets\MerchantDashboardTopProducts;
use App\Models\Customer;
use App\Models\MerchantWallet;
use App\Models\Order;
use App\Models\OrderAddress;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\ReturnItem;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StorefrontAnalyticsEvent;
use App\Models\StorefrontVisitSession;
use App\Models\StoreUser;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Merchant\Analytics\MerchantAnalyticsCsvService;
use App\Services\Merchant\Analytics\MerchantAnalyticsPeriod;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use App\Services\MerchantAccessService;
use App\Services\MerchantDashboardQueryService;
use App\Services\StorefrontVisitorTrackingService;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Filament\Pages\Dashboard as FilamentDashboard;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class MerchantAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-07-18 12:00:00');
    }

    public function test_period_defaults_comparison_and_invalid_custom_ranges_use_wib_day_boundaries(): void
    {
        $today = CarbonImmutable::parse('2026-07-18 12:00:00', 'UTC');
        $default = MerchantAnalyticsPeriod::fromFilters(null, $today);

        $this->assertSame(StoreTimezone::WIB, $default->timezone);
        $this->assertSame('2026-06-18 17:00:00', $default->start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-07-18 17:00:00', $default->endExclusive->format('Y-m-d H:i:s'));
        $this->assertSame('2026-05-19 17:00:00', $default->previous()->start->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-18 17:00:00', $default->previous()->endExclusive->format('Y-m-d H:i:s'));

        $invalid = MerchantAnalyticsPeriod::fromFilters([
            'preset' => MerchantAnalyticsPeriod::PRESET_CUSTOM,
            'start_date' => '2026-07-20',
            'end_date' => '2026-07-18',
        ], $today);

        $this->assertFalse($invalid->customInputWasValid);
        $this->assertSame(MerchantAnalyticsPeriod::PRESET_LAST_30_DAYS, $invalid->preset);
    }

    public function test_supported_store_timezones_convert_local_dates_to_the_correct_utc_boundaries(): void
    {
        $now = CarbonImmutable::parse('2026-07-18 12:00:00', 'UTC');

        foreach ([
            StoreTimezone::WIB => '2026-07-17 17:00:00',
            StoreTimezone::WITA => '2026-07-17 16:00:00',
            StoreTimezone::WIT => '2026-07-17 15:00:00',
        ] as $timezone => $expectedStart) {
            $period = MerchantAnalyticsPeriod::fromFilters([
                'preset' => MerchantAnalyticsPeriod::PRESET_CUSTOM,
                'start_date' => '2026-07-18',
                'end_date' => '2026-07-18',
                'comparison' => MerchantAnalyticsPeriod::COMPARE_NONE,
            ], $now, $timezone);

            $this->assertSame($timezone, $period->timezone);
            $this->assertSame($expectedStart, $period->start->format('Y-m-d H:i:s'));
            $this->assertSame('2026-07-18', $period->localStart->toDateString());
            $this->assertSame(1, $period->dayCount());
        }
    }

    public function test_store_schema_defaults_to_wib_when_timezone_is_not_supplied(): void
    {
        $store = Store::query()->create([
            'name' => 'Default WIB Store',
            'handle' => 'default-wib-store',
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
        ]);

        $store->refresh();

        $this->assertSame(StoreTimezone::WIB, $store->timezone);
        $this->assertNotNull($store->analytics_tracking_started_at);
        $this->assertNotNull($store->analytics_funnel_tracking_started_at);
        $this->assertSame(StoreTimezone::WIB, $store->reportingTimezone());
    }

    public function test_wita_analytics_include_and_group_payments_by_the_store_local_day(): void
    {
        $store = $this->createStore('analytics-wita');
        $store->update(['timezone' => StoreTimezone::WITA]);
        $customer = $this->createCustomer($store, 'wita@example.test');
        $period = MerchantAnalyticsPeriod::fromFilters([
            'preset' => MerchantAnalyticsPeriod::PRESET_CUSTOM,
            'start_date' => '2026-07-18',
            'end_date' => '2026-07-18',
            'comparison' => MerchantAnalyticsPeriod::COMPARE_NONE,
        ], CarbonImmutable::parse('2026-07-18 12:00:00', 'UTC'), $store->reportingTimezone());

        foreach ([
            ['ORD-WITA-BEFORE', '2026-07-17 15:59:59', 10_000],
            ['ORD-WITA-IN', '2026-07-17 16:30:00', 20_000],
            ['ORD-WITA-AFTER', '2026-07-18 16:00:00', 30_000],
        ] as [$orderNumber, $paidAt, $amount]) {
            $context = $this->createOrderContext($store, $customer, $orderNumber, $amount);
            $context['order']->forceFill(['created_at' => Carbon::parse($paidAt, 'UTC')])->saveQuietly();
            $this->addAttempt($context, PaymentAttempt::STATUS_PAID, $paidAt, $amount);
        }

        $metrics = app(MerchantAnalyticsQueryService::class)->metrics($store->id, $period);
        $daily = app(MerchantAnalyticsQueryService::class)->dailySummaryRows($store->id, $period)->sole();
        $orderTrend = app(MerchantAnalyticsQueryService::class)->orderVolumeTrend($store->id, $period);

        $this->assertSame(20_000, $metrics['gross_paid']);
        $this->assertSame('2026-07-18', $daily['date']);
        $this->assertSame(20_000, $daily['gross_paid']);
        $this->assertSame(1, array_sum($orderTrend['datasets'][0]['data']));
        $this->assertSame(1, array_sum($orderTrend['datasets'][1]['data']));
    }

    public function test_store_performance_metrics_use_payment_order_cost_and_visitor_truth(): void
    {
        $store = $this->createStore('analytics-store-summary');
        $store->forceFill(['analytics_tracking_started_at' => '2026-06-01 00:00:00'])->save();
        $customer = $this->createCustomer($store, 'summary@example.test');
        $period = $this->period('2026-07-01', '2026-07-18');

        foreach ([
            ['visitor-a', 'session-a-1', '2026-07-10 08:00:00'],
            ['visitor-a', 'session-a-2', '2026-07-11 08:00:00'],
            ['visitor-b', 'session-b-1', '2026-07-10 09:00:00'],
            ['visitor-c', 'session-c-1', '2026-07-10 10:00:00'],
        ] as [$visitorHash, $sessionKey, $startedAt]) {
            StorefrontVisitSession::query()->create([
                'store_id' => $store->id,
                'visitor_hash' => hash('sha256', $visitorHash),
                'session_key' => hash('sha256', $sessionKey),
                'started_at' => $startedAt,
                'last_seen_at' => $startedAt,
            ]);
        }

        $paidOrder = $this->createOrderContext($store, $customer, 'ORD-SUMMARY-PAID', 100_000, 2);
        $paidOrder['order']->forceFill(['analytics_visitor_hash_snapshot' => hash('sha256', 'visitor-a')])->save();
        OrderItem::query()->where('order_id', $paidOrder['order']->id)->update(['unit_cost_amount_snapshot' => 30_000]);
        $firstPayment = $this->addAttempt($paidOrder, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 100_000);
        $this->addAttempt($paidOrder, PaymentAttempt::STATUS_PAID, '2026-07-10 09:00:00', 25_000);
        $this->createRefund($store, $firstPayment['transaction'], 5_000, '2026-07-12 08:00:00');

        $unpaidOrder = $this->createOrderContext($store, $customer, 'ORD-SUMMARY-UNPAID', 50_000);
        $unpaidOrder['order']->forceFill(['analytics_visitor_hash_snapshot' => hash('sha256', 'visitor-b')])->save();

        $otherStore = $this->createStore('analytics-store-summary-foreign');
        $otherStore->forceFill(['analytics_tracking_started_at' => '2026-06-01 00:00:00'])->save();
        $otherCustomer = $this->createCustomer($otherStore, 'foreign-summary@example.test');
        StorefrontVisitSession::query()->create([
            'store_id' => $otherStore->id,
            'visitor_hash' => hash('sha256', 'visitor-foreign'),
            'session_key' => hash('sha256', 'session-foreign'),
            'started_at' => '2026-07-10 08:00:00',
            'last_seen_at' => '2026-07-10 08:00:00',
        ]);
        $foreignOrder = $this->createOrderContext($otherStore, $otherCustomer, 'ORD-SUMMARY-FOREIGN', 9_000_000);
        $foreignOrder['order']->forceFill(['analytics_visitor_hash_snapshot' => hash('sha256', 'visitor-foreign')])->save();
        OrderItem::query()->where('order_id', $foreignOrder['order']->id)->update(['unit_cost_amount_snapshot' => 1]);
        $this->addAttempt($foreignOrder, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 9_000_000);

        $metrics = app(MerchantAnalyticsQueryService::class)->storeMetrics($store->id, $period);
        $trend = app(MerchantAnalyticsQueryService::class)->orderVolumeTrend($store->id, $period);

        $this->assertSame(2, $metrics['successful_payments']);
        $this->assertSame(120_000, $metrics['net_sales']);
        $this->assertSame(60_000, $metrics['total_expenses']);
        $this->assertSame(60_000, $metrics['gross_profit']);
        $this->assertSame(3, $metrics['visitors']);
        $this->assertSame(33.3, $metrics['purchase_rate']);
        $this->assertSame(2, $metrics['total_orders']);
        $this->assertSame(150_000, $metrics['order_value']);
        $this->assertSame(2, array_sum($trend['datasets'][0]['data']));
        $this->assertSame(2, array_sum($trend['datasets'][1]['data']));
    }

    public function test_cost_metrics_are_unavailable_for_legacy_lines_but_allow_a_true_zero_cost(): void
    {
        $store = $this->createStore('analytics-cost-coverage');
        $customer = $this->createCustomer($store, 'cost@example.test');
        $period = $this->period('2026-07-01', '2026-07-18');
        $context = $this->createOrderContext($store, $customer, 'ORD-COST-001', 40_000);
        $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 40_000);

        $incomplete = app(MerchantAnalyticsQueryService::class)->storeMetrics($store->id, $period);

        $this->assertNull($incomplete['total_expenses']);
        $this->assertNull($incomplete['gross_profit']);

        OrderItem::query()->where('order_id', $context['order']->id)->update(['unit_cost_amount_snapshot' => 0]);
        $complete = app(MerchantAnalyticsQueryService::class)->storeMetrics($store->id, $period);

        $this->assertSame(0, $complete['total_expenses']);
        $this->assertSame(40_000, $complete['gross_profit']);
    }

    public function test_cost_of_goods_is_recognized_only_in_the_orders_first_payment_period(): void
    {
        $store = $this->createStore('analytics-cost-recognition');
        $customer = $this->createCustomer($store, 'cost-recognition@example.test');
        $context = $this->createOrderContext($store, $customer, 'ORD-COST-PERIODS', 100_000);
        OrderItem::query()->where('order_id', $context['order']->id)->update(['unit_cost_amount_snapshot' => 30_000]);
        $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-05 08:00:00', 100_000);
        $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-08-05 08:00:00', 50_000);

        $july = app(MerchantAnalyticsQueryService::class)->storeMetrics(
            $store->id,
            $this->period('2026-07-01', '2026-07-31'),
        );
        $august = app(MerchantAnalyticsQueryService::class)->storeMetrics(
            $store->id,
            $this->period('2026-08-01', '2026-08-31'),
        );
        $combined = app(MerchantAnalyticsQueryService::class)->storeMetrics(
            $store->id,
            $this->period('2026-07-01', '2026-08-31'),
        );

        $this->assertSame(30_000, $july['total_expenses']);
        $this->assertSame(70_000, $july['gross_profit']);
        $this->assertSame(0, $august['total_expenses']);
        $this->assertSame(50_000, $august['gross_profit']);
        $this->assertSame(30_000, $combined['total_expenses']);
        $this->assertSame(120_000, $combined['gross_profit']);
    }

    public function test_visitor_metrics_are_unavailable_when_the_period_predates_tracking_coverage(): void
    {
        $store = $this->createStore('analytics-visitor-coverage');
        $store->forceFill(['analytics_tracking_started_at' => '2026-07-10 00:00:00'])->save();

        $metrics = app(MerchantAnalyticsQueryService::class)->storeMetrics(
            $store->id,
            $this->period('2026-07-01', '2026-07-18'),
        );

        $this->assertNull($metrics['visitors']);
        $this->assertNull($metrics['purchase_rate']);
    }

    public function test_storefront_tracking_uses_anonymous_hmac_sessions_and_deduplicates_page_views(): void
    {
        $store = $this->createStore('analytics-visits');

        $first = $this->withHeader('User-Agent', 'Mozilla/5.0')
            ->get('http://analytics-visits.localhost/');

        $first->assertOk()->assertCookie('shopindy_visitor');
        $this->assertDatabaseCount('storefront_visit_sessions', 1);

        $cookie = $first->getCookie('shopindy_visitor');
        $this->assertNotNull($cookie);

        $this->withHeader('User-Agent', 'Mozilla/5.0')
            ->withCookie('shopindy_visitor', $cookie->getValue())
            ->get('http://analytics-visits.localhost/')
            ->assertOk();

        $this->assertDatabaseCount('storefront_visit_sessions', 1);
        $visit = StorefrontVisitSession::query()->sole();
        $this->assertSame($store->id, $visit->store_id);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $visit->visitor_hash);
        $this->assertNotSame($cookie->getValue(), $visit->visitor_hash);
    }

    public function test_funnel_events_are_server_typed_private_tenant_scoped_and_deduplicated(): void
    {
        $store = $this->createStore('analytics-funnel-events');
        $otherStore = $this->createStore('analytics-funnel-events-other');
        $service = app(StorefrontVisitorTrackingService::class);
        $token = '6ba7b810-9dad-11d1-80b4-00c04fd430c8';
        $request = request()->duplicate(cookies: [StorefrontVisitorTrackingService::COOKIE_NAME => $token]);
        $hash = $service->resolve($request, $store)['hash'];
        $otherHash = $service->resolve($request, $otherStore)['hash'];

        $this->assertNotSame($hash, $otherHash);

        $service->recordEvent($store, 'invalid-hash', StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 1);
        $service->recordEvent($store, $hash, 'client_supplied_type', 1);
        $this->assertDatabaseCount('storefront_analytics_events', 0);

        $firstAt = CarbonImmutable::parse('2026-07-10 08:00:00', 'UTC');
        $service->recordEvent($store, $hash, StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 11, $firstAt);
        $service->recordEvent($store, $hash, StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 11, $firstAt->addMinute());
        $service->recordEvent($store, $hash, StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 11, $firstAt->addMinutes(31));
        $service->recordEvent($store, $hash, StorefrontVisitorTrackingService::EVENT_CHECKOUT_COMPLETED, 91, $firstAt);
        $service->recordEvent($store, $hash, StorefrontVisitorTrackingService::EVENT_CHECKOUT_COMPLETED, 91, $firstAt->addDay());

        $this->assertDatabaseCount('storefront_analytics_events', 3);
        $this->assertDatabaseMissing('storefront_analytics_events', ['visitor_hash' => $token]);
        $this->assertDatabaseMissing('storefront_analytics_events', ['event_type' => 'client_supplied_type']);
        $checkoutEvent = StorefrontAnalyticsEvent::query()
            ->where('event_type', StorefrontVisitorTrackingService::EVENT_CHECKOUT_COMPLETED)
            ->sole();
        $this->assertNull($checkoutEvent->getAttribute('customer_id'));
    }

    public function test_traffic_metrics_count_distinct_visitors_and_graph_in_store_local_buckets(): void
    {
        $store = $this->createStore('analytics-traffic-query');
        $store->forceFill([
            'timezone' => StoreTimezone::WITA,
            'analytics_funnel_tracking_started_at' => '2026-07-01 00:00:00',
        ])->save();
        $otherStore = $this->createStore('analytics-traffic-query-other');
        $otherStore->forceFill(['analytics_funnel_tracking_started_at' => '2026-07-01 00:00:00'])->save();
        $period = MerchantAnalyticsPeriod::fromFilters([
            'preset' => MerchantAnalyticsPeriod::PRESET_CUSTOM,
            'start_date' => '2026-07-18',
            'end_date' => '2026-07-19',
            'comparison' => MerchantAnalyticsPeriod::COMPARE_NONE,
        ], CarbonImmutable::parse('2026-07-19 12:00:00', 'UTC'), $store->reportingTimezone());
        $visitorA = hash('sha256', 'traffic-a');
        $visitorB = hash('sha256', 'traffic-b');

        foreach ([$visitorA, $visitorB] as $index => $visitorHash) {
            StorefrontVisitSession::query()->create([
                'store_id' => $store->id,
                'visitor_hash' => $visitorHash,
                'session_key' => hash('sha256', 'traffic-session-'.$index),
                'started_at' => '2026-07-17 16:30:00',
                'last_seen_at' => '2026-07-17 16:30:00',
            ]);
        }

        foreach ([
            [$visitorA, StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 1, 'a'],
            [$visitorA, StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 2, 'b'],
            [$visitorB, StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 3, 'c'],
            [$visitorA, StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART, 1, 'd'],
            [$visitorA, StorefrontVisitorTrackingService::EVENT_CHECKOUT_STARTED, null, 'e'],
            [$visitorA, StorefrontVisitorTrackingService::EVENT_CHECKOUT_COMPLETED, 10, 'f'],
        ] as [$visitorHash, $eventType, $subjectId, $key]) {
            StorefrontAnalyticsEvent::query()->create([
                'store_id' => $store->id,
                'visitor_hash' => $visitorHash,
                'event_type' => $eventType,
                'subject_id' => $subjectId,
                'event_key' => hash('sha256', $key),
                'occurred_at' => '2026-07-17 16:30:00',
            ]);
        }
        StorefrontAnalyticsEvent::query()->create([
            'store_id' => $otherStore->id,
            'visitor_hash' => hash('sha256', 'foreign'),
            'event_type' => StorefrontVisitorTrackingService::EVENT_CHECKOUT_COMPLETED,
            'subject_id' => 99,
            'event_key' => hash('sha256', 'foreign'),
            'occurred_at' => '2026-07-17 16:30:00',
        ]);

        $service = app(MerchantAnalyticsQueryService::class);
        $metrics = $service->trafficFunnelMetrics($store->id, $period);
        $trend = $service->trafficTrend($store->id, $period);

        $this->assertSame([
            'visitors' => 2,
            'product_views' => 2,
            'add_to_cart' => 1,
            'checkout_started' => 1,
            'checkout_completed' => 1,
        ], $metrics);
        $this->assertSame('18 Jul', $trend['labels'][0]);
        $this->assertSame([2, 2, 1, 1, 1], array_map(fn (array $dataset): int => array_sum($dataset['data']), $trend['datasets']));
    }

    public function test_traffic_is_unavailable_before_separate_funnel_coverage_and_zero_after_coverage(): void
    {
        $store = $this->createStore('analytics-funnel-coverage');
        $store->forceFill(['analytics_funnel_tracking_started_at' => '2026-07-10 00:00:00'])->save();
        $service = app(MerchantAnalyticsQueryService::class);

        $before = $service->trafficFunnelMetrics($store->id, $this->period('2026-07-01', '2026-07-18'));
        $after = $service->trafficFunnelMetrics($store->id, $this->period('2026-07-11', '2026-07-18'));

        $this->assertSame([null, null, null, null, null], array_values($before));
        $this->assertSame([0, 0, 0, 0, 0], array_values($after));
    }

    public function test_sales_value_graph_buckets_orders_payments_refunds_and_per_bucket_cost_gaps(): void
    {
        $store = $this->createStore('analytics-sales-value-graph');
        $customer = $this->createCustomer($store, 'sales-graph@example.test');
        $covered = $this->createOrderContext($store, $customer, 'ORD-GRAPH-COVERED', 100_000);
        $covered['order']->forceFill(['created_at' => '2026-07-10 08:00:00'])->saveQuietly();
        OrderItem::query()->where('order_id', $covered['order']->id)->update(['unit_cost_amount_snapshot' => 30_000]);
        $payment = $this->addAttempt($covered, PaymentAttempt::STATUS_PAID, '2026-07-10 09:00:00', 100_000);
        $this->addAttempt($covered, PaymentAttempt::STATUS_PAID, '2026-07-11 09:00:00', 20_000);
        $this->createRefund($store, $payment['transaction'], 10_000, '2026-07-11 10:00:00');

        $missing = $this->createOrderContext($store, $customer, 'ORD-GRAPH-MISSING', 50_000);
        $missing['order']->forceFill(['created_at' => '2026-07-12 08:00:00'])->saveQuietly();
        $this->addAttempt($missing, PaymentAttempt::STATUS_PAID, '2026-07-12 09:00:00', 50_000);

        $trend = app(MerchantAnalyticsQueryService::class)->salesValueTrend($store->id, $this->period('2026-07-10', '2026-07-13'));

        $this->assertSame(['Penjualan Bersih', 'Nilai Order', 'Laba Kotor'], array_column($trend['datasets'], 'label'));
        $this->assertSame([100_000, 10_000, 50_000], array_slice($trend['datasets'][0]['data'], 0, 3));
        $this->assertSame([100_000, 0, 50_000], array_slice($trend['datasets'][1]['data'], 0, 3));
        $this->assertSame([70_000, 10_000, null], array_slice($trend['datasets'][2]['data'], 0, 3));
        $this->assertSame(0, $trend['datasets'][2]['data'][3]);
    }

    public function test_visitor_retention_prunes_sessions_and_anonymizes_old_order_snapshots(): void
    {
        $store = $this->createStore('analytics-visitor-retention');
        $customer = $this->createCustomer($store, 'retention@example.test');
        $context = $this->createOrderContext($store, $customer, 'ORD-RETENTION-001', 10_000);
        $context['order']->forceFill([
            'analytics_visitor_hash_snapshot' => hash('sha256', 'old-visitor'),
            'created_at' => '2025-05-01 00:00:00',
        ])->saveQuietly();
        StorefrontVisitSession::query()->create([
            'store_id' => $store->id,
            'visitor_hash' => hash('sha256', 'old-visitor'),
            'session_key' => hash('sha256', 'old-session'),
            'started_at' => '2025-05-01 00:00:00',
            'last_seen_at' => '2025-05-01 00:00:00',
        ]);
        StorefrontAnalyticsEvent::query()->create([
            'store_id' => $store->id,
            'visitor_hash' => hash('sha256', 'old-event-visitor'),
            'event_type' => StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED,
            'subject_id' => 1,
            'event_key' => hash('sha256', 'old-event'),
            'occurred_at' => '2025-05-01 00:00:00',
        ]);
        $recentOrder = $this->createOrderContext($store, $customer, 'ORD-RETENTION-RECENT', 20_000)['order'];
        $recentOrder->forceFill(['analytics_visitor_hash_snapshot' => hash('sha256', 'recent-visitor')])->save();
        StorefrontVisitSession::query()->create([
            'store_id' => $store->id,
            'visitor_hash' => hash('sha256', 'recent-visitor'),
            'session_key' => hash('sha256', 'recent-session'),
            'started_at' => '2026-07-01 00:00:00',
            'last_seen_at' => '2026-07-01 00:00:00',
        ]);
        StorefrontAnalyticsEvent::query()->create([
            'store_id' => $store->id,
            'visitor_hash' => hash('sha256', 'recent-event-visitor'),
            'event_type' => StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED,
            'subject_id' => 2,
            'event_key' => hash('sha256', 'recent-event'),
            'occurred_at' => '2026-07-01 00:00:00',
        ]);

        $this->artisan('analytics:prune-storefront-visits')->assertSuccessful();

        $this->assertDatabaseCount('storefront_visit_sessions', 1);
        $this->assertDatabaseCount('storefront_analytics_events', 1);
        $this->assertNull($context['order']->fresh()->analytics_visitor_hash_snapshot);
        $this->assertSame(hash('sha256', 'recent-visitor'), $recentOrder->fresh()->analytics_visitor_hash_snapshot);
    }

    public function test_store_timezone_can_be_saved_and_rejects_unsupported_values(): void
    {
        $store = $this->createStore('analytics-timezone-setting');
        $admin = $this->attachUser($store, StoreUser::ROLE_ADMIN);

        Livewire::actingAs($admin)
            ->test(StoreSettings::class)
            ->fillForm([
                'store_name' => $store->name,
                'contact_email' => null,
                'contact_phone' => null,
                'timezone' => StoreTimezone::WIT,
                'remove_logo' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(StoreTimezone::WIT, $store->fresh()->timezone);

        Livewire::actingAs($admin)
            ->test(StoreSettings::class)
            ->fillForm([
                'store_name' => $store->name,
                'contact_email' => null,
                'contact_phone' => null,
                'timezone' => 'UTC',
                'remove_logo' => false,
            ])
            ->call('save')
            ->assertHasFormErrors(['timezone']);

        $this->assertSame(StoreTimezone::WIT, $store->fresh()->timezone);
    }

    public function test_summary_counts_actual_charges_but_deduplicates_orders_items_and_customers(): void
    {
        $store = $this->createStore('analytics-main');
        $otherStore = $this->createStore('analytics-foreign');
        $customer = $this->createCustomer($store, 'main@example.test');
        $otherCustomer = $this->createCustomer($otherStore, 'foreign@example.test');
        $period = $this->period('2026-07-01', '2026-07-18');

        $context = $this->createOrderContext($store, $customer, 'ORD-ANA-001', 100_000, 2, '=Formula Product');
        $first = $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 100_000);
        $first['transaction']->update(['status' => Transaction::STATUS_REFUNDED]);
        $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-10 09:00:00', 25_000);
        $this->createRefund($store, $first['transaction'], 150_000, '2026-07-12 10:00:00');

        $foreign = $this->createOrderContext($otherStore, $otherCustomer, 'ORD-FOREIGN-001', 9_000_000, 99, 'Foreign Product');
        $this->addAttempt($foreign, PaymentAttempt::STATUS_PAID, '2026-07-11 08:00:00', 9_000_000);

        $metrics = app(MerchantAnalyticsQueryService::class)->metrics($store->id, $period);

        $this->assertSame(125_000, $metrics['gross_paid']);
        $this->assertSame(-25_000, $metrics['net_sales']);
        $this->assertSame(1, $metrics['paid_orders']);
        $this->assertSame(125_000, $metrics['average_order_value']);
        $this->assertSame(2, $metrics['items_sold']);
        $this->assertSame(1, $metrics['new_customers']);
        $this->assertSame(0, $metrics['returning_customers']);
        $this->assertSame(150_000, $metrics['refunds']);

        $product = app(MerchantAnalyticsQueryService::class)->productRows($store->id, $period)->first();
        $this->assertSame(1, $product['orders']);
        $this->assertSame(2, $product['units']);
        $this->assertSame(100_000, $product['gross_item_sales']);
    }

    public function test_customer_classification_uses_the_first_successful_payment_boundary(): void
    {
        $store = $this->createStore('analytics-customers');
        $returning = $this->createCustomer($store, 'returning@example.test');
        $new = $this->createCustomer($store, 'new@example.test');
        $period = $this->period('2026-07-01', '2026-07-18');

        $oldOrder = $this->createOrderContext($store, $returning, 'ORD-OLD-001', 10_000);
        $this->addAttempt($oldOrder, PaymentAttempt::STATUS_PAID, '2026-06-20 09:00:00', 10_000);
        $returnOrder = $this->createOrderContext($store, $returning, 'ORD-RETURN-001', 20_000);
        $this->addAttempt($returnOrder, PaymentAttempt::STATUS_PAID, '2026-07-05 09:00:00', 20_000);
        $newOrder = $this->createOrderContext($store, $new, 'ORD-NEW-001', 30_000);
        $this->addAttempt($newOrder, PaymentAttempt::STATUS_PAID, '2026-07-06 09:00:00', 30_000);

        $metrics = app(MerchantAnalyticsQueryService::class)->metrics($store->id, $period);

        $this->assertSame(1, $metrics['new_customers']);
        $this->assertSame(1, $metrics['returning_customers']);
    }

    public function test_customer_geography_ranks_paid_customers_payments_and_net_sales_without_join_inflation(): void
    {
        $store = $this->createStore('analytics-geography');
        $customerA = $this->createCustomer($store, 'geo-a@example.test');
        $customerB = $this->createCustomer($store, 'geo-b@example.test');
        $customerC = $this->createCustomer($store, 'geo-c@example.test');
        $period = $this->period('2026-07-01', '2026-07-18');

        $bandung = $this->createOrderContext($store, $customerA, 'ORD-GEO-BANDUNG', 100_000);
        $this->createShippingAddress($bandung['order'], 32, 'Jawa Barat', 3273, 'Bandung');
        $this->createShippingAddress($bandung['order'], 31, 'DKI Jakarta', 3171, 'Jakarta Selatan');
        $firstPayment = $this->addAttempt($bandung, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 100_000);
        $this->addAttempt($bandung, PaymentAttempt::STATUS_PAID, '2026-07-10 09:00:00', 25_000);
        $this->createRefund($store, $firstPayment['transaction'], 5_000, '2026-07-11 08:00:00');

        $bogor = $this->createOrderContext($store, $customerB, 'ORD-GEO-BOGOR', 50_000);
        $this->createShippingAddress($bogor['order'], 32, 'Jawa Barat', 3271, 'Bogor');
        $this->addAttempt($bogor, PaymentAttempt::STATUS_PAID, '2026-07-12 08:00:00', 50_000);

        $unknown = $this->createOrderContext($store, $customerC, 'ORD-GEO-UNKNOWN', 20_000);
        $this->addAttempt($unknown, PaymentAttempt::STATUS_PAID, '2026-07-13 08:00:00', 20_000);

        $refundOnly = $this->createOrderContext($store, $customerA, 'ORD-GEO-REFUND-ONLY', 10_000);
        $this->createShippingAddress($refundOnly['order'], 51, 'Bali', 5171, 'Denpasar');
        $oldPayment = $this->addAttempt($refundOnly, PaymentAttempt::STATUS_PAID, '2026-06-10 08:00:00', 10_000);
        $this->createRefund($store, $oldPayment['transaction'], 10_000, '2026-07-14 08:00:00');

        $otherStore = $this->createStore('analytics-geography-foreign');
        $otherCustomer = $this->createCustomer($otherStore, 'geo-foreign@example.test');
        $foreign = $this->createOrderContext($otherStore, $otherCustomer, 'ORD-GEO-FOREIGN', 9_000_000);
        $this->createShippingAddress($foreign['order'], 32, 'Jawa Barat', 3273, 'Bandung');
        $this->addAttempt($foreign, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 9_000_000);

        $service = app(MerchantAnalyticsQueryService::class);
        $provinceRows = $service->customerGeographyRows($store->id, $period, 'province');
        $cityRows = $service->customerGeographyRows($store->id, $period, 'city');
        $westJava = $provinceRows->firstWhere('location', 'Jawa Barat');
        $unknownLocation = $provinceRows->firstWhere('location', 'Lokasi tidak diketahui');
        $bali = $provinceRows->firstWhere('location', 'Bali');

        $this->assertSame(1, $westJava['rank']);
        $this->assertSame(2, $westJava['total_customers']);
        $this->assertSame(3, $westJava['successful_payments']);
        $this->assertSame(170_000, $westJava['net_sales']);
        $this->assertSame(66.7, $westJava['customer_percentage']);
        $this->assertSame(1, $unknownLocation['total_customers']);
        $this->assertSame(20_000, $unknownLocation['net_sales']);
        $this->assertSame(0, $bali['total_customers']);
        $this->assertSame(-10_000, $bali['net_sales']);
        $this->assertNull($provinceRows->firstWhere('location', 'DKI Jakarta'));
        $this->assertSame(['Bandung, Jawa Barat', 'Bogor, Jawa Barat'], $cityRows->pluck('location')->intersect([
            'Bandung, Jawa Barat',
            'Bogor, Jawa Barat',
        ])->values()->all());
        $this->assertSame(180_000, $provinceRows->sum('net_sales'));
    }

    public function test_customer_geography_uses_store_timezone_boundaries_and_normalizes_invalid_level(): void
    {
        $store = $this->createStore('analytics-geography-timezone');
        $store->update(['timezone' => StoreTimezone::WITA]);
        $customer = $this->createCustomer($store, 'geo-timezone@example.test');

        foreach ([
            ['ORD-GEO-BEFORE', '2026-07-17 15:59:59', 10_000],
            ['ORD-GEO-IN', '2026-07-17 16:00:00', 20_000],
        ] as [$number, $paidAt, $amount]) {
            $context = $this->createOrderContext($store, $customer, $number, $amount);
            $this->createShippingAddress($context['order'], 73, 'Sulawesi Selatan', 7371, 'Makassar');
            $this->addAttempt($context, PaymentAttempt::STATUS_PAID, $paidAt, $amount);
        }

        $period = MerchantAnalyticsPeriod::fromFilters([
            'preset' => MerchantAnalyticsPeriod::PRESET_CUSTOM,
            'start_date' => '2026-07-18',
            'end_date' => '2026-07-18',
            'comparison' => MerchantAnalyticsPeriod::COMPARE_NONE,
        ], CarbonImmutable::parse('2026-07-18 12:00:00', 'UTC'), $store->reportingTimezone());

        $rows = app(MerchantAnalyticsQueryService::class)->customerGeographyRows($store->id, $period, 'forged-level');

        $this->assertCount(1, $rows);
        $this->assertSame('Sulawesi Selatan', $rows->first()['location']);
        $this->assertSame(20_000, $rows->first()['net_sales']);
    }

    public function test_customer_geography_widget_switches_between_province_and_city(): void
    {
        $store = $this->createStore('analytics-geography-widget');
        $admin = $this->attachUser($store, StoreUser::ROLE_ADMIN);
        $customer = $this->createCustomer($store, 'geo-widget@example.test');
        $context = $this->createOrderContext($store, $customer, 'ORD-GEO-WIDGET', 40_000);
        $this->createShippingAddress($context['order'], 32, 'Jawa Barat', 3273, 'Bandung');
        $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 40_000);

        Livewire::actingAs($admin)
            ->test(AnalyticsCustomerGeography::class, [
                'pageFilters' => MerchantAnalyticsPeriod::defaultFilterInput(),
            ])
            ->assertSee('Jawa Barat')
            ->set('geographyLevel', 'city')
            ->assertSet('geographyLevel', 'city')
            ->assertSee('Bandung, Jawa Barat');
    }

    public function test_payment_success_uses_each_terminal_status_timestamp_and_excludes_non_terminal_states(): void
    {
        $store = $this->createStore('analytics-payments');
        $customer = $this->createCustomer($store, 'payments@example.test');
        $period = $this->period('2026-07-01', '2026-07-18');

        foreach ([
            [PaymentAttempt::STATUS_PAID, '2026-07-03 10:00:00'],
            [PaymentAttempt::STATUS_EXPIRED, '2026-07-04 10:00:00'],
            [PaymentAttempt::STATUS_FAILED, '2026-07-05 10:00:00'],
            [PaymentAttempt::STATUS_PENDING, '2026-07-06 10:00:00'],
            [PaymentAttempt::STATUS_MANUAL_REVIEW, '2026-07-07 10:00:00'],
        ] as $index => [$status, $timestamp]) {
            $context = $this->createOrderContext($store, $customer, 'ORD-PAY-00'.$index, 10_000);
            $this->addAttempt($context, $status, $timestamp, 10_000, 'qris');
        }

        $metrics = app(MerchantAnalyticsQueryService::class)->metrics($store->id, $period);
        $row = app(MerchantAnalyticsQueryService::class)->paymentMethodRows($store->id, $period)->first();

        $this->assertSame(33.3, $metrics['payment_success_rate']);
        $this->assertSame(3, $row['completed']);
        $this->assertSame(1, $row['paid']);
        $this->assertSame(1, $row['expired']);
        $this->assertSame(1, $row['failed']);
    }

    public function test_csv_export_is_authorized_store_scoped_and_neutralizes_formula_cells_without_customer_pii(): void
    {
        $store = $this->createStore('analytics-export');
        $store->update(['timezone' => StoreTimezone::WITA]);
        $otherStore = $this->createStore('analytics-export-foreign');
        $merchant = $this->attachUser($store, StoreUser::ROLE_ADMIN);
        $customer = $this->createCustomer($store, 'private-customer@example.test');
        $foreignCustomer = $this->createCustomer($otherStore, 'foreign-private@example.test');
        $period = MerchantAnalyticsPeriod::fromFilters([
            'preset' => MerchantAnalyticsPeriod::PRESET_CUSTOM,
            'start_date' => '2026-07-01',
            'end_date' => '2026-07-18',
            'comparison' => MerchantAnalyticsPeriod::COMPARE_NONE,
        ], CarbonImmutable::parse('2026-07-18 12:00:00', 'UTC'), $store->reportingTimezone());
        $context = $this->createOrderContext($store, $customer, 'ORD-EXPORT-001', 50_000, 1, '=SUM(A1:A2)');
        $paid = $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-10 09:00:00', 50_000);
        $this->createRefund($store, $paid['transaction'], 5_000, '2026-07-10 10:00:00');
        $foreign = $this->createOrderContext($otherStore, $foreignCustomer, 'ORD-FOREIGN-EXPORT', 99_000, 1, 'Foreign Secret Product');
        $this->addAttempt($foreign, PaymentAttempt::STATUS_PAID, '2026-07-10 09:00:00', 99_000);

        $this->actingAs($merchant);
        $response = app(MerchantAnalyticsCsvService::class)->download(
            $store->id,
            $period,
            MerchantAnalyticsCsvService::REPORT_PRODUCTS,
        );

        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringContainsString("'=SUM(A1:A2)", $csv);
        $this->assertStringNotContainsString('private-customer@example.test', $csv);
        $this->assertStringNotContainsString('Foreign Secret Product', $csv);

        $refundResponse = app(MerchantAnalyticsCsvService::class)->download(
            $store->id,
            $period,
            MerchantAnalyticsCsvService::REPORT_REFUNDS,
        );

        ob_start();
        $refundResponse->sendContent();
        $refundCsv = (string) ob_get_clean();

        $this->assertStringContainsString('2026-07-10T18:00:00+08:00', $refundCsv);
    }

    public function test_csv_export_rejects_a_forged_foreign_store_id(): void
    {
        $store = $this->createStore('analytics-export-owner');
        $foreignStore = $this->createStore('analytics-export-forged');
        $merchant = $this->attachUser($store, StoreUser::ROLE_ADMIN);
        $period = MerchantAnalyticsPeriod::fromFilters(null, timezone: $store->reportingTimezone());

        $this->actingAs($merchant);
        $this->expectException(NotFoundHttpException::class);

        app(MerchantAnalyticsCsvService::class)->download(
            $foreignStore->id,
            $period,
            MerchantAnalyticsCsvService::REPORT_DAILY,
        );
    }

    public function test_csv_export_rejects_an_unsupported_report_type(): void
    {
        $store = $this->createStore('analytics-export-invalid-report');
        $merchant = $this->attachUser($store, StoreUser::ROLE_ADMIN);
        $period = MerchantAnalyticsPeriod::fromFilters(null, timezone: $store->reportingTimezone());

        $this->actingAs($merchant);

        try {
            app(MerchantAnalyticsCsvService::class)->download($store->id, $period, 'customers-with-pii');
            $this->fail('An unsupported analytics report type was accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
    }

    public function test_analytics_identifiers_and_cost_snapshots_are_hidden_from_model_serialization(): void
    {
        $visit = new StorefrontVisitSession([
            'visitor_hash' => 'visit-hash',
            'session_key' => 'session-key',
        ]);
        $event = new StorefrontAnalyticsEvent([
            'visitor_hash' => 'event-visitor-hash',
            'event_key' => 'event-key',
        ]);
        $item = new OrderItem([
            'title_snapshot' => 'Serialized Product',
            'unit_cost_amount_snapshot' => 12_500,
        ]);

        $this->assertArrayNotHasKey('visitor_hash', $visit->toArray());
        $this->assertArrayNotHasKey('session_key', $visit->toArray());
        $this->assertArrayNotHasKey('visitor_hash', $event->toArray());
        $this->assertArrayNotHasKey('event_key', $event->toArray());
        $this->assertArrayNotHasKey('unit_cost_amount_snapshot', $item->toArray());
        $this->assertSame('Serialized Product', $item->toArray()['title_snapshot']);
        $this->assertSame('visit-hash', $visit->visitor_hash);
        $this->assertSame(12_500, $item->unit_cost_amount_snapshot);
    }

    public function test_analytics_page_is_central_only_and_reuses_finance_access(): void
    {
        $store = $this->createStore('analytics-access');
        $admin = $this->attachUser($store, StoreUser::ROLE_ADMIN);
        $financeStaff = $this->attachUser($store, StoreUser::ROLE_STAFF, [MerchantAccessService::MODULE_FINANCE]);
        $ordersStaff = $this->attachUser($store, StoreUser::ROLE_STAFF, [MerchantAccessService::MODULE_ORDERS]);

        $this->get($this->centralUrl('/admin/analytics'))->assertRedirect();

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics'))
            ->assertOk()
            ->assertSee('Analitik')
            ->assertDontSee('Pantau penjualan, pelanggan, produk, pembayaran, dan refund toko Anda.')
            ->assertSee('Toko')
            ->assertSee('Pelanggan')
            ->assertSee('Penjualan')
            ->assertSee('Produk')
            ->assertSee('Penjualan Bersih')
            ->assertSee('Ringkasan Statistik')
            ->assertSee('Jumlah Pembayaran')
            ->assertSee('Laba Kotor')
            ->assertSee('Total Pengeluaran')
            ->assertSee('Pengunjung')
            ->assertSee('Tingkat Pembelian')
            ->assertSee('Jumlah Order')
            ->assertSee('Nilai Penjualan')
            ->assertSee('Traffic Toko')
            ->assertSee('Lihat Produk')
            ->assertSee('Tambah ke Keranjang')
            ->assertSee('Mulai Checkout')
            ->assertSee('Berhasil Checkout')
            ->assertDontSee('Geografi Pelanggan')
            ->assertDontSee('Produk terlaris')
            ->assertDontSee('Tentang data Analitik')
            ->assertDontSee(__('merchant.analytics.export.action'));

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics?analytics-tab=customers'))
            ->assertOk()
            ->assertSee('Geografi Pelanggan')
            ->assertSee('Provinsi')
            ->assertSee('Kota')
            ->assertDontSee('Traffic Toko')
            ->assertDontSee('Produk terlaris');

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics?analytics-tab=sales'))
            ->assertOk()
            ->assertDontSee('Performa Produk')
            ->assertDontSee('Produk terlaris')
            ->assertDontSee('Traffic Toko')
            ->assertDontSee('Geografi Pelanggan');

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics?analytics-tab=products'))
            ->assertOk()
            ->assertSee('Performa Produk')
            ->assertSee('Belum ada data performa produk')
            ->assertSee('Produk terlaris')
            ->assertSee('Belum ada produk terjual')
            ->assertDontSee('Ringkasan penjualan')
            ->assertDontSee('Traffic Toko')
            ->assertDontSee('Geografi Pelanggan');

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics?analytics-tab=forged'))
            ->assertOk()
            ->assertSee('Traffic Toko')
            ->assertDontSee('Geografi Pelanggan')
            ->assertDontSee('Produk terlaris');

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin'))
            ->assertOk()
            ->assertDontSee('Kinerja toko')
            ->assertDontSee('Tren penjualan')
            ->assertDontSee('Produk terlaris');

        $this->actingAs($financeStaff);
        $this->assertTrue(Analytics::shouldRegisterNavigation());

        $this
            ->get($this->centralUrl('/admin/analytics'))
            ->assertOk();

        $this->actingAs($ordersStaff);
        $this->assertFalse(Analytics::shouldRegisterNavigation());

        $this
            ->get($this->centralUrl('/admin/analytics'))
            ->assertNotFound();

        $this->actingAs($admin)
            ->get('http://analytics-access.localhost/admin/analytics')
            ->assertNotFound();

        $this->assertFalse(is_subclass_of(Analytics::class, FilamentDashboard::class));
        $this->assertSame(__('merchant.navigation.groups.store'), Analytics::getNavigationGroup());
        $this->assertSame(2, Analytics::getNavigationSort());
    }

    public function test_merchant_dashboard_replaces_default_widgets_with_store_scoped_operational_data(): void
    {
        $store = $this->createStore('merchant-dashboard-new');
        $admin = $this->attachUser($store, StoreUser::ROLE_ADMIN);
        $customer = $this->createCustomer($store, 'dashboard@example.test');
        $customer->update(['name' => '<script>alert("dashboard")</script>']);
        $context = $this->createOrderContext($store, $customer, 'ORD-DASHBOARD-001', 125_000, 2, 'Dashboard Product');
        $item = OrderItem::query()->where('order_id', $context['order']->id)->sole();
        $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 125_000);
        ProductVariant::query()->create([
            'product_id' => $item->product_id,
            'sku' => 'DASHBOARD-SKU',
            'price_amount' => 62_500,
            'stock_on_hand' => 4,
            'reserved_quantity' => 1,
            'is_default' => true,
        ]);
        MerchantWallet::query()->create([
            'store_id' => $store->id,
            'available_balance' => 845_000,
        ]);

        $foreignStore = $this->createStore('merchant-dashboard-foreign');
        $foreignCustomer = $this->createCustomer($foreignStore, 'dashboard-foreign@example.test');
        $foreignContext = $this->createOrderContext($foreignStore, $foreignCustomer, 'ORD-DASHBOARD-FOREIGN', 9_000_000, 1, 'Foreign Dashboard Product');
        $this->addAttempt($foreignContext, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 9_000_000);

        $response = $this->actingAs($admin)
            ->get($this->centralUrl('/admin'))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertDontSee('Selamat datang')
            ->assertDontSee('Berikut ringkasan toko Anda dalam 30 hari terakhir')
            ->assertSee('Penjualan Bersih')
            ->assertSee('Performa Penjualan')
            ->assertSee('Pengumuman')
            ->assertSee('Belum ada pengumuman')
            ->assertSee('Order Perlu Diproses')
            ->assertSee('ORD-DASHBOARD-001')
            ->assertSee('Dashboard Product')
            ->assertSee('DASHBOARD-SKU')
            ->assertSee('Rp845.000')
            ->assertDontSee('Foreign Dashboard Product')
            ->assertDontSee('ORD-DASHBOARD-FOREIGN')
            ->assertDontSee('3 hal perlu perhatian')
            ->assertDontSee('Tugas Hari Ini')
            ->assertDontSee('Tarik Dana')
            ->assertDontSee('<script>alert("dashboard")</script>', false);

        $this->assertStringContainsString('merchant-dashboard', $response->getContent());
        $this->assertSame(1, substr_count($response->getContent(), 'Konversi'));
        $this->assertSame(1, substr_count($response->getContent(), 'Saldo Tersedia'));
        $this->assertSame([], (new Dashboard)->getWidgets());
        $this->assertSame(1, (new MerchantDashboardTopProducts)->getColumnSpan());
        $this->assertSame(1, (new MerchantDashboardLowStock)->getColumnSpan());
    }

    public function test_merchant_dashboard_queries_are_bounded_and_exclude_foreign_store_rows(): void
    {
        $store = $this->createStore('merchant-dashboard-query');
        $customer = $this->createCustomer($store, 'dashboard-query@example.test');
        $context = $this->createOrderContext($store, $customer, 'ORD-DASHBOARD-QUERY', 50_000, 1, 'Scoped Dashboard Product');
        $item = OrderItem::query()->where('order_id', $context['order']->id)->sole();
        $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 50_000);
        ProductVariant::query()->create([
            'product_id' => $item->product_id,
            'sku' => 'SCOPED-LOW-STOCK',
            'stock_on_hand' => 8,
            'reserved_quantity' => 5,
            'is_default' => true,
        ]);

        $foreignStore = $this->createStore('merchant-dashboard-query-foreign');
        $foreignCustomer = $this->createCustomer($foreignStore, 'dashboard-query-foreign@example.test');
        $foreignContext = $this->createOrderContext($foreignStore, $foreignCustomer, 'ORD-DASHBOARD-QUERY-FOREIGN', 7_000_000, 1, 'Foreign Query Product');
        $this->addAttempt($foreignContext, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 7_000_000);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $service = app(MerchantDashboardQueryService::class);
        $summary = $service->summary($store);
        $trend = $service->salesTrend($store);
        $orders = $service->processingOrders($store);
        $products = $service->topProducts($store);
        $inventory = $service->lowStock($store);
        $queryCount = count(DB::getQueryLog());

        DB::disableQueryLog();

        $this->assertSame(50_000, $summary['current']['net_sales']);
        $this->assertSame(50_000, array_sum($trend['datasets'][1]['data']));
        $this->assertSame(['ORD-DASHBOARD-QUERY'], $orders->pluck('order_number')->values()->all());
        $this->assertSame(['Scoped Dashboard Product'], $products->pluck('product')->values()->all());
        $this->assertSame(['SCOPED-LOW-STOCK'], $inventory->pluck('sku')->values()->all());
        $this->assertLessThanOrEqual(24, $queryCount);
    }

    public function test_merchant_dashboard_sales_chart_supports_seven_thirty_and_custom_day_ranges(): void
    {
        $store = $this->createStore('merchant-dashboard-sales-period');
        $admin = $this->attachUser($store, StoreUser::ROLE_ADMIN);

        Livewire::actingAs($admin)
            ->test(MerchantDashboardSalesChart::class, ['storeId' => $store->id])
            ->assertSet('filter', MerchantAnalyticsPeriod::PRESET_LAST_30_DAYS)
            ->assertSee('7 hari terakhir')
            ->assertSee('30 hari terakhir')
            ->assertSee('Kustom')
            ->set('filter', MerchantAnalyticsPeriod::PRESET_LAST_7_DAYS)
            ->assertSee('12 Jul 2026 – 18 Jul 2026')
            ->set('filter', MerchantAnalyticsPeriod::PRESET_CUSTOM)
            ->assertSet('customStartDate', '2026-06-19')
            ->assertSet('customEndDate', '2026-07-18')
            ->set('customStartDate', '2026-07-01')
            ->set('customEndDate', '2026-07-03')
            ->assertSee('01 Jul 2026 – 03 Jul 2026')
            ->set('filter', 'forged-period')
            ->assertSet('filter', MerchantAnalyticsPeriod::PRESET_LAST_30_DAYS);
    }

    public function test_analytics_page_renders_real_product_and_store_performance_values(): void
    {
        $store = $this->createStore('analytics-render');
        $admin = $this->attachUser($store, StoreUser::ROLE_ADMIN);
        $customer = $this->createCustomer($store, 'render@example.test');
        $context = $this->createOrderContext($store, $customer, 'ORD-RENDER-001', 75_000, 3, 'Rendered Product');
        $paid = $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-10 09:00:00', 75_000, 'virtual_account');
        OrderItem::query()->where('order_id', $context['order']->id)->update(['unit_cost_amount_snapshot' => 10_000]);
        $this->createRefund($store, $paid['transaction'], 10_000, '2026-07-11 09:00:00');

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics'))
            ->assertOk()
            ->assertSee('Rp75.000')
            ->assertSee('Rp35.000')
            ->assertDontSee('Rendered Product');

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics?analytics-tab=sales'))
            ->assertOk()
            ->assertDontSee('Performa Produk')
            ->assertDontSee('Rendered Product')
            ->assertDontSee('Peringkat');

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics?analytics-tab=products'))
            ->assertOk()
            ->assertSee('Performa Produk')
            ->assertSee('Rendered Product')
            ->assertDontSee('Peringkat');

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics?analytics-tab=customers'))
            ->assertOk()
            ->assertSee('Peringkat')
            ->assertSee('Total Customer')
            ->assertSee('Persentase (Total Customer)');
    }

    public function test_analytics_chart_javascript_remains_inside_the_x_data_attribute(): void
    {
        $store = $this->createStore('analytics-chart-markup');
        $admin = $this->attachUser($store, StoreUser::ROLE_ADMIN);

        $content = $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics'))
            ->assertOk()
            ->getContent();

        preg_match_all('/data-chart-type="line"\s+x-data="([^"]+)"/s', $content, $matches);

        $this->assertSame(3, count($matches[1]));
        $this->assertSame(2, collect($matches[1])->filter(
            fn (string $attribute): bool => str_contains($attribute, 'spanGaps: false')
                && str_contains($attribute, "type: 'line'")
                && str_contains($attribute, 'Data belum tersedia'),
        )->count());
    }

    public function test_analytics_tabs_are_visually_separate_from_the_active_content(): void
    {
        $store = $this->createStore('analytics-uncontained-tabs');
        $admin = $this->attachUser($store, StoreUser::ROLE_ADMIN);

        $content = $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics'))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/class="(?=[^"]*\bfi-sc-tabs\b)(?![^"]*\bfi-contained\b)[^"]*"/',
            $content,
        );
    }

    public function test_analytics_page_store_scope_is_a_locked_livewire_property(): void
    {
        $store = $this->createStore('analytics-locked');
        $otherStore = $this->createStore('analytics-locked-foreign');
        $admin = $this->attachUser($store, StoreUser::ROLE_ADMIN);

        $this->actingAs($admin);
        $component = Livewire::test(Analytics::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);
        $component->set('storeId', $otherStore->id);
    }

    public function test_customer_and_sales_summary_headings_stay_full_width_while_cards_are_centered(): void
    {
        foreach ([AnalyticsOverviewStats::SCOPE_CUSTOMERS, AnalyticsOverviewStats::SCOPE_SALES] as $scope) {
            $widget = new class extends AnalyticsOverviewStats
            {
                protected function getStats(): array
                {
                    return [Stat::make('First', 1), Stat::make('Second', 2)];
                }

                protected function getDescription(): ?string
                {
                    return 'Reporting period';
                }

                public function columnsForTest(): int|array|null
                {
                    return $this->getColumns();
                }

                /** @return list<Stat> */
                public function centeredStatsForTest(): array
                {
                    $method = new \ReflectionMethod(AnalyticsOverviewStats::class, 'centeredStats');

                    return $method->invoke($this, Stat::make('First', 1), Stat::make('Second', 2));
                }
            };
            $widget->scope = $scope;
            $centeredStats = $widget->centeredStatsForTest();

            $this->assertSame('full', $widget->getColumnSpan());
            $this->assertSame([], $widget->getColumnStart());
            $this->assertSame(['@xl' => 4, '!@lg' => 2], $widget->columnsForTest());
            $this->assertSame(2, $centeredStats[0]->getColumnStart('@xl'));
            $this->assertSame(3, $centeredStats[1]->getColumnStart('@xl'));
            $this->assertTrue($widget->getSectionContentComponent()->isContained());
        }
    }

    public function test_product_performance_is_tenant_scoped_deduplicated_and_preserves_deleted_products(): void
    {
        $store = $this->createStore('analytics-product-performance');
        $store->forceFill(['analytics_funnel_tracking_started_at' => '2026-07-01 00:00:00'])->save();
        $admin = $this->attachUser($store, StoreUser::ROLE_ADMIN);
        $customer = $this->createCustomer($store, 'product-performance@example.test');
        $context = $this->createOrderContext($store, $customer, 'ORD-PRODUCT-PERFORMANCE', 100_000, 2, '<script>alert(1)</script>');
        $item = OrderItem::query()->where('order_id', $context['order']->id)->sole();
        $visitorA = hash('sha256', 'product-visitor-a');
        $visitorB = hash('sha256', 'product-visitor-b');
        $context['order']->forceFill(['analytics_visitor_hash_snapshot' => $visitorA])->save();

        foreach ([
            [$visitorA, StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 'view-a-1'],
            [$visitorA, StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 'view-a-2'],
            [$visitorB, StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED, 'view-b'],
            [$visitorA, StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART, 'cart-a'],
        ] as [$visitorHash, $eventType, $eventKey]) {
            StorefrontAnalyticsEvent::query()->create([
                'store_id' => $store->id,
                'visitor_hash' => $visitorHash,
                'event_type' => $eventType,
                'subject_id' => $item->product_id_snapshot,
                'event_key' => hash('sha256', $eventKey),
                'occurred_at' => '2026-07-10 07:00:00',
            ]);
        }

        $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 100_000);
        $this->addAttempt($context, PaymentAttempt::STATUS_PAID, '2026-07-11 08:00:00', 25_000);

        $return = OrderReturn::query()->create([
            'store_id' => $store->id,
            'order_id' => $context['order']->id,
            'return_number' => 'RET-PRODUCT-PERFORMANCE',
            'status' => OrderReturn::STATUS_COMPLETED,
            'closed_at' => '2026-07-12 08:00:00',
        ]);
        ReturnItem::query()->create([
            'return_id' => $return->id,
            'order_item_id' => $item->id,
            'quantity' => 1,
        ]);

        $foreignStore = $this->createStore('analytics-product-performance-foreign');
        $foreignStore->forceFill(['analytics_funnel_tracking_started_at' => '2026-07-01 00:00:00'])->save();
        $foreignCustomer = $this->createCustomer($foreignStore, 'product-performance-foreign@example.test');
        $foreign = $this->createOrderContext($foreignStore, $foreignCustomer, 'ORD-PRODUCT-FOREIGN', 9_000_000);
        $this->addAttempt($foreign, PaymentAttempt::STATUS_PAID, '2026-07-10 08:00:00', 9_000_000);

        $service = app(MerchantAnalyticsQueryService::class);
        $period = $this->period('2026-07-01', '2026-07-18');
        $row = $service->productPerformanceRows($store->id, $period, null, null, null, null, 1, 15)->getCollection()->sole();

        $this->assertSame(2, $row['product_viewers']);
        $this->assertSame(1, $row['cart_visitors']);
        $this->assertSame(1, $row['paid_orders']);
        $this->assertSame(2, $row['units_sold']);
        $this->assertSame(50.0, $row['product_conversion']);
        $this->assertSame(100.0, $row['cart_conversion']);
        $this->assertSame(100_000, $row['gross_item_sales']);
        $this->assertSame(1, $row['returned_units']);

        Product::query()->findOrFail($item->product_id)->delete();

        $item->refresh();
        $this->assertNull($item->product_id);
        $this->assertNotNull($item->product_id_snapshot);
        $this->assertDatabaseHas('return_items', ['id' => $return->items()->sole()->id]);

        $deletedRow = $service->productPerformanceRows($store->id, $period, null, 'deleted', 'gross_item_sales', 'desc', 1, 15)->getCollection()->sole();
        $this->assertSame('<script>alert(1)</script>', $deletedRow['product']);
        $this->assertSame('deleted', $deletedRow['status']);
        $this->assertSame(100_000, $deletedRow['gross_item_sales']);

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/analytics?analytics-tab=products'))
            ->assertOk()
            ->assertSee('<script>alert(1)</script>')
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_product_performance_marks_pre_tracking_traffic_unavailable_and_normalizes_table_input(): void
    {
        $store = $this->createStore('analytics-product-coverage');
        $store->forceFill(['analytics_funnel_tracking_started_at' => '2026-07-10 00:00:00'])->save();
        $customer = $this->createCustomer($store, 'product-coverage@example.test');
        $this->createOrderContext($store, $customer, 'ORD-PRODUCT-COVERAGE', 10_000);

        $rows = app(MerchantAnalyticsQueryService::class)->productPerformanceRows(
            $store->id,
            $this->period('2026-07-01', '2026-07-18'),
            "%' OR 1=1 --",
            'active) OR 1=1 --',
            'gross_item_sales; DROP TABLE products',
            'desc; DROP TABLE orders',
            -10,
            500,
        );

        $this->assertSame(50, $rows->perPage());
        $this->assertSame(1, $rows->currentPage());
        $this->assertDatabaseHas('products', ['store_id' => $store->id]);

        $allRows = app(MerchantAnalyticsQueryService::class)->productPerformanceRows(
            $store->id,
            $this->period('2026-07-01', '2026-07-18'),
            null,
            null,
            null,
            null,
            1,
            15,
        );
        $row = $allRows->getCollection()->sole();

        $this->assertNull($row['product_viewers']);
        $this->assertNull($row['cart_visitors']);
        $this->assertNull($row['product_conversion']);
        $this->assertNull($row['cart_conversion']);
    }

    public function test_product_performance_uses_database_pagination_with_a_bounded_query_count(): void
    {
        $store = $this->createStore('analytics-product-pagination');
        $store->forceFill(['analytics_funnel_tracking_started_at' => '2026-06-01 00:00:00'])->save();

        foreach (range(1, 16) as $number) {
            Product::query()->create([
                'store_id' => $store->id,
                'status' => 'active',
                'title' => 'Paginated Product '.$number,
                'kode_barang' => 'PAGE-'.$number,
                'slug' => 'paginated-product-'.$number,
                'product_type' => 'general',
                'has_variants' => false,
                'price_amount' => $number * 1_000,
                'weight_grams' => 100,
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();

        $rows = app(MerchantAnalyticsQueryService::class)->productPerformanceRows(
            $store->id,
            $this->period('2026-07-01', '2026-07-18'),
            null,
            null,
            'product',
            'asc',
            2,
            15,
        );

        $this->assertSame(16, $rows->total());
        $this->assertCount(1, $rows->items());
        $this->assertLessThanOrEqual(3, count(DB::getQueryLog()));

        DB::disableQueryLog();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function period(string $start, string $end): MerchantAnalyticsPeriod
    {
        return MerchantAnalyticsPeriod::between(
            CarbonImmutable::parse($start, 'UTC'),
            CarbonImmutable::parse($end, 'UTC'),
        );
    }

    private function createStore(string $handle): Store
    {
        $store = Store::factory()->create([
            'name' => str($handle)->headline()->toString(),
            'handle' => $handle,
            'status' => 'published',
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $handle.'.localhost',
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        return $store;
    }

    /**
     * @param  list<string>  $permissions
     */
    private function attachUser(Store $store, string $role, array $permissions = []): User
    {
        $user = User::factory()->create();

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => $role,
            'permissions_json' => $permissions,
        ]);

        return $user;
    }

    private function createCustomer(Store $store, string $email): Customer
    {
        return Customer::query()->create([
            'store_id' => $store->id,
            'user_id' => null,
            'name' => 'Analytics Customer',
            'email' => $email,
            'email_verified_at' => now(),
            'phone_raw' => '081234567890',
            'phone_normalized' => '6281234567890'.$store->id.Customer::query()->count(),
            'password' => 'secret-password',
            'whatsapp_opt_in' => true,
            'email_opt_in' => true,
        ]);
    }

    /**
     * @return array{store:Store,customer:Customer,order:Order,paymentIntent:PaymentIntent}
     */
    private function createOrderContext(
        Store $store,
        Customer $customer,
        string $orderNumber,
        int $totalAmount,
        int $quantity = 1,
        string $productTitle = 'Analytics Product',
    ): array {
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => $productTitle,
            'slug' => str($orderNumber)->lower()->toString(),
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'price_amount' => $totalAmount,
            'weight_grams' => 100,
        ]);
        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => $orderNumber,
            'customer_email_snapshot' => $customer->email,
            'customer_phone_snapshot' => $customer->phone_raw,
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => Order::PAYMENT_STATUS_UNPAID,
            'fulfillment_status' => 'unfulfilled',
            'items_subtotal_amount' => $totalAmount,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => $totalAmount,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_id_snapshot' => $product->id,
            'variant_id' => null,
            'title_snapshot' => $productTitle,
            'variant_snapshot' => null,
            'unit_price_amount' => (int) round($totalAmount / max(1, $quantity)),
            'quantity' => $quantity,
            'line_subtotal_amount' => $totalAmount,
            'sku_snapshot' => 'SKU-'.$orderNumber,
        ]);

        $paymentIntent = PaymentIntent::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'intent_number' => 'PI-'.$orderNumber,
            'amount' => $totalAmount,
            'currency' => 'IDR',
            'status' => PaymentIntent::STATUS_OPEN,
            'metadata_json' => ['order_number' => $orderNumber],
        ]);

        return compact('store', 'customer', 'order', 'paymentIntent');
    }

    /**
     * @param  array{store:Store,customer:Customer,order:Order,paymentIntent:PaymentIntent}  $context
     * @return array{attempt:PaymentAttempt,transaction:?Transaction}
     */
    private function addAttempt(
        array $context,
        string $status,
        string $terminalAt,
        int $amount,
        ?string $method = 'virtual_account',
    ): array {
        $attemptNumber = PaymentAttempt::query()
            ->where('payment_intent_id', $context['paymentIntent']->id)
            ->count() + 1;
        $timestamp = Carbon::parse($terminalAt, 'UTC');
        $attempt = PaymentAttempt::query()->create([
            'payment_intent_id' => $context['paymentIntent']->id,
            'payment_provider_account_id' => null,
            'attempt_number' => $attemptNumber,
            'provider_code' => 'xendit',
            'payment_method_code' => $method,
            'status' => $status,
            'requested_amount' => $amount,
            'gross_paid_amount' => $status === PaymentAttempt::STATUS_PAID ? $amount : null,
            'currency' => 'IDR',
            'paid_at' => $status === PaymentAttempt::STATUS_PAID ? $timestamp : null,
            'expired_at' => $status === PaymentAttempt::STATUS_EXPIRED ? $timestamp : null,
            'failed_at' => $status === PaymentAttempt::STATUS_FAILED ? $timestamp : null,
        ]);
        $transaction = null;

        if ($status === PaymentAttempt::STATUS_PAID) {
            $context['order']->update(['payment_status' => Order::PAYMENT_STATUS_PAID]);
            $context['paymentIntent']->update([
                'status' => PaymentIntent::STATUS_PAID,
                'paid_at' => $timestamp,
            ]);
            $transaction = Transaction::query()->create([
                'store_id' => $context['store']->id,
                'order_id' => $context['order']->id,
                'payment_intent_id' => $context['paymentIntent']->id,
                'payment_attempt_id' => $attempt->id,
                'transaction_number' => 'TXN-'.$attempt->id,
                'provider_code' => 'xendit',
                'payment_method_code' => $method,
                'gross_amount' => $amount,
                'provider_fee_amount' => 0,
                'platform_fee_amount' => 0,
                'net_amount' => $amount,
                'currency' => 'IDR',
                'fee_rule_version' => 1,
                'status' => Transaction::STATUS_PAID,
                'release_mode_snapshot' => 'delay_days',
                'release_delay_days_snapshot' => 7,
                'requires_manual_review_snapshot' => false,
                'release_status' => Transaction::RELEASE_PENDING,
                'paid_at' => $timestamp,
                'metadata_json' => ['order_number' => $context['order']->order_number],
            ]);
        }

        return compact('attempt', 'transaction');
    }

    private function createRefund(Store $store, Transaction $transaction, int $amount, string $processedAt): Refund
    {
        return Refund::query()->create([
            'store_id' => $store->id,
            'transaction_id' => $transaction->id,
            'payment_attempt_id' => $transaction->payment_attempt_id,
            'refund_number' => 'REF-'.$transaction->id,
            'provider_code' => 'xendit',
            'refund_mode' => Refund::MODE_AUTOMATIC,
            'requested_amount' => $amount,
            'approved_amount' => $amount,
            'succeeded_amount' => $amount,
            'currency' => 'IDR',
            'status' => Refund::STATUS_SUCCEEDED,
            'requested_at' => Carbon::parse($processedAt, 'UTC')->subHour(),
            'processed_at' => Carbon::parse($processedAt, 'UTC'),
        ]);
    }

    private function createShippingAddress(
        Order $order,
        int $provinceId,
        string $provinceName,
        int $cityId,
        string $cityName,
    ): OrderAddress {
        return OrderAddress::query()->create([
            'order_id' => $order->id,
            'type' => 'shipping',
            'recipient_name' => 'Analytics Recipient',
            'phone' => '081234567890',
            'address_line1' => 'Analytics Street',
            'address_line2' => null,
            'province_id' => $provinceId,
            'province_name' => $provinceName,
            'city_id' => $cityId,
            'city_name' => $cityName,
            'district_id' => null,
            'district_name' => null,
            'subdistrict_id' => null,
            'subdistrict_name' => null,
            'postal_code' => null,
            'destination_snapshot_json' => null,
        ]);
    }

    private function centralUrl(string $path): string
    {
        return 'http://127.0.0.1:8000'.$path;
    }
}
