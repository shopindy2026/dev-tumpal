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
use App\Models\StorefrontAnalyticsEvent;
use App\Models\XenditSplitRule;
use App\Services\CreateSubAccountService;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StorefrontOrderPaymentPresentationService;
use App\Services\StorefrontVisitorTrackingService;
use App\Services\StorePaymentMethodSettingService;
use App\Services\StoreThemeService;
use App\Services\SubscriptionPlanPaymentMethodRateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class StorefrontHybridPaymentFlowTest extends TestCase
{
    use InteractsWithShippingCheckout;
    use RefreshDatabase;

    public function test_checkout_captures_immutable_cost_and_anonymous_visitor_snapshots(): void
    {
        $store = $this->createPublishedStore();
        [$product, $variant] = $this->createCheckoutProduct($store);
        $variant->forceFill(['cost_price' => 55_000])->save();

        $order = $this->checkoutOrder($store, $product, requestOverrides: [
            'analytics_visitor_hash' => str_repeat('f', 64),
        ]);
        $item = $order->items()->firstOrFail();

        $this->assertSame(55_000, $item->unit_cost_amount_snapshot);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', (string) $order->analytics_visitor_hash_snapshot);
        $this->assertNotSame(str_repeat('f', 64), $order->analytics_visitor_hash_snapshot);
        $this->assertDatabaseHas('storefront_analytics_events', [
            'store_id' => $store->id,
            'event_type' => StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART,
            'subject_id' => $product->id,
        ]);
        $this->assertDatabaseHas('storefront_analytics_events', [
            'store_id' => $store->id,
            'event_type' => StorefrontVisitorTrackingService::EVENT_CHECKOUT_COMPLETED,
            'subject_id' => $order->id,
        ]);

        $variant->forceFill(['cost_price' => 99_000])->save();

        $this->assertSame(55_000, $item->fresh()->unit_cost_amount_snapshot);
    }

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.master_display_name', 'Shopindy Master');
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');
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
                    'payment_session_id' => 'ps-'.$payload['metadata']['payment_attempt_id'],
                    'id' => 'sess-'.$payload['metadata']['payment_attempt_id'],
                    'status' => 'ACTIVE',
                    'payment_link_url' => 'https://checkout.xendit.test/sessions/'.$payload['metadata']['payment_attempt_id'],
                    'payment_request_id' => 'pr-'.$payload['metadata']['payment_attempt_id'],
                    'expires_at' => now()->addDay()->toIso8601String(),
                ], 200),
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/v3/payment_requests' => Http::response([
                    'payment_request_id' => 'pr-'.$payload['metadata']['payment_attempt_id'],
                    'reference_id' => $payload['reference_id'] ?? null,
                    'status' => 'REQUIRES_ACTION',
                    'channel_code' => $payload['channel_code'] ?? null,
                    'capture_method' => $payload['capture_method'] ?? 'AUTOMATIC',
                    'channel_properties' => [
                        'expires_at' => data_get($payload, 'channel_properties.expires_at'),
                    ],
                    'actions' => ($payload['channel_code'] ?? null) === 'QRIS'
                        ? [[
                            'type' => 'PRESENT_TO_CUSTOMER',
                            'descriptor' => 'QR_STRING',
                            'value' => '00020101021226690016COM.NOBUBANK.WWW01189360050300000879140214555500000000000303UMI51440014ID.CO.QRIS.WWW0215ID20260000000010303UMI5204541153033605802ID5912TOKOKU STORE6007JAKARTA61051234562070703A0163041D3F',
                        ]]
                        : [[
                            'type' => 'PRESENT_TO_CUSTOMER',
                            'descriptor' => 'VIRTUAL_ACCOUNT_NUMBER',
                            'value' => '8808123412341234',
                        ]],
                ], 200),
                default => Http::response([], 404),
            };
        });
    }

    public function test_storefront_funnel_records_only_verified_server_outcomes(): void
    {
        $store = $this->createPublishedStore('funnel-store', 'funnel-store.localhost');
        [$product, $variant] = $this->createCheckoutProduct($store);
        $host = $this->primaryHostname($store);

        $this->get($this->tenantUrl('/checkout', $host))->assertOk();
        $this->assertDatabaseMissing('storefront_analytics_events', [
            'store_id' => $store->id,
            'event_type' => StorefrontVisitorTrackingService::EVENT_CHECKOUT_STARTED,
        ]);

        $this->withHeader('User-Agent', 'ShopindyBot/1.0')
            ->get($this->tenantUrl('/products/'.$product->slug, $host))
            ->assertOk();
        $this->assertDatabaseCount('storefront_analytics_events', 0);

        $this->withHeader('User-Agent', 'Mozilla/5.0')
            ->get($this->tenantUrl('/products/'.$product->slug, $host))
            ->assertOk();
        $this->assertDatabaseHas('storefront_analytics_events', [
            'store_id' => $store->id,
            'event_type' => StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED,
            'subject_id' => $product->id,
        ]);

        $variant->forceFill(['stock_on_hand' => 0])->save();
        $this->from($this->tenantUrl('/products/'.$product->slug, $host))
            ->post($this->tenantUrl('/cart/items', $host), ['product_id' => $product->id, 'quantity' => 1])
            ->assertSessionHasErrors('variant_id');
        $this->assertDatabaseMissing('storefront_analytics_events', [
            'store_id' => $store->id,
            'event_type' => StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART,
        ]);

        $variant->forceFill(['stock_on_hand' => 10])->save();
        $this->post($this->tenantUrl('/cart/items', $host), ['product_id' => $product->id, 'quantity' => 1])
            ->assertRedirect();
        $this->get($this->tenantUrl('/checkout', $host))->assertOk();

        $this->assertDatabaseHas('storefront_analytics_events', [
            'store_id' => $store->id,
            'event_type' => StorefrontVisitorTrackingService::EVENT_ADDED_TO_CART,
            'subject_id' => $product->id,
        ]);
        $this->assertDatabaseHas('storefront_analytics_events', [
            'store_id' => $store->id,
            'event_type' => StorefrontVisitorTrackingService::EVENT_CHECKOUT_STARTED,
        ]);
        $this->assertSame(3, StorefrontAnalyticsEvent::query()->where('store_id', $store->id)->count());
    }

    public function test_checkout_shows_only_enabled_exact_payment_methods_and_prefills_the_first_enabled_method(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $this->prepareStoreShipping($store);
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRulesForStore($store, ['QRIS', 'DANA']);

        app(StorePaymentMethodSettingService::class)->updateEnabledMethodCodes($store, ['QRIS', 'DANA']);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $response = $this->get($this->tenantUrl('/checkout', $this->primaryHostname($store)));

        $response
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'CheckoutShow')
                ->where('checkout.payment.selectedMethodCode', 'QRIS')
                ->where('checkout.payment.hasMethods', true))
            ->assertSee('QRIS')
            ->assertSee('DANA')
            ->assertDontSee('BCA Virtual Account')
            ->assertDontSee('BNI Virtual Account')
            ->assertDontSee('BRI Virtual Account')
            ->assertDontSee('BSI Virtual Account')
            ->assertDontSee('Mandiri Virtual Account')
            ->assertDontSee('Permata Virtual Account')
            ->assertDontSee('BRI Direct Debit')
            ->assertDontSee('ShopeePay');
    }

    public function test_checkout_hides_enabled_methods_without_ready_split_rules(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $this->prepareStoreShipping($store);
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRulesForStore($store, ['QRIS']);
        $this->seedSplitRuleForStore($store, 'DANA', XenditSplitRule::STATUS_SYNC_FAILED, null, 'provider exploded');

        app(StorePaymentMethodSettingService::class)->ensureForStore($store);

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
                ->where('checkout.payment.selectedMethodCode', 'QRIS')
                ->where('checkout.payment.hasMethods', true))
            ->assertSee('QRIS')
            ->assertDontSee('DANA')
            ->assertDontSee('BCA Virtual Account')
            ->assertDontSee('BNI Virtual Account');
    }

    public function test_checkout_rejects_missing_or_disabled_payment_method_code(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $this->prepareStoreShipping($store);
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRulesForStore($store, ['QRIS', 'DANA']);

        app(StorePaymentMethodSettingService::class)->updateEnabledMethodCodes($store, ['QRIS', 'DANA']);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $basePayload = [
            'email' => 'shopper@example.com',
            'name' => 'Shopper Example',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Merdeka No. 10',
            'address_line2' => 'Unit A',
            ...$this->checkoutShippingFields(),
        ];

        $this->from($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), $basePayload)
            ->assertRedirect($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->assertSessionHasErrors('payment_method_code');

        $this->from($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), array_merge($basePayload, [
                'payment_method_code' => 'BCA_VIRTUAL_ACCOUNT',
            ]))
            ->assertRedirect($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->assertSessionHasErrors('payment_method_code');
    }

    public function test_qris_order_page_renders_local_payment_instructions(): void
    {
        [$order] = $this->createOrderWithPresentationAttempt('QRIS', PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION, [
            'type' => 'qris',
            'descriptor' => 'QR_STRING',
            'value' => '00020101021226690016COM.NOBUBANK.WWW01189360050300000879140214555500000000000303UMI51440014ID.CO.QRIS.WWW0215ID20260000000010303UMI5204541153033605802ID5912TOKOKU STORE6007JAKARTA61051234562070703A0163041D3F',
            'expires_at' => now()->addHour()->toIso8601String(),
        ]);

        $this->get($this->tenantUrl('/orders/'.$order->order_number, $this->primaryHostname($order->store)))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'OrderStatus')
                ->where('order.orderNumber', $order->order_number)
                ->where('order.paymentPresentation.selected_channel_label', 'QRIS')
                ->where('order.paymentPresentation.instruction.type', 'qris'));
    }

    public function test_redirect_style_method_auto_redirects_only_once(): void
    {
        [$order] = $this->createOrderWithPresentationAttempt(
            'DANA',
            PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT,
            null,
            'https://checkout.xendit.test/dana-123',
        );

        $first = $this->get($this->tenantUrl('/orders/'.$order->order_number, $this->primaryHostname($order->store)));
        $first->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'OrderStatus')
                ->where('order.orderNumber', $order->order_number)
                ->where('order.paymentPresentation.page_mode', 'redirect_processing')
                ->where('order.paymentPresentation.redirect_url', 'https://checkout.xendit.test/dana-123'));

        $second = $this->get($this->tenantUrl('/orders/'.$order->order_number, $this->primaryHostname($order->store)));
        $second->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'OrderStatus')
                ->where('order.orderNumber', $order->order_number)
                ->where('order.latestVisiblePaymentAttempt.providerCheckoutUrl', 'https://checkout.xendit.test/dana-123'));
    }

    public function test_virtual_account_order_page_renders_copyable_local_payment_instructions(): void
    {
        [$order] = $this->createOrderWithPresentationAttempt('BNI_VIRTUAL_ACCOUNT', PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION, [
            'type' => 'virtual_account',
            'descriptor' => 'VIRTUAL_ACCOUNT_NUMBER',
            'value' => '8808123412341234',
            'expires_at' => now()->addHour()->toIso8601String(),
        ]);

        $this->get($this->tenantUrl('/orders/'.$order->order_number, $this->primaryHostname($order->store)))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'OrderStatus')
                ->where('order.orderNumber', $order->order_number)
                ->where('order.paymentPresentation.selected_channel_label', 'BNI Virtual Account')
                ->where('order.paymentPresentation.instruction.type', 'virtual_account')
                ->where('order.paymentPresentation.instruction.value', '8808123412341234'));
    }

    public function test_paid_local_instruction_order_page_falls_back_to_non_payable_status_view(): void
    {
        [$order] = $this->createOrderWithPresentationAttempt(
            'QRIS',
            PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION,
            [
                'type' => 'qris',
                'descriptor' => 'QR_STRING',
                'value' => '00020101021226690016COM.NOBUBANK.WWW01189360050300000879140214555500000000000303UMI51440014ID.CO.QRIS.WWW0215ID20260000000010303UMI5204541153033605802ID5912TOKOKU STORE6007JAKARTA61051234562070703A0163041D3F',
                'expires_at' => now()->addHour()->toIso8601String(),
            ],
            null,
            Order::PAYMENT_STATUS_PAID,
            PaymentAttempt::STATUS_PAID,
        );

        $this->get($this->tenantUrl('/orders/'.$order->order_number, $this->primaryHostname($order->store)))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'OrderStatus')
                ->where('order.orderNumber', $order->order_number)
                ->where('order.statusKey', 'paid')
                ->where('order.statusLabel', __('Paid'))
                ->where('order.paymentPresentation.page_mode', 'standard_status')
                ->where('order.paymentPresentation.instruction', null));
    }

    public function test_presentation_service_treats_legacy_pending_status_as_payable_for_redirect_methods(): void
    {
        [$order] = $this->createOrderWithPresentationAttempt(
            'DANA',
            PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT,
            null,
            'https://checkout.xendit.test/dana-123',
            Order::PAYMENT_STATUS_PENDING,
            PaymentAttempt::STATUS_PENDING,
        );

        $order->forceFill([
            'payment_status' => 'PENDING',
        ]);

        $attempt = $order->latestVisiblePaymentAttempt();
        $request = Request::create('/orders/'.$order->order_number, 'GET');
        $session = app('session')->driver();
        $session->start();
        $request->setLaravelSession($session);

        $presentation = app(StorefrontOrderPaymentPresentationService::class)->build($order, $attempt, $request);

        $this->assertSame('redirect_processing', $presentation['page_mode']);
    }

    private function createPublishedStore(string $handle = 'tokoku', string $hostname = 'tokoku.localhost'): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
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
            'description_html' => 'A clean tee for checkout testing.',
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

    private function tenantUrl(string $path, string $hostname): string
    {
        return 'https://'.$hostname.$path;
    }

    private function primaryHostname(Store $store): string
    {
        return (string) $store->domains()->where('is_primary', true)->value('hostname');
    }

    /**
     * @return array{0: Order, 1: PaymentAttempt}
     */
    private function createOrderWithPresentationAttempt(
        string $channelCode,
        string $instructionMode,
        ?array $instructionPayload,
        ?string $providerCheckoutUrl = null,
        string $orderPaymentStatus = Order::PAYMENT_STATUS_PENDING,
        string $attemptStatus = PaymentAttempt::STATUS_PENDING,
    ): array {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product, $channelCode === 'DANA' ? 'DANA' : 'QRIS');
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();

        $order->forceFill([
            'payment_status' => $orderPaymentStatus,
        ])->save();

        $attempt->forceFill([
            'xendit_channel_code' => $channelCode,
            'customer_instruction_mode' => $instructionMode,
            'customer_instruction_payload_json' => $instructionPayload,
            'provider_checkout_url' => $providerCheckoutUrl,
            'status' => $attemptStatus,
        ])->save();

        return [$order->fresh(), $attempt->fresh()];
    }

    private function checkoutOrder(
        Store $store,
        Product $product,
        string $paymentMethodCode = 'QRIS',
        array $requestOverrides = [],
    ): Order {
        $this->prepareStoreShipping($store);
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRulesForStore($store, [$paymentMethodCode]);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'checkout-'.$store->id.'@example.com',
            'name' => 'Checkout Shopper',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Example No. 1',
            'address_line2' => null,
            'payment_method_code' => $paymentMethodCode,
            ...$this->checkoutShippingFields(),
            ...$requestOverrides,
        ])->assertRedirect();

        return Order::query()->where('store_id', $store->id)->latest('id')->firstOrFail();
    }

    /**
     * @param  list<string>|null  $methodCodes
     */
    private function seedReadySplitRulesForStore(Store $store, ?array $methodCodes = null): void
    {
        $methodCodes ??= config('services.xendit.owned_payment_method_codes');

        foreach ($methodCodes as $methodCode) {
            $this->seedSplitRuleForStore(
                $store,
                $methodCode,
                XenditSplitRule::STATUS_READY,
                'splitru_'.strtolower($methodCode).'_ready',
            );
        }
    }

    private function seedSplitRuleForStore(
        Store $store,
        string $methodCode,
        string $syncStatus,
        ?string $providerSplitRuleId = null,
        ?string $lastErrorMessage = null,
    ): void {
        app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);

        $commissionPercent = app(SubscriptionPlanPaymentMethodRateService::class)
            ->commissionPercentForStoreAndMethod($store, $methodCode);

        XenditSplitRule::query()->updateOrCreate([
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => 'sandbox-master-account',
            'method_code' => $methodCode,
            'commission_percent' => $commissionPercent,
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
        ], [
            'provider_split_rule_id' => $providerSplitRuleId,
            'sync_status' => $syncStatus,
            'last_synced_at' => $syncStatus === XenditSplitRule::STATUS_READY ? now() : null,
            'last_error_message' => $lastErrorMessage,
        ]);
    }
}
