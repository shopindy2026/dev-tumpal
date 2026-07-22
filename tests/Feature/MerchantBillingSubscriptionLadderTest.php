<?php

namespace Tests\Feature;

use App\Filament\Pages\Billing;
use App\Filament\Pages\BillingInvoiceDetail;
use App\Filament\Pages\BillingInvoices;
use App\Filament\Pages\BillingPrepay;
use App\Models\BillingOverride;
use App\Models\PaymentProviderAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreSubscription;
use App\Models\StoreUser;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPrepayOrder;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Models\XenditSplitRule;
use App\Services\CreateSubscriptionPrepayOrderService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantBillingLifecycleService;
use App\Services\MerchantBillingService;
use App\Services\ProcessWebhookEventService;
use App\Services\StoreThemeService;
use App\Services\SubscriptionPlanPaymentMethodRateService;
use App\Services\XenditSplitRuleRegistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class MerchantBillingSubscriptionLadderTest extends TestCase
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

    public function test_billing_overview_renders_correct_current_phase_and_status(): void
    {
        $store = $this->createPublishedStore(createdAt: now()->subDays(16));
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->get('/admin/billing')
            ->assertOk()
            ->assertSee('Billing')
            ->assertSee('Kelola langganan, tagihan, dan pembayaran toko Anda.')
            ->assertSee('Back to Settings')
            ->assertSee('/admin/settings', false)
            ->assertSee('Refresh status')
            ->assertSee('Bantuan')
            ->assertSee('Bayar invoice')
            ->assertSee('Lihat invoice')
            ->assertSee('PAKET AKTIF')
            ->assertSee('PEMBAYARAN TERTUNDA')
            ->assertSee('Invoice tertunggak')
            ->assertSee('Berlaku hingga')
            ->assertSee('Jatuh tempo')
            ->assertSee('Riwayat paket')
            ->assertSee('Selesai')
            ->assertSee('Paket saat ini')
            ->assertSee('Mendatang')
            ->assertSee('Akan dimulai setelah Intro berakhir')
            ->assertSee('Riwayat invoice')
            ->assertSee('Invoice ID')
            ->assertSee('Tanggal')
            ->assertSee('Periode')
            ->assertSee('Jumlah')
            ->assertSee('Status')
            ->assertSee('Lihat semua invoice')
            ->assertSee('Langkah berikutnya')
            ->assertSee('Perbarui metode pembayaran')
            ->assertSee('Pantau pemakaian &amp; tagihan', false)
            ->assertSee('Butuh bantuan?')
            ->assertSee('Hubungi support')
            ->assertSee('Prepay options')
            ->assertSee('Bayar lebih awal untuk tetap hemat.')
            ->assertSee('3 bulan')
            ->assertSee('6 bulan')
            ->assertSee('12 bulan')
            ->assertSee('Populer')
            ->assertSee('Pembayaran aman &amp; terenkripsi', false)
            ->assertSee('Trial')
            ->assertSee('Intro')
            ->assertSee('Standard')
            ->assertDontSee('Billing dinonaktifkan sementara karena invoice tertunggak.')
            ->assertDontSee('Bayar sekarang')
            ->assertDontSee('Paket langganan')
            ->assertDontSee('Tagihan saat ini')
            ->assertDontSee('Berlaku sampai')
            ->assertDontSee('Status billing')
            ->assertDontSee('Billing status summary')
            ->assertDontSee('Current subscription ladder')
            ->assertDontSee('Outstanding invoice')
            ->assertDontSee('Invoice history preview')
            ->assertDontSee('Support and next steps')
            ->assertDontSee('Subscriptions')
            ->assertDontSee('Current phase')
            ->assertDontSee('Pricing phase')
            ->assertDontSee('Checkout risk');
    }

    public function test_past_due_billing_banner_in_admin_shell_has_dismiss_button(): void
    {
        $store = $this->createPublishedStore(handle: 'past-due-banner', hostname: 'past-due-banner.localhost', createdAt: now()->subDays(8));
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->get('/admin/billing')
            ->assertOk()
            ->assertSee(__('Past due, still in grace'))
            ->assertSee(__('Dismiss banner'));
    }

    public function test_dismissed_billing_banner_stays_hidden_for_current_session(): void
    {
        $store = $this->createPublishedStore(handle: 'past-due-dismiss', hostname: 'past-due-dismiss.localhost', createdAt: now()->subDays(8));
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->post('/admin/banners/dismiss', [
                'banner' => 'billing',
            ])
            ->assertRedirect();

        $this->actingAs($merchant)
            ->get('/admin/billing')
            ->assertOk()
            ->assertDontSee(__('Past due, still in grace'));
    }

    public function test_trial_intro_and_standard_ladder_transitions_are_represented_correctly(): void
    {
        $store = $this->createPublishedStore(createdAt: now()->subDay());
        $billing = app(MerchantBillingService::class);

        $trialSummary = $billing->summary($store->fresh());
        $this->assertSame(StoreSubscription::PHASE_TRIAL, data_get($trialSummary, 'phase.key'));

        $this->travelTo($store->created_at->copy()->addDays(8));
        $introSummary = $billing->summary($store->fresh());
        $this->assertSame(StoreSubscription::PHASE_INTRO, data_get($introSummary, 'phase.key'));

        $this->travelTo($store->created_at->copy()->addMonths(4)->addDays(2));
        $standardSummary = $billing->summary($store->fresh());
        $this->assertSame(StoreSubscription::PHASE_STANDARD, data_get($standardSummary, 'phase.key'));

        $this->travelBack();
    }

    public function test_invoice_list_and_detail_render_correctly(): void
    {
        $store = $this->createPublishedStore(handle: 'invoice-store', hostname: 'invoice-store.localhost', createdAt: now()->subDays(8));
        $merchant = $this->createMerchantAdmin($store);
        $invoice = $this->syncBillingAndGetOutstandingInvoice($store);

        $this->actingAs($merchant)
            ->get('/admin/billing/invoices')
            ->assertOk()
            ->assertSee('Billing invoices')
            ->assertSee('Review your subscription invoices and payment status.')
            ->assertSee('Back to billing')
            ->assertSee($invoice->invoice_number);

        $this->actingAs($merchant)
            ->get('/admin/billing/invoices/'.$invoice->id)
            ->assertOk()
            ->assertSee('Invoice '.$invoice->invoice_number)
            ->assertSee('Tinjau rincian tagihan dan status pembayaran.')
            ->assertSee('Kembali ke invoice')
            ->assertSee('Tertunggak')
            ->assertSee('Total tagihan')
            ->assertSee('Bayar invoice')
            ->assertSee('Ringkasan billing')
            ->assertSee('Detail invoice')
            ->assertSee('Periode tagihan')
            ->assertSee('Rincian jumlah')
            ->assertSee('Status pembayaran')
            ->assertDontSee('Keep the invoice number')
            ->assertDontSee('Keep the commercial amount snapshot');
    }

    public function test_billing_prepay_page_renders_card_selection_and_expanded_details(): void
    {
        $store = $this->createPublishedStore(handle: 'prepay-page', hostname: 'prepay-page.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->get('/admin/billing/prepay?months=6')
            ->assertOk()
            ->assertSee('Prepay subscription')
            ->assertSee('Bayar lebih awal dan hemat untuk langganan Anda.')
            ->assertSee('Kembali ke billing')
            ->assertSee('Paket saat ini')
            ->assertSee('Prepay dimulai')
            ->assertSee('Invoice belum dibayar')
            ->assertSee('Pilih durasi prepay')
            ->assertSee('3 bulan')
            ->assertSee('6 bulan')
            ->assertSee('12 bulan')
            ->assertSee('Pilihan Anda')
            ->assertSee('Pilih paket')
            ->assertSee('wire:click="selectMonths(3)"', false)
            ->assertSee('Detail pilihan')
            ->assertSee('Harga awal')
            ->assertSee('Diskon')
            ->assertSee('Mulai')
            ->assertSee('Berakhir')
            ->assertSee('IDR 310,650')
            ->assertSee('Lanjutkan ke pembayaran')
            ->assertSee('Pembayaran aman dan terenkripsi')
            ->assertDontSee('Ringkasan prepay')
            ->assertDontSee('Show where the store sits')
            ->assertDontSee('Choose the locked 3, 6, or 12 month')
            ->assertDontSee('Show the exact months');

        Livewire::actingAs($merchant)
            ->test(BillingPrepay::class)
            ->assertSet('selectedMonths', 6)
            ->call('selectMonths', 12)
            ->assertSet('selectedMonths', 12)
            ->assertSee('Pilihan Anda')
            ->assertSee('IDR 828,900')
            ->assertSee('Mulai')
            ->assertSee('Berakhir');
    }

    public function test_billing_overview_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore(handle: 'billing-lock-store', hostname: 'billing-lock-store.localhost');
        $otherStore = $this->createPublishedStore(handle: 'billing-lock-other-store', hostname: 'billing-lock-other-store.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant);

        $component = Livewire::test(Billing::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('store', $otherStore);
    }

    public function test_billing_prepay_rejects_an_unsupported_livewire_selection(): void
    {
        $store = $this->createPublishedStore(handle: 'prepay-invalid', hostname: 'prepay-invalid.localhost');
        $merchant = $this->createMerchantAdmin($store);

        Livewire::actingAs($merchant)
            ->test(BillingPrepay::class)
            ->call('selectMonths', 4)
            ->assertStatus(422);
    }

    public function test_billing_invoice_list_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore(handle: 'billing-list-lock-store', hostname: 'billing-list-lock-store.localhost');
        $otherStore = $this->createPublishedStore(handle: 'billing-list-lock-other-store', hostname: 'billing-list-lock-other-store.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant);

        $component = Livewire::test(BillingInvoices::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('store', $otherStore);
    }

    public function test_billing_invoice_detail_record_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore(handle: 'billing-detail-lock-store', hostname: 'billing-detail-lock-store.localhost', createdAt: now()->subDays(8));
        $otherStore = $this->createPublishedStore(handle: 'billing-detail-lock-other-store', hostname: 'billing-detail-lock-other-store.localhost', createdAt: now()->subDays(8));
        $merchant = $this->createMerchantAdmin($store);
        $invoice = $this->syncBillingAndGetOutstandingInvoice($store);
        $otherInvoice = $this->syncBillingAndGetOutstandingInvoice($otherStore);

        $this->actingAs($merchant);

        $component = Livewire::test(BillingInvoiceDetail::class, [
            'invoice' => (string) $invoice->id,
        ]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('invoiceRecord', $otherInvoice);
    }

    public function test_billing_prepay_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore(handle: 'billing-prepay-lock-store', hostname: 'billing-prepay-lock-store.localhost');
        $otherStore = $this->createPublishedStore(handle: 'billing-prepay-lock-other-store', hostname: 'billing-prepay-lock-other-store.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant);

        $component = Livewire::test(BillingPrepay::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('store', $otherStore);
    }

    public function test_billing_detail_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createPublishedStore(handle: 'billing-detail-stale-store', hostname: 'billing-detail-stale-store.localhost', createdAt: now()->subDays(8));
        $merchant = $this->createMerchantAdmin($store);
        $invoice = $this->syncBillingAndGetOutstandingInvoice($store);

        $component = Livewire::actingAs($merchant)->test(BillingInvoiceDetail::class, [
            'invoice' => (string) $invoice->id,
        ]);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $merchant->id)
            ->delete();
        auth()->setUser($merchant->fresh());

        $method = new ReflectionMethod(BillingInvoiceDetail::class, 'getViewData');
        $method->setAccessible(true);

        $this->expectException(NotFoundHttpException::class);

        $method->invoke($component->instance());
    }

    public function test_unpaid_invoice_exposes_a_stable_payment_link(): void
    {
        $store = $this->createPublishedStore(handle: 'stable-link', hostname: 'stable-link.localhost', createdAt: now()->subDays(8));
        $merchant = $this->createMerchantAdmin($store);
        $invoice = $this->syncBillingAndGetOutstandingInvoice($store);

        $firstResponse = $this->actingAs($merchant)
            ->post('/admin/billing/invoices/'.$invoice->id.'/pay');

        $invoice->refresh();
        $firstLink = $invoice->payment_link_url;
        $firstReference = $invoice->payment_link_reference;

        $this->assertNotNull($firstLink);
        $this->assertNotNull($firstReference);
        $this->assertSame('local_fake', $invoice->payment_provider);
        $firstResponse->assertRedirect($firstLink);

        $secondResponse = $this->actingAs($merchant)
            ->post('/admin/billing/invoices/'.$invoice->id.'/pay');

        $invoice->refresh();

        $this->assertSame($firstLink, $invoice->payment_link_url);
        $this->assertSame($firstReference, $invoice->payment_link_reference);
        $secondResponse->assertRedirect($firstLink);
    }

    public function test_billing_invoice_payment_rejects_other_store_invoice_ids(): void
    {
        $store = $this->createPublishedStore(handle: 'billing-pay-store', hostname: 'billing-pay-store.localhost', createdAt: now()->subDays(8));
        $otherStore = $this->createPublishedStore(handle: 'billing-pay-other-store', hostname: 'billing-pay-other-store.localhost', createdAt: now()->subDays(8));
        $merchant = $this->createMerchantAdmin($store);
        $otherInvoice = $this->syncBillingAndGetOutstandingInvoice($otherStore);

        $this->actingAs($merchant)
            ->post('/admin/billing/invoices/'.$otherInvoice->id.'/pay')
            ->assertNotFound();

        $otherInvoice->refresh();

        $this->assertNull($otherInvoice->payment_link_url);
        $this->assertNull($otherInvoice->payment_link_reference);
    }

    public function test_subscription_invoice_payment_link_sends_required_xendit_customer_detail(): void
    {
        config()->set('payments.provider_mode', 'xendit');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::response([
                'payment_session_id' => 'ps-subscription-invoice-123',
                'payment_link_url' => 'https://checkout.xendit.test/billing/123',
            ]),
        ]);

        $store = $this->createPublishedStore(handle: 'xendit-billing-link', hostname: 'xendit-billing-link.localhost', createdAt: now()->subDays(8));
        $merchant = $this->createMerchantAdmin($store);
        $invoice = $this->syncBillingAndGetOutstandingInvoice($store);

        $this->actingAs($merchant)
            ->post('/admin/billing/invoices/'.$invoice->id.'/pay')
            ->assertRedirect('https://checkout.xendit.test/billing/123');

        $invoice->refresh();

        $this->assertSame('ps-subscription-invoice-123', $invoice->payment_link_reference);
        $this->assertSame('ps-subscription-invoice-123', data_get($invoice->provider_payload_json, 'session_id'));

        Http::assertSent(function ($request): bool {
            $payload = $request->data();

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/sessions'
                && data_get($payload, 'customer.type') === 'INDIVIDUAL'
                && data_get($payload, 'customer.reference_id') === 'merchant-store-'.$payload['metadata']['store_id'].'-invoice-'.$payload['metadata']['subscription_invoice_id']
                && data_get($payload, 'customer.individual_detail.given_names') === 'Tokoku'
                && data_get($payload, 'customer.individual_detail.surname') === 'Merchant'
                && collect(data_get($payload, 'metadata', []))->every(
                    static fn (mixed $value): bool => is_string($value)
                );
        });
    }

    public function test_subscription_invoice_payment_link_caps_xendit_session_expiry_to_provider_window(): void
    {
        config()->set('payments.provider_mode', 'xendit');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::response([
                'payment_session_id' => 'ps-subscription-expiry-123',
                'payment_link_url' => 'https://checkout.xendit.test/billing/expiry',
            ]),
        ]);

        $store = $this->createPublishedStore(handle: 'xendit-billing-expiry', hostname: 'xendit-billing-expiry.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $invoice = $this->syncBillingAndGetOutstandingInvoice($store);
        $invoice->forceFill([
            'due_at' => now()->addDays(45),
        ])->save();

        $this->actingAs($merchant)
            ->post('/admin/billing/invoices/'.$invoice->id.'/pay')
            ->assertRedirect('https://checkout.xendit.test/billing/expiry');

        Http::assertSent(function ($request): bool {
            $expiresAt = Carbon::parse((string) data_get($request->data(), 'expires_at'));

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/sessions'
                && $expiresAt->lessThanOrEqualTo(now()->addDays(30));
        });
    }

    public function test_prepay_3_6_and_12_month_options_use_correct_discount_math(): void
    {
        $store = $this->createPublishedStore(handle: 'prepay-store', hostname: 'prepay-store.localhost');
        $billing = app(MerchantBillingService::class);
        $subscription = app(MerchantBillingLifecycleService::class)->syncForStore($store);

        $threeMonths = $billing->prepayPreview($subscription, 3);
        $sixMonths = $billing->prepayPreview($subscription, 6);
        $twelveMonths = $billing->prepayPreview($subscription, 12);

        $this->assertSame(30000, $threeMonths['gross_amount']);
        $this->assertSame(0, $threeMonths['discount_amount']);
        $this->assertSame(30000, $threeMonths['net_amount']);

        $this->assertSame(327000, $sixMonths['gross_amount']);
        $this->assertSame(16350, $sixMonths['discount_amount']);
        $this->assertSame(310650, $sixMonths['net_amount']);

        $this->assertSame(921000, $twelveMonths['gross_amount']);
        $this->assertSame(92100, $twelveMonths['discount_amount']);
        $this->assertSame(828900, $twelveMonths['net_amount']);
    }

    public function test_due_soon_past_due_blocked_and_override_truth_are_reflected_correctly(): void
    {
        $billing = app(MerchantBillingService::class);

        $dueSoonStore = $this->createPublishedStore(handle: 'due-soon', hostname: 'due-soon.localhost', createdAt: now()->subDays(5));
        $pastDueStore = $this->createPublishedStore(handle: 'past-due', hostname: 'past-due.localhost', createdAt: now()->subDays(8));
        $blockedStore = $this->createPublishedStore(handle: 'blocked-billing', hostname: 'blocked-billing.localhost', createdAt: now()->subDays(20));

        $this->assertSame(__('Payment due soon'), data_get($billing->summary($dueSoonStore), 'banner.title'));
        $this->assertSame(__('Past due, still in grace'), data_get($billing->summary($pastDueStore), 'banner.title'));
        $this->assertSame(__('Checkout blocked'), data_get($billing->summary($blockedStore), 'banner.title'));

        BillingOverride::query()->create([
            'store_id' => $blockedStore->id,
            'type' => BillingOverride::TYPE_CHECKOUT_ENABLE,
            'reason' => 'Temporary manual grace for support review.',
            'starts_at' => now()->subHour(),
            'ends_at' => now()->addDay(),
            'created_by_platform_admin_id' => null,
            'is_active' => true,
        ]);

        $overrideSummary = $billing->summary($blockedStore->fresh());

        $this->assertSame(__('Billing override active'), data_get($overrideSummary, 'banner.title'));
        $this->assertFalse((bool) data_get($billing->checkoutState($blockedStore->fresh()), 'blocked'));
    }

    public function test_checkout_is_blocked_after_grace_when_billing_state_requires_it(): void
    {
        $store = $this->createPublishedStore(handle: 'blocked-checkout', hostname: 'blocked-checkout.localhost', createdAt: now()->subDays(20));
        $this->activateProviderForCheckout($store);
        $commissionPercent = app(SubscriptionPlanPaymentMethodRateService::class)->commissionPercentForStoreAndMethod($store, 'QRIS');

        XenditSplitRule::query()->create([
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => app(XenditSplitRuleRegistryService::class)->environmentKey(),
            'method_code' => 'QRIS',
            'commission_percent' => $commissionPercent,
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            'provider_split_rule_id' => 'splitru_qris_blocked_checkout',
            'sync_status' => XenditSplitRule::STATUS_READY,
            'last_synced_at' => now(),
            'last_error_message' => null,
        ]);

        [$product] = $this->createCheckoutProduct($store);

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

        $this->from($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
                'email' => 'blocked@example.com',
                'name' => 'Blocked Shopper',
                'phone' => '081234567890',
                'address_line1' => 'Jl. Example No. 1',
                'address_line2' => null,
                'payment_method_code' => 'QRIS',
                ...$this->checkoutShippingFields(),
            ])
            ->assertRedirect($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->assertSessionHasErrors([
                'checkout' => 'Checkout is temporarily unavailable for this store.',
            ]);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_subscription_invoice_payment_webhook_marks_invoice_paid_and_clears_billing_block(): void
    {
        config()->set('payments.provider_mode', 'xendit');

        $store = $this->createPublishedStore(handle: 'webhook-billing', hostname: 'webhook-billing.localhost', createdAt: now()->subDays(8));
        $invoice = $this->syncBillingAndGetOutstandingInvoice($store);
        $sessionId = 'ps-billing-'.$invoice->id;
        $paymentRequestId = 'billing-request-'.$invoice->id;

        $invoice->forceFill([
            'payment_provider' => 'xendit',
            'payment_link_reference' => $sessionId,
            'payment_link_url' => 'https://checkout.xendit.test/billing/'.$invoice->id,
            'provider_payload_json' => [
                'session_id' => $sessionId,
                'payment_request_id' => null,
                'request_payload' => [
                    'reference_id' => 'subscription-invoice-'.$invoice->id,
                ],
            ],
        ])->save();

        $request = Request::create('/webhooks/payments/xendit', 'POST', [
            'event' => 'payment_session.completed',
            'business_id' => 'xendit-platform-business',
            'created' => now()->toIso8601String(),
            'data' => [
                'status' => 'COMPLETED',
                'payment_session_id' => $sessionId,
                'payment_request_id' => $paymentRequestId,
                'reference_id' => 'subscription-invoice-'.$invoice->id,
                'amount' => (int) $invoice->total_amount,
                'updated' => now()->toIso8601String(),
            ],
        ]);

        $service = app(ProcessWebhookEventService::class);
        Queue::fake();
        $event = $service->receive('xendit', $request);
        $service->process($event);

        $invoice->refresh();
        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertSame(SubscriptionInvoice::STATUS_PAID, $invoice->status);
        $this->assertNotNull($invoice->paid_at);
        $this->assertSame($paymentRequestId, $invoice->payment_link_reference);
        $this->assertSame(StoreSubscription::STATUS_ACTIVE, $subscription->status);
        $this->assertFalse((bool) data_get(app(MerchantBillingService::class)->checkoutState($store->fresh()), 'blocked'));
    }

    public function test_subscription_invoice_webhook_rejects_amount_only_payload_mismatch(): void
    {
        config()->set('payments.provider_mode', 'xendit');

        $store = $this->createPublishedStore(handle: 'webhook-billing-mismatch', hostname: 'webhook-billing-mismatch.localhost', createdAt: now()->subDays(8));
        $invoice = $this->syncBillingAndGetOutstandingInvoice($store);
        $sessionId = 'ps-billing-mismatch-'.$invoice->id;

        $invoice->forceFill([
            'payment_provider' => 'xendit',
            'payment_link_reference' => $sessionId,
            'payment_link_url' => 'https://checkout.xendit.test/billing/mismatch/'.$invoice->id,
            'provider_payload_json' => [
                'session_id' => $sessionId,
                'request_payload' => [
                    'reference_id' => 'subscription-invoice-'.$invoice->id,
                ],
            ],
        ])->save();

        $request = Request::create('/webhooks/payments/xendit', 'POST', [
            'event' => 'payment_session.completed',
            'business_id' => 'xendit-platform-business',
            'created' => now()->toIso8601String(),
            'data' => [
                'status' => 'COMPLETED',
                'payment_session_id' => $sessionId,
                'payment_request_id' => 'pr-billing-mismatch-'.$invoice->id,
                'reference_id' => 'subscription-invoice-'.$invoice->id,
                'amount' => (int) $invoice->total_amount - 1,
                'updated' => now()->toIso8601String(),
            ],
        ]);

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_type' => 'payment.paid',
            'event_key' => 'evt-billing-mismatch-'.$invoice->id,
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => $request->all(),
            'received_at' => now(),
        ]);

        try {
            app(ProcessWebhookEventService::class)->process($event);
            $this->fail('Mismatched amount-only subscription invoice webhook was processed.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('payment amount did not match', $exception->getMessage());
        }

        $this->assertNotSame(SubscriptionInvoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertSame(WebhookEvent::STATUS_FAILED, $event->fresh()->status);
    }

    public function test_billing_invoice_detail_auto_recovers_paid_xendit_invoice_status(): void
    {
        config()->set('payments.provider_mode', 'xendit');

        $store = $this->createPublishedStore(handle: 'merchant-auto-recovery', hostname: 'merchant-auto-recovery.localhost', createdAt: now()->subDays(8));
        $merchant = $this->createMerchantAdmin($store);
        $invoice = $this->syncBillingAndGetOutstandingInvoice($store);

        $invoice->forceFill([
            'payment_provider' => 'xendit',
            'payment_link_reference' => 'ps-merchant-auto-recovery-'.$invoice->id,
            'payment_link_url' => 'https://checkout.xendit.test/billing/merchant-auto-recovery',
            'provider_payload_json' => [
                'session_id' => 'ps-merchant-auto-recovery-'.$invoice->id,
            ],
        ])->save();

        Http::fake([
            'https://api.xendit.test/sessions/ps-merchant-auto-recovery-'.$invoice->id => Http::response([
                'payment_session_id' => 'ps-merchant-auto-recovery-'.$invoice->id,
                'reference_id' => 'subscription-invoice-'.$invoice->id,
                'status' => 'COMPLETED',
                'payment_request_id' => 'pr-merchant-auto-recovery-'.$invoice->id,
                'updated' => '2026-04-23T10:15:00Z',
            ]),
            'https://api.xendit.test/v3/payment_requests/pr-merchant-auto-recovery-'.$invoice->id => Http::response([
                'payment_request_id' => 'pr-merchant-auto-recovery-'.$invoice->id,
                'reference_id' => 'subscription-invoice-'.$invoice->id,
                'status' => 'SUCCEEDED',
                'request_amount' => (int) $invoice->total_amount,
                'updated' => '2026-04-23T10:16:00Z',
            ]),
        ]);

        $this->actingAs($merchant)
            ->get('/admin/billing/invoices/'.$invoice->id)
            ->assertOk()
            ->assertSee('Dibayar')
            ->assertSee('Pembayaran selesai')
            ->assertDontSee('Bayar invoice');

        $invoice->refresh();

        $this->assertSame(SubscriptionInvoice::STATUS_PAID, $invoice->status);
        $this->assertSame('pr-merchant-auto-recovery-'.$invoice->id, $invoice->payment_link_reference);
        $this->assertTrue(data_get($invoice->provider_payload_json, 'payment_finalize_payload.provider_payload.automatic_recovery'));
        $this->assertSame('merchant_invoice_detail_xendit_status', data_get($invoice->provider_payload_json, 'payment_finalize_payload.provider_payload.source'));
    }

    public function test_billing_invoice_detail_throttles_unpaid_xendit_auto_recovery_checks(): void
    {
        config()->set('payments.provider_mode', 'xendit');

        $store = $this->createPublishedStore(handle: 'merchant-auto-recovery-throttle', hostname: 'merchant-auto-recovery-throttle.localhost', createdAt: now()->subDays(8));
        $merchant = $this->createMerchantAdmin($store);
        $invoice = $this->syncBillingAndGetOutstandingInvoice($store);
        $sessionLookupCount = 0;

        $invoice->forceFill([
            'payment_provider' => 'xendit',
            'payment_link_reference' => 'ps-merchant-auto-recovery-throttle-'.$invoice->id,
            'payment_link_url' => 'https://checkout.xendit.test/billing/merchant-auto-recovery-throttle',
            'provider_payload_json' => [
                'session_id' => 'ps-merchant-auto-recovery-throttle-'.$invoice->id,
            ],
        ])->save();

        Http::fake(function () use (&$sessionLookupCount, $invoice) {
            $sessionLookupCount++;

            return Http::response([
                'payment_session_id' => 'ps-merchant-auto-recovery-throttle-'.$invoice->id,
                'reference_id' => 'subscription-invoice-'.$invoice->id,
                'status' => 'ACTIVE',
                'request_amount' => (int) $invoice->total_amount,
                'updated' => '2026-04-23T10:15:00Z',
            ]);
        });

        $this->actingAs($merchant)
            ->get('/admin/billing/invoices/'.$invoice->id)
            ->assertOk();

        $this->actingAs($merchant)
            ->get('/admin/billing/invoices/'.$invoice->id)
            ->assertOk();

        $this->assertNotSame(SubscriptionInvoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertSame(1, $sessionLookupCount);
    }

    public function test_subscription_prepay_payment_webhook_can_resolve_by_metadata_and_extend_coverage(): void
    {
        config()->set('payments.provider_mode', 'xendit');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::response([
                'payment_session_id' => 'ps-prepay-metadata-webhook',
                'payment_link_url' => 'https://checkout.xendit.test/billing/prepay',
            ]),
        ]);

        $store = $this->createPublishedStore(handle: 'prepay-webhook', hostname: 'prepay-webhook.localhost');
        $invoice = app(CreateSubscriptionPrepayOrderService::class)->create($store, 3);
        $prepayOrder = $invoice->prepayOrder()->firstOrFail();

        $request = Request::create('/webhooks/payments/xendit', 'POST', [
            'event' => 'payment.capture',
            'business_id' => 'xendit-platform-business',
            'created' => now()->toIso8601String(),
            'data' => [
                'status' => 'SUCCEEDED',
                'payment_request_id' => 'pr-prepay-metadata-webhook',
                'payment_id' => 'py-prepay-metadata-webhook',
                'request_amount' => (int) $invoice->total_amount,
                'updated' => now()->toIso8601String(),
                'metadata' => [
                    'store_id' => (string) $store->id,
                    'subscription_invoice_id' => (string) $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                ],
            ],
        ]);

        $service = app(ProcessWebhookEventService::class);
        $event = $service->receive('xendit', $request);
        $service->process($event);

        $invoice->refresh();
        $prepayOrder->refresh();
        $subscription = $store->fresh()->subscription()->firstOrFail();

        $this->assertSame(SubscriptionInvoice::STATUS_PAID, $invoice->status);
        $this->assertSame(SubscriptionPrepayOrder::STATUS_PAID, $prepayOrder->status);
        $this->assertNotNull($prepayOrder->paid_at);
        $this->assertSame('pr-prepay-metadata-webhook', $invoice->payment_link_reference);
        $this->assertTrue($subscription->prepaid_through_period_end->equalTo($prepayOrder->covers_until_period));
        $this->assertSame(StoreSubscription::STATUS_ACTIVE, $subscription->status);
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

    private function createMerchantAdmin(Store $store): User
    {
        $user = User::factory()->create([
            'email' => $store->handle.'-merchant@example.com',
            'password' => 'merchant-pass',
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        return $user;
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

    private function syncBillingAndGetOutstandingInvoice(Store $store): SubscriptionInvoice
    {
        $subscription = app(MerchantBillingLifecycleService::class)->syncForStore($store->fresh());

        return SubscriptionInvoice::query()
            ->where('store_subscription_id', $subscription->id)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->orderBy('due_at')
            ->firstOrFail();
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
