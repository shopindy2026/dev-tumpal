<?php

namespace Tests\Feature;

use App\Filament\Pages\DiscountCreate;
use App\Filament\Pages\DiscountEdit;
use App\Filament\Pages\Discounts;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\DiscountRedemption;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\Order;
use App\Models\PaymentProviderAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Models\XenditSplitRule;
use App\Services\CreateSubAccountService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StoreThemeService;
use App\Services\SubscriptionPlanPaymentMethodRateService;
use App\Services\XenditSplitRuleRegistryService;
use App\Support\StorefrontCart;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class DiscountsAndCheckoutTest extends TestCase
{
    use InteractsWithShippingCheckout;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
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
                    'capture_method' => $payload['capture_method'] ?? 'AUTOMATIC',
                    'channel_properties' => [
                        'expires_at' => data_get($payload, 'channel_properties.expires_at'),
                    ],
                    'actions' => [[
                        'type' => 'PRESENT_TO_CUSTOMER',
                        'descriptor' => 'QR_STRING',
                        'value' => '00020101021226690016COM.NOBUBANK.WWW01189360050300000879140214555500000000000303UMI51440014ID.CO.QRIS.WWW0215ID20260000000010303UMI5204541153033605802ID5912TOKOKU STORE6007JAKARTA61051234562070703A0163041D3F',
                    ]],
                ], 200),
                default => Http::response([], 404),
            };
        });
    }

    public function test_discounts_list_renders(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        $discount = $this->createDiscount($store, [
            'code' => 'WELCOME10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'status' => Discount::STATUS_ACTIVE,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/discounts')
            ->assertOk()
            ->assertSee(__('merchant.pages.discounts.title'))
            ->assertSee(__('merchant.pages.discounts.subheading'))
            ->assertSee('data-discounts-table-shell', false)
            ->assertSee('max-w-6xl', false)
            ->assertSee('WELCOME10');

        $this->actingAs($merchant);

        Livewire::test(Discounts::class)
            ->assertCanSeeTableRecords([$discount])
            ->searchTable('WELCOME10')
            ->assertCanSeeTableRecords([$discount]);
    }

    public function test_create_discount_validates_and_saves_correctly(): void
    {
        $store = $this->createPublishedStore('discount-create', 'discount-create.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->get('/admin/discounts/create')
            ->assertOk()
            ->assertSee(__('merchant.pages.discounts.create_title'))
            ->assertSee(__('merchant.pages.discounts.create_subheading'));

        $this->actingAs($merchant)
            ->post('/admin/discounts', [
                'intent' => 'save_activate',
                'code' => '',
                'type' => 'percent',
                'value' => 0,
            ])
            ->assertSessionHasErrors(['code', 'value']);

        $response = $this->actingAs($merchant)
            ->post('/admin/discounts', [
                'intent' => 'save_activate',
                'code' => 'ramadan10',
                'type' => 'percent',
                'value' => 10,
                'minimum_subtotal' => 100000,
                'usage_limit_total' => 50,
                'starts_at' => now()->subHour()->format('Y-m-d H:i:s'),
                'ends_at' => now()->addWeek()->format('Y-m-d H:i:s'),
            ]);

        $discount = Discount::query()->sole();

        $response
            ->assertRedirect('/admin/discounts/'.$discount->id)
            ->assertSessionHas('status', __('Discount saved and activated.'));

        $this->assertDatabaseHas('discounts', [
            'store_id' => $store->id,
            'code' => 'RAMADAN10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'minimum_subtotal' => 100000,
            'usage_limit_total' => 50,
            'status' => Discount::STATUS_ACTIVE,
        ]);
    }

    public function test_edit_discount_updates_correctly(): void
    {
        $store = $this->createPublishedStore('discount-edit', 'discount-edit.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $discount = $this->createDiscount($store, [
            'code' => 'WELCOME10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'status' => Discount::STATUS_ACTIVE,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/discounts/'.$discount->id.'/edit')
            ->assertOk()
            ->assertSee(__('merchant.pages.discounts.edit_title'))
            ->assertSee(__('merchant.pages.discounts.edit_subheading'));

        $this->actingAs($merchant)
            ->put('/admin/discounts/'.$discount->id, [
                'code' => 'SAVE25',
                'type' => 'fixed',
                'value' => 25000,
                'minimum_subtotal' => 120000,
                'usage_limit_total' => 10,
                'starts_at' => now()->subDay()->format('Y-m-d H:i:s'),
                'ends_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            ])
            ->assertRedirect('/admin/discounts/'.$discount->id)
            ->assertSessionHas('status', __('Discount updated.'));

        $this->assertDatabaseHas('discounts', [
            'id' => $discount->id,
            'code' => 'SAVE25',
            'type' => Discount::TYPE_FIXED,
            'value' => 25000,
            'minimum_subtotal' => 120000,
            'usage_limit_total' => 10,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/discounts/'.$discount->id)
            ->assertOk()
            ->assertSee(__('merchant.pages.discounts.detail_title'))
            ->assertSee('SAVE25');
    }

    public function test_discount_detail_renders_refined_dashboard_layout(): void
    {
        $store = $this->createPublishedStore('discount-detail', 'discount-detail.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $startsAt = now()->subDay()->seconds(0);
        $endsAt = now()->addWeek()->seconds(0);
        $discount = $this->createDiscount($store, [
            'code' => '12300',
            'type' => Discount::TYPE_FIXED,
            'value' => 5000,
            'minimum_subtotal' => null,
            'usage_limit_total' => 100,
            'status' => Discount::STATUS_ACTIVE,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/discounts/'.$discount->id)
            ->assertOk()
            ->assertSee('Diskon')
            ->assertSee('Tinjau pengaturan, status, dan pemakaian kupon ini.')
            ->assertSee('Kembali ke diskon')
            ->assertSee('Edit')
            ->assertSee('Nonaktifkan')
            ->assertSee('Kode')
            ->assertSee('12300')
            ->assertSee('Status')
            ->assertSee('Aktif')
            ->assertSee('Nilai')
            ->assertSee('IDR 5,000')
            ->assertSee('Sisa ketersediaan')
            ->assertSee('100')
            ->assertSee('Konfigurasi diskon')
            ->assertSee('Tipe')
            ->assertSee('Nominal tetap')
            ->assertSee('Minimum subtotal')
            ->assertSee('Tidak ada')
            ->assertSee('Batas total penggunaan')
            ->assertSee('Pemakaian')
            ->assertSee('Total penggunaan')
            ->assertSee('0 digunakan')
            ->assertSee('100 batas')
            ->assertSee('0% dari batas penggunaan')
            ->assertSee('Jadwal')
            ->assertSee('Mulai')
            ->assertSee($startsAt->format('Y-m-d H:i'))
            ->assertSee('Akhir')
            ->assertSee($endsAt->format('Y-m-d H:i'))
            ->assertSee('Aturan checkout')
            ->assertSee('Berlaku untuk')
            ->assertSee('Hanya subtotal item')
            ->assertSee('Snapshot truth')
            ->assertSee('Pesanan historis tetap menyimpan snapshot diskonnya meski kupon ini berubah nanti.')
            ->assertDontSee('Top summary');
    }

    public function test_filament_discount_create_page_can_save_and_activate_discount(): void
    {
        $store = $this->createPublishedStore('discount-filament-create', 'discount-filament-create.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant);

        Livewire::test(DiscountCreate::class)
            ->fillForm([
                'code' => 'FILAMENT10',
                'type' => Discount::TYPE_PERCENT,
                'value' => 10,
                'minimum_subtotal' => 100000,
                'usage_limit_total' => 25,
                'starts_at' => now()->subHour(),
                'ends_at' => now()->addWeek(),
            ])
            ->call('saveAndActivate')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/discounts/1');

        $this->assertDatabaseHas('discounts', [
            'store_id' => $store->id,
            'code' => 'FILAMENT10',
            'status' => Discount::STATUS_ACTIVE,
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'minimum_subtotal' => 100000,
            'usage_limit_total' => 25,
        ]);
    }

    public function test_filament_discount_edit_page_can_update_discount(): void
    {
        $store = $this->createPublishedStore('discount-filament-edit', 'discount-filament-edit.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $discount = $this->createDiscount($store, [
            'code' => 'WELCOME10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'status' => Discount::STATUS_ACTIVE,
        ]);

        $this->actingAs($merchant);

        Livewire::test(DiscountEdit::class, ['discount' => $discount->id])
            ->fillForm([
                'code' => 'SAVE25',
                'type' => Discount::TYPE_FIXED,
                'value' => 25000,
                'minimum_subtotal' => 120000,
                'usage_limit_total' => 10,
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addDays(2),
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/discounts/'.$discount->id);

        $this->assertDatabaseHas('discounts', [
            'id' => $discount->id,
            'code' => 'SAVE25',
            'type' => Discount::TYPE_FIXED,
            'value' => 25000,
            'minimum_subtotal' => 120000,
            'usage_limit_total' => 10,
        ]);
    }

    public function test_checkout_coupon_apply_succeeds_for_valid_code(): void
    {
        $store = $this->createPublishedStore('checkout-discount', 'checkout-discount.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $this->prepareStoreShipping($store);
        $this->createDiscount($store, [
            'code' => 'WELCOME10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'status' => Discount::STATUS_ACTIVE,
        ]);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout/coupon', $this->primaryHostname($store)), [
            'coupon_code' => 'welcome10',
        ])
            ->assertRedirect('/checkout')
            ->assertSessionHas('status', 'Coupon applied.');

        $this->assertSame('WELCOME10', app(StorefrontCart::class)->summary($store)['coupon_code']);

        $this->get($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'CheckoutShow')
                ->where('checkout.discount.code', 'WELCOME10')
                ->where('checkout.discountAmount', 11000));
    }

    public function test_checkout_coupon_apply_fails_for_invalid_conditions(): void
    {
        $store = $this->createPublishedStore('coupon-errors', 'coupon-errors.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $this->prepareStoreShipping($store);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->createDiscount($store, [
            'code' => 'LATER10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'status' => Discount::STATUS_ACTIVE,
            'starts_at' => now()->addDay(),
        ]);
        $this->createDiscount($store, [
            'code' => 'MIN200',
            'type' => Discount::TYPE_FIXED,
            'value' => 20000,
            'status' => Discount::STATUS_ACTIVE,
            'minimum_subtotal' => 200000,
        ]);
        $limitDiscount = $this->createDiscount($store, [
            'code' => 'LIMIT1',
            'type' => Discount::TYPE_FIXED,
            'value' => 10000,
            'status' => Discount::STATUS_ACTIVE,
            'usage_limit_total' => 1,
        ]);
        DiscountRedemption::query()->create([
            'discount_id' => $limitDiscount->id,
            'store_id' => $store->id,
            'order_id' => Order::query()->create([
                'store_id' => $store->id,
                'customer_id' => $this->createCustomerOrderCustomer($store)->id,
                'order_number' => 'ORD-LIMIT1',
                'customer_email_snapshot' => 'limit@example.test',
                'customer_phone_snapshot' => '081234567890',
                'currency' => 'IDR',
                'status' => 'open',
                'payment_status' => Order::PAYMENT_STATUS_PENDING,
                'fulfillment_status' => 'unfulfilled',
                'items_subtotal_amount' => 110000,
                'discount_amount' => 10000,
                'items_subtotal_after_discount_amount' => 100000,
                'shipping_amount' => 0,
                'total_amount' => 100000,
            ])->id,
            'customer_id' => null,
            'code_snapshot' => 'LIMIT1',
            'discount_type_snapshot' => Discount::TYPE_FIXED,
            'discount_value_snapshot' => 10000,
            'discount_amount_snapshot' => 10000,
            'redeemed_at' => now(),
        ]);

        $this->post($this->tenantUrl('/checkout/coupon', $this->primaryHostname($store)), ['coupon_code' => 'UNKNOWN'])
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['coupon_code' => 'This code is invalid.']);

        $this->post($this->tenantUrl('/checkout/coupon', $this->primaryHostname($store)), ['coupon_code' => 'LATER10'])
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['coupon_code' => 'This code is not active yet.']);

        $this->post($this->tenantUrl('/checkout/coupon', $this->primaryHostname($store)), ['coupon_code' => 'MIN200'])
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['coupon_code' => 'This code requires a higher subtotal.']);

        $this->post($this->tenantUrl('/checkout/coupon', $this->primaryHostname($store)), ['coupon_code' => 'LIMIT1'])
            ->assertRedirect('/checkout')
            ->assertSessionHasErrors(['coupon_code' => 'This code has reached its usage limit.']);
    }

    public function test_checkout_coupon_remove_works(): void
    {
        $store = $this->createPublishedStore('coupon-remove', 'coupon-remove.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $this->prepareStoreShipping($store);
        $this->createDiscount($store, [
            'code' => 'WELCOME10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'status' => Discount::STATUS_ACTIVE,
        ]);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout/coupon', $this->primaryHostname($store)), [
            'coupon_code' => 'WELCOME10',
        ])->assertRedirect('/checkout');

        $this->delete($this->tenantUrl('/checkout/coupon', $this->primaryHostname($store)))
            ->assertRedirect('/checkout')
            ->assertSessionHas('status', 'Coupon removed.');

        $this->assertNull(app(StorefrontCart::class)->summary($store)['coupon_code']);
    }

    public function test_discount_revalidation_removes_invalid_code_after_cart_change(): void
    {
        $store = $this->createPublishedStore('coupon-revalidate', 'coupon-revalidate.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $this->prepareStoreShipping($store);
        $this->createDiscount($store, [
            'code' => 'MIN200',
            'type' => Discount::TYPE_FIXED,
            'value' => 20000,
            'status' => Discount::STATUS_ACTIVE,
            'minimum_subtotal' => 200000,
        ]);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 2,
            'redirect_to' => 'cart',
        ])->assertRedirect('/cart');

        $lineKey = app(StorefrontCart::class)->summary($store)['items'][0]['line_key'];

        $this->post($this->tenantUrl('/checkout/coupon', $this->primaryHostname($store)), [
            'coupon_code' => 'MIN200',
        ])->assertRedirect('/checkout');

        $this->patch($this->tenantUrl('/cart/items/'.$lineKey, $this->primaryHostname($store)), [
            'quantity' => 1,
        ])
            ->assertRedirect('/cart')
            ->assertSessionHas('coupon_notice', 'Your discount code was removed because your checkout no longer meets the requirements.');

        $this->assertNull(app(StorefrontCart::class)->summary($store)['coupon_code']);
    }

    public function test_order_snapshot_stores_discount_truth_correctly(): void
    {
        $store = $this->createPublishedStore('discount-order', 'discount-order.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRulesForStore($store, ['QRIS']);
        $this->prepareStoreShipping($store);
        $this->createDiscount($store, [
            'code' => 'SAVE25',
            'type' => Discount::TYPE_FIXED,
            'value' => 25000,
            'status' => Discount::STATUS_ACTIVE,
        ]);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout/coupon', $this->primaryHostname($store)), [
            'coupon_code' => 'SAVE25',
        ])->assertRedirect('/checkout');

        $response = $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'shopper@example.com',
            'name' => 'Shopper Example',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Merdeka No. 10',
            'address_line2' => 'Unit A',
            'payment_method_code' => 'QRIS',
            ...$this->checkoutShippingFields(),
        ]);

        $response->assertSessionHasNoErrors();

        $order = Order::query()->with(['paymentIntent.paymentAttempts', 'shippingLine', 'discountRedemption'])->sole();

        $response->assertRedirect('/orders/'.$order->order_number);

        $this->assertSame('SAVE25', $order->discount_code_snapshot);
        $this->assertSame(Discount::TYPE_FIXED, $order->discount_type_snapshot);
        $this->assertSame(25000, (int) $order->discount_value_snapshot);
        $this->assertSame(25000, (int) $order->discount_amount);
        $this->assertSame(85000, (int) $order->items_subtotal_after_discount_amount);
        $this->assertSame(18000, (int) $order->shipping_amount);
        $this->assertSame(103000, (int) $order->total_amount);
        $this->assertNotNull($order->paymentIntent);
        $this->assertSame(103000, (int) $order->paymentIntent->amount);
        $this->assertCount(1, $order->paymentIntent->paymentAttempts);
        $this->assertNotNull($order->shippingLine);
        $this->assertNotNull($order->discountRedemption);

        $this->assertDatabaseHas('discount_redemptions', [
            'store_id' => $store->id,
            'order_id' => $order->id,
            'code_snapshot' => 'SAVE25',
            'discount_type_snapshot' => Discount::TYPE_FIXED,
            'discount_value_snapshot' => 25000,
            'discount_amount_snapshot' => 25000,
        ]);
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

    private function createDiscount(Store $store, array $attributes): Discount
    {
        return Discount::query()->create(array_merge([
            'store_id' => $store->id,
            'code' => 'WELCOME10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'applies_to' => 'items_subtotal',
            'minimum_subtotal' => null,
            'usage_limit_total' => null,
            'status' => Discount::STATUS_DRAFT,
            'notes' => null,
            'starts_at' => null,
            'ends_at' => null,
        ], $attributes));
    }

    private function createCustomerOrderCustomer(Store $store): Customer
    {
        return Customer::query()->create([
            'store_id' => $store->id,
            'user_id' => null,
            'name' => 'Discount Customer',
            'email' => 'discount-'.$store->id.'@example.test',
            'email_verified_at' => now(),
            'phone_raw' => '081234567890',
            'phone_normalized' => '6281234567890',
            'password' => 'secret-pass',
            'remember_token' => null,
            'whatsapp_opt_in' => true,
            'email_opt_in' => true,
        ]);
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
    private function seedReadySplitRulesForStore(Store $store, array $methodCodes): void
    {
        foreach ($methodCodes as $methodCode) {
            $commissionPercent = app(SubscriptionPlanPaymentMethodRateService::class)
                ->commissionPercentForStoreAndMethod($store, $methodCode);

            XenditSplitRule::query()->updateOrCreate([
                'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
                'environment_key' => app(XenditSplitRuleRegistryService::class)->environmentKey(),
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
