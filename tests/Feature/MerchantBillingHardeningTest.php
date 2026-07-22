<?php

namespace Tests\Feature;

use App\Models\NotificationOutbox;
use App\Models\PaymentProviderAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreSubscription;
use App\Models\SubscriptionInvoice;
use App\Services\CreateSubscriptionPrepayOrderService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\FinalizeSubscriptionInvoicePaymentService;
use App\Services\MerchantBillingService;
use App\Services\StoreThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class MerchantBillingHardeningTest extends TestCase
{
    use InteractsWithShippingCheckout;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('payments.checkout_payment_readiness_bypass', false);
        config()->set('payments.provider_mode', 'local_fake');
        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');

        $this->configureRajaOngkir();
    }

    public function test_recurring_invoice_is_generated_on_schedule_without_merchant_touch(): void
    {
        $store = $this->createPublishedStore(handle: 'scheduled-billing', hostname: 'scheduled-billing.localhost', createdAt: now()->subDays(8));

        $this->assertDatabaseCount('subscription_invoices', 0);

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);

        $this->assertDatabaseHas('subscription_invoices', [
            'store_id' => $store->id,
            'invoice_kind' => SubscriptionInvoice::KIND_RECURRING,
            'payment_provider' => 'local_fake',
        ]);
    }

    public function test_repeated_scheduler_runs_do_not_create_duplicate_invoices_for_the_same_period(): void
    {
        $store = $this->createPublishedStore(handle: 'no-duplicate-billing', hostname: 'no-duplicate-billing.localhost', createdAt: now()->subDays(8));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);

        $this->assertSame(1, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->count());
    }

    public function test_due_soon_state_is_reachable_before_due_date_through_scheduled_generation(): void
    {
        $store = $this->createPublishedStore(handle: 'due-soon-hardening', hostname: 'due-soon-hardening.localhost', createdAt: now()->subDays(5));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:recalculate-lifecycle')->assertExitCode(0);

        $summary = app(MerchantBillingService::class)->summary($store->fresh());

        $this->assertSame(__('Payment due soon'), data_get($summary, 'banner.title'));
    }

    public function test_recurring_invoice_is_generated_seven_days_before_the_billing_period_starts(): void
    {
        $store = $this->createPublishedStore(handle: 'seven-day-invoice', hostname: 'seven-day-invoice.localhost', createdAt: now()->subDay());

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);

        $invoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->firstOrFail();

        $this->assertTrue($invoice->billing_period_starts_at->equalTo($store->created_at->copy()->addDays(7)));
    }

    public function test_unpaid_invoice_moves_subscription_into_past_due_and_tracks_days_correctly(): void
    {
        $store = $this->createPublishedStore(handle: 'past-due-hardening', hostname: 'past-due-hardening.localhost', createdAt: now()->subDays(8));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:recalculate-lifecycle')->assertExitCode(0);

        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertSame(StoreSubscription::STATUS_PAST_DUE, $subscription->status);
        $this->assertSame(1, (int) $subscription->past_due_days);
        $this->assertNotNull($subscription->past_due_since);
        $this->assertNotNull($subscription->grace_ends_at);
    }

    public function test_checkout_block_activates_after_grace_while_browsing_remains_allowed(): void
    {
        $store = $this->createPublishedStore(handle: 'blocked-lifecycle', hostname: 'blocked-lifecycle.localhost', createdAt: now()->subDays(20));
        $this->activateProviderForCheckout($store);
        [$product] = $this->createCheckoutProduct($store);

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:recalculate-lifecycle')->assertExitCode(0);

        $this->get($this->tenantUrl('/', $this->primaryHostname($store)))
            ->assertOk();

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->get($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'CheckoutShow')
                ->where('checkout.billing.blocked', true)
                ->where('checkout.billing.blockedMessage', 'Checkout is temporarily unavailable for this store.'));
    }

    public function test_paid_invoice_clears_stale_past_due_and_blocked_state(): void
    {
        $store = $this->createPublishedStore(handle: 'paid-clears-state', hostname: 'paid-clears-state.localhost', createdAt: now()->subDays(20));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:recalculate-lifecycle')->assertExitCode(0);

        $invoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($invoice, [
            'provider_payment_request_id' => 'billing-paid-'.$invoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertSame(StoreSubscription::STATUS_ACTIVE, $subscription->status);
        $this->assertSame(0, (int) $subscription->past_due_days);
        $this->assertNull($subscription->past_due_since);
        $this->assertNull($subscription->blocked_at);
        $this->assertSame(1, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->count());
    }

    public function test_overdue_subscription_becomes_suspended_after_unpaid_invoice_period_ends(): void
    {
        $store = $this->createPublishedStore(handle: 'suspended-lifecycle', hostname: 'suspended-lifecycle.localhost', createdAt: now()->subDays(50));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:recalculate-lifecycle')->assertExitCode(0);

        $summary = app(MerchantBillingService::class)->summary($store->fresh());
        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertSame(StoreSubscription::STATUS_SUSPENDED, $subscription->status);
        $this->assertSame(__('Subscription suspended'), data_get($summary, 'banner.title'));
        $this->assertTrue((bool) data_get($summary, 'checkout.blocked'));
    }

    public function test_late_payment_inside_original_invoice_period_keeps_original_cycle(): void
    {
        $store = $this->createPublishedStore(handle: 'blocked-keeps-cycle', hostname: 'blocked-keeps-cycle.localhost', createdAt: now()->subDays(20));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:recalculate-lifecycle')->assertExitCode(0);

        $invoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($invoice, [
            'provider_payment_request_id' => 'billing-late-inside-'.$invoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertSame(StoreSubscription::STATUS_ACTIVE, $subscription->status);
        $this->assertTrue($subscription->current_period_starts_at->equalTo($invoice->billing_period_starts_at));
        $this->assertTrue($subscription->current_period_ends_at->equalTo($invoice->billing_period_ends_at));
    }

    public function test_suspended_late_payment_restarts_billing_from_payment_date(): void
    {
        Carbon::setTestNow(now()->startOfSecond());
        $paidAt = now();
        $store = $this->createPublishedStore(handle: 'suspended-restarts-cycle', hostname: 'suspended-restarts-cycle.localhost', createdAt: now()->subDays(50));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:recalculate-lifecycle')->assertExitCode(0);

        $invoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->firstOrFail();

        $this->assertSame(StoreSubscription::STATUS_SUSPENDED, $store->fresh()->subscription()->firstOrFail()->status);
        $this->assertTrue($invoice->billing_period_ends_at->lt($paidAt));

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($invoice, [
            'provider_payment_request_id' => 'billing-suspended-restart-'.$invoice->id,
            'paid_at' => $paidAt->toIso8601String(),
        ]);

        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertSame(StoreSubscription::STATUS_ACTIVE, $subscription->status);
        $this->assertTrue($subscription->current_period_starts_at->equalTo($paidAt));
        $this->assertTrue($subscription->current_period_ends_at->equalTo($paidAt->copy()->addMonth()));
        $this->assertTrue($subscription->next_invoice_at->equalTo($paidAt->copy()->addMonth()));
        $this->assertSame(1, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->count());

        Carbon::setTestNow();
    }

    public function test_prepaid_coverage_suppresses_recurring_invoice_generation_during_covered_period(): void
    {
        $store = $this->createPublishedStore(handle: 'prepay-suppresses', hostname: 'prepay-suppresses.localhost');

        $prepayInvoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 6);
        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($prepayInvoice, [
            'provider_payment_request_id' => 'billing-prepay-'.$prepayInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $openRecurringBefore = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->count();

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);

        $this->assertSame($openRecurringBefore, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->count());
    }

    public function test_prepay_voids_overlapping_unpaid_recurring_invoices_and_scheduler_does_not_recreate_them(): void
    {
        $store = $this->createPublishedStore(handle: 'prepay-voids-overlap', hostname: 'prepay-voids-overlap.localhost', createdAt: now()->subDays(8));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);

        $recurringInvoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->firstOrFail();

        $prepayInvoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 3);
        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($prepayInvoice, [
            'provider_payment_request_id' => 'billing-prepay-overlap-'.$prepayInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $recurringInvoice->refresh();
        $this->assertSame(SubscriptionInvoice::STATUS_VOIDED, $recurringInvoice->status);

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);

        $this->assertSame(0, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->where('billing_period_starts_at', $recurringInvoice->billing_period_starts_at)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->count());
    }

    public function test_stacked_prepay_then_monthly_payment_creates_continuous_non_overlapping_periods(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-30 10:00:00'));

        $store = $this->createPublishedStore(
            handle: 'stacked-coverage',
            hostname: 'stacked-coverage.localhost',
            createdAt: Carbon::parse('2026-03-23 10:00:00'),
        );

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $marchInvoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->firstOrFail();

        $sixMonthPrepayInvoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 6);
        $sixMonthPrepayOrder = $sixMonthPrepayInvoice->prepayOrder()->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($sixMonthPrepayInvoice, [
            'provider_payment_request_id' => 'billing-prepay-6-'.$sixMonthPrepayInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $this->assertTrue($sixMonthPrepayOrder->starts_from_period->equalTo(Carbon::parse('2026-03-30 10:00:00')));
        $this->assertTrue($sixMonthPrepayOrder->covers_until_period->equalTo(Carbon::parse('2026-09-30 10:00:00')));
        $this->assertSame(SubscriptionInvoice::STATUS_VOIDED, $marchInvoice->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-09-23 10:00:00'));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $septemberRecurringInvoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->where('billing_period_starts_at', Carbon::parse('2026-09-30 10:00:00'))
            ->firstOrFail();

        $threeMonthPrepayInvoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 3);
        $threeMonthPrepayOrder = $threeMonthPrepayInvoice->prepayOrder()->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($threeMonthPrepayInvoice, [
            'provider_payment_request_id' => 'billing-prepay-3-'.$threeMonthPrepayInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $this->assertTrue($threeMonthPrepayOrder->starts_from_period->equalTo($sixMonthPrepayOrder->covers_until_period));
        $this->assertTrue($threeMonthPrepayOrder->covers_until_period->equalTo(Carbon::parse('2026-12-30 10:00:00')));
        $this->assertSame(SubscriptionInvoice::STATUS_VOIDED, $septemberRecurringInvoice->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-12-23 10:00:00'));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $decemberRecurringInvoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->where('billing_period_starts_at', Carbon::parse('2026-12-30 10:00:00'))
            ->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($decemberRecurringInvoice, [
            'provider_payment_request_id' => 'billing-monthly-after-prepay-'.$decemberRecurringInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertTrue($decemberRecurringInvoice->billing_period_starts_at->equalTo($threeMonthPrepayOrder->covers_until_period));
        $this->assertTrue($decemberRecurringInvoice->billing_period_ends_at->equalTo(Carbon::parse('2027-01-30 10:00:00')));
        $this->assertTrue($subscription->current_period_starts_at->equalTo($decemberRecurringInvoice->billing_period_starts_at));
        $this->assertTrue($subscription->current_period_ends_at->equalTo($decemberRecurringInvoice->billing_period_ends_at));
        $this->assertTrue($subscription->prepaid_through_period_end->equalTo($threeMonthPrepayOrder->covers_until_period));
        $this->assertSame(1, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->where('status', SubscriptionInvoice::STATUS_PAID)
            ->count());

        Carbon::setTestNow();
    }

    public function test_same_day_prepay_renewal_starts_at_previous_coverage_end_without_clashing(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-30 10:00:00'));

        $store = $this->createPublishedStore(
            handle: 'same-day-prepay-renewal',
            hostname: 'same-day-prepay-renewal.localhost',
            createdAt: Carbon::parse('2026-03-23 10:00:00'),
        );

        $sixMonthPrepayInvoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 6);
        $sixMonthPrepayOrder = $sixMonthPrepayInvoice->prepayOrder()->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($sixMonthPrepayInvoice, [
            'provider_payment_request_id' => 'billing-same-day-prepay-6-'.$sixMonthPrepayInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        Carbon::setTestNow($sixMonthPrepayOrder->covers_until_period->copy());

        $threeMonthPrepayInvoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 3);
        $threeMonthPrepayOrder = $threeMonthPrepayInvoice->prepayOrder()->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($threeMonthPrepayInvoice, [
            'provider_payment_request_id' => 'billing-same-day-prepay-3-'.$threeMonthPrepayInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertTrue($threeMonthPrepayOrder->starts_from_period->equalTo($sixMonthPrepayOrder->covers_until_period));
        $this->assertTrue($threeMonthPrepayOrder->covers_until_period->equalTo($sixMonthPrepayOrder->covers_until_period->copy()->addMonths(3)));
        $this->assertTrue($subscription->prepaid_through_period_end->equalTo($threeMonthPrepayOrder->covers_until_period));
        $this->assertSame(0, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->count());

        Carbon::setTestNow();
    }

    public function test_multiple_prepays_on_same_day_stack_after_existing_prepaid_coverage(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-30 10:00:00'));

        $store = $this->createPublishedStore(
            handle: 'same-day-double-prepay',
            hostname: 'same-day-double-prepay.localhost',
            createdAt: Carbon::parse('2026-03-23 10:00:00'),
        );

        $sixMonthPrepayInvoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 6);
        $sixMonthPrepayOrder = $sixMonthPrepayInvoice->prepayOrder()->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($sixMonthPrepayInvoice, [
            'provider_payment_request_id' => 'billing-double-prepay-6-'.$sixMonthPrepayInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $threeMonthPrepayInvoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 3);
        $threeMonthPrepayOrder = $threeMonthPrepayInvoice->prepayOrder()->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($threeMonthPrepayInvoice, [
            'provider_payment_request_id' => 'billing-double-prepay-3-'.$threeMonthPrepayInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertTrue($sixMonthPrepayOrder->starts_from_period->equalTo(Carbon::parse('2026-03-30 10:00:00')));
        $this->assertTrue($sixMonthPrepayOrder->covers_until_period->equalTo(Carbon::parse('2026-09-30 10:00:00')));
        $this->assertTrue($threeMonthPrepayOrder->starts_from_period->equalTo($sixMonthPrepayOrder->covers_until_period));
        $this->assertTrue($threeMonthPrepayOrder->covers_until_period->equalTo(Carbon::parse('2026-12-30 10:00:00')));
        $this->assertTrue($subscription->prepaid_through_period_end->equalTo($threeMonthPrepayOrder->covers_until_period));
        $this->assertSame(0, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->count());

        Carbon::setTestNow();
    }

    public function test_trial_store_can_pay_now_without_overlapping_trial_and_paid_coverage(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-23 10:00:00'));

        $store = $this->createPublishedStore(
            handle: 'trial-pay-now',
            hostname: 'trial-pay-now.localhost',
            createdAt: now(),
        );

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);

        $firstRecurringInvoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($firstRecurringInvoice, [
            'provider_payment_request_id' => 'billing-trial-pay-now-'.$firstRecurringInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertTrue($firstRecurringInvoice->billing_period_starts_at->equalTo($subscription->trial_ends_at));
        $this->assertTrue($firstRecurringInvoice->billing_period_ends_at->equalTo($subscription->trial_ends_at->copy()->addMonth()));
        $this->assertTrue($subscription->current_period_starts_at->equalTo($subscription->trial_ends_at));
        $this->assertTrue($subscription->current_period_ends_at->equalTo($subscription->trial_ends_at->copy()->addMonth()));

        $prepayInvoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 3);
        $prepayOrder = $prepayInvoice->prepayOrder()->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($prepayInvoice, [
            'provider_payment_request_id' => 'billing-trial-prepay-now-'.$prepayInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertTrue($prepayOrder->starts_from_period->equalTo($firstRecurringInvoice->billing_period_ends_at));
        $this->assertTrue($prepayOrder->covers_until_period->equalTo($firstRecurringInvoice->billing_period_ends_at->copy()->addMonths(3)));
        $this->assertTrue($subscription->prepaid_through_period_end->equalTo($prepayOrder->covers_until_period));
        $this->assertSame(1, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->count());

        Carbon::setTestNow();
    }

    public function test_trial_store_can_prepay_immediately_and_coverage_starts_after_trial(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-23 10:00:00'));

        $store = $this->createPublishedStore(
            handle: 'trial-prepay-now',
            hostname: 'trial-prepay-now.localhost',
            createdAt: now(),
        );

        $prepayInvoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 6);
        $prepayOrder = $prepayInvoice->prepayOrder()->firstOrFail();

        app(FinalizeSubscriptionInvoicePaymentService::class)->finalize($prepayInvoice, [
            'provider_payment_request_id' => 'billing-trial-direct-prepay-'.$prepayInvoice->id,
            'paid_at' => now()->toIso8601String(),
        ]);

        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertTrue($prepayOrder->starts_from_period->equalTo($subscription->trial_ends_at));
        $this->assertTrue($prepayOrder->covers_until_period->equalTo($subscription->trial_ends_at->copy()->addMonths(6)));
        $this->assertTrue($subscription->prepaid_through_period_end->equalTo($prepayOrder->covers_until_period));
        $this->assertSame(0, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->count());
        $this->assertSame(1, SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->where('status', SubscriptionInvoice::STATUS_VOIDED)
            ->count());

        Carbon::setTestNow();
    }

    public function test_billing_reminder_enqueue_is_idempotent_across_repeated_scheduler_runs(): void
    {
        $store = $this->createPublishedStore(handle: 'billing-reminders', hostname: 'billing-reminders.localhost', createdAt: now()->subDays(6));

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:enqueue-reminders')->assertExitCode(0);
        $this->artisan('billing:enqueue-reminders')->assertExitCode(0);

        $this->assertSame(4, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->count());
    }

    private function createPublishedStore(string $handle = 'tokoku', string $hostname = 'tokoku.localhost', $createdAt = null): Store
    {
        $store = Store::query()->create([
            'name' => 'Tokoku',
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => 'support@'.$handle.'.test',
            'contact_phone' => '628123456789',
        ]);

        if ($createdAt !== null) {
            $store->forceFill([
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->saveQuietly();
        }

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        app(StoreThemeService::class)->ensureForStore($store);
        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store->fresh());
        $this->prepareStoreShipping($store->fresh());

        return $store->fresh();
    }

    /**
     * @return array{0: Product, 1: ProductVariant}
     */
    private function createCheckoutProduct(Store $store): array
    {
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Checkout Tee',
            'slug' => 'checkout-tee-'.$store->id,
            'description_html' => 'Checkout test product.',
            'product_type' => 'fashion',
            'has_variants' => false,
            'price_amount' => 110000,
            'weight_grams' => 200,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'CHECKOUT-'.$store->id,
            'price_amount' => 110000,
            'stock_on_hand' => 10,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        return [$product, $variant];
    }

    private function activateProviderForCheckout(Store $store): PaymentProviderAccount
    {
        $providerAccount = $store->paymentProviderAccounts()
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->latest('id')
            ->first();

        if (! $providerAccount instanceof PaymentProviderAccount) {
            $defaults = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);
            $providerAccount = $defaults['provider_account'];
        }

        $providerAccount->forceFill([
            'provider_account_id' => 'subacct-'.$store->id,
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'payments_enabled' => true,
            'payouts_enabled' => true,
            'provider_next_action' => null,
            'missing_requirements_json' => [],
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_READY,
            'webhook_configured_at' => now(),
            'last_webhook_received_at' => now(),
            'activated_at' => now(),
        ])->save();

        return $providerAccount->fresh();
    }

    private function primaryHostname(Store $store): string
    {
        return (string) $store->domains()->where('is_primary', true)->value('hostname');
    }

    private function tenantUrl(string $path, string $hostname = 'tokoku.localhost'): string
    {
        $normalizedPath = '/'.ltrim($path, '/');

        return 'http://'.$hostname.$normalizedPath;
    }
}
