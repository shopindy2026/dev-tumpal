<?php

namespace Tests\Feature;

use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\Order;
use App\Models\OrderShipment;
use App\Models\PaymentProviderAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\Transaction;
use App\Models\User;
use App\Models\XenditSplitRule;
use App\Services\CreateSubAccountService;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StoreThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class MerchantFulfillmentPrintingTest extends TestCase
{
    use InteractsWithShippingCheckout;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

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
                str_starts_with($request->url(), 'https://api.xendit.test/sessions/') => Http::response([
                    'id' => basename($request->url()),
                    'status' => 'ACTIVE',
                    'payment_request_id' => 'pr-'.basename($request->url()),
                ], 200),
                default => Http::response([], 404),
            };
        });
    }

    public function test_orders_list_shows_fulfillment_status(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $this->checkoutOrder($store, $product);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders'))
            ->assertOk()
            ->assertSee('Fulfillment')
            ->assertSee(__('Unfulfilled'));
    }

    public function test_order_detail_links_to_delivery_workspace_and_delivery_page_shows_print_actions(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee('Fulfillment summary')
            ->assertSee('Tracking number')
            ->assertSee('Open delivery workspace')
            ->assertDontSee('Print packing slip');

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries/'.$order->id))
            ->assertOk()
            ->assertSee('Fulfillment actions')
            ->assertSee('Print packing slip')
            ->assertSee('Print address label');
    }

    public function test_mark_packed_only_works_when_allowed(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $pendingOrder = $this->checkoutOrder($store, $product);

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$pendingOrder->id.'/fulfillment/packed'))
            ->assertSessionHasErrors('order')
            ->assertSessionHasErrors(['order' => 'Fulfillment is available only after the order is paid.']);

        $paidOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($paidOrder);

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$paidOrder->id.'/fulfillment/packed'))
            ->assertRedirect('/admin/orders/'.$paidOrder->id)
            ->assertSessionHas('status', 'Order marked as packed.');

        $paidOrder->refresh();

        $this->assertSame('packed', $paidOrder->fulfillment_status);
        $this->assertDatabaseHas('order_shipments', [
            'order_id' => $paidOrder->id,
            'status' => 'packed',
        ]);
    }

    public function test_manual_tracking_save_and_ship_flow_works_correctly(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/packed'))
            ->assertRedirect('/admin/orders/'.$order->id);

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/tracking'), [
                'courier_name' => 'JNE',
                'tracking_number' => 'TRACK-'.$order->order_number,
                'tracking_url' => 'https://tracking.example.test/'.$order->order_number,
                'notes' => 'Manual pickup at warehouse.',
            ])
            ->assertRedirect('/admin/orders/'.$order->id)
            ->assertSessionHas('status', 'Tracking details were saved.');

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/shipped'))
            ->assertRedirect('/admin/orders/'.$order->id)
            ->assertSessionHas('status', 'Tracking details were saved and the order was marked as shipped.');

        $order->refresh();

        $this->assertSame('shipped', $order->fulfillment_status);
        $this->assertDatabaseHas('order_shipments', [
            'order_id' => $order->id,
            'status' => 'shipped',
            'courier_name' => 'JNE',
            'tracking_number' => 'TRACK-'.$order->order_number,
        ]);

        $shipment = OrderShipment::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertNotNull($shipment->packed_at);
        $this->assertNotNull($shipment->shipped_at);
        $this->assertSame('https://tracking.example.test/'.$order->order_number, $shipment->tracking_url);
        $this->assertSame('Manual pickup at warehouse.', $shipment->notes);
    }

    public function test_print_packing_slip_renders_snapshot_data(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product, $variant] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/packed'))
            ->assertRedirect('/admin/orders/'.$order->id);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id.'/print/packing-slip'))
            ->assertOk()
            ->assertSee($store->name)
            ->assertSee($order->order_number)
            ->assertSee('Checkout Shopper')
            ->assertSee($product->title)
            ->assertSee($variant->sku)
            ->assertSee('Shipping method')
            ->assertSee('JNE')
            ->assertSee('REG');
    }

    public function test_print_address_label_renders_snapshot_data(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id.'/print/address-label'))
            ->assertOk()
            ->assertSee('Checkout Shopper')
            ->assertSee($order->order_number)
            ->assertSee('Jl. Example No. 1')
            ->assertSee('Sender:')
            ->assertSee($store->name);
    }

    public function test_store_scoped_auth_is_enforced_on_print_and_fulfillment_routes(): void
    {
        $store = $this->createPublishedStore('first-store', 'first-store.localhost');
        $otherStore = $this->createPublishedStore('second-store', 'second-store.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $merchant = $this->createMerchantAdmin($otherStore);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id.'/print/packing-slip'))
            ->assertNotFound();

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/packed'))
            ->assertNotFound();
    }

    public function test_regression_payment_shipping_and_order_detail_still_work(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee('Payment')
            ->assertSee('Shipping summary')
            ->assertSee('Totals');
    }

    private function createPublishedStore(string $handle = 'tokoku', string $hostname = 'tokoku.localhost'): Store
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

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        app(StoreThemeService::class)->ensureForStore($store);
        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store);
        $this->prepareStoreShipping($store);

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

    private function checkoutOrder(Store $store, Product $product): Order
    {
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRulesForStore($store);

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
            'payment_method_code' => 'DANA',
            ...$this->checkoutShippingFields(),
        ])->assertRedirect();

        return Order::query()->where('store_id', $store->id)->latest('id')->firstOrFail();
    }

    private function seedReadySplitRulesForStore(Store $store): void
    {
        $ratesByMethod = collect(config('services.xendit.owned_payment_method_codes'))
            ->mapWithKeys(fn (string $methodCode): array => [$methodCode => '5.00'])
            ->all();

        foreach ($ratesByMethod as $methodCode => $commissionPercent) {
            $normalizedPercent = number_format((float) $commissionPercent, 2, '.', '');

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

        $subscription = app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);

        foreach ($ratesByMethod as $methodCode => $commissionPercent) {
            $subscription->subscriptionPlan->paymentMethodRates()->updateOrCreate([
                'method_code' => (string) $methodCode,
            ], [
                'commission_percent' => number_format((float) $commissionPercent, 2, '.', ''),
            ]);
        }
    }

    private function markOrderPaidViaWebhook(Order $order): Transaction
    {
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();
        $this->assertNotNull($attempt);

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-paid-order-'.$order->id,
            'event_type' => 'payment.paid',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        return Transaction::query()->where('order_id', $order->id)->firstOrFail();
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

    private function primaryHostname(Store $store): string
    {
        return (string) $store->domains()->where('is_primary', true)->value('hostname');
    }

    private function tenantUrl(string $path, string $hostname = 'tokoku.localhost'): string
    {
        return 'http://'.$hostname.$path;
    }

    private function centralUrl(string $path): string
    {
        return 'http://localhost'.$path;
    }
}
