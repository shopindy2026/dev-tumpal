<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreSubscription;
use App\Models\StoreUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\Platform\Analytics\PlatformGrowthAnalyticsService;
use App\Services\Platform\Analytics\PlatformRevenueAnalyticsService;
use App\Services\Platform\Analytics\PlatformRetentionAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PlatformAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_and_tenant_hosts_do_not_serve_platform_analytics_routes(): void
    {
        $this->createStoreWithIdentityDomain('tenant-analytics', 'tenant-analytics.localhost', now()->subDays(5), 'published');

        $this->get($this->centralUrl('/platform/analytics'))
            ->assertRedirect('/platform/login');

        $this->get('http://tenant-analytics.localhost/platform/analytics')->assertNotFound();
        $this->get('http://tenant-analytics.localhost/platform/analytics/stores')->assertNotFound();
        $this->get('http://tenant-analytics.localhost/platform/analytics/revenue')->assertNotFound();
    }

    public function test_merchant_is_denied_and_platform_operator_can_access_platform_analytics_pages(): void
    {
        $merchant = User::factory()->create();
        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($merchant)
            ->get($this->centralUrl('/platform/analytics'))
            ->assertForbidden();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/analytics'))
            ->assertOk()
            ->assertSee('Platform analytics')
            ->assertSee('Review platform growth, revenue, activation, retention, and recent trends.')
            ->assertSee('Platform KPIs')
            ->assertSee('Store creation trend')
            ->assertSee('Recent stores')
            ->assertSee('Help note');
    }

    public function test_store_and_revenue_analytics_pages_render_the_expected_widget_sections(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/analytics/stores'))
            ->assertOk()
            ->assertSee('Store analytics')
            ->assertSee('Review store creation, activation, publish, and first-order trends.')
            ->assertSee('Store funnel KPIs')
            ->assertSee('Store creation trend')
            ->assertSee('Activation funnel')
            ->assertSee('Recent stores');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/analytics/revenue'))
            ->assertOk()
            ->assertSee('Revenue analytics')
            ->assertSee('Review subscription revenue, retention, churn, and billing trends.')
            ->assertSee('Revenue KPIs')
            ->assertSee('Monthly billing run-rate trend')
            ->assertSee('Recent billing activity')
            ->assertSee('Help note');
    }

    public function test_known_fixtures_produce_expected_growth_revenue_and_retention_metrics(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-04-01 12:00:00'));

        $this->seedAnalyticsFixtures();

        $filters = $this->customRangeFilters(now()->subDays(29), now());

        $growth = app(PlatformGrowthAnalyticsService::class);
        $revenue = app(PlatformRevenueAnalyticsService::class);
        $retention = app(PlatformRetentionAnalyticsService::class);

        $this->assertSame(2, $growth->storesCreatedCount($filters));
        $this->assertSame(1, $growth->publishedStoresCount($filters));
        $this->assertSame(2, $growth->firstProductStoresCount($filters));
        $this->assertSame(1, $growth->firstOrderStoresCount($filters));

        $this->assertSame(2, $revenue->activePayingStoreCount($filters));
        $this->assertSame(109000, $revenue->currentMonthlyRunRate($filters));
        $this->assertSame(109000, $revenue->paidBillingAmountInRange($filters));

        $this->assertSame(1, $retention->churnedStoresCount($filters));

        $summary = $retention->retentionSummary($filters);

        $this->assertSame(1, $summary['eligible']);
        $this->assertSame(1, $summary['retained']);
        $this->assertSame(0, $summary['churned']);
        $this->assertSame(100.0, $summary['rate']);
    }

    public function test_date_filters_change_widget_metrics_consistently(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-04-01 12:00:00'));

        $this->seedAnalyticsFixtures();

        $growth = app(PlatformGrowthAnalyticsService::class);

        $lastSevenDays = $this->customRangeFilters(now()->subDays(6), now());
        $lastThirtyDays = $this->customRangeFilters(now()->subDays(29), now());

        $this->assertSame(1, $growth->storesCreatedCount($lastSevenDays));
        $this->assertSame(2, $growth->storesCreatedCount($lastThirtyDays));

        $lastSevenTrend = $growth->storeCreationTrend($lastSevenDays);
        $lastThirtyTrend = $growth->storeCreationTrend($lastThirtyDays);

        $this->assertCount(7, $lastSevenTrend['labels']);
        $this->assertCount(30, $lastThirtyTrend['labels']);
    }

    public function test_recent_queries_and_funnel_summary_stay_truthful_to_the_reporting_contract(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-04-01 12:00:00'));

        ['recentIntroStore' => $recentIntroStore] = $this->seedAnalyticsFixtures();

        $filters = $this->customRangeFilters(now()->subDays(29), now());

        $growth = app(PlatformGrowthAnalyticsService::class);
        $revenue = app(PlatformRevenueAnalyticsService::class);

        $recentStores = $growth->recentStoresQuery($filters)->get();
        $recentBilling = $revenue->recentBillingQuery($filters)->get();
        $funnel = $growth->funnelSummary($filters);

        $this->assertCount(2, $recentStores);
        $this->assertTrue($recentStores->contains(fn (Store $store): bool => $store->is($recentIntroStore)));

        $this->assertCount(2, $recentBilling);
        $this->assertSame(
            [2, 1, 2, 1],
            $funnel['datasets'][0]['data'],
        );
    }

    public function test_platform_core_pages_remain_accessible_after_analytics_is_registered(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)
            ->followingRedirects()
            ->get($this->centralUrl('/platform'))
            ->assertOk();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/settings'))
            ->assertOk();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/risk'))
            ->assertOk();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array{recentIntroStore:Store,recentDraftStore:Store,olderStandardStore:Store,blockedStore:Store}
     */
    private function seedAnalyticsFixtures(): array
    {
        $recentIntroStore = $this->createStoreWithIdentityDomain(
            'recent-intro-store',
            'recent-intro-store.localhost',
            now()->subDays(20),
            'published',
        );
        $recentDraftStore = $this->createStoreWithIdentityDomain(
            'recent-draft-store',
            'recent-draft-store.localhost',
            now()->subDays(2),
            'coming_soon',
        );
        $olderStandardStore = $this->createStoreWithIdentityDomain(
            'older-standard-store',
            'older-standard-store.localhost',
            now()->subDays(150),
            'published',
        );
        $blockedStore = $this->createStoreWithIdentityDomain(
            'blocked-store',
            'blocked-store.localhost',
            now()->subDays(120),
            'published',
        );

        $this->attachOwner($recentIntroStore, 'owner-intro@test.local');
        $this->attachOwner($recentDraftStore, 'owner-draft@test.local');
        $this->attachOwner($olderStandardStore, 'owner-standard@test.local');
        $this->attachOwner($blockedStore, 'owner-blocked@test.local');

        $this->createProduct($recentIntroStore, now()->subDays(19));
        $this->createProduct($recentDraftStore, now()->subDay());

        $introCustomer = $this->createCustomer($recentIntroStore, 'customer-intro@test.local');
        $standardCustomer = $this->createCustomer($olderStandardStore, 'customer-standard@test.local');

        $this->createPaidOrder($recentIntroStore, $introCustomer, 'ORD-INTRO-001', now()->subDays(18));
        $this->createPaidOrder($olderStandardStore, $standardCustomer, 'ORD-STANDARD-001', now()->subDays(35));

        $this->setActivePaidCoverage(
            $recentIntroStore,
            phase: StoreSubscription::PHASE_INTRO,
            paidAt: now()->subDays(19),
            periodStart: now()->subDays(5),
            periodEnd: now()->addDays(25),
            invoiceNumber: 'SUBINV-INTRO-001',
            totalAmount: 10000,
        );

        $this->createPaidSubscriptionInvoice(
            $olderStandardStore,
            phase: StoreSubscription::PHASE_STANDARD,
            paidAt: now()->subDays(45),
            periodStart: now()->subDays(60),
            periodEnd: now()->subDays(15),
            invoiceNumber: 'SUBINV-STANDARD-OLD-001',
            totalAmount: 99000,
        );

        $this->setActivePaidCoverage(
            $olderStandardStore,
            phase: StoreSubscription::PHASE_STANDARD,
            paidAt: now()->subDays(8),
            periodStart: now()->subDays(10),
            periodEnd: now()->addDays(20),
            invoiceNumber: 'SUBINV-STANDARD-CURRENT-001',
            totalAmount: 99000,
        );

        $this->markSubscriptionBlocked($blockedStore, now()->subDays(3));

        return compact(
            'recentIntroStore',
            'recentDraftStore',
            'olderStandardStore',
            'blockedStore',
        );
    }

    private function createStoreWithIdentityDomain(string $handle, string $hostname, Carbon $createdAt, string $status): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $handle)),
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => $status,
            'contact_email' => $handle.'@store.test',
            'contact_phone' => '08123456789',
        ]);

        $store->forceFill([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ])->saveQuietly();

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store->fresh());

        return $store->fresh();
    }

    private function attachOwner(Store $store, string $email): void
    {
        $owner = User::factory()->create(['email' => $email]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $owner->id,
            'role' => StoreUser::ROLE_ADMIN,
            'permissions_json' => null,
        ]);
    }

    private function createCustomer(Store $store, string $email): Customer
    {
        return Customer::query()->create([
            'store_id' => $store->id,
            'user_id' => null,
            'name' => 'Customer '.str($store->handle)->headline(),
            'email' => $email,
            'phone_raw' => '081234567890',
            'phone_normalized' => '6281234567890'.str_pad((string) $store->id, 2, '0', STR_PAD_LEFT),
            'whatsapp_opt_in' => true,
            'email_opt_in' => true,
        ]);
    }

    private function createPaidOrder(Store $store, Customer $customer, string $orderNumber, Carbon $createdAt): Order
    {
        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => $orderNumber,
            'customer_email_snapshot' => $customer->email,
            'customer_phone_snapshot' => $customer->phone_raw,
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'fulfillment_status' => 'unfulfilled',
            'items_subtotal_amount' => 50000,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 50000,
        ]);

        $order->forceFill([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ])->saveQuietly();

        return $order->fresh();
    }

    private function createProduct(Store $store, Carbon $createdAt): Product
    {
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Product '.$store->handle,
            'slug' => 'product-'.$store->handle,
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 10000,
            'compare_at_price_amount' => null,
            'weight_grams' => 100,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $product->forceFill([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ])->saveQuietly();

        return $product->fresh();
    }

    private function setActivePaidCoverage(
        Store $store,
        string $phase,
        Carbon $paidAt,
        Carbon $periodStart,
        Carbon $periodEnd,
        string $invoiceNumber,
        int $totalAmount,
    ): void {
        $subscription = $store->subscription()->with('subscriptionPlan')->firstOrFail();

        $this->createPaidSubscriptionInvoice(
            $store,
            phase: $phase,
            paidAt: $paidAt,
            periodStart: $periodStart,
            periodEnd: $periodEnd,
            invoiceNumber: $invoiceNumber,
            totalAmount: $totalAmount,
        );

        $subscription->forceFill([
            'status' => StoreSubscription::STATUS_ACTIVE,
            'current_phase' => $phase,
            'current_period_starts_at' => $periodStart,
            'current_period_ends_at' => $periodEnd,
            'prepaid_through_period_end' => $periodEnd,
            'blocked_at' => null,
            'past_due_since' => null,
            'past_due_days' => 0,
            'grace_ends_at' => null,
            'last_evaluated_at' => now(),
        ])->saveQuietly();
    }

    private function createPaidSubscriptionInvoice(
        Store $store,
        string $phase,
        Carbon $paidAt,
        Carbon $periodStart,
        Carbon $periodEnd,
        string $invoiceNumber,
        int $totalAmount,
    ): SubscriptionInvoice {
        $subscription = $store->subscription()->with('subscriptionPlan')->firstOrFail();
        $plan = $subscription->subscriptionPlan ?? SubscriptionPlan::query()->firstOrFail();

        return SubscriptionInvoice::query()->create([
            'store_id' => $store->id,
            'store_subscription_id' => $subscription->id,
            'invoice_number' => $invoiceNumber,
            'invoice_kind' => SubscriptionInvoice::KIND_RECURRING,
            'phase_snapshot' => $phase,
            'price_snapshot_json' => [
                'phase' => $phase,
                'monthly_amount' => $totalAmount,
                'plan_name' => $plan->name,
            ],
            'billing_period_starts_at' => $periodStart,
            'billing_period_ends_at' => $periodEnd,
            'subtotal_amount' => $totalAmount,
            'discount_amount' => 0,
            'total_amount' => $totalAmount,
            'currency' => 'IDR',
            'status' => SubscriptionInvoice::STATUS_PAID,
            'payment_link_url' => null,
            'payment_link_reference' => null,
            'payment_provider' => 'local_fake',
            'provider_payload_json' => null,
            'issued_at' => $paidAt->copy()->subDay(),
            'due_at' => $paidAt->copy(),
            'paid_at' => $paidAt,
            'expired_at' => null,
            'voided_at' => null,
            'notes' => 'Analytics fixture invoice.',
        ]);
    }

    private function markSubscriptionBlocked(Store $store, Carbon $blockedAt): void
    {
        $subscription = $store->subscription()->with('subscriptionPlan')->firstOrFail();

        $subscription->forceFill([
            'status' => StoreSubscription::STATUS_BLOCKED,
            'current_phase' => StoreSubscription::PHASE_STANDARD,
            'current_period_starts_at' => $blockedAt->copy()->subMonth(),
            'current_period_ends_at' => $blockedAt->copy()->subDay(),
            'prepaid_through_period_end' => null,
            'past_due_since' => $blockedAt->copy()->subDays(7),
            'past_due_days' => 8,
            'grace_ends_at' => $blockedAt->copy()->subMinute(),
            'blocked_at' => $blockedAt,
            'last_evaluated_at' => $blockedAt,
        ])->saveQuietly();
    }

    /**
     * @return array{preset:string,start_date:string,end_date:string}
     */
    private function customRangeFilters(Carbon $start, Carbon $end): array
    {
        return [
            'preset' => 'custom',
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
        ];
    }

    private function centralUrl(string $path): string
    {
        return 'http://127.0.0.1:8000'.$path;
    }
}
