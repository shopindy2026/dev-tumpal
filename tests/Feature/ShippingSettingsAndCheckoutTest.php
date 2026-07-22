<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderShippingLine;
use App\Models\PaymentProviderAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Models\XenditSplitRule;
use App\Services\CreateSubAccountService;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StoreThemeService;
use App\Services\SubscriptionPlanPaymentMethodRateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class ShippingSettingsAndCheckoutTest extends TestCase
{
    use InteractsWithShippingCheckout;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('payments.checkout_payment_readiness_bypass', true);
        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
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
                    'actions' => [[
                        'type' => 'PRESENT_TO_CUSTOMER',
                        'descriptor' => 'QR_STRING',
                        'value' => 'qr-test-'.$payload['metadata']['payment_attempt_id'],
                    ]],
                ], 200),
                default => Http::response([], 404),
            };
        });
    }

    public function test_shipping_settings_overview_renders_correctly(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $product->update(['weight_grams' => 350]);

        $this->prepareStoreShipping($store);
        $store->shippingSettings()->firstOrFail()->forceFill([
            'origin_contact_name' => 'Testing',
            'origin_phone' => '04123123',
            'origin_address_line_1' => 'Jl. Platina Raya',
            'origin_address_line_2' => null,
            'origin_postal_code' => '20241',
            'origin_province_id' => 35,
            'origin_province_name' => 'Jawa Timur',
            'origin_city_id' => 3512,
            'origin_city_name' => 'Situbondo',
            'origin_district_id' => 351201,
            'origin_district_name' => 'Subermalang',
            'origin_subdistrict_id' => 35120101,
            'origin_subdistrict_name' => 'Taman Sari',
            'is_ready' => true,
            'last_readiness_check_at' => now()->setDate(2026, 5, 6)->setTime(13, 44),
            'last_readiness_error' => null,
        ])->save();

        $response = $this->actingAs($merchant)->get('/admin/settings/shipping');

        $response
            ->assertOk()
            ->assertSee('Pengiriman')
            ->assertSee('Atur origin pengiriman dan kesiapan checkout.')
            ->assertSee('Back to Settings')
            ->assertSee('/admin/settings', false)
            ->assertSee('Status pengiriman')
            ->assertSee('Checkout')
            ->assertSee('Origin')
            ->assertSee('Diperbarui')
            ->assertSee('Situbondo')
            ->assertSee('6 Mei 2026, 13:44')
            ->assertSee('Origin pengiriman')
            ->assertSee('Testing')
            ->assertSee('04123123')
            ->assertSee('Jl. Platina Raya, Taman Sari, Subermalang, Situbondo, Jawa Timur, 20241')
            ->assertSee('Edit origin')
            ->assertSee('Kesiapan checkout')
            ->assertSee('Origin tersimpan')
            ->assertSee('Produk punya berat')
            ->assertSee('Pengiriman tampil di checkout')
            ->assertSee('Aturan penting')
            ->assertSee('Berat produk wajib')
            ->assertSee('Dimensi opsional')
            ->assertSee('Subdistrik membantu')
            ->assertSee('Origin valid diperlukan')
            ->assertSee('Langkah berikutnya')
            ->assertSee('Review status')
            ->assertSee('Lihat panduan')
            ->assertSee('Uji ongkir')
            ->assertSee('Test shipping rates')
            ->assertSee('Shipping is ready. Customers can calculate and select shipping at checkout.')
            ->assertDontSee('testShippingRates', false)
            ->assertDontSee('Shipping readiness summary')
            ->assertDontSee('Package and readiness rules')
            ->assertDontSee('Support and next steps')
            ->assertDontSee('Run a readiness check after updating your origin');
    }

    public function test_shipping_origin_page_renders_clean_layout(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);

        $this->prepareStoreShipping($store);
        $store->shippingSettings()->firstOrFail()->forceFill([
            'origin_contact_name' => 'Testing',
            'origin_phone' => '04123123',
            'origin_address_line_1' => 'Jl. Platina Raya',
            'origin_address_line_2' => null,
            'origin_postal_code' => '20241',
            'origin_province_id' => 35,
            'origin_province_name' => 'Jawa Timur',
            'origin_city_id' => 3512,
            'origin_city_name' => 'Situbondo',
            'origin_district_id' => 351201,
            'origin_district_name' => 'Subermalang',
            'origin_subdistrict_id' => 35120101,
            'origin_subdistrict_name' => 'Taman Sari',
        ])->save();

        $response = $this->actingAs($merchant)->get('/admin/settings/shipping/origin');

        $response
            ->assertOk()
            ->assertSee('Origin pengiriman')
            ->assertSee('Atur alamat asal pengiriman pesanan Anda.')
            ->assertSee('Back to Shipping')
            ->assertSee('/admin/settings/shipping', false)
            ->assertSee('Kontak')
            ->assertSee('Testing')
            ->assertSee('Telepon')
            ->assertSee('04123123')
            ->assertSee('Lokasi')
            ->assertSee('Situbondo, Jawa Timur')
            ->assertSee('Kode pos')
            ->assertSee('20241')
            ->assertSee('Jaga pengiriman tetap siap')
            ->assertSee('Tinjau detail origin agar pengiriman berjalan lancar.')
            ->assertSee('Nama kontak')
            ->assertSee('Nomor telepon')
            ->assertSee('Alamat')
            ->assertSee('Alamat baris 1')
            ->assertSee('Alamat baris 2 (opsional)')
            ->assertSee('Provinsi')
            ->assertSee('Kota')
            ->assertSee('Kecamatan')
            ->assertSee('Kelurahan / Desa')
            ->assertSee('shipping-origin-location-select', false)
            ->assertSee('Pilih provinsi')
            ->assertSee('Pilih kota')
            ->assertSee('Pilih kecamatan')
            ->assertSee('Pilih kelurahan / desa')
            ->assertSee('Kembali')
            ->assertSee('Simpan draft')
            ->assertSee('Simpan')
            ->assertDontSee('Shipping origin')
            ->assertDontSee('Set the address your orders ship from.')
            ->assertDontSee('Keep shipping ready')
            ->assertDontSee('Review your origin details to ensure smooth deliveries.')
            ->assertDontSee('Contact name')
            ->assertDontSee('Phone number')
            ->assertDontSee('Address line 1')
            ->assertDontSee('Address line 2 (optional)')
            ->assertDontSee('Postal code')
            ->assertDontSee('Save &amp; check readiness', false)
            ->assertDontSee('Sender / contact info')
            ->assertDontSee('Use the contact details that should appear as the shipment origin for operational delivery work.')
            ->assertDontSee('Address details')
            ->assertDontSee('Use the structured origin address that the shipping provider can quote from reliably.')
            ->assertDontSee('Location selection')
            ->assertDontSee('Follow the hierarchical origin flow exactly')
            ->assertDontSee('Save actions')
            ->assertDontSee('Save the origin as a draft or save it and immediately re-check shipping readiness.');
    }

    public function test_shipping_origin_form_saves_and_reports_readiness_status(): void
    {
        $store = $this->createPublishedStore('origin-store', 'origin-store.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->post('/admin/settings/shipping/origin', [
                'intent' => 'save_check',
                'origin_contact_name' => '',
            ])
            ->assertRedirect('/admin/settings/shipping/origin')
            ->assertSessionHas('error', 'Origin pengiriman disimpan, tetapi checkout pengiriman belum siap.');

        $this->assertDatabaseHas('store_shipping_settings', [
            'store_id' => $store->id,
            'is_ready' => false,
        ]);

        $this->actingAs($merchant)
            ->post('/admin/settings/shipping/origin', [
                'intent' => 'save_check',
                'origin_contact_name' => 'Tokoku Warehouse',
                'origin_phone' => '628123456789',
                'origin_address_line_1' => 'Jl. Gudang Utama No. 1',
                'origin_address_line_2' => 'Blok A',
                'origin_postal_code' => '40111',
                'origin_province_id' => 2,
                'origin_province_name' => 'Jawa Barat',
                'origin_city_id' => 20,
                'origin_city_name' => 'Bandung',
                'origin_district_id' => 200,
                'origin_district_name' => 'Coblong',
                'origin_subdistrict_id' => 2001,
                'origin_subdistrict_name' => 'Dago',
            ])
            ->assertRedirect('/admin/settings/shipping')
            ->assertSessionHas('status', 'Origin pengiriman disimpan.');

        $this->assertDatabaseHas('store_shipping_settings', [
            'store_id' => $store->id,
            'origin_contact_name' => 'Tokoku Warehouse',
            'origin_city_name' => 'Bandung',
            'origin_subdistrict_name' => 'Dago',
            'is_ready' => true,
        ]);
    }

    public function test_shipping_readiness_reflects_missing_origin_data_correctly(): void
    {
        $store = $this->createPublishedStore('status-store', 'status-store.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $response = $this->actingAs($merchant)->get('/admin/settings/shipping/status');

        $response
            ->assertOk()
            ->assertSee('Shipping status')
            ->assertSee('No origin province selected')
            ->assertSee('No origin city selected')
            ->assertSee('No origin district selected')
            ->assertSee('No origin subdistrict selected');
    }

    public function test_shipping_rate_test_uses_direct_search_destination_flow_and_provider_compatible_identity(): void
    {
        $store = $this->createPublishedStore('rates-store', 'rates-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $this->prepareStoreShipping($store);

        $searchResponse = $this->actingAs($merchant)
            ->getJson('/admin/settings/shipping/destination-search?search=Cilandak');

        $searchResponse
            ->assertOk()
            ->assertJsonPath('data.0.provider_code', 'rajaongkir')
            ->assertJsonPath('data.0.provider_destination_id', 1001)
            ->assertJsonPath('data.0.subdistrict_id', 1001);

        $rateResponse = $this->actingAs($merchant)
            ->postJson('/admin/settings/shipping/test-rates', [
                'shipping_destination_payload' => json_encode($this->sampleShippingDestination(), JSON_THROW_ON_ERROR),
                'test_weight_grams' => 1000,
            ]);

        $rateResponse
            ->assertOk()
            ->assertJsonPath('data.destination.provider_destination_id', 1001)
            ->assertJsonPath('data.rates.0.courier_code', 'jne')
            ->assertJsonPath('data.rates.0.service_code', 'REG');

        Http::assertSent(function (HttpRequest $request): bool {
            $payload = $request->data();

            return $request->method() === 'POST'
                && $request->url() === 'https://rajaongkir.test/calculate/domestic-cost'
                && (int) ($payload['weight'] ?? 0) === 1000;
        });
    }

    public function test_checkout_shipping_calculation_uses_real_cart_item_weights(): void
    {
        $store = $this->createPublishedStore('weight-source-store', 'weight-source-store.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $product->update(['weight_grams' => 350]);
        $this->activateProviderForCheckout($store);
        $this->prepareStoreShipping($store);
        $this->seedReadySplitRulesForStore($store, ['QRIS']);
        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertRedirect();

        $this->postJson($this->tenantUrl('/checkout/shipping-rates', $this->primaryHostname($store)), [
            'shipping_destination_payload' => json_encode($this->sampleShippingDestination(), JSON_THROW_ON_ERROR),
        ])->assertOk();

        Http::assertSent(function (HttpRequest $request): bool {
            $payload = $request->data();

            return $request->method() === 'POST'
                && $request->url() === 'https://rajaongkir.test/calculate/domestic-cost'
                && (int) ($payload['weight'] ?? 0) === 700;
        });
    }

    public function test_shipping_package_settings_do_not_control_real_checkout_weight(): void
    {
        $store = $this->createPublishedStore('package-rules-store', 'package-rules-store.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $merchant = $this->createMerchantAdmin($store);
        $this->activateProviderForCheckout($store);
        $this->prepareStoreShipping($store);

        $this->actingAs($merchant)
            ->get('/admin/settings/shipping/package')
            ->assertOk()
            ->assertSee('Real checkout shipping weight comes from your products and the current cart items.')
            ->assertSee('This page does not define a store-wide shipment weight.');

        $this->actingAs($merchant)
            ->post('/admin/settings/shipping/package', [
                'weight_unit' => 'g',
                'dimensions_enabled' => '1',
                'default_package_length' => 30,
                'default_package_width' => 20,
                'default_package_height' => 10,
            ])
            ->assertRedirect('/admin/settings/shipping')
            ->assertSessionHas('status', 'Package defaults saved.');

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->postJson($this->tenantUrl('/checkout/shipping-rates', $this->primaryHostname($store)), [
            'shipping_destination_payload' => json_encode($this->sampleShippingDestination(), JSON_THROW_ON_ERROR),
        ])->assertOk();

        Http::assertSent(function (HttpRequest $request): bool {
            $payload = $request->data();

            return $request->method() === 'POST'
                && $request->url() === 'https://rajaongkir.test/calculate/domestic-cost'
                && (int) ($payload['weight'] ?? 0) === 200
                && (int) ($payload['length'] ?? 0) === 30
                && (int) ($payload['width'] ?? 0) === 20
                && (int) ($payload['height'] ?? 0) === 10;
        });
    }

    public function test_checkout_shipping_requires_destination_and_shipping_selection_before_payment(): void
    {
        $store = $this->createPublishedStore('checkout-block-store', 'checkout-block-store.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $this->prepareStoreShipping($store);
        $this->seedReadySplitRulesForStore($store, ['QRIS']);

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
                ->where('checkout.shipping.searchUrl', route('storefront.checkout.destination-search'))
                ->where('checkout.shipping.ratesUrl', route('storefront.checkout.shipping-rates'))
                ->where('checkout.cart.items.0.product_id', $product->id));

        $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'shopper@example.com',
            'name' => 'Checkout Shopper',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Example No. 1',
            'address_line2' => null,
        ])->assertSessionHasErrors([
            'shipping_destination_payload',
            'shipping_courier_code',
            'shipping_service_code',
        ]);
    }

    public function test_checkout_snapshots_selected_shipping_service_into_order_shipping_lines(): void
    {
        $store = $this->createPublishedStore('snapshot-store', 'snapshot-store.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $this->prepareStoreShipping($store);
        $this->seedReadySplitRulesForStore($store, ['QRIS']);
        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'checkout@example.com',
            'name' => 'Checkout Shopper',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Example No. 1',
            'address_line2' => 'Unit 2',
            'payment_method_code' => 'QRIS',
            ...$this->checkoutShippingFields(),
        ])->assertRedirect()
            ->assertSessionHasNoErrors();

        $order = Order::query()->where('store_id', $store->id)->latest('id')->firstOrFail();
        $shippingLine = OrderShippingLine::query()->where('order_id', $order->id)->firstOrFail();
        $order->load('shippingAddress');

        $this->assertSame(18000, (int) $order->shipping_amount);
        $this->assertSame('rajaongkir', $shippingLine->provider_code);
        $this->assertSame('jne', $shippingLine->courier_code);
        $this->assertSame('JNE', $shippingLine->courier_name);
        $this->assertSame('REG', $shippingLine->service_code);
        $this->assertSame('Regular Service', $shippingLine->service_description);
        $this->assertSame(1001, (int) $order->shippingAddress?->subdistrict_id);
        $this->assertSame('Cilandak Barat', $order->shippingAddress?->subdistrict_name);
        $this->assertSame($this->sampleShippingDestination()['label'], $order->shippingAddress?->destination_snapshot_json['label'] ?? null);
        $this->assertNotNull($order->paymentIntent);
        $this->assertNotNull($order->latestVisiblePaymentAttempt());
    }

    public function test_missing_product_weight_blocks_shipping_readiness_and_checkout(): void
    {
        $store = $this->createPublishedStore('weight-block-store', 'weight-block-store.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $product->update(['weight_grams' => 0]);
        $merchant = $this->createMerchantAdmin($store);
        $this->activateProviderForCheckout($store);
        $this->prepareStoreShipping($store);
        $this->seedReadySplitRulesForStore($store, ['QRIS']);

        $this->actingAs($merchant)
            ->get('/admin/settings/shipping/status')
            ->assertOk()
            ->assertSee('Active products missing weight: 1');

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->postJson($this->tenantUrl('/checkout/shipping-rates', $this->primaryHostname($store)), [
            'shipping_destination_payload' => json_encode($this->sampleShippingDestination(), JSON_THROW_ON_ERROR),
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Shipping cannot be calculated because one or more cart items are missing valid weight.');

        $this->from($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
                'email' => 'checkout@example.com',
                'name' => 'Checkout Shopper',
                'phone' => '081234567890',
                'address_line1' => 'Jl. Example No. 1',
                'address_line2' => null,
                'payment_method_code' => 'QRIS',
                ...$this->checkoutShippingFields(),
            ])
            ->assertRedirect($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->assertSessionHasErrors('cart');

        $this->assertDatabaseCount('orders', 0);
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

        return $providerAccount->fresh();
    }

    /**
     * @param  list<string>  $methodCodes
     */
    private function seedReadySplitRulesForStore(Store $store, array $methodCodes): void
    {
        app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);

        foreach ($methodCodes as $methodCode) {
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
