<?php

namespace Tests\Feature;

use App\Filament\Pages\OrderRefundCreate;
use App\Filament\Pages\OrderReturnCreate;
use App\Filament\Pages\ReturnDetail;
use App\Filament\Pages\Returns;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderAddress;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderShippingLine;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\PaymentProviderAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CreateRefundService;
use App\Services\CreateReturnService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StoreThemeService;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class MerchantReturnsRefundsUiTest extends TestCase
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
                    'id' => 'subacct-'.($payload['metadata']['store_id'] ?? 'test'),
                    'status' => 'ACTIVE',
                ], 200),
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/sessions' => Http::response([
                    'id' => 'sess-'.($payload['metadata']['payment_attempt_id'] ?? 'test'),
                    'status' => 'ACTIVE',
                    'payment_link_url' => 'https://checkout.xendit.test/sessions/'.($payload['metadata']['payment_attempt_id'] ?? 'test'),
                    'payment_request_id' => 'pr-'.($payload['metadata']['payment_attempt_id'] ?? 'test'),
                    'expires_at' => now()->addDay()->toIso8601String(),
                ], 200),
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/refunds' => Http::response([
                    'id' => 'rfd-'.($payload['reference_id'] ?? 'test'),
                    'status' => 'PENDING',
                    'payment_request_id' => $payload['payment_request_id'] ?? null,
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

    public function test_returns_list_renders_empty_state_and_filters(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant)
            ->get('/admin/returns')
            ->assertOk()
            ->assertSee(__('merchant.pages.returns.title'))
            ->assertSee(__('merchant.pages.returns.subheading'))
            ->assertSee('data-returns-table-shell', false)
            ->assertSee('max-w-6xl', false)
            ->assertSee(__('No returns yet'))
            ->assertSee(__('Returned items and refund operations will appear here.'));
    }

    public function test_returns_list_uses_filament_table_records(): void
    {
        $store = $this->createPublishedStore('returns-table', 'returns-table.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store);
        $returnRecord = $this->createReturnRecord($order, $merchant, quantity: 1, restockToSellable: false);

        $this->actingAs($merchant);

        Livewire::test(Returns::class)
            ->assertCanSeeTableRecords([$returnRecord])
            ->searchTable($returnRecord->return_number)
            ->assertCanSeeTableRecords([$returnRecord]);
    }

    public function test_returns_table_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore('returns-tamper', 'returns-tamper.localhost');
        $otherStore = $this->createPublishedStore('returns-tamper-other', 'returns-tamper-other.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $ownOrder = $this->createPaidOrderFixture($store);
        $foreignMerchant = $this->createMerchantAdmin($otherStore);
        $foreignOrder = $this->createPaidOrderFixture($otherStore);
        $ownReturn = $this->createReturnRecord($ownOrder, $merchant, quantity: 1, restockToSellable: false);
        $foreignReturn = $this->createReturnRecord($foreignOrder, $foreignMerchant, quantity: 1, restockToSellable: false);

        $component = Livewire::actingAs($merchant)
            ->test(Returns::class)
            ->assertCanSeeTableRecords([$ownReturn])
            ->assertCanNotSeeTableRecords([$foreignReturn]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_returns_page_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createPublishedStore('returns-access', 'returns-access.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store);
        $this->createReturnRecord($order, $merchant, quantity: 1, restockToSellable: false);

        $component = Livewire::actingAs($merchant)
            ->test(Returns::class);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $merchant->id)
            ->delete();
        auth()->setUser($merchant->fresh());

        $thrown = false;

        try {
            $method = new \ReflectionMethod(Returns::class, 'returnsTableQuery');
            $method->setAccessible(true);
            $method->invoke($component->instance())->count();
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
    }

    public function test_return_detail_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createPublishedStore('returns-detail-access', 'returns-detail-access.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store);
        $returnRecord = $this->createReturnRecord($order, $merchant, quantity: 1, restockToSellable: false);

        $component = Livewire::actingAs($merchant)
            ->test(ReturnDetail::class, [
                'returnRecord' => (string) $returnRecord->id,
            ])
            ->assertSee($returnRecord->return_number);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $merchant->id)
            ->delete();
        auth()->setUser($merchant->fresh());

        $thrown = false;

        try {
            $method = new \ReflectionMethod(ReturnDetail::class, 'getViewData');
            $method->setAccessible(true);
            $method->invoke($component->instance());
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
    }

    public function test_order_return_create_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createPublishedStore('returns-create-access', 'returns-create-access.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store);

        $component = Livewire::actingAs($merchant)
            ->test(OrderReturnCreate::class, [
                'order' => (string) $order->id,
            ])
            ->assertSee($order->order_number);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $merchant->id)
            ->delete();
        auth()->setUser($merchant->fresh());

        $thrown = false;

        try {
            $method = new \ReflectionMethod(OrderReturnCreate::class, 'getViewData');
            $method->setAccessible(true);
            $method->invoke($component->instance());
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
    }

    public function test_order_refund_create_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createPublishedStore('returns-refund-access', 'returns-refund-access.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store, automaticRefundSupported: false);

        $component = Livewire::actingAs($merchant)
            ->test(OrderRefundCreate::class, [
                'order' => (string) $order->id,
            ])
            ->assertSee($order->order_number);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $merchant->id)
            ->delete();
        auth()->setUser($merchant->fresh());

        $thrown = false;

        try {
            $method = new \ReflectionMethod(OrderRefundCreate::class, 'getViewData');
            $method->setAccessible(true);
            $method->invoke($component->instance());
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
    }

    public function test_create_return_persists_return_items_and_can_continue_to_refund(): void
    {
        $store = $this->createPublishedStore('returns-create', 'returns-create.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store);
        $orderItem = $order->items()->firstOrFail();
        $variant = $orderItem->variant()->firstOrFail();

        $this->actingAs($merchant)
            ->post('/admin/orders/'.$order->id.'/returns', [
                'items' => [
                    $orderItem->id => [
                        'quantity' => 1,
                        'restock_to_sellable' => '1',
                        'reason' => 'damaged',
                        'notes' => 'box crushed',
                    ],
                ],
                'reason' => 'Customer return',
                'notes' => 'Review before refund.',
                'continue_to_refund' => '1',
            ])
            ->assertRedirect('/admin/orders/'.$order->id.'/refunds/create?return_id=1');

        $returnRecord = OrderReturn::query()->firstOrFail();
        $variant->refresh();

        $this->assertSame(OrderReturn::STATUS_OPEN, $returnRecord->status);
        $this->assertSame('Customer return', $returnRecord->reason);
        $this->assertDatabaseHas('return_items', [
            'return_id' => $returnRecord->id,
            'order_item_id' => $orderItem->id,
            'quantity' => 1,
            'restock_to_sellable' => 1,
            'reason' => 'damaged',
            'notes' => 'box crushed',
        ]);
        $this->assertSame(10, (int) $variant->stock_on_hand);
    }

    public function test_cannot_return_more_than_remaining_returnable_quantity(): void
    {
        $store = $this->createPublishedStore('returns-remaining', 'returns-remaining.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store);
        $orderItem = $order->items()->firstOrFail();

        $this->createReturnRecord($order, $merchant, quantity: 1, restockToSellable: false);

        $this->actingAs($merchant)
            ->from('/admin/orders/'.$order->id.'/returns/create')
            ->post('/admin/orders/'.$order->id.'/returns', [
                'items' => [
                    $orderItem->id => [
                        'quantity' => 1,
                        'restock_to_sellable' => '0',
                    ],
                ],
                'continue_to_refund' => '0',
            ])
            ->assertRedirect('/admin/orders/'.$order->id.'/returns/create')
            ->assertSessionHasErrors([
                'items.'.$orderItem->id.'.quantity' => 'Return quantity cannot exceed the remaining returnable quantity.',
            ]);
    }

    public function test_restock_toggle_affects_inventory_truth_only_when_return_is_completed(): void
    {
        $store = $this->createPublishedStore('returns-restock', 'returns-restock.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store);
        $orderItem = $order->items()->firstOrFail();
        $variant = $orderItem->variant()->firstOrFail();

        $returnRecord = $this->createReturnRecord($order, $merchant, quantity: 1, restockToSellable: true);

        $variant->refresh();
        $this->assertSame(10, (int) $variant->stock_on_hand);

        $this->actingAs($merchant)
            ->post('/admin/returns/'.$returnRecord->id.'/complete')
            ->assertRedirect('/admin/returns/'.$returnRecord->id);

        $returnRecord->refresh();
        $variant->refresh();

        $this->assertSame(OrderReturn::STATUS_COMPLETED, $returnRecord->status);
        $this->assertSame(11, (int) $variant->stock_on_hand);
        $this->assertDatabaseHas('return_items', [
            'return_id' => $returnRecord->id,
            'order_item_id' => $orderItem->id,
            'processed_at' => $returnRecord->items()->firstOrFail()->processed_at,
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'store_id' => $store->id,
            'product_id' => $orderItem->product_id,
            'variant_id' => $variant->id,
            'actor_user_id' => $merchant->id,
            'event_type' => 'restocked_return',
            'quantity_delta' => 1,
            'stock_before' => 10,
            'stock_after' => 11,
            'reserved_before' => 0,
            'reserved_after' => 0,
            'reference_type' => OrderReturn::class,
            'reference_id' => $returnRecord->id,
        ]);
    }

    public function test_order_detail_renders_refund_section_actions(): void
    {
        $store = $this->createPublishedStore('returns-order-detail', 'returns-order-detail.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store);

        $this->actingAs($merchant)
            ->get('/admin/orders/'.$order->id)
            ->assertOk()
            ->assertSee(__('Refunds'))
            ->assertSee(__('Refund status summary'))
            ->assertSee(__('Automatic refund availability'))
            ->assertSee(__('Record manual refund'))
            ->assertSee(__('Create return'));
    }

    public function test_automatic_refund_request_behaves_correctly_where_supported(): void
    {
        $store = $this->createPublishedStore('returns-auto-refund', 'returns-auto-refund.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store, automaticRefundSupported: true);
        $returnRecord = $this->createReturnRecord($order, $merchant, quantity: 1, restockToSellable: false);
        $transaction = $order->transactions()->firstOrFail();

        $this->actingAs($merchant)
            ->post('/admin/transactions/'.$transaction->id.'/refund-requests', [
                'amount' => 30000,
                'mode' => 'automatic',
                'reason' => 'customer_request',
                'notes' => 'Automatic refund from return detail.',
                'return_id' => $returnRecord->id,
                'redirect_context' => 'return',
            ])
            ->assertRedirect('/admin/returns/'.$returnRecord->id);

        $refund = Refund::query()->latest('id')->firstOrFail();
        $returnRecord->refresh();

        $this->assertSame(Refund::MODE_AUTOMATIC, $refund->refund_mode);
        $this->assertSame(Refund::STATUS_PROCESSING, $refund->status);
        $this->assertNotEmpty($refund->provider_refund_id);
        $this->assertSame($transaction->provider_payment_request_id, $refund->xendit_payment_request_id);
        $this->assertSame('subacct-'.$store->id, $refund->xendit_for_user_id);
        $this->assertSame($returnRecord->id, $refund->return_id);
        $this->assertSame(OrderReturn::STATUS_PROCESSING, $returnRecord->status);

        Http::assertSent(function (HttpRequest $request) use ($transaction, $store): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/refunds'
                && $request->hasHeader('for-user-id', 'subacct-'.$store->id)
                && ($payload['payment_request_id'] ?? null) === $transaction->provider_payment_request_id
                && ($payload['amount'] ?? null) === 30000;
        });
    }

    public function test_manual_refund_record_behaves_correctly_when_automatic_is_unavailable(): void
    {
        $store = $this->createPublishedStore('returns-manual-refund', 'returns-manual-refund.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store, automaticRefundSupported: false);
        $returnRecord = $this->createReturnRecord($order, $merchant, quantity: 1, restockToSellable: false);
        $transaction = $order->transactions()->firstOrFail();

        $this->actingAs($merchant)
            ->post('/admin/transactions/'.$transaction->id.'/refund-requests', [
                'amount' => 25000,
                'mode' => 'manual',
                'reason' => 'manual_adjustment',
                'notes' => 'Refunded offline.',
                'return_id' => $returnRecord->id,
                'redirect_context' => 'return',
            ])
            ->assertRedirect('/admin/returns/'.$returnRecord->id);

        $refund = Refund::query()->latest('id')->firstOrFail();
        $transaction->refresh();
        $order->refresh();
        $returnRecord->refresh();

        $this->assertSame(Refund::MODE_MANUAL, $refund->refund_mode);
        $this->assertSame(Refund::STATUS_SUCCEEDED, $refund->status);
        $this->assertSame(25000, (int) $refund->succeeded_amount);
        $this->assertSame(Transaction::STATUS_PARTIALLY_REFUNDED, $transaction->status);
        $this->assertSame(Order::PAYMENT_STATUS_PARTIALLY_REFUNDED, $order->payment_status);
        $this->assertSame(OrderReturn::STATUS_PROCESSING, $returnRecord->status);
    }

    public function test_refund_status_displays_correctly_on_return_and_order_detail(): void
    {
        $store = $this->createPublishedStore('returns-status', 'returns-status.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store, automaticRefundSupported: false);
        $returnRecord = $this->createReturnRecord($order, $merchant, quantity: 1, restockToSellable: false);
        $transaction = $order->transactions()->firstOrFail();

        $this->actingAs($merchant)
            ->post('/admin/transactions/'.$transaction->id.'/refund-requests', [
                'amount' => 20000,
                'mode' => 'manual',
                'reason' => 'manual_adjustment',
                'notes' => 'Refunded via bank transfer.',
                'return_id' => $returnRecord->id,
                'redirect_context' => 'return',
            ])
            ->assertRedirect('/admin/returns/'.$returnRecord->id);

        $this->actingAs($merchant)
            ->get('/admin/returns/'.$returnRecord->id)
            ->assertOk()
            ->assertSee(__('Refund section'))
            ->assertSee(__('Refunded'))
            ->assertSee('IDR 20,000');

        $this->actingAs($merchant)
            ->get('/admin/orders/'.$order->id)
            ->assertOk()
            ->assertSee(__('Refunds'))
            ->assertSee(__('Refunded'))
            ->assertSee('IDR 20,000');
    }

    public function test_failed_refund_state_displays_truthfully_on_return_and_order_detail(): void
    {
        $store = $this->createPublishedStore('returns-failed-refund', 'returns-failed-refund.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store, automaticRefundSupported: true);
        $returnRecord = $this->createReturnRecord($order, $merchant, quantity: 1, restockToSellable: false);
        $transaction = $order->transactions()->firstOrFail();

        $this->actingAs($merchant)
            ->post('/admin/transactions/'.$transaction->id.'/refund-requests', [
                'amount' => 30000,
                'mode' => 'automatic',
                'reason' => 'customer_request',
                'notes' => 'Provider-backed refund expected to fail.',
                'return_id' => $returnRecord->id,
                'redirect_context' => 'return',
            ])
            ->assertRedirect('/admin/returns/'.$returnRecord->id);

        $refund = Refund::query()->latest('id')->firstOrFail();

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-refund-failed-'.$refund->id,
            'event_type' => 'refund.failed',
            'provider_refund_id' => $refund->provider_refund_id,
            'payment_request_id' => $refund->xendit_payment_request_id,
            'failure_code' => 'INSUFFICIENT_BALANCE',
            'failure_message' => 'Balance top up required before retrying the refund.',
            'status' => 'FAILED',
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $refund->refresh();

        $this->assertSame(Refund::STATUS_FAILED, $refund->status);
        $this->assertSame('INSUFFICIENT_BALANCE', $refund->failure_code);

        $this->actingAs($merchant)
            ->get('/admin/returns/'.$returnRecord->id)
            ->assertOk()
            ->assertSee(__('Refund failed'))
            ->assertSee('Balance top up required before retrying the refund.');

        $this->actingAs($merchant)
            ->get('/admin/orders/'.$order->id)
            ->assertOk()
            ->assertSee(__('Refund failed'))
            ->assertSee('Balance top up required before retrying the refund.');
    }

    public function test_return_detail_route_is_store_scoped(): void
    {
        $storeA = $this->createPublishedStore('returns-store-a', 'returns-store-a.localhost');
        $merchantA = $this->createMerchantAdmin($storeA);
        $orderA = $this->createPaidOrderFixture($storeA);
        $returnRecord = $this->createReturnRecord($orderA, $merchantA, quantity: 1, restockToSellable: false);

        $storeB = $this->createPublishedStore('returns-store-b', 'returns-store-b.localhost');
        $merchantB = $this->createMerchantAdmin($storeB);

        $this->actingAs($merchantB)
            ->get('/admin/returns/'.$returnRecord->id)
            ->assertNotFound();
    }

    public function test_refund_request_rejects_return_from_different_order_in_same_store(): void
    {
        $store = $this->createPublishedStore('returns-same-store-scope', 'returns-same-store-scope.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $refundOrder = $this->createPaidOrderFixture($store);
        $returnOrder = $this->createPaidOrderFixture($store);
        $returnRecord = $this->createReturnRecord($returnOrder, $merchant);
        $transaction = $refundOrder->transactions()->firstOrFail();

        $this->actingAs($merchant)
            ->post('/admin/transactions/'.$transaction->id.'/refund-requests', [
                'amount' => 1000,
                'mode' => Refund::MODE_MANUAL,
                'return_id' => $returnRecord->id,
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('refunds', [
            'transaction_id' => $transaction->id,
            'return_id' => $returnRecord->id,
        ]);
        $this->assertSame(OrderReturn::STATUS_OPEN, $returnRecord->fresh()->status);
    }

    public function test_create_return_service_rejects_orders_outside_the_merchant_membership(): void
    {
        $store = $this->createPublishedStore('returns-service-store', 'returns-service-store.localhost');
        $foreignStore = $this->createPublishedStore('returns-service-foreign', 'returns-service-foreign.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $foreignOrder = $this->createPaidOrderFixture($foreignStore);
        $foreignOrderItem = $foreignOrder->items()->firstOrFail();

        $thrown = false;

        try {
            app(CreateReturnService::class)->create(
                $foreignOrder->fresh(['items.variant']),
                $merchant,
                [
                    $foreignOrderItem->id => [
                        'quantity' => 1,
                        'restock_to_sellable' => false,
                    ],
                ],
                'Forged return',
                null,
            );
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        $this->assertDatabaseMissing('returns', [
            'order_id' => $foreignOrder->id,
            'created_by_user_id' => $merchant->id,
        ]);
    }

    public function test_create_refund_service_rejects_foreign_return_records(): void
    {
        $store = $this->createPublishedStore('refund-service-store', 'refund-service-store.localhost');
        $foreignStore = $this->createPublishedStore('refund-service-foreign', 'refund-service-foreign.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $foreignMerchant = $this->createMerchantAdmin($foreignStore);
        $refundOrder = $this->createPaidOrderFixture($store, automaticRefundSupported: false);
        $foreignOrder = $this->createPaidOrderFixture($foreignStore, automaticRefundSupported: false);
        $foreignReturn = $this->createReturnRecord($foreignOrder, $foreignMerchant);
        $transaction = $refundOrder->transactions()->firstOrFail();

        $thrown = false;

        try {
            app(CreateRefundService::class)->create(
                $transaction,
                1000,
                'Forged return link',
                null,
                Refund::MODE_MANUAL,
                $foreignReturn,
            );
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        $this->assertDatabaseMissing('refunds', [
            'transaction_id' => $transaction->id,
            'return_id' => $foreignReturn->id,
        ]);
        $this->assertSame(OrderReturn::STATUS_OPEN, $foreignReturn->fresh()->status);
    }

    public function test_refund_create_page_hides_automatic_mode_when_unsupported(): void
    {
        $store = $this->createPublishedStore('returns-refund-page', 'returns-refund-page.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->createPaidOrderFixture($store, automaticRefundSupported: false);

        $this->actingAs($merchant)
            ->get('/admin/orders/'.$order->id.'/refunds/create')
            ->assertOk()
            ->assertSee(__('merchant.pages.returns.refund_title'))
            ->assertSee(__('Provider refund'))
            ->assertSee(__('Unavailable'))
            ->assertSee(__('Manual refund'))
            ->assertSee(__('Available'));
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
        $productSequence = Product::query()
            ->where('store_id', $store->id)
            ->count() + 1;

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Checkout Tee',
            'slug' => 'checkout-tee-'.$store->id.'-'.$productSequence,
            'description_html' => 'Checkout test product.',
            'product_type' => 'fashion',
            'has_variants' => false,
            'price_amount' => 110000,
            'weight_grams' => 200,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'CHECKOUT-'.$store->id.'-'.$productSequence,
            'price_amount' => 110000,
            'stock_on_hand' => 10,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        return [$product, $variant];
    }

    private function createPaidOrderFixture(Store $store, bool $automaticRefundSupported = true): Order
    {
        $fixtureSequence = Order::query()
            ->where('store_id', $store->id)
            ->count() + 1;
        $customerPhone = '0812345678'.str_pad((string) $fixtureSequence, 2, '0', STR_PAD_LEFT);

        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'user_id' => null,
            'name' => 'Return Customer',
            'email' => 'return-customer-'.$store->id.'-'.$fixtureSequence.'@example.com',
            'email_verified_at' => now(),
            'phone_raw' => $customerPhone,
            'phone_normalized' => PhoneNormalizer::normalize($customerPhone),
            'password' => 'secret-pass',
            'remember_token' => null,
            'whatsapp_opt_in' => true,
            'email_opt_in' => true,
        ]);

        [$product, $variant] = $this->createCheckoutProduct($store);
        $defaults = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);

        if ($automaticRefundSupported && $defaults['provider_account'] !== null) {
            $defaults['provider_account']->forceFill([
                'provider_account_id' => 'subacct-'.$store->id,
                'status' => PaymentProviderAccount::STATUS_ACTIVE,
                'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
                'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
                'payments_enabled' => true,
            ])->save();
        }

        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-RET-'.$store->id.'-'.$fixtureSequence,
            'customer_email_snapshot' => $customer->email,
            'customer_phone_snapshot' => $customer->phone_raw,
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => 'paid',
            'fulfillment_status' => 'unfulfilled',
            'items_subtotal_amount' => 110000,
            'discount_amount' => 0,
            'shipping_amount' => 20000,
            'total_amount' => 130000,
            'utm_source' => null,
            'utm_medium' => null,
            'utm_campaign' => null,
            'referrer' => null,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'title_snapshot' => $product->title,
            'variant_snapshot' => $variant->label(),
            'unit_price_amount' => 110000,
            'quantity' => 1,
            'line_subtotal_amount' => 110000,
        ]);

        $paymentIntent = PaymentIntent::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'intent_number' => 'PI-RET-'.$order->id,
            'amount' => 130000,
            'currency' => 'IDR',
            'status' => PaymentIntent::STATUS_PAID,
            'expires_at' => now()->addDay(),
            'paid_at' => now(),
            'canceled_at' => null,
            'metadata_json' => ['order_number' => $order->order_number],
        ]);

        $paymentAttempt = PaymentAttempt::query()->create([
            'payment_intent_id' => $paymentIntent->id,
            'payment_provider_account_id' => $defaults['provider_account']->id,
            'attempt_number' => 1,
            'provider_code' => 'xendit',
            'payment_method_code' => 'virtual_account',
            'provider_reference_id' => 'sess-'.$order->id,
            'provider_payment_request_id' => 'pr-'.$order->id,
            'provider_checkout_url' => 'https://checkout.xendit.test/orders/'.$order->id,
            'status' => PaymentAttempt::STATUS_PAID,
            'requested_amount' => 130000,
            'currency' => 'IDR',
            'expires_at' => now()->addDay(),
            'paid_at' => now(),
            'expired_at' => null,
            'failed_at' => null,
            'request_payload_json' => ['source' => 'test_fixture'],
            'raw_response_json' => ['source' => 'test_fixture'],
        ]);

        Transaction::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'payment_intent_id' => $paymentIntent->id,
            'payment_attempt_id' => $paymentAttempt->id,
            'transaction_number' => 'TXN-RET-'.$order->id,
            'provider_code' => 'xendit',
            'provider_reference_id' => 'pay-'.$order->id,
            'provider_payment_request_id' => 'req-'.$order->id,
            'payment_method_code' => 'virtual_account',
            'gross_amount' => 130000,
            'provider_fee_amount' => 0,
            'platform_fee_amount' => 0,
            'net_amount' => 130000,
            'currency' => 'IDR',
            'fee_rule_version' => 1,
            'status' => Transaction::STATUS_PAID,
            'release_mode_snapshot' => 'delay_days',
            'release_delay_days_snapshot' => 7,
            'requires_manual_review_snapshot' => true,
            'release_status' => Transaction::RELEASE_PENDING,
            'expected_release_at' => now()->addDays(7),
            'released_to_available_at' => null,
            'paid_at' => now(),
            'settled_at' => null,
            'metadata_json' => ['order_number' => $order->order_number],
        ]);

        OrderAddress::query()->create([
            'order_id' => $order->id,
            'type' => 'shipping',
            'recipient_name' => $customer->name ?? 'Customer',
            'phone' => $customer->phone_raw,
            'address_line1' => 'Jl. Example No. 10',
            'address_line2' => null,
            'province_id' => 31,
            'city_id' => 3171,
            'subdistrict_id' => 3171010,
            'postal_code' => '10110',
        ]);

        OrderShippingLine::query()->create([
            'order_id' => $order->id,
            'provider_code' => 'rajaongkir',
            'courier_code' => 'jne',
            'courier_name' => 'JNE',
            'service_code' => 'reg',
            'service_name' => 'JNE REG',
            'service_description' => 'Regular service',
            'shipping_type' => 'regular',
            'etd_min_days' => 2,
            'etd_max_days' => 3,
            'etd_text' => '2-3 days',
            'cost_amount' => 20000,
            'currency' => 'IDR',
            'origin_snapshot_json' => [],
            'destination_snapshot_json' => [],
            'rate_payload_json' => [],
        ]);

        return $order->fresh(['items.variant', 'transactions.refunds']);
    }

    private function createReturnRecord(Order $order, User $merchant, int $quantity = 1, bool $restockToSellable = false): OrderReturn
    {
        $orderItem = $order->items()->firstOrFail();

        /** @var OrderReturn $returnRecord */
        $returnRecord = app(CreateReturnService::class)->create(
            $order->fresh(['items.variant']),
            $merchant,
            [
                $orderItem->id => [
                    'quantity' => $quantity,
                    'restock_to_sellable' => $restockToSellable,
                    'reason' => 'damaged',
                    'notes' => 'box crushed',
                ],
            ],
            'Customer return',
            'Review before refund.',
        );

        return $returnRecord;
    }
}
