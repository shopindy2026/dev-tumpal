<?php

namespace Tests\Feature;

use App\Filament\Pages\OrderDetail;
use App\Filament\Pages\Orders as OrdersPage;
use App\Filament\Widgets\OrderOverviewStats;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\Order;
use App\Models\PaymentAttempt;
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
use App\Services\MerchantAccessService;
use App\Services\StoreThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class MerchantOrderOperationsTest extends TestCase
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

    public function test_orders_list_renders_correctly(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders'))
            ->assertOk()
            ->assertSee('Pesanan')
            ->assertSee('Tinjau dan kelola pesanan pelanggan untuk tokomu.')
            ->assertSee('Semua')
            ->assertSee('Menunggu pembayaran')
            ->assertSee('Belum dibayar')
            ->assertSee('Kedaluwarsa')
            ->assertSee('Dibayar')
            ->assertSee('Direfund')
            ->assertSee('Nomor')
            ->assertSee('Pelanggan')
            ->assertSee('Pembayaran')
            ->assertSee('Pesanan')
            ->assertSee('Fulfillment')
            ->assertSee('Total harga')
            ->assertSee('Tanggal pesanan')
            ->assertSee('Filters')
            ->assertDontSee('fi-ta-filters-above-content', false)
            ->assertSee($order->order_number)
            ->assertSee('Menunggu pembayaran')
            ->assertSee('Terbuka')
            ->assertSee('Belum dipenuhi')
            ->assertSee('Lihat')
            ->assertDontSee('Summary actions and filters')
            ->assertDontSee('Orders table');
    }

    public function test_orders_table_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore();
        $otherStore = $this->createPublishedStore('other-orders-store', 'other-orders-store.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant);

        $component = Livewire::test(OrdersPage::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_orders_stats_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore();
        $otherStore = $this->createPublishedStore('other-orders-stats', 'other-orders-stats.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant);

        $component = Livewire::test(OrderOverviewStats::class, [
            'storeId' => $store->id,
            'paymentTab' => 'all',
        ]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_order_detail_record_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore();
        $otherStore = $this->createPublishedStore('other-order-detail', 'other-order-detail.localhost');
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        [$otherProduct] = $this->createCheckoutProduct($otherStore);
        $order = $this->checkoutOrder($store, $product);
        $foreignOrder = $this->checkoutOrder($otherStore, $otherProduct);

        $this->actingAs($merchant);

        $component = Livewire::test(OrderDetail::class, [
            'order' => (string) $order->id,
        ]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('orderRecord', $foreignOrder);
    }

    public function test_orders_list_payment_tabs_scope_records_without_changing_order_flows(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);

        $pendingOrder = $this->checkoutOrder($store, $product);
        $paidOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($paidOrder);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders?payment=paid'))
            ->assertOk()
            ->assertSee($paidOrder->order_number)
            ->assertDontSee($pendingOrder->order_number)
            ->assertSee('Dibayar');

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders?payment=pending'))
            ->assertOk()
            ->assertSee($pendingOrder->order_number)
            ->assertDontSee($paidOrder->order_number)
            ->assertSee('Menunggu pembayaran');
    }

    public function test_orders_list_stats_render_for_current_store_and_selected_payment_tab(): void
    {
        $store = $this->createPublishedStore();
        $otherStore = $this->createPublishedStore('other-shop', 'other-shop.localhost');
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        [$otherProduct] = $this->createCheckoutProduct($otherStore);

        $pendingOrder = $this->checkoutOrder($store, $product);
        $paidOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($paidOrder);

        $otherStorePaidOrder = $this->checkoutOrder($otherStore, $otherProduct);
        $this->markOrderPaidViaWebhook($otherStorePaidOrder);

        $allOrdersGrossSales = (int) $pendingOrder->total_amount + (int) $paidOrder->total_amount;
        $paidOrdersGrossSales = (int) $paidOrder->total_amount;

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders'))
            ->assertOk()
            ->assertSee('Pesanan')
            ->assertSee('Penjualan bruto')
            ->assertSee('Rata-rata nilai pesanan')
            ->assertSee('2')
            ->assertSee('IDR '.number_format($allOrdersGrossSales));

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders?payment=paid'))
            ->assertOk()
            ->assertSee('Pesanan')
            ->assertSee('Penjualan bruto')
            ->assertSee('Rata-rata nilai pesanan')
            ->assertSee('1')
            ->assertSee('IDR '.number_format($paidOrdersGrossSales))
            ->assertDontSee('IDR '.number_format((int) $otherStorePaidOrder->total_amount + $paidOrdersGrossSales));
    }

    public function test_orders_only_staff_cannot_see_order_finance_summary(): void
    {
        $store = $this->createPublishedStore();
        $staff = $this->createMerchantStaff($store, [MerchantAccessService::MODULE_ORDERS]);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $transaction = $this->markOrderPaidViaWebhook($order);

        $this->actingAs($staff)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertDontSee(__('Applied commission'))
            ->assertDontSee(__('Shopindy fee'))
            ->assertDontSee(__('Your amount'))
            ->assertDontSee('Refund reversals follow')
            ->assertDontSee((string) $transaction->transaction_number);
    }

    public function test_orders_stats_widget_uses_a_narrower_centered_filament_grid_layout(): void
    {
        $page = app(OrdersPage::class);
        $widget = app(OrderOverviewStats::class);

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

    public function test_tracking_url_rejects_non_http_schemes(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);

        $this->actingAs($merchant)
            ->from($this->centralUrl('/admin/orders/'.$order->id))
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/fulfillment/tracking'), [
                'courier_name' => 'JNE',
                'tracking_number' => 'TRACK-123',
                'tracking_url' => 'ftp://tracking.example.test/TRACK-123',
            ])
            ->assertRedirect($this->centralUrl('/admin/orders/'.$order->id))
            ->assertSessionHasErrors('tracking_url');

        $this->assertDatabaseMissing('order_shipments', [
            'order_id' => $order->id,
            'tracking_url' => 'ftp://tracking.example.test/TRACK-123',
        ]);
    }

    public function test_order_detail_renders_payment_and_snapshot_truth_correctly(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee('Order summary')
            ->assertSee($order->order_number)
            ->assertSee('Customer snapshot')
            ->assertSee('Checkout Shopper')
            ->assertSee('Order items')
            ->assertSee($product->title)
            ->assertSee('Payment status')
            ->assertSee('Menunggu pembayaran')
            ->assertSee('Payment activity')
            ->assertSee('Generate new payment link')
            ->assertSee('Stock reservation')
            ->assertSee('Stock is reserved while payment is pending.')
            ->assertSee('Actions')
            ->assertSee('Open delivery workspace')
            ->assertDontSee('Print packing slip')
            ->assertDontSee('Top summary card')
            ->assertDontSee('Payment attempt / retry detail');
    }

    public function test_order_detail_uses_filament_two_column_operational_sections(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee('Order summary')
            ->assertSee('Payment status')
            ->assertSee('Totals')
            ->assertSee('Actions')
            ->assertSee('Payment activity')
            ->assertDontSee('Payment attempt history');
    }

    public function test_order_detail_renders_summary_before_operational_columns(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);

        $content = $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->getContent();

        $summaryPosition = strpos($content, 'Order summary');
        $customerPosition = strpos($content, 'Customer snapshot');
        $itemsPosition = strpos($content, 'Order items');

        $this->assertIsInt($summaryPosition);
        $this->assertIsInt($customerPosition);
        $this->assertIsInt($itemsPosition);
        $this->assertLessThan($customerPosition, $summaryPosition);
        $this->assertLessThan($itemsPosition, $customerPosition);
    }

    public function test_order_detail_uses_immutable_sku_snapshot_after_catalog_changes(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product, $variant] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $snapshotSku = (string) $order->items()->firstOrFail()->sku_snapshot;

        $variant->forceFill(['sku' => 'CHANGED-AFTER-CHECKOUT'])->save();

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee($snapshotSku)
            ->assertDontSee('CHANGED-AFTER-CHECKOUT');
    }

    public function test_order_detail_displays_retry_blocker_and_never_links_unsafe_checkout_url(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $attempt = $order->latestVisiblePaymentAttempt();
        $this->assertNotNull($attempt);
        $attempt->forceFill(['provider_checkout_url' => 'javascript:alert(1)'])->save();
        $order->forceFill(['status' => 'closed'])->save();

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee('Payment follow-up')
            ->assertSee('This order is no longer open, so a new payment link cannot be generated.')
            ->assertDontSee('javascript:alert(1)', false)
            ->assertDontSee('Open latest checkout');
    }

    public function test_expired_and_paid_states_display_correctly(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product, $variant] = $this->createCheckoutProduct($store);
        $expiredOrder = $this->checkoutOrder($store, $product);
        $expiredAttempt = $expiredOrder->fresh()->latestVisiblePaymentAttempt();
        $this->assertNotNull($expiredAttempt);

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-expired-'.$expiredAttempt->id,
            'event_type' => 'payment.expired',
            'provider_payment_request_id' => $expiredAttempt->provider_payment_request_id,
            'requested_amount' => (int) $expiredAttempt->requested_amount,
            'business_id' => $expiredAttempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$expiredOrder->id))
            ->assertOk()
            ->assertSee('Pembayaran kedaluwarsa')
            ->assertSee('The reservation was released after payment expired.');

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'actor_user_id' => null,
            'event_type' => 'reservation_released',
            'quantity_delta' => 0,
            'stock_before' => 10,
            'stock_after' => 10,
            'reserved_before' => 1,
            'reserved_after' => 0,
            'reference_type' => Order::class,
            'reference_id' => $expiredOrder->id,
        ]);

        $paidOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($paidOrder);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$paidOrder->id))
            ->assertOk()
            ->assertSee('Dibayar')
            ->assertSee(__('Amount paid'))
            ->assertSee(__('Applied commission'))
            ->assertSee(__('Shopindy fee'))
            ->assertSee(__('Your amount'))
            ->assertSee('commission rate for this payment')
            ->assertSee('not deducted')
            ->assertSee('Stock was consumed when payment was confirmed.');

        $variant->refresh();
        $this->assertSame(9, (int) $variant->stock_on_hand);
        $this->assertSame(0, (int) $variant->reserved_quantity);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'actor_user_id' => null,
            'event_type' => 'stock_consumed_paid',
            'quantity_delta' => -1,
            'stock_before' => 10,
            'stock_after' => 9,
            'reserved_before' => 1,
            'reserved_after' => 0,
            'reference_type' => Order::class,
            'reference_id' => $paidOrder->id,
        ]);
    }

    public function test_generate_new_payment_link_action_appears_only_when_allowed(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $pendingOrder = $this->checkoutOrder($store, $product);
        $paidOrder = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($paidOrder);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$pendingOrder->id))
            ->assertOk()
            ->assertSee('Generate new payment link');

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$paidOrder->id))
            ->assertOk()
            ->assertDontSee('Generate new payment link')
            ->assertSee('This order has already been paid, so a new payment link is not available.');
    }

    public function test_retry_new_payment_link_does_not_corrupt_attempt_history_or_reservation_logic(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product, $variant] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $order->load('paymentIntent.paymentAttempts');
        $firstIntentId = $order->paymentIntent?->id;
        $firstAttempt = $order->paymentIntent?->paymentAttempts->first();

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/retry-payment'))
            ->assertRedirect('/admin/orders/'.$order->id)
            ->assertSessionHas('status', 'A fresh payment attempt is ready.');

        $order->refresh();
        $order->load('paymentIntent.paymentAttempts');

        $this->assertSame($firstIntentId, $order->paymentIntent?->id);
        $this->assertCount(2, $order->paymentIntent?->paymentAttempts ?? []);
        $this->assertSame(PaymentAttempt::STATUS_SUPERSEDED, $firstAttempt?->fresh()?->status);
        $this->assertSame(1, (int) $variant->fresh()->reserved_quantity);
        $this->assertDatabaseMissing('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'event_type' => 'reservation_reactivated',
        ]);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee('Attempt 2')
            ->assertSee('Superseded')
            ->assertSee('same order');

        $attempt = $order->latestVisiblePaymentAttempt();
        $this->assertNotNull($attempt);

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-expired-retry-history-'.$attempt->id,
            'event_type' => 'payment.expired',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/retry-payment'))
            ->assertRedirect('/admin/orders/'.$order->id)
            ->assertSessionHas('status', 'A fresh payment attempt is ready.');

        $variant->refresh();
        $this->assertSame(1, (int) $variant->reserved_quantity);

        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'actor_user_id' => $merchant->id,
            'event_type' => 'reservation_reactivated',
            'quantity_delta' => 0,
            'stock_before' => 10,
            'stock_after' => 10,
            'reserved_before' => 0,
            'reserved_after' => 1,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
        ]);
    }

    public function test_retry_fails_safely_when_stock_is_unavailable(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product, $variant] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();
        $this->assertNotNull($attempt);

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-expired-retry-'.$attempt->id,
            'event_type' => 'payment.expired',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $variant->forceFill([
            'stock_on_hand' => 0,
            'reserved_quantity' => 0,
        ])->save();

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/orders/'.$order->id.'/retry-payment'))
            ->assertRedirect('/admin/orders/'.$order->id)
            ->assertSessionHas('error', 'A new payment link cannot be generated because one or more items are now out of stock.');

        $order->refresh();
        $order->load('paymentIntent.paymentAttempts');

        $this->assertCount(1, $order->paymentIntent?->paymentAttempts ?? []);
        $this->assertSame(0, (int) $variant->fresh()->reserved_quantity);
    }

    public function test_order_detail_hides_returns_and_finance_shortcuts_for_staff_without_those_permissions(): void
    {
        $store = $this->createPublishedStore();
        $staff = $this->createMerchantStaff($store, [
            MerchantAccessService::MODULE_ORDERS,
        ]);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $this->markOrderPaidViaWebhook($order);

        $this->actingAs($staff)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee('Refunds')
            ->assertSee('Open delivery workspace')
            ->assertDontSee('Create return')
            ->assertDontSee('Request refund')
            ->assertDontSee('Record manual refund')
            ->assertDontSee('View related return / refund')
            ->assertDontSee('Open finance ledger');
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

    /**
     * @param  list<string>  $permissions
     */
    private function createMerchantStaff(Store $store, array $permissions): User
    {
        $user = User::factory()->create([
            'email' => $store->handle.'-staff@example.com',
            'password' => 'merchant-pass',
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => StoreUser::ROLE_STAFF,
            'permissions_json' => $permissions,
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

    private function markOrderPaidViaWebhook(Order $order): Transaction
    {
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();
        $this->assertNotNull($attempt);

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-paid-order-'.$order->id,
            'event_type' => 'payment.paid',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'processor_fee_amount' => 2500,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        return Transaction::query()->where('order_id', $order->id)->firstOrFail();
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
