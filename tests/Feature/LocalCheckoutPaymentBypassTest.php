<?php

namespace Tests\Feature;

use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentProviderAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\XenditSplitRule;
use App\Services\CreateSubAccountService;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StoreThemeService;
use App\Services\SubscriptionPlanPaymentMethodRateService;
use App\Services\XenditSplitRuleRegistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class LocalCheckoutPaymentBypassTest extends TestCase
{
    use InteractsWithShippingCheckout;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('payments.checkout_payment_readiness_bypass', false);
        config()->set('payments.provider_mode', 'xendit');

        $this->configureRajaOngkir();

        Http::fake(function (HttpRequest $request) {
            $payload = json_decode($request->body(), true) ?? [];
            $rajaOngkirResponse = $this->fakeRajaOngkirResponse($request);

            if ($rajaOngkirResponse !== null) {
                return $rajaOngkirResponse;
            }

            return match (true) {
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/v2/accounts' => Http::response([
                    'id' => 'subacct-'.$payload['metadata']['store_id'],
                    'status' => 'ACTIVE',
                ], 200),
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/sessions' => Http::response([
                    'id' => 'sess-'.$payload['metadata']['payment_attempt_id'],
                    'status' => 'ACTIVE',
                    'payment_link_url' => 'https://checkout.xendit.test/sessions/'.$payload['metadata']['payment_attempt_id'],
                    'payment_request_id' => 'pr-'.$payload['metadata']['payment_attempt_id'],
                    'expires_at' => now()->addDay()->toIso8601String(),
                ], 200),
                default => Http::response([], 404),
            };
        });
    }

    public function test_checkout_is_blocked_when_payment_readiness_is_false_and_bypass_flag_is_off(): void
    {
        $store = $this->createPublishedStore('blocked-store', 'blocked-store.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $this->prepareStoreShipping($store);
        $this->seedReadySplitRulesForStore($store);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->from($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
                'email' => 'shopper@example.com',
                'name' => 'Blocked Shopper',
                'phone' => '081234567890',
                'address_line1' => 'Jl. Example No. 1',
                'address_line2' => null,
                'payment_method_code' => 'QRIS',
                ...$this->checkoutShippingFields(),
            ])
            ->assertRedirect($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->assertSessionHasErrors([
                'checkout' => 'Checkout is temporarily unavailable while this store finishes payment setup.',
            ]);

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_checkout_is_allowed_in_testing_when_readiness_bypass_is_on(): void
    {
        config()->set('payments.checkout_payment_readiness_bypass', true);

        $store = $this->createPublishedStore('bypass-store', 'bypass-store.localhost');
        [$product, $variant] = $this->createCheckoutProduct($store);
        $this->prepareStoreShipping($store);
        $this->seedReadySplitRulesForStore($store);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertRedirect();

        $response = $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'shopper@example.com',
            'name' => 'Bypass Shopper',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Example No. 10',
            'address_line2' => 'Unit A',
            'payment_method_code' => 'QRIS',
            ...$this->checkoutShippingFields(),
        ]);

        $order = Order::query()->with('paymentIntent.paymentAttempts')->sole();
        $attempt = $order->latestVisiblePaymentAttempt();

        $response->assertRedirect('/orders/'.$order->order_number);
        $this->assertNotNull($order->paymentIntent);
        $this->assertNotNull($attempt);
        $this->assertSame('xendit', $attempt->provider_code);
        $this->assertSame('xendit_pending_setup', $attempt->payment_method_code);
        $this->assertSame(PaymentAttempt::STATUS_PENDING, $attempt->status);
        $this->assertSame(2, (int) $variant->fresh()->reserved_quantity);
        $this->assertNull($attempt->provider_checkout_url);
        $this->assertSame('provider_onboarding_deferred', $attempt->request_payload_json['mode'] ?? null);
        Http::assertNotSent(fn (HttpRequest $request): bool => str_starts_with($request->url(), 'https://api.xendit.test/'));
    }

    public function test_local_fake_payment_mode_skips_real_provider_call_and_creates_internal_payment_structure(): void
    {
        config()->set('payments.checkout_payment_readiness_bypass', true);
        config()->set('payments.provider_mode', 'local_fake');

        $store = $this->createPublishedStore('fake-mode-store', 'fake-mode-store.localhost');
        [$product, $variant] = $this->createCheckoutProduct($store);
        $this->prepareStoreShipping($store);
        $this->seedReadySplitRulesForStore($store);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'shopper@example.com',
            'name' => 'Fake Mode Shopper',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Example No. 11',
            'address_line2' => null,
            'payment_method_code' => 'QRIS',
            ...$this->checkoutShippingFields(),
        ])->assertRedirect();

        $order = Order::query()->with('paymentIntent.paymentAttempts')->sole();
        $attempt = $order->latestVisiblePaymentAttempt();

        $this->assertNotNull($order->paymentIntent);
        $this->assertNotNull($attempt);
        $this->assertSame('local_fake', $attempt->provider_code);
        $this->assertSame('local_fake_pending', $attempt->payment_method_code);
        $this->assertSame('local-fake-attempt-'.$attempt->id, $attempt->provider_reference_id);
        $this->assertSame('local-fake-request-'.$attempt->id, $attempt->provider_payment_request_id);
        $this->assertNull($attempt->provider_checkout_url);
        $this->assertSame('local_fake', $attempt->request_payload_json['mode'] ?? null);
        $this->assertTrue((bool) ($attempt->raw_response_json['local_fake'] ?? false));
        $this->assertSame(1, (int) $variant->fresh()->reserved_quantity);
        $this->assertSame(PaymentAttempt::STATUS_PENDING, $attempt->status);
        $this->assertDatabaseHas('payment_intents', [
            'id' => $order->paymentIntent->id,
            'order_id' => $order->id,
            'status' => 'payment_pending',
        ]);

        Http::assertNotSent(fn (HttpRequest $request): bool => str_starts_with($request->url(), 'https://api.xendit.test/'));
    }

    public function test_retry_in_local_fake_mode_uses_same_order_same_intent_and_new_attempt(): void
    {
        config()->set('payments.checkout_payment_readiness_bypass', true);
        config()->set('payments.provider_mode', 'local_fake');

        $store = $this->createPublishedStore('fake-retry-store', 'fake-retry-store.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $this->prepareStoreShipping($store);
        $this->seedReadySplitRulesForStore($store);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'shopper@example.com',
            'name' => 'Retry Shopper',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Example No. 12',
            'address_line2' => null,
            'payment_method_code' => 'QRIS',
            ...$this->checkoutShippingFields(),
        ])->assertRedirect();

        $order = Order::query()->with('paymentIntent.paymentAttempts')->sole();
        $firstIntentId = $order->paymentIntent?->id;
        $firstAttempt = $order->latestVisiblePaymentAttempt();

        $this->post($this->tenantUrl('/orders/'.$order->order_number.'/retry-payment', $this->primaryHostname($store)))
            ->assertRedirect('/orders/'.$order->order_number);

        $order->refresh();
        $order->load('paymentIntent.paymentAttempts');
        $latestAttempt = $order->latestVisiblePaymentAttempt();

        $this->assertSame($firstIntentId, $order->paymentIntent?->id);
        $this->assertCount(2, $order->paymentIntent?->paymentAttempts ?? []);
        $this->assertNotNull($firstAttempt);
        $this->assertNotNull($latestAttempt);
        $this->assertNotSame($firstAttempt->id, $latestAttempt->id);
        $this->assertSame('local_fake', $latestAttempt->provider_code);
        $this->assertSame(PaymentAttempt::STATUS_PENDING, $latestAttempt->status);

        $this->assertDatabaseHas('payment_attempts', [
            'id' => $firstAttempt->id,
            'status' => PaymentAttempt::STATUS_SUPERSEDED,
        ]);
    }

    public function test_default_provider_mode_still_uses_existing_xendit_payment_creation_path(): void
    {
        $store = $this->createPublishedStore('xendit-default-store', 'xendit-default-store.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $this->prepareStoreShipping($store);
        $this->seedReadySplitRulesForStore($store, ['DANA']);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'shopper@example.com',
            'name' => 'Xendit Shopper',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Example No. 13',
            'address_line2' => null,
            'payment_method_code' => 'DANA',
            ...$this->checkoutShippingFields(),
        ])->assertRedirect();

        $order = Order::query()->with('paymentIntent.paymentAttempts')->sole();
        $attempt = $order->latestVisiblePaymentAttempt();

        $this->assertNotNull($attempt);
        $this->assertSame('xendit', $attempt->provider_code);
        $this->assertSame('xendit_payment_link', $attempt->payment_method_code);
        $this->assertNotNull($attempt->provider_reference_id);
        $this->assertNotNull($attempt->provider_payment_request_id);
        $this->assertNotNull($attempt->provider_checkout_url);

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.xendit.test/sessions');
    }

    private function createPublishedStore(string $handle = 'tokoku', string $hostname = 'tokoku.localhost'): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $handle)),
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => 'support@'.$handle.'.test',
            'contact_phone' => '628123456789',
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

        app(StoreThemeService::class)->ensureForStore($store);
        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);

        return $store;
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
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 110000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'CHECKOUT-'.$store->id,
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => 110000,
            'stock_on_hand' => 10,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        return [$product, $variant];
    }

    private function activateProviderForCheckout(Store $store): PaymentProviderAccount
    {
        $providerAccount = app(CreateSubAccountService::class)->provisionForStore(
            $store,
            EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
        );

        $providerAccount->requirementRows()->delete();

        $providerAccount->forceFill([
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

        $profile = MerchantPaymentOnboardingProfile::query()->updateOrCreate(
            ['payment_provider_account_id' => $providerAccount->id],
            [
                'store_id' => $store->id,
                'business_name' => $store->name,
                'business_email' => $store->contact_email ?? 'payments@'.$store->handle.'.test',
                'ktp_number' => '3201010101010001',
                'status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            ],
        );

        MerchantPaymentPlatformReview::query()->updateOrCreate(
            ['payment_provider_account_id' => $providerAccount->id],
            [
                'store_id' => $store->id,
                'merchant_payment_onboarding_profile_id' => $profile->id,
                'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
                'submitted_at' => now(),
                'reviewed_at' => now(),
                'reviewed_by_user_id' => null,
                'rejection_note' => null,
            ],
        );

        return $providerAccount->fresh();
    }

    /**
     * @param  list<string>  $methodCodes
     */
    private function seedReadySplitRulesForStore(Store $store, array $methodCodes = ['QRIS']): void
    {
        app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);

        $registry = app(XenditSplitRuleRegistryService::class);

        foreach ($methodCodes as $methodCode) {
            $commissionPercent = app(SubscriptionPlanPaymentMethodRateService::class)
                ->commissionPercentForStoreAndMethod($store, $methodCode);

            XenditSplitRule::query()->updateOrCreate([
                'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
                'environment_key' => $registry->environmentKey(),
                'method_code' => $registry->configuredMethodCode($methodCode),
                'commission_percent' => $commissionPercent,
                'currency' => 'IDR',
                'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            ], [
                'provider_split_rule_id' => 'splitru_'.strtolower($methodCode).'_ready',
                'sync_status' => XenditSplitRule::STATUS_READY,
                'last_synced_at' => now(),
                'last_error_message' => null,
            ]);
        }
    }

    private function primaryHostname(Store $store): string
    {
        return (string) $store->domains()->where('is_primary', true)->value('hostname');
    }

    private function tenantUrl(string $path, string $hostname): string
    {
        return 'http://'.$hostname.$path;
    }
}
