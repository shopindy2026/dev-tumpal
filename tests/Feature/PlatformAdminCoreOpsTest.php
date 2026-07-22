<?php

namespace Tests\Feature;

use App\Models\BillingOverride;
use App\Models\Customer;
use App\Models\MerchantAuditLog;
use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\MerchantWallet;
use App\Models\NotificationOutbox;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\PaymentProviderAccount;
use App\Models\PayoutRequest;
use App\Models\PlatformAuditLog;
use App\Models\Refund;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreNotificationSetting;
use App\Models\StoreShippingSetting;
use App\Models\StoreSubscription;
use App\Models\StoreSupportNote;
use App\Models\StoreUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPlan;
use App\Models\Transaction;
use App\Models\User;
use App\Models\XenditSplitRule;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StorePaymentReadinessService;
use App\Services\SyncSubscriptionPlanPaymentMethodRatesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlatformAdminCoreOpsTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_login_and_core_routes_are_central_only_and_legacy_payout_path_redirects(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create([
            'email' => 'platform@example.test',
            'password' => Hash::make('secret1234'),
        ]);
        $this->createPublishedStore('storea', 'storea.localhost');

        $this->get($this->centralUrl('/platform/login'))
            ->assertOk()
            ->assertSee('Platform login')
            ->assertSee('Sign in to manage the platform.');

        $this->get('http://storea.localhost/platform/login')->assertNotFound();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/admin/platform/payout-requests'))
            ->assertRedirect('/platform/payout-requests');

        $this->actingAs($platformAdmin)
            ->followingRedirects()
            ->get($this->centralUrl('/platform'))
            ->assertOk()
            ->assertSee('Platform')
            ->assertSee('Review stores and core platform operations.');

        $this->actingAs($platformAdmin)
            ->get('http://storea.localhost/platform')
            ->assertNotFound();
    }

    public function test_platform_admin_dashboard_loads_and_non_platform_user_is_forbidden(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $merchant = User::factory()->create();
        $store = $this->createPublishedStore('ops-store', 'ops-store.localhost', $merchant);
        $this->seedOperationalContext($store, $platformAdmin, billingStatus: StoreSubscription::STATUS_BLOCKED, shippingReady: false);

        $this->actingAs($platformAdmin)
            ->followingRedirects()
            ->get($this->centralUrl('/platform'))
            ->assertOk()
            ->assertSee('Quick platform summary')
            ->assertSee('Recent store activity')
            ->assertSee('Pending operational attention')
            ->assertSee('Shortcuts');

        $this->actingAs($merchant)
            ->get($this->centralUrl('/platform/dashboard'))
            ->assertForbidden();
    }

    public function test_platform_settings_page_shows_subscription_plan_commission_matrix_and_split_rule_sync_statuses(): void
    {
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');

        $platformAdmin = User::factory()->platformAdmin()->create();
        $plan = SubscriptionPlan::query()->create([
            'code' => 'pro_commissions',
            'name' => 'Pro commissions',
            'billing_interval' => 'monthly',
            'currency' => 'IDR',
            'trial_days' => 7,
            'intro_duration_months' => 3,
            'intro_monthly_amount' => 15000,
            'standard_monthly_amount' => 149000,
            'prepay_3_discount_bps' => 0,
            'prepay_6_discount_bps' => 500,
            'prepay_12_discount_bps' => 1000,
            'is_active' => true,
        ]);

        app(SyncSubscriptionPlanPaymentMethodRatesService::class)->syncForPlan($plan);

        $plan->paymentMethodRates()->where('method_code', 'QRIS')->update(['commission_percent' => '3.00']);
        $plan->paymentMethodRates()->where('method_code', 'DANA')->update(['commission_percent' => '4.00']);

        XenditSplitRule::query()->create([
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => 'sandbox-master-account',
            'method_code' => 'QRIS',
            'commission_percent' => '3.00',
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            'provider_split_rule_id' => 'splitru_qris_3pct',
            'sync_status' => XenditSplitRule::STATUS_READY,
            'last_synced_at' => now(),
            'last_error_message' => null,
        ]);

        XenditSplitRule::query()->create([
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => 'sandbox-master-account',
            'method_code' => 'DANA',
            'commission_percent' => '4.00',
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            'provider_split_rule_id' => null,
            'sync_status' => XenditSplitRule::STATUS_SYNC_FAILED,
            'last_synced_at' => null,
            'last_error_message' => 'provider exploded',
        ]);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/settings'))
            ->assertOk()
            ->assertSee('Subscription plan payment commissions')
            ->assertSee('Pro commissions')
            ->assertSee('QRIS')
            ->assertSee('Ready')
            ->assertSee('splitru_qris_3pct')
            ->assertSee('DANA')
            ->assertSee('Sync failed')
            ->assertSee('provider exploded')
            ->assertDontSee('BCA Virtual Account')
            ->assertSee('BNI Virtual Account')
            ->assertSee('Pending sync')
            ->assertSee('Save commission matrix');
    }

    public function test_global_search_finds_store_by_handle_domain_and_order_number(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $owner = User::factory()->create(['email' => 'owner@search-store.test']);
        $store = $this->createPublishedStore('search-store', 'search-store.localhost', $owner);
        $this->seedOperationalContext($store, $platformAdmin);
        $order = $this->createOrder($store, 'ORD-SEARCH-1001');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/search?query=search-store'))
            ->assertOk()
            ->assertSee('Global search')
            ->assertSee('search-store.localhost')
            ->assertSee('View store profile');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/search?query=owner@search-store.test'))
            ->assertOk()
            ->assertSee($store->name);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/search?query='.$order->order_number))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee($store->name);
    }

    public function test_stores_list_filters_and_store_profile_render_truthful_operational_sections(): void
    {
        config()->set('services.xendit.master_display_name', 'Shopindy Master');
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');

        $platformAdmin = User::factory()->platformAdmin()->create();
        $blockedStore = $this->createPublishedStore('blocked-store', 'blocked-store.localhost', User::factory()->create(['email' => 'blocked-owner@test.local']));
        $activeStore = $this->createPublishedStore('active-store', 'active-store.localhost', User::factory()->create(['email' => 'active-owner@test.local']));

        $this->seedOperationalContext($blockedStore, $platformAdmin, billingStatus: StoreSubscription::STATUS_BLOCKED, shippingReady: false, notificationFailures: true, billingOverrideActive: true);
        $this->seedOperationalContext($activeStore, $platformAdmin, billingStatus: StoreSubscription::STATUS_ACTIVE, shippingReady: true);
        $transaction = $this->createPaidTransaction($blockedStore, 55000, 2500);
        Refund::query()->create([
            'store_id' => $blockedStore->id,
            'transaction_id' => $transaction->id,
            'payment_attempt_id' => $transaction->payment_attempt_id,
            'refund_number' => 'REF-PLATFORM-'.$blockedStore->id,
            'provider_code' => 'xendit',
            'provider_refund_id' => 'rfd-platform-'.$blockedStore->id,
            'xendit_payment_request_id' => $transaction->provider_payment_request_id,
            'xendit_for_user_id' => 'subacct-'.$blockedStore->id,
            'refund_mode' => Refund::MODE_AUTOMATIC,
            'requested_amount' => 15000,
            'approved_amount' => 15000,
            'succeeded_amount' => 15000,
            'currency' => 'IDR',
            'status' => Refund::STATUS_SUCCEEDED,
            'reason' => 'customer_request',
            'requested_at' => now()->subHour(),
            'processed_at' => now()->subMinutes(50),
            'failure_code' => null,
            'failure_message' => null,
            'request_payload_json' => [
                'payment_request_id' => $transaction->provider_payment_request_id,
                'xendit_for_user_id' => 'subacct-'.$blockedStore->id,
            ],
            'raw_response_json' => null,
        ]);
        $defaults = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($blockedStore, true);
        /** @var MerchantWallet $wallet */
        $wallet = $defaults['merchant_wallet'];
        $wallet->update([
            'available_balance' => 35000,
            'net_balance' => 35000,
        ]);
        PayoutRequest::query()->create([
            'store_id' => $blockedStore->id,
            'merchant_wallet_id' => $wallet->id,
            'payout_number' => 'PAYOUT-PLATFORM-'.$blockedStore->id,
            'provider_code' => 'xendit',
            'provider_payout_id' => 'disb-platform-'.$blockedStore->id,
            'xendit_for_user_id' => 'subacct-'.$blockedStore->id,
            'amount' => 35000,
            'currency' => 'IDR',
            'reserved_amount' => 35000,
            'status' => PayoutRequest::STATUS_PROCESSING,
            'bank_code' => 'BCA',
            'bank_account_name' => $blockedStore->name.' Wallet',
            'bank_account_number' => '1234567890',
            'requested_at' => now()->subMinutes(40),
            'approved_at' => now()->subMinutes(35),
            'processing_at' => now()->subMinutes(30),
            'completed_at' => null,
            'failed_at' => null,
            'failure_code' => null,
            'failure_reason' => null,
            'request_payload_json' => [
                'source' => 'merchant_request',
                'xendit_for_user_id' => 'subacct-'.$blockedStore->id,
            ],
            'raw_response_json' => null,
        ]);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/stores?billing_state=blocked'))
            ->assertOk()
            ->assertSee('Stores')
            ->assertSee('blocked-store')
            ->assertDontSee('active-store.localhost');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/stores/'.$blockedStore->id))
            ->assertOk()
            ->assertSee('Store '.$blockedStore->name)
            ->assertSee('Store identity summary')
            ->assertSee('Operational status summary')
            ->assertSee('Domains')
            ->assertSee('Payments')
            ->assertSee('Billing')
            ->assertSee('Check Xendit billing payment')
            ->assertSee('Check Xendit and recover')
            ->assertSee('Shipping')
            ->assertSee('Notifications')
            ->assertSee('Recent orders snapshot')
            ->assertSee('Support notes')
            ->assertSee('Audit summary')
            ->assertSee(__('Billing override active'))
            ->assertSee('Queued 1')
            ->assertSee('Failed 1')
            ->assertSee('Sub-account type:')
            ->assertSee('Owned')
            ->assertSee('Provider account ID:')
            ->assertSee('subacct-'.$blockedStore->id)
            ->assertSee('Business name:')
            ->assertSee($blockedStore->name.' Payments')
            ->assertSee('Business email:')
            ->assertSee('payments+'.$blockedStore->handle.'@shop.test')
            ->assertSee('Verification status:')
            ->assertSee('Verified')
            ->assertSee('Capabilities status:')
            ->assertSee('Active')
            ->assertSee('Connection mode:')
            ->assertSee('Platform Managed')
            ->assertSee('Enabled exact methods:')
            ->assertSee('Disabled exact methods:')
            ->assertSee('Runtime support truth:')
            ->assertSee('Virtual Accounts')
            ->assertSee('Direct Debit')
            ->assertSee('E-wallets')
            ->assertSee('QR Codes')
            ->assertDontSee('BCA Virtual Account')
            ->assertSee('BNI Virtual Account')
            ->assertSee('BRI Virtual Account')
            ->assertSee('BSI Virtual Account')
            ->assertSee('Mandiri Virtual Account')
            ->assertSee('Permata Virtual Account')
            ->assertSee('BRI Direct Debit')
            ->assertSee('DANA')
            ->assertSee('ShopeePay')
            ->assertSee('QRIS')
            ->assertSee('Enabled')
            ->assertSee('Disabled')
            ->assertSee('Shopindy-rendered instructions')
            ->assertSee('Xendit handoff')
            ->assertSee('Display-name note:')
            ->assertSee('platform/master legal name instead of your business name')
            ->assertSee('Payment finance context')
            ->assertSee('Gross paid total')
            ->assertSee('Merchant entitlement total')
            ->assertSee('Platform gross fee total')
            ->assertSee('Processor fee total')
            ->assertSee('Platform net revenue total')
            ->assertSee('Refund context')
            ->assertSee('rfd-platform-'.$blockedStore->id)
            ->assertSee($transaction->provider_payment_request_id)
            ->assertSee(__('Refunded'))
            ->assertSee('Payout context')
            ->assertSee('Payout pending amount')
            ->assertSee('disb-platform-'.$blockedStore->id)
            ->assertSee('subacct-'.$blockedStore->id);
    }

    public function test_store_profile_surfaces_dynamic_commission_truth_for_the_latest_transaction(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('dynamic-platform-store', 'dynamic-platform-store.localhost', User::factory()->create(['email' => 'dynamic-owner@test.local']));

        $this->seedOperationalContext($store, $platformAdmin, billingStatus: StoreSubscription::STATUS_ACTIVE, shippingReady: true);
        $transaction = $this->createPaidTransaction($store, 100000, 2500, 'QRIS', '3.00');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/stores/'.$store->id))
            ->assertOk()
            ->assertSee('3.00%')
            ->assertSee('IDR 97,000')
            ->assertSee('IDR 3,000')
            ->assertSee('IDR 500')
            ->assertDontSee('95%');

        $this->assertSame('3.00', (string) $transaction->commission_percent);
        $this->assertSame(97000, $transaction->merchantEntitlementAmount());
        $this->assertSame(3000, $transaction->platformGrossFeeAmount());
        $this->assertSame(500, $transaction->platformNetRevenueAmount());
    }

    public function test_platform_admin_can_recover_paid_subscription_invoice_from_xendit_status(): void
    {
        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');

        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('billing-recovery-store', 'billing-recovery-store.localhost', User::factory()->create(['email' => 'billing-owner@test.local']));
        $this->seedOperationalContext($store, $platformAdmin, billingStatus: StoreSubscription::STATUS_BLOCKED);

        $invoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('status', SubscriptionInvoice::STATUS_PAST_DUE)
            ->firstOrFail();

        $invoice->forceFill([
            'payment_link_reference' => 'ps-billing-recovery-'.$invoice->id,
            'provider_payload_json' => [
                'session_id' => 'ps-billing-recovery-'.$invoice->id,
            ],
        ])->save();

        Http::fake([
            'https://api.xendit.test/sessions/ps-billing-recovery-'.$invoice->id => Http::response([
                'payment_session_id' => 'ps-billing-recovery-'.$invoice->id,
                'status' => 'COMPLETED',
                'payment_request_id' => 'pr-billing-recovery-'.$invoice->id,
                'updated' => '2026-04-23T10:15:00Z',
            ]),
            'https://api.xendit.test/v3/payment_requests/pr-billing-recovery-'.$invoice->id => Http::response([
                'payment_request_id' => 'pr-billing-recovery-'.$invoice->id,
                'status' => 'SUCCEEDED',
                'payment_id' => 'py-billing-recovery-'.$invoice->id,
                'updated' => '2026-04-23T10:16:00Z',
            ]),
        ]);

        $this->actingAs($platformAdmin)
            ->from($this->centralUrl('/platform/stores/'.$store->id))
            ->post($this->centralUrl('/platform/stores/'.$store->id.'/billing/invoices/'.$invoice->id.'/check-xendit'))
            ->assertRedirect('/platform/stores/'.$store->id);

        $invoice->refresh();
        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertSame(SubscriptionInvoice::STATUS_PAID, $invoice->status);
        $this->assertNotNull($invoice->paid_at);
        $this->assertSame('pr-billing-recovery-'.$invoice->id, $invoice->payment_link_reference);
        $this->assertSame(StoreSubscription::STATUS_ACTIVE, $subscription->status);
        $this->assertNull($subscription->blocked_at);
        $this->assertTrue(data_get($invoice->provider_payload_json, 'payment_finalize_payload.provider_payload.automatic_recovery'));
        $this->assertSame('COMPLETED', data_get($invoice->provider_payload_json, 'payment_finalize_payload.provider_payload.session_status_payload.status'));
        $this->assertSame('SUCCEEDED', data_get($invoice->provider_payload_json, 'payment_finalize_payload.provider_payload.payment_request_status_payload.status'));

        $this->assertDatabaseHas('platform_audit_logs', [
            'store_id' => $store->id,
            'actor_user_id' => $platformAdmin->id,
            'action' => 'platform.stores.billing.invoices.check-xendit',
        ]);

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.xendit.test/sessions/ps-billing-recovery-'.$invoice->id);

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.xendit.test/v3/payment_requests/pr-billing-recovery-'.$invoice->id
            && $request->hasHeader('api-version', '2024-11-11'));
    }

    public function test_store_profile_xendit_recovery_targets_latest_unpaid_prepay_invoice(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('billing-latest-prepay', 'billing-latest-prepay.localhost', User::factory()->create(['email' => 'billing-prepay-owner@test.local']));
        $this->seedOperationalContext($store, $platformAdmin, billingStatus: StoreSubscription::STATUS_BLOCKED);

        $recurringInvoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
            ->firstOrFail();

        $prepayInvoice = SubscriptionInvoice::query()->create([
            'store_id' => $store->id,
            'store_subscription_id' => $store->subscription()->firstOrFail()->id,
            'invoice_number' => 'PREPAY-'.$store->id,
            'invoice_kind' => SubscriptionInvoice::KIND_PREPAY,
            'phase_snapshot' => StoreSubscription::PHASE_STANDARD,
            'price_snapshot_json' => ['months' => 3],
            'billing_period_starts_at' => now()->startOfMonth(),
            'billing_period_ends_at' => now()->startOfMonth()->addMonths(3),
            'subtotal_amount' => 297000,
            'discount_amount' => 0,
            'total_amount' => 297000,
            'currency' => 'IDR',
            'status' => SubscriptionInvoice::STATUS_UNPAID,
            'payment_link_url' => 'https://billing.test/prepay/'.$store->id,
            'payment_link_reference' => 'ps-prepay-'.$store->id,
            'payment_provider' => 'xendit',
            'provider_payload_json' => ['session_id' => 'ps-prepay-'.$store->id],
            'issued_at' => now()->addMinute(),
            'due_at' => now(),
        ]);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/stores/'.$store->id))
            ->assertOk()
            ->assertSee('Current unpaid invoice:')
            ->assertSee($recurringInvoice->invoice_number)
            ->assertSee('Check Xendit billing payment')
            ->assertSee('/platform/stores/'.$store->id.'/billing/invoices/'.$prepayInvoice->id.'/check-xendit', false);
    }

    public function test_platform_xendit_recovery_does_not_mark_invoice_paid_when_provider_is_unpaid(): void
    {
        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');

        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('billing-unpaid-store', 'billing-unpaid-store.localhost', User::factory()->create(['email' => 'billing-unpaid-owner@test.local']));
        $this->seedOperationalContext($store, $platformAdmin, billingStatus: StoreSubscription::STATUS_BLOCKED);

        $invoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('status', SubscriptionInvoice::STATUS_PAST_DUE)
            ->firstOrFail();

        $invoice->forceFill([
            'payment_link_reference' => 'ps-billing-unpaid-'.$invoice->id,
            'provider_payload_json' => [
                'session_id' => 'ps-billing-unpaid-'.$invoice->id,
            ],
        ])->save();

        Http::fake([
            'https://api.xendit.test/sessions/ps-billing-unpaid-'.$invoice->id => Http::response([
                'payment_session_id' => 'ps-billing-unpaid-'.$invoice->id,
                'status' => 'ACTIVE',
                'payment_request_id' => null,
            ]),
        ]);

        $this->actingAs($platformAdmin)
            ->from($this->centralUrl('/platform/stores/'.$store->id))
            ->post($this->centralUrl('/platform/stores/'.$store->id.'/billing/invoices/'.$invoice->id.'/check-xendit'))
            ->assertRedirect('/platform/stores/'.$store->id)
            ->assertSessionHasErrors('billing_recovery');

        $invoice->refresh();
        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertSame(SubscriptionInvoice::STATUS_PAST_DUE, $invoice->status);
        $this->assertNull($invoice->paid_at);
        $this->assertSame(StoreSubscription::STATUS_BLOCKED, $subscription->status);
    }

    public function test_platform_xendit_recovery_accepts_legacy_invoice_missing_provider_when_xendit_reference_exists(): void
    {
        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');

        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('billing-legacy-provider-store', 'billing-legacy-provider-store.localhost', User::factory()->create(['email' => 'billing-legacy-owner@test.local']));
        $this->seedOperationalContext($store, $platformAdmin, billingStatus: StoreSubscription::STATUS_BLOCKED);

        $invoice = SubscriptionInvoice::query()
            ->where('store_id', $store->id)
            ->where('status', SubscriptionInvoice::STATUS_PAST_DUE)
            ->firstOrFail();

        $invoice->forceFill([
            'payment_provider' => null,
            'payment_link_reference' => 'ps-billing-legacy-'.$invoice->id,
            'payment_link_url' => 'https://checkout.xendit.test/billing/legacy',
            'provider_payload_json' => [
                'session_id' => 'ps-billing-legacy-'.$invoice->id,
            ],
        ])->save();

        Http::fake([
            'https://api.xendit.test/sessions/ps-billing-legacy-'.$invoice->id => Http::response([
                'payment_session_id' => 'ps-billing-legacy-'.$invoice->id,
                'status' => 'COMPLETED',
                'payment_request_id' => 'pr-billing-legacy-'.$invoice->id,
                'updated' => '2026-04-23T10:15:00Z',
            ]),
            'https://api.xendit.test/v3/payment_requests/pr-billing-legacy-'.$invoice->id => Http::response([
                'payment_request_id' => 'pr-billing-legacy-'.$invoice->id,
                'status' => 'SUCCEEDED',
                'payment_id' => 'py-billing-legacy-'.$invoice->id,
                'updated' => '2026-04-23T10:16:00Z',
            ]),
        ]);

        $this->actingAs($platformAdmin)
            ->from($this->centralUrl('/platform/stores/'.$store->id))
            ->post($this->centralUrl('/platform/stores/'.$store->id.'/billing/invoices/'.$invoice->id.'/check-xendit'))
            ->assertRedirect('/platform/stores/'.$store->id)
            ->assertSessionHasNoErrors();

        $invoice->refresh();

        $this->assertSame(SubscriptionInvoice::STATUS_PAID, $invoice->status);
        $this->assertSame('pr-billing-legacy-'.$invoice->id, $invoice->payment_link_reference);
    }

    public function test_platform_admin_can_add_support_note_and_support_index_filters_by_store(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create(['email' => 'platform-notes@test.local']);
        $store = $this->createPublishedStore('note-store', 'note-store.localhost');
        $this->seedOperationalContext($store, $platformAdmin);

        $this->actingAs($platformAdmin)
            ->post($this->centralUrl('/platform/stores/'.$store->id.'/support-notes'), [
                'note_body' => 'Merchant asked for billing follow-up.',
                'tags' => 'billing, followup',
            ])
            ->assertRedirect('/platform/stores/'.$store->id)
            ->assertSessionHas('status', 'Support note added.');

        $this->assertDatabaseHas('store_support_notes', [
            'store_id' => $store->id,
            'platform_admin_user_id' => $platformAdmin->id,
            'body' => 'Merchant asked for billing follow-up.',
        ]);

        $this->assertDatabaseHas('platform_audit_logs', [
            'store_id' => $store->id,
            'actor_user_id' => $platformAdmin->id,
            'action' => 'platform.stores.support-notes.store',
        ]);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/support?search=note-store'))
            ->assertOk()
            ->assertSee('Support notes')
            ->assertSee('Merchant asked for billing follow-up.')
            ->assertSee($store->name);
    }

    public function test_platform_payment_kyc_review_queue_and_detail_show_local_kyc_plus_xendit_status(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $merchant = User::factory()->create();
        $store = $this->createPublishedStore('kyc-store', 'kyc-store.localhost', $merchant);
        $providerAccount = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true)['provider_account'];

        $providerAccount->forceFill([
            'provider_account_id' => 'subacct-'.$store->id,
            'provider_status' => PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION,
            'verification_status' => PaymentProviderAccount::VERIFICATION_PENDING_REVIEW,
            'business_name' => 'KYC Store',
            'business_email' => 'payments@kyc-store.test',
        ])->save();

        $profile = MerchantPaymentOnboardingProfile::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'business_name' => 'KYC Store',
            'business_email' => 'payments@kyc-store.test',
            'ktp_number' => '3174123412341234',
            'status' => PaymentProviderAccount::ONBOARDING_SUBMITTED,
            'submitted_at' => now()->subHour(),
        ]);

        MerchantPaymentOnboardingDocument::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'merchant_payment_onboarding_profile_id' => $profile->id,
            'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
            'storage_disk' => 'local',
            'storage_path' => 'merchant-payment-onboarding/'.$store->id.'/ktp_photo/photo.jpg',
            'status' => MerchantPaymentOnboardingDocument::STATUS_SUBMITTED,
            'uploaded_at' => now()->subHour(),
            'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_NOT_SUBMITTED,
        ]);

        MerchantPaymentOnboardingDocument::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'merchant_payment_onboarding_profile_id' => $profile->id,
            'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO,
            'storage_disk' => 'local',
            'storage_path' => 'merchant-payment-onboarding/'.$store->id.'/ktp_selfie_photo/selfie.jpg',
            'status' => MerchantPaymentOnboardingDocument::STATUS_SUBMITTED,
            'uploaded_at' => now()->subHour(),
            'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_NOT_SUBMITTED,
        ]);

        $review = MerchantPaymentPlatformReview::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'merchant_payment_onboarding_profile_id' => $profile->id,
            'status' => MerchantPaymentPlatformReview::STATUS_PENDING,
            'submitted_at' => now()->subHour(),
        ]);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/payment-kyc-reviews'))
            ->assertOk()
            ->assertSee('Payment KYC review queue')
            ->assertSee($store->name)
            ->assertSee('KYC Store')
            ->assertSee('payments@kyc-store.test')
            ->assertSee('subacct-'.$store->id)
            ->assertSee('Pending');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/payment-kyc-reviews/'.$review->id))
            ->assertOk()
            ->assertSee('Merchant submission')
            ->assertSee('Xendit status')
            ->assertSee('No KTP')
            ->assertSee('3174123412341234')
            ->assertSee('Foto KTP')
            ->assertSee('Foto KTP dengan selfie')
            ->assertSee('Approve')
            ->assertSee('Reject');
    }

    public function test_platform_payment_kyc_review_requires_live_xendit_for_approval_and_rejection_note_for_reject(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $merchant = User::factory()->create();
        $store = $this->createPublishedStore('approve-kyc-store', 'approve-kyc-store.localhost', $merchant);
        $providerAccount = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true)['provider_account'];
        $profile = MerchantPaymentOnboardingProfile::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'business_name' => 'Approve KYC Store',
            'business_email' => 'payments@approve-kyc-store.test',
            'ktp_number' => '3174123412349999',
            'status' => PaymentProviderAccount::ONBOARDING_SUBMITTED,
            'submitted_at' => now()->subHour(),
        ]);
        $review = MerchantPaymentPlatformReview::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'merchant_payment_onboarding_profile_id' => $profile->id,
            'status' => MerchantPaymentPlatformReview::STATUS_PENDING,
            'submitted_at' => now()->subHour(),
        ]);

        $this->actingAs($platformAdmin)
            ->from($this->centralUrl('/platform/payment-kyc-reviews/'.$review->id))
            ->post($this->centralUrl('/platform/payment-kyc-reviews/'.$review->id.'/approve'))
            ->assertRedirect('/platform/payment-kyc-reviews/'.$review->id)
            ->assertSessionHasErrors('review');

        $this->actingAs($platformAdmin)
            ->from($this->centralUrl('/platform/payment-kyc-reviews/'.$review->id))
            ->post($this->centralUrl('/platform/payment-kyc-reviews/'.$review->id.'/reject'), [
                'rejection_note' => '',
            ])
            ->assertRedirect('/platform/payment-kyc-reviews/'.$review->id)
            ->assertSessionHasErrors('rejection_note');

        $providerAccount->forceFill([
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'provider_account_id' => 'subacct-'.$store->id,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'payments_enabled' => false,
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
        ])->save();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/payment-kyc-reviews/'.$review->id))
            ->assertOk()
            ->assertSee('Xendit account is registered.');

        $this->actingAs($platformAdmin)
            ->post($this->centralUrl('/platform/payment-kyc-reviews/'.$review->id.'/approve'))
            ->assertRedirect('/platform/payment-kyc-reviews/'.$review->id)
            ->assertSessionHas('status', 'Payment KYC approved.');

        $this->assertDatabaseHas('merchant_payment_platform_reviews', [
            'id' => $review->id,
            'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
            'reviewed_by_user_id' => $platformAdmin->id,
        ]);
    }

    public function test_platform_payment_kyc_review_approval_activates_registered_owned_xendit_account_while_checkout_readiness_stays_separate(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $merchant = User::factory()->create();
        $store = $this->createPublishedStore('registered-kyc-store', 'registered-kyc-store.localhost', $merchant);
        $providerAccount = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true)['provider_account'];
        $profile = MerchantPaymentOnboardingProfile::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'business_name' => 'Registered KYC Store',
            'business_email' => 'payments@registered-kyc-store.test',
            'ktp_number' => '3174123412348888',
            'status' => PaymentProviderAccount::ONBOARDING_SUBMITTED,
            'submitted_at' => now()->subHour(),
        ]);
        $review = MerchantPaymentPlatformReview::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'merchant_payment_onboarding_profile_id' => $profile->id,
            'status' => MerchantPaymentPlatformReview::STATUS_PENDING,
            'submitted_at' => now()->subHour(),
        ]);

        $providerAccount->forceFill([
            'status' => PaymentProviderAccount::STATUS_PENDING_REVIEW,
            'provider_account_id' => 'subacct-registered-'.$store->id,
            'provider_status' => PaymentProviderAccount::PROVIDER_REGISTERED,
            'verification_status' => PaymentProviderAccount::VERIFICATION_SUBMITTED,
            'payments_enabled' => false,
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
        ])->save();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/payment-kyc-reviews/'.$review->id))
            ->assertOk()
            ->assertSee('Xendit account is registered.');

        $this->actingAs($platformAdmin)
            ->post($this->centralUrl('/platform/payment-kyc-reviews/'.$review->id.'/approve'))
            ->assertRedirect('/platform/payment-kyc-reviews/'.$review->id)
            ->assertSessionHas('status', 'Payment KYC approved.');

        $this->assertDatabaseHas('merchant_payment_platform_reviews', [
            'id' => $review->id,
            'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
            'reviewed_by_user_id' => $platformAdmin->id,
        ]);

        $providerAccount->refresh();
        $this->assertSame(PaymentProviderAccount::STATUS_ACTIVE, $providerAccount->status);
        $this->assertSame(PaymentProviderAccount::ONBOARDING_COMPLETED, $providerAccount->onboarding_status);
        $this->assertSame(PaymentProviderAccount::PROVIDER_REGISTERED, $providerAccount->provider_status);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_VERIFIED, $providerAccount->verification_status);
        $this->assertTrue($providerAccount->isPaymentsEnabled());

        $this->assertFalse(app(StorePaymentReadinessService::class)->evaluate($store)['overall_ready']);
    }

    public function test_audit_logs_page_distinguishes_merchant_and_platform_entries_and_filters_by_store(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create(['email' => 'platform-audit@test.local']);
        $merchantActor = User::factory()->create(['email' => 'merchant-audit@test.local']);
        $store = $this->createPublishedStore('audit-store', 'audit-store.localhost', $merchantActor);
        $otherStore = $this->createPublishedStore('other-audit-store', 'other-audit-store.localhost');
        $this->seedOperationalContext($store, $platformAdmin);
        $this->seedOperationalContext($otherStore, $platformAdmin);

        MerchantAuditLog::query()->create([
            'store_id' => $store->id,
            'actor_user_id' => $merchantActor->id,
            'action' => 'admin.orders.retry-payment',
            'entity_type' => 'Order',
            'entity_id' => '101',
            'route_name' => 'admin.orders.retry-payment',
            'method' => 'POST',
            'details_json' => ['path' => 'admin/orders/101/retry-payment'],
            'created_at' => now()->subMinute(),
            'updated_at' => now()->subMinute(),
        ]);

        PlatformAuditLog::query()->create([
            'store_id' => $store->id,
            'actor_user_id' => $platformAdmin->id,
            'action' => 'platform.stores.support-notes.store',
            'entity_type' => 'Store',
            'entity_id' => (string) $store->id,
            'route_name' => 'platform.stores.support-notes.store',
            'method' => 'POST',
            'details_json' => ['path' => 'platform/stores/'.$store->id.'/support-notes'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        PlatformAuditLog::query()->create([
            'store_id' => $otherStore->id,
            'actor_user_id' => $platformAdmin->id,
            'action' => 'platform.payout-requests.refresh',
            'entity_type' => 'PayoutRequest',
            'entity_id' => '55',
            'route_name' => 'platform.payout-requests.refresh',
            'method' => 'POST',
            'details_json' => ['path' => 'platform/payout-requests/55/refresh'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/audit?store='.$store->id))
            ->assertOk()
            ->assertSee('Audit logs')
            ->assertSee('Merchant')
            ->assertSee('Platform')
            ->assertSee('admin.orders.retry-payment')
            ->assertSee('platform.stores.support-notes.store')
            ->assertDontSee('platform.payout-requests.refresh');
    }

    private function createPublishedStore(string $handle, string $hostname, ?User $owner = null): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $handle)),
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => $handle.'@store.test',
            'contact_phone' => '08123456789',
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        if ($owner instanceof User) {
            StoreUser::query()->create([
                'store_id' => $store->id,
                'user_id' => $owner->id,
                'role' => StoreUser::ROLE_ADMIN,
                'permissions_json' => null,
            ]);
        }

        return $store;
    }

    private function seedOperationalContext(
        Store $store,
        User $platformAdmin,
        string $billingStatus = StoreSubscription::STATUS_ACTIVE,
        bool $shippingReady = true,
        bool $notificationFailures = false,
        bool $billingOverrideActive = false,
    ): void {
        PaymentProviderAccount::query()->create([
            'store_id' => $store->id,
            'provider_code' => 'xendit',
            'provider_account_id' => 'subacct-'.$store->id,
            'provider_account_type' => PaymentProviderAccount::ACCOUNT_TYPE_OWNED,
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'business_name' => $store->name.' Payments',
            'business_email' => 'payments+'.$store->handle.'@shop.test',
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'capabilities_status' => PaymentProviderAccount::CAPABILITIES_ACTIVE,
            'payments_enabled' => true,
            'payouts_enabled' => true,
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
        ]);

        $plan = SubscriptionPlan::query()->create([
            'code' => 'basic_'.$store->id,
            'name' => 'Basic merchant',
            'billing_interval' => 'monthly',
            'currency' => 'IDR',
            'trial_days' => 7,
            'intro_duration_months' => 3,
            'intro_monthly_amount' => 10000,
            'standard_monthly_amount' => 99000,
            'prepay_3_discount_bps' => 0,
            'prepay_6_discount_bps' => 500,
            'prepay_12_discount_bps' => 1000,
            'is_active' => true,
        ]);

        app(SyncSubscriptionPlanPaymentMethodRatesService::class)->syncForPlan($plan);
        $this->seedReadySplitRulesForPlan($plan);

        $subscription = StoreSubscription::query()->create([
            'store_id' => $store->id,
            'subscription_plan_id' => $plan->id,
            'status' => $billingStatus,
            'current_phase' => StoreSubscription::PHASE_STANDARD,
            'started_at' => now()->subMonths(5),
            'trial_ends_at' => now()->subMonths(5)->addDays(7),
            'intro_ends_at' => now()->subMonths(2),
            'current_period_starts_at' => now()->startOfMonth(),
            'current_period_ends_at' => now()->endOfMonth(),
            'next_invoice_at' => now()->addDays(3),
            'past_due_since' => $billingStatus === StoreSubscription::STATUS_ACTIVE ? null : now()->subDays(8),
            'past_due_days' => $billingStatus === StoreSubscription::STATUS_ACTIVE ? 0 : 8,
            'grace_ends_at' => $billingStatus === StoreSubscription::STATUS_ACTIVE ? null : now()->subDay(),
            'blocked_at' => $billingStatus === StoreSubscription::STATUS_BLOCKED ? now()->subDay() : null,
            'last_evaluated_at' => now(),
        ]);

        SubscriptionInvoice::query()->create([
            'store_id' => $store->id,
            'store_subscription_id' => $subscription->id,
            'invoice_number' => 'INV-'.$store->id,
            'invoice_kind' => SubscriptionInvoice::KIND_RECURRING,
            'phase_snapshot' => StoreSubscription::PHASE_STANDARD,
            'price_snapshot_json' => ['monthly_amount' => 99000],
            'billing_period_starts_at' => now()->startOfMonth(),
            'billing_period_ends_at' => now()->endOfMonth(),
            'subtotal_amount' => 99000,
            'discount_amount' => 0,
            'total_amount' => 99000,
            'currency' => 'IDR',
            'status' => $billingStatus === StoreSubscription::STATUS_ACTIVE ? SubscriptionInvoice::STATUS_UNPAID : SubscriptionInvoice::STATUS_PAST_DUE,
            'payment_link_url' => 'https://billing.test/invoices/'.$store->id,
            'payment_link_reference' => 'sub-invoice-'.$store->id,
            'payment_provider' => 'xendit',
            'issued_at' => now()->subDays(5),
            'due_at' => now()->subDay(),
        ]);

        if ($billingOverrideActive) {
            BillingOverride::query()->create([
                'store_id' => $store->id,
                'type' => BillingOverride::TYPE_CHECKOUT_ENABLE,
                'reason' => 'Temporary operator override.',
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addDay(),
                'created_by_platform_admin_id' => $platformAdmin->id,
                'is_active' => true,
            ]);
        }

        StoreShippingSetting::query()->create([
            'store_id' => $store->id,
            'domestic_shipping_enabled' => true,
            'origin_contact_name' => $shippingReady ? 'Warehouse' : null,
            'origin_phone' => $shippingReady ? '0811111111' : null,
            'origin_address_line_1' => $shippingReady ? 'Jl. Origin 1' : null,
            'origin_postal_code' => $shippingReady ? '40111' : null,
            'origin_province_id' => $shippingReady ? '11' : null,
            'origin_province_name' => $shippingReady ? 'Jawa Barat' : null,
            'origin_city_id' => $shippingReady ? '1101' : null,
            'origin_city_name' => $shippingReady ? 'Bandung' : null,
            'origin_district_id' => $shippingReady ? '110101' : null,
            'origin_district_name' => $shippingReady ? 'Coblong' : null,
            'origin_subdistrict_id' => $shippingReady ? '11010101' : null,
            'origin_subdistrict_name' => $shippingReady ? 'Dago' : null,
            'weight_unit' => 'g',
            'is_ready' => $shippingReady,
            'last_rate_test_succeeded_at' => $shippingReady ? now() : null,
        ]);

        StoreNotificationSetting::query()->create([
            'store_id' => $store->id,
            'customer_whatsapp_enabled' => true,
            'customer_email_enabled' => true,
            'merchant_whatsapp_enabled' => false,
            'merchant_email_enabled' => true,
        ]);

        $statuses = $notificationFailures
            ? [NotificationOutbox::STATUS_PENDING, NotificationOutbox::STATUS_SENT, NotificationOutbox::STATUS_FAILED]
            : [NotificationOutbox::STATUS_PENDING];

        foreach ($statuses as $index => $status) {
            NotificationOutbox::query()->create([
                'store_id' => $store->id,
                'event_key' => NotificationOutbox::EVENT_BILLING_INVOICE_CREATED,
                'audience' => NotificationOutbox::AUDIENCE_BILLING,
                'channel' => NotificationOutbox::CHANNEL_EMAIL,
                'language' => 'id',
                'recipient' => 'ops@'.$store->handle.'.test',
                'subject' => 'Billing notice',
                'body' => 'Billing notice body',
                'target_type' => Store::class,
                'target_id' => $store->id,
                'dedupe_key' => $store->id.'-'.$status.'-'.$index,
                'payload_json' => ['store_id' => $store->id],
                'status' => $status,
                'queued_at' => now()->subMinutes(10 - $index),
                'attempt_count' => $status === NotificationOutbox::STATUS_FAILED ? 1 : 0,
                'sent_at' => $status === NotificationOutbox::STATUS_SENT ? now()->subMinutes(4) : null,
                'failed_at' => $status === NotificationOutbox::STATUS_FAILED ? now()->subMinutes(2) : null,
                'last_error' => $status === NotificationOutbox::STATUS_FAILED ? 'Provider timeout' : null,
            ]);
        }

        $this->createOrder($store, 'ORD-'.$store->id.'-1001');

        StoreSupportNote::query()->create([
            'store_id' => $store->id,
            'platform_admin_user_id' => $platformAdmin->id,
            'body' => 'Initial support note for '.$store->handle.'.',
            'tags_json' => ['billing'],
        ]);
    }

    private function createOrder(Store $store, string $orderNumber): Order
    {
        $customer = Customer::query()->firstOrCreate(
            [
                'store_id' => $store->id,
                'email' => 'customer@'.$store->handle.'.test',
            ],
            [
                'user_id' => null,
                'name' => 'Customer '.$store->handle,
                'phone_raw' => '081200000'.$store->id,
                'phone_normalized' => '6281200000'.$store->id,
                'password' => Hash::make('password123'),
                'whatsapp_opt_in' => true,
                'email_opt_in' => true,
            ],
        );

        return Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => $orderNumber,
            'customer_email_snapshot' => $customer->email,
            'customer_phone_snapshot' => $customer->phone_raw,
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'fulfillment_status' => 'unfulfilled',
            'items_subtotal_amount' => 45000,
            'discount_amount' => 0,
            'shipping_amount' => 10000,
            'total_amount' => 55000,
            'created_at' => Carbon::parse('2026-03-30 09:00:00'),
            'updated_at' => Carbon::parse('2026-03-30 09:00:00'),
        ]);
    }

    private function createPaidTransaction(
        Store $store,
        int $grossAmount,
        int $processorFeeAmount,
        string $paymentMethodCode = 'DANA',
        string $commissionPercent = '5.00',
    ): Transaction {
        $order = $this->createOrder($store, 'ORD-FIN-'.$store->id);
        $paymentIntent = PaymentIntent::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'customer_id' => $order->customer_id,
            'intent_number' => 'PI-FIN-'.$store->id,
            'status' => PaymentIntent::STATUS_PAID,
            'amount' => $grossAmount,
            'currency' => 'IDR',
            'paid_at' => now(),
            'metadata_json' => ['source' => 'platform_test_fixture'],
        ]);
        $providerAccount = PaymentProviderAccount::query()->where('store_id', $store->id)->firstOrFail();
        $paymentAttempt = PaymentAttempt::query()->create([
            'payment_intent_id' => $paymentIntent->id,
            'payment_provider_account_id' => $providerAccount->id,
            'attempt_number' => 1,
            'provider_code' => 'xendit',
            'payment_method_code' => $paymentMethodCode === 'QRIS'
                ? PaymentAttempt::METHOD_XENDIT_PAYMENT_REQUEST
                : PaymentAttempt::METHOD_XENDIT_PAYMENT_LINK,
            'provider_reference_id' => 'ps-platform-'.$store->id,
            'provider_payment_request_id' => 'pr-platform-'.$store->id,
            'status' => PaymentAttempt::STATUS_PAID,
            'requested_amount' => $grossAmount,
            'gross_paid_amount' => $grossAmount,
            'commission_percent' => number_format((float) $commissionPercent, 2, '.', ''),
            'xendit_channel_code' => $paymentMethodCode,
            'currency' => 'IDR',
            'paid_at' => now(),
        ]);
        $platformGrossFeeAmount = (int) floor($grossAmount * ((float) $commissionPercent / 100));
        $merchantEntitlementAmount = $grossAmount - $platformGrossFeeAmount;

        return Transaction::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'payment_intent_id' => $paymentIntent->id,
            'payment_attempt_id' => $paymentAttempt->id,
            'transaction_number' => 'TXN-FIN-'.$store->id,
            'provider_code' => 'xendit',
            'provider_reference_id' => 'pay-platform-'.$store->id,
            'provider_payment_request_id' => 'pr-platform-'.$store->id,
            'payment_method_code' => $paymentAttempt->payment_method_code,
            'gross_amount' => $grossAmount,
            'commission_percent' => number_format((float) $commissionPercent, 2, '.', ''),
            'merchant_entitlement_amount' => $merchantEntitlementAmount,
            'platform_gross_fee_amount' => $platformGrossFeeAmount,
            'processor_fee_amount' => $processorFeeAmount,
            'platform_net_revenue_amount' => $platformGrossFeeAmount - $processorFeeAmount,
            'provider_fee_amount' => $processorFeeAmount,
            'platform_fee_amount' => $platformGrossFeeAmount,
            'net_amount' => $merchantEntitlementAmount,
            'currency' => 'IDR',
            'fee_rule_version' => 1,
            'status' => Transaction::STATUS_PAID,
            'release_mode_snapshot' => 'delay_days',
            'release_delay_days_snapshot' => 7,
            'requires_manual_review_snapshot' => false,
            'release_status' => Transaction::RELEASE_PENDING,
            'expected_release_at' => now()->addDays(7),
            'released_to_available_at' => null,
            'paid_at' => now(),
            'settled_at' => now(),
            'metadata_json' => ['source' => 'platform_test_fixture'],
        ]);
    }

    private function seedReadySplitRulesForPlan(SubscriptionPlan $plan, ?array $ratesByMethod = null): void
    {
        $ratesByMethod ??= collect(config('services.xendit.owned_payment_method_codes'))
            ->mapWithKeys(fn (string $methodCode): array => [$methodCode => '5.00'])
            ->all();

        foreach ($ratesByMethod as $methodCode => $commissionPercent) {
            $normalizedPercent = number_format((float) $commissionPercent, 2, '.', '');

            $plan->paymentMethodRates()->updateOrCreate([
                'method_code' => (string) $methodCode,
            ], [
                'commission_percent' => $normalizedPercent,
            ]);

            XenditSplitRule::query()->updateOrCreate([
                'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
                'environment_key' => 'sandbox-master-account',
                'method_code' => (string) $methodCode,
                'commission_percent' => $normalizedPercent,
                'currency' => 'IDR',
                'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            ], [
                'provider_split_rule_id' => 'splitru_'.strtolower((string) $methodCode).'_'.str_replace('.', '', $normalizedPercent),
                'sync_status' => XenditSplitRule::STATUS_READY,
                'last_synced_at' => now(),
                'last_error_message' => null,
            ]);
        }
    }

    private function centralUrl(string $path): string
    {
        return 'http://localhost'.$path;
    }
}
