<?php

namespace Tests\Feature;

use App\Filament\Pages\Deliveries as DeliveriesPage;
use App\Filament\Pages\DeliveryDetail;
use App\Filament\Widgets\DeliveryOverviewStats;
use App\Models\Customer;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\Order;
use App\Models\OrderShipment;
use App\Models\OrderShippingLine;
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
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class MerchantDeliveryModuleTest extends TestCase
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

    public function test_merchant_navigation_shows_orders_and_delivery_separately(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries'))
            ->assertOk()
            ->assertSee('Pesanan')
            ->assertSee('Pengiriman');
    }

    public function test_deliveries_page_renders_correctly(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries'))
            ->assertOk()
            ->assertSee('Pengiriman')
            ->assertSee('Kelola packing, pengiriman, nomor resi, dan dokumen pengiriman pesanan.')
            ->assertSee('Siap dipacking')
            ->assertSee('Dipacking')
            ->assertSee('Butuh resi')
            ->assertSee('Dikirim')
            ->assertSee('Ready to book')
            ->assertSee('Booking issue')
            ->assertSee('Pickup issue')
            ->assertSee('Label ready')
            ->assertSee('In transit')
            ->assertSee('Delivered')
            ->assertSee($order->order_number)
            ->assertSee('Lihat pengiriman');
    }

    public function test_deliveries_page_renders_stats_for_current_store_and_selected_quick_view(): void
    {
        $store = $this->createPublishedStore();
        $otherStore = $this->createPublishedStore('other-store', 'other-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        [$otherProduct] = $this->createCheckoutProduct($otherStore);

        $readyOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($readyOrder);

        $packedOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($packedOrder);
        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$packedOrder->id.'/fulfillment/packed'), ['return_to' => 'delivery'])
            ->assertRedirect('/admin/deliveries/'.$packedOrder->id);

        $shippedOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($shippedOrder);
        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$shippedOrder->id.'/fulfillment/shipped'), ['return_to' => 'delivery'])
            ->assertRedirect('/admin/deliveries/'.$shippedOrder->id);

        $otherStoreOrder = $this->checkoutOrder($otherStore, $otherProduct);
        $this->markOrderPaidViaWebhook($otherStoreOrder);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries'))
            ->assertOk()
            ->assertSee('Pesanan')
            ->assertSee('Siap dipacking')
            ->assertSee('Dipacking')
            ->assertSee('Dikirim')
            ->assertSee('3')
            ->assertSee('1');

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries?quick_view=packed'))
            ->assertOk()
            ->assertSee('Pesanan')
            ->assertSee('Siap dipacking')
            ->assertSee('Dipacking')
            ->assertSee('Dikirim')
            ->assertSee('Pengiriman dalam cakupan ini')
            ->assertSee('Pengiriman sudah dipacking dalam cakupan ini');
    }

    public function test_deliveries_stats_widget_uses_a_narrower_centered_filament_grid_layout(): void
    {
        $page = app(DeliveriesPage::class);
        $widget = app(DeliveryOverviewStats::class);

        $this->assertSame(12, $page->getHeaderWidgetsColumns());
        $this->assertSame([
            'default' => 12,
            'xl' => 10,
        ], $widget->getColumnSpan());
        $this->assertSame([
            'default' => 1,
            'xl' => 2,
        ], $widget->getColumnStart());
    }

    public function test_deliveries_table_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore();
        $otherStore = $this->createPublishedStore('other-delivery-table', 'other-delivery-table.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $ownOrder = $this->createDeliveryReadyOrder($store, 'OWN-DELIVERY-001');
        $foreignOrder = $this->createDeliveryReadyOrder($otherStore, 'FOREIGN-DELIVERY-001');

        $this->actingAs($merchant);

        $component = Livewire::test(DeliveriesPage::class)
            ->assertCanSeeTableRecords([$ownOrder])
            ->assertCanNotSeeTableRecords([$foreignOrder]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_deliveries_stats_widget_uses_current_store_even_if_initial_store_id_is_forged(): void
    {
        $store = $this->createPublishedStore();
        $otherStore = $this->createPublishedStore('other-delivery-stats', 'other-delivery-stats.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->createDeliveryReadyOrder($store, 'OWN-DELIVERY-STATS-001');

        foreach (range(1, 11) as $index) {
            $this->createDeliveryReadyOrder($otherStore, sprintf('FOREIGN-DELIVERY-STATS-%03d', $index));
        }

        Livewire::actingAs($merchant)
            ->test(DeliveryOverviewStats::class, [
                'storeId' => $otherStore->id,
                'quickView' => 'all',
            ])
            ->assertSeeText('1')
            ->assertDontSeeText('11');
    }

    public function test_deliveries_page_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createDeliveryReadyOrder($store, 'OWN-DELIVERY-ACCESS-001');

        $component = Livewire::actingAs($merchant)
            ->test(DeliveriesPage::class)
            ->assertCanSeeTableRecords([$order]);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $merchant->id)
            ->delete();
        auth()->setUser($merchant->fresh());

        $this->expectException(NotFoundHttpException::class);

        $component->instance()->getWidgetData();
    }

    public function test_delivery_detail_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createDeliveryReadyOrder($store, 'OWN-DELIVERY-DETAIL-001');

        $component = Livewire::actingAs($merchant)
            ->test(DeliveryDetail::class, [
                'order' => (string) $order->id,
            ])
            ->assertSee($order->order_number);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $merchant->id)
            ->delete();
        auth()->setUser($merchant->fresh());

        $this->expectException(NotFoundHttpException::class);

        $method = new \ReflectionMethod(DeliveryDetail::class, 'getViewData');
        $method->setAccessible(true);
        $method->invoke($component->instance());
    }

    public function test_deliveries_page_uses_filament_table_tabs_and_filters(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries'))
            ->assertOk()
            ->assertSee('Semua')
            ->assertSee('Siap dipacking')
            ->assertSee('Dipacking')
            ->assertSee('Butuh resi')
            ->assertSee('Dikirim')
            ->assertSee('Nomor')
            ->assertSee('Tanggal pesanan')
            ->assertSee('Pelanggan')
            ->assertSee('Pembayaran')
            ->assertSee('Fulfillment')
            ->assertSee('Layanan pengiriman')
            ->assertSee('Filters')
            ->assertDontSee('Summary filters and quick views')
            ->assertDontSee('Delivery work queue table');
    }

    public function test_deliveries_page_excludes_awaiting_payment_orders_from_the_default_delivery_list(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);

        $awaitingPaymentOrder = $this->checkoutOrder($store, $product);
        $paidOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($paidOrder);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries'))
            ->assertOk()
            ->assertSee($paidOrder->order_number)
            ->assertDontSee($awaitingPaymentOrder->order_number)
            ->assertDontSee('Awaiting Payment');
    }

    public function test_delivery_list_filters_work_for_basic_fulfillment_states(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);

        $readyOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($readyOrder);

        $packedOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($packedOrder);
        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$packedOrder->id.'/fulfillment/packed'), ['return_to' => 'delivery'])
            ->assertRedirect('/admin/deliveries/'.$packedOrder->id);

        $shippedOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($shippedOrder);
        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$shippedOrder->id.'/fulfillment/shipped'), ['return_to' => 'delivery'])
            ->assertRedirect('/admin/deliveries/'.$shippedOrder->id);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries?quick_view=ready_to_pack'))
            ->assertOk()
            ->assertSee($readyOrder->order_number)
            ->assertDontSee($packedOrder->order_number)
            ->assertDontSee($shippedOrder->order_number);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries?quick_view=packed'))
            ->assertOk()
            ->assertSee($packedOrder->order_number)
            ->assertDontSee($shippedOrder->order_number);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries?quick_view=shipped'))
            ->assertOk()
            ->assertSee($shippedOrder->order_number)
            ->assertDontSee($readyOrder->order_number);
    }

    public function test_delivery_detail_renders_correctly(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product, $variant] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries/'.$order->id))
            ->assertOk()
            ->assertSee('Delivery for Order '.$order->order_number)
            ->assertSee('Delivery summary card')
            ->assertSee('Back to Delivery')
            ->assertSee('Recipient / address summary')
            ->assertSee('Order items for packing')
            ->assertSee($product->title)
            ->assertSee($variant->sku)
            ->assertSee('Shipping method summary')
            ->assertSee('Tracking section')
            ->assertSee('Fulfillment actions')
            ->assertDontSee('Order reference link / back action')
            ->assertDontSee('View full order details');
    }

    public function test_delivery_detail_shows_shipment_tracking_and_print_actions_correctly(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries/'.$order->id))
            ->assertOk()
            ->assertSee('Mark as packed')
            ->assertSee('Save tracking')
            ->assertSee('Save &amp; mark as shipped', false)
            ->assertSee('Mark as shipped')
            ->assertSee('Print packing slip')
            ->assertSee('Print address label');
    }

    public function test_managed_delivery_detail_uses_enterprise_actions_and_hides_manual_fulfillment(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);
        $order->shippingLine()->update([
            'provider_code' => 'rajaongkir_delivery',
            'service_category' => 'regular',
        ]);
        $order->items()->update([
            'weight_grams_snapshot' => 1000,
            'length_mm_snapshot' => 200,
            'width_mm_snapshot' => 150,
            'height_mm_snapshot' => 100,
        ]);

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/packed'), ['return_to' => 'delivery'])
            ->assertRedirect('/admin/deliveries/'.$order->id);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries/'.$order->id))
            ->assertOk()
            ->assertSee('Managed courier shipment')
            ->assertSee('Generate AWB &amp; request pickup', false)
            ->assertDontSee('Tracking section')
            ->assertDontSee('Save &amp; mark as shipped', false)
            ->assertDontSee('Mark as shipped');

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee('Managed Enterprise delivery')
            ->assertSee('Booking')
            ->assertSee('Pickup')
            ->assertSee('Official label')
            ->assertSee('Open delivery workspace');
    }

    public function test_shipping_settings_makes_enterprise_execution_readiness_discoverable(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/settings/shipping'))
            ->assertOk()
            ->assertSee('Enterprise managed delivery')
            ->assertSee('Open Delivery workspace')
            ->assertSee('JNE, IDExpress, SiCepat, J&amp;T Express, and Ninja Express.', false)
            ->assertSee('Certification')
            ->assertSee('Status updates');
    }

    public function test_delivery_detail_allows_tracking_save_on_open_unpaid_order_without_unlocking_shipment_actions(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries/'.$order->id))
            ->assertOk()
            ->assertSee('Save tracking')
            ->assertDontSee('Mark as packed')
            ->assertDontSee('Mark as shipped')
            ->assertSee('Tracking can still be saved here');

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/tracking'), [
                'return_to' => 'delivery',
                'courier_name' => 'JNE',
                'tracking_number' => 'TRACK-'.$order->order_number,
            ])
            ->assertRedirect('/admin/deliveries/'.$order->id)
            ->assertSessionHas('status', 'Tracking details were saved.');

        $this->assertDatabaseHas('order_shipments', [
            'order_id' => $order->id,
            'status' => 'unfulfilled',
            'courier_name' => 'JNE',
            'tracking_number' => 'TRACK-'.$order->order_number,
        ]);
    }

    public function test_delivery_tracking_save_tolerates_legacy_order_shipment_schema_without_optional_columns(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);

        Schema::table('order_shipments', function (Blueprint $table): void {
            $table->dropColumn(['packed_at', 'tracking_url', 'notes']);
        });

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/tracking'), [
                'return_to' => 'delivery',
                'courier_name' => 'JNE',
                'tracking_number' => 'TRACK-'.$order->order_number,
                'tracking_url' => 'https://tracking.example.test/'.$order->order_number,
                'notes' => 'Legacy schema fallback should not crash.',
            ])
            ->assertRedirect('/admin/deliveries/'.$order->id)
            ->assertSessionHas('status', 'Tracking details were saved.');

        $this->assertDatabaseHas('order_shipments', [
            'order_id' => $order->id,
            'status' => 'unfulfilled',
            'courier_name' => 'JNE',
            'tracking_number' => 'TRACK-'.$order->order_number,
        ]);
    }

    public function test_delivery_list_excludes_preview_shipping_labels_from_display(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $order->shippingLine()->update([
            'courier_code' => 'preview',
            'courier_name' => 'PREVIEW',
            'service_code' => 'preview',
            'service_name' => 'Shipping method preview',
            'service_description' => 'Shipping method preview',
        ]);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries'))
            ->assertOk()
            ->assertDontSee('PREVIEW Shipping method preview')
            ->assertSee('Shipping service unavailable');
    }

    public function test_delivery_routes_are_store_scoped_and_reject_foreign_store_access(): void
    {
        $store = $this->createPublishedStore('first-store', 'first-store.localhost');
        $otherStore = $this->createPublishedStore('second-store', 'second-store.localhost');
        $merchant = $this->createMerchantAdmin($otherStore);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/deliveries/'.$order->id))
            ->assertNotFound();

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/packed'), ['return_to' => 'delivery'])
            ->assertNotFound();
    }

    public function test_orders_module_still_works_and_remains_distinct_from_delivery(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee('Payment status')
            ->assertSee('Payment activity')
            ->assertSee('Open delivery workspace')
            ->assertDontSee('Print packing slip')
            ->assertDontSee('Save tracking')
            ->assertDontSee('Mark as packed');
    }

    public function test_fulfillment_actions_and_print_routes_still_work_from_delivery_flow(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/packed'), ['return_to' => 'delivery'])
            ->assertRedirect('/admin/deliveries/'.$order->id)
            ->assertSessionHas('status', 'Order marked as packed.');

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/tracking'), [
                'return_to' => 'delivery',
                'courier_name' => 'JNE',
                'tracking_number' => 'TRACK-'.$order->order_number,
                'tracking_url' => 'https://tracking.example.test/'.$order->order_number,
                'notes' => 'Packed and ready for courier handoff.',
                'mark_as_shipped' => '1',
            ])
            ->assertRedirect('/admin/deliveries/'.$order->id)
            ->assertSessionHas('status', 'Tracking details were saved and the order was marked as shipped.');

        $order->refresh();
        $shipment = OrderShipment::query()->where('order_id', $order->id)->firstOrFail();

        $this->assertSame('shipped', $order->fulfillment_status);
        $this->assertSame('JNE', $shipment->courier_name);
        $this->assertSame('TRACK-'.$order->order_number, $shipment->tracking_number);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id.'/print/packing-slip'))
            ->assertOk()
            ->assertSee($order->order_number);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id.'/print/address-label'))
            ->assertOk()
            ->assertSee($order->order_number);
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
            'stock_on_hand' => 20,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        return [$product, $variant];
    }

    private function createDeliveryReadyOrder(Store $store, string $orderNumber): Order
    {
        $phoneSuffix = str_pad((string) (crc32($orderNumber) % 1000000000), 9, '0', STR_PAD_LEFT);

        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'user_id' => null,
            'name' => 'Delivery Test Customer',
            'email' => strtolower($orderNumber).'@example.test',
            'email_verified_at' => null,
            'phone_raw' => '08'.$phoneSuffix,
            'phone_normalized' => '628'.$phoneSuffix,
            'password' => null,
            'remember_token' => null,
            'whatsapp_opt_in' => false,
            'email_opt_in' => false,
        ]);

        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => $orderNumber,
            'customer_email_snapshot' => strtolower($orderNumber).'@example.test',
            'customer_phone_snapshot' => '081234567890',
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'fulfillment_status' => 'unfulfilled',
            'items_subtotal_amount' => 110000,
            'discount_code_snapshot' => null,
            'discount_type_snapshot' => null,
            'discount_value_snapshot' => null,
            'discount_amount' => 0,
            'items_subtotal_after_discount_amount' => 110000,
            'shipping_amount' => 12000,
            'total_amount' => 122000,
            'utm_source' => null,
            'utm_medium' => null,
            'utm_campaign' => null,
            'referrer' => null,
        ]);

        OrderShippingLine::query()->create([
            'order_id' => $order->id,
            'provider_code' => 'rajaongkir',
            'courier_code' => 'jne',
            'courier_name' => 'JNE',
            'service_code' => 'REG',
            'service_name' => 'REG',
            'service_description' => 'Regular',
            'shipping_type' => 'domestic',
            'etd_min_days' => 2,
            'etd_max_days' => 3,
            'etd_text' => '2-3 days',
            'cost_amount' => 12000,
            'currency' => 'IDR',
            'origin_snapshot_json' => [],
            'destination_snapshot_json' => [],
            'rate_payload_json' => [],
        ]);

        return $order;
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

    private function checkoutOrder(Store $store, Product $product): Order
    {
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRulesForStore($store);
        $this->prepareStoreShipping($store);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'checkout-'.$store->id.'@example.com',
            'name' => 'Checkout Shopper',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Example No. 1',
            'address_line2' => 'Unit 2',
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
            'event_key' => 'evt-paid-'.$attempt->id,
            'event_type' => 'payment.paid',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        return Transaction::query()->where('order_id', $order->id)->firstOrFail();
    }

    private function primaryHostname(Store $store): string
    {
        return (string) $store->domains()->where('is_primary', true)->value('hostname');
    }

    private function tenantUrl(string $path, string $hostname): string
    {
        return 'http://'.$hostname.$path;
    }

    private function centralUrl(string $path): string
    {
        return 'http://localhost'.$path;
    }
}
