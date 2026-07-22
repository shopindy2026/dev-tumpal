<?php

namespace Tests\Feature;

use App\Contracts\ManagedShippingGateway;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderAddress;
use App\Models\OrderItem;
use App\Models\OrderShipment;
use App\Models\OrderShippingLine;
use App\Models\Product;
use App\Models\ShipmentLabelDocument;
use App\Models\Store;
use App\Services\EnterprisePickupService;
use App\Services\EnterpriseShipmentCancellationService;
use App\Services\EnterpriseShipmentLabelService;
use App\Services\EnterpriseShipmentTrackingService;
use App\Services\MerchantDeliveryOperationsService;
use App\Services\MerchantFulfillmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class EnterpriseShipmentExecutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_paid_packed_order_can_book_pickup_generate_awb_label_and_tracking(): void
    {
        Queue::fake();
        Storage::fake('public');
        config()->set('media.disk', 'public');
        config()->set('services.rajaongkir_delivery.environment', 'sandbox');

        $order = $this->createManagedDeliveryOrder();
        $gateway = $this->mock(ManagedShippingGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createOrder')->once()->andReturn([
                'meta' => ['status' => 'success'],
                'data' => ['order_id' => 991, 'order_no' => 'KOM-991'],
            ]);
            $mock->shouldReceive('requestPickup')->once()->andReturn([
                'meta' => ['status' => 'success'],
                'data' => [['status' => 'success', 'order_no' => 'KOM-991', 'awb' => 'AWB-991']],
            ]);
            $mock->shouldReceive('generateLabel')->once()->andReturn([
                'meta' => ['status' => 'success'],
                'data' => ['path' => '/labels/991.pdf', 'base_64' => base64_encode('%PDF-1.4 enterprise-label')],
            ]);
            $mock->shouldReceive('orderDetail')->once()->andReturn([
                'meta' => ['status' => 'success'],
                'data' => [
                    'order_no' => 'KOM-991',
                    'awb' => 'AWB-991',
                    'order_status' => 'Dikirim',
                    'live_tracking_url' => 'https://tracking.example.test/AWB-991',
                ],
            ]);
            $mock->shouldReceive('airwayBillHistory')->once()->andReturn([
                'meta' => ['status' => 'success'],
                'data' => [
                    'airway_bill' => 'AWB-991',
                    'history' => [[
                        'code' => 'PICKED',
                        'status' => 'Dijemput',
                        'desc' => 'Package collected from merchant.',
                        'date' => '2026-07-12 11:00:00',
                    ]],
                ],
            ]);
        });
        $this->app->instance(ManagedShippingGateway::class, $gateway);

        $pickupService = app(EnterprisePickupService::class);
        $pickup = $pickupService->createRequest($order->store, [$order->id], [
            'pickup_date' => now()->addDay()->format('Y-m-d'),
            'pickup_time' => '10:00',
            'pickup_vehicle' => 'Motor',
        ], null);
        $pickup = $pickupService->process($pickup);

        $shipment = $order->shipment->fresh();
        $this->assertSame('booked', $shipment->booking_status);
        $this->assertSame('scheduled', $shipment->pickup_status);
        $this->assertSame('AWB-991', $shipment->awb_number);
        $this->assertSame('completed', $pickup->status);

        $label = app(EnterpriseShipmentLabelService::class)->generate($pickup, 'page_6');
        $this->assertSame('generated', $label->status);
        Storage::disk('public')->assertExists((string) $label->storage_path);
        $this->assertTrue($label->shipments()->whereKey($shipment->id)->exists());

        app(EnterpriseShipmentTrackingService::class)->sync($shipment);
        $shipment->refresh();

        $this->assertSame('in_transit', $shipment->delivery_status);
        $this->assertSame('shipped', $shipment->status);
        $this->assertSame('shipped', $order->fresh()->fulfillment_status);
        $this->assertDatabaseHas('shipment_tracking_events', [
            'order_shipment_id' => $shipment->id,
            'normalized_status' => 'picked_up',
            'description' => 'Package collected from merchant.',
        ]);
    }

    public function test_queued_pickup_cannot_be_submitted_twice(): void
    {
        Queue::fake();
        $order = $this->createManagedDeliveryOrder();
        $service = app(EnterprisePickupService::class);
        $schedule = [
            'pickup_date' => now()->addDay()->format('Y-m-d'),
            'pickup_time' => '10:00',
            'pickup_vehicle' => 'Motor',
        ];

        $service->createRequest($order->store, [$order->id], $schedule, null);

        $this->expectException(ValidationException::class);
        $service->createRequest($order->store, [$order->id], $schedule, null);
    }

    public function test_definite_booking_failure_releases_pickup_from_waiting_state(): void
    {
        Queue::fake();
        $order = $this->createManagedDeliveryOrder();
        $gateway = $this->mock(ManagedShippingGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createOrder')->once()->andThrow(new RuntimeException('Provider rejected the booking.'));
            $mock->shouldNotReceive('requestPickup');
        });
        $this->app->instance(ManagedShippingGateway::class, $gateway);

        $service = app(EnterprisePickupService::class);
        $pickup = $service->createRequest($order->store, [$order->id], [
            'pickup_date' => now()->addDay()->format('Y-m-d'),
            'pickup_time' => '10:00',
            'pickup_vehicle' => 'Mobil',
        ], null);
        $pickup = $service->process($pickup);

        $this->assertSame('failed', $pickup->status);
        $this->assertSame('failed', $order->shipment->fresh()->pickup_status);
        $this->assertDatabaseHas('shipping_pickup_request_items', [
            'shipping_pickup_request_id' => $pickup->id,
            'status' => 'booking_failed',
        ]);
    }

    public function test_managed_delivery_cannot_bypass_provider_with_manual_tracking_or_shipping(): void
    {
        $order = $this->createManagedDeliveryOrder();
        $service = app(MerchantFulfillmentService::class);
        $summary = $service->summary($order);

        $this->assertFalse($summary['can_save_tracking']);
        $this->assertFalse($summary['can_mark_shipped']);

        $this->expectException(ValidationException::class);
        $service->markShipped($order, $order->store);
    }

    public function test_bulk_preview_is_store_scoped_and_explains_excluded_orders(): void
    {
        $order = $this->createManagedDeliveryOrder();
        $foreignOrder = $this->createManagedDeliveryOrder();

        $preview = app(MerchantDeliveryOperationsService::class)->enterprisePickupPreview(
            $order->store,
            [$order->id, $foreignOrder->id],
        );

        $this->assertSame([$order->id], $preview['included']->pluck('id')->all());
        $this->assertCount(1, $preview['excluded']);
        $this->assertSame('Order is unavailable for this store.', $preview['excluded']->first()['reasons'][0]);
    }

    public function test_ambiguous_label_result_is_attached_and_never_called_twice(): void
    {
        Queue::fake();
        $order = $this->createManagedDeliveryOrder();
        $bookingGateway = $this->mock(ManagedShippingGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('createOrder')->once()->andReturn(['data' => ['order_id' => 991, 'order_no' => 'KOM-991']]);
            $mock->shouldReceive('requestPickup')->once()->andReturn([
                'data' => [['status' => 'success', 'order_no' => 'KOM-991', 'awb' => 'AWB-991']],
            ]);
        });
        $this->app->instance(ManagedShippingGateway::class, $bookingGateway);
        $pickupService = app(EnterprisePickupService::class);
        $pickup = $pickupService->createRequest($order->store, [$order->id], [
            'pickup_date' => now()->addDay()->format('Y-m-d'),
            'pickup_time' => '10:00',
            'pickup_vehicle' => 'Motor',
        ], null);
        $pickup = $pickupService->process($pickup);

        $labelGateway = $this->mock(ManagedShippingGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('generateLabel')->once()->andThrow(new ConnectionException('Timed out after submission.'));
        });
        $this->app->instance(ManagedShippingGateway::class, $labelGateway);
        $labelService = app(EnterpriseShipmentLabelService::class);

        try {
            $labelService->generate($pickup, 'page_6');
            $this->fail('An ambiguous provider timeout should be surfaced.');
        } catch (ConnectionException) {
            // The persisted result is asserted below.
        }

        $document = ShipmentLabelDocument::query()->latest('id')->firstOrFail();
        $this->assertSame('ambiguous', $document->status);
        $this->assertTrue($document->shipments()->whereKey($order->shipment->id)->exists());
        $this->assertDatabaseHas('shipment_provider_attempts', [
            'order_shipment_id' => $order->shipment->id,
            'operation' => 'label',
            'status' => 'ambiguous',
        ]);

        $this->assertSame($document->id, $labelService->generate($pickup, 'page_6')->id);
    }

    public function test_ambiguous_cancellation_is_locked_against_duplicate_submission(): void
    {
        $order = $this->createManagedDeliveryOrder();
        $shipment = $order->shipment;
        $shipment->forceFill([
            'provider_code' => 'rajaongkir_delivery',
            'provider_order_number' => 'KOM-CANCEL-1',
            'booking_status' => 'booked',
        ])->save();
        $gateway = $this->mock(ManagedShippingGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('cancelOrder')->once()->andThrow(new ConnectionException('Timed out after submission.'));
        });
        $this->app->instance(ManagedShippingGateway::class, $gateway);
        $service = app(EnterpriseShipmentCancellationService::class);

        try {
            $service->cancel($shipment);
            $this->fail('An ambiguous provider timeout should be surfaced.');
        } catch (ConnectionException) {
            // The persisted result is asserted below.
        }

        $this->assertSame('cancel_pending', $shipment->fresh()->booking_status);
        $this->assertDatabaseHas('shipment_provider_attempts', [
            'order_shipment_id' => $shipment->id,
            'operation' => 'cancel_order',
            'status' => 'ambiguous',
        ]);

        $this->expectException(ValidationException::class);
        $service->cancel($shipment->fresh());
    }

    private function createManagedDeliveryOrder(): Order
    {
        $store = Store::factory()->create(['name' => 'Enterprise Store']);
        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'name' => 'Customer',
            'email' => 'customer@example.test',
            'phone_raw' => '08123456789',
            'phone_normalized' => '628123456789',
        ]);
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Packed Product',
            'slug' => 'packed-product',
            'product_type' => 'general',
            'has_variants' => false,
            'price_amount' => 100000,
            'weight_grams' => 1000,
            'length_mm' => 200,
            'width_mm' => 150,
            'height_mm' => 100,
        ]);
        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-EXECUTION-1',
            'customer_email_snapshot' => $customer->email,
            'customer_phone_snapshot' => $customer->phone_raw,
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => 'paid',
            'fulfillment_status' => 'packed',
            'items_subtotal_amount' => 100000,
            'items_subtotal_after_discount_amount' => 100000,
            'discount_amount' => 0,
            'shipping_amount' => 18000,
            'total_amount' => 118000,
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'title_snapshot' => $product->title,
            'variant_snapshot' => null,
            'sku_snapshot' => 'SKU-1',
            'unit_price_amount' => 100000,
            'quantity' => 1,
            'line_subtotal_amount' => 100000,
            'weight_grams_snapshot' => 1000,
            'length_mm_snapshot' => 200,
            'width_mm_snapshot' => 150,
            'height_mm_snapshot' => 100,
        ]);
        OrderAddress::query()->create([
            'order_id' => $order->id,
            'type' => 'shipping',
            'recipient_name' => $customer->name,
            'phone' => $customer->phone_raw,
            'address_line1' => 'Receiver street',
            'province_id' => 0,
            'city_id' => 0,
            'subdistrict_id' => 0,
            'destination_snapshot_json' => ['provider_destination_id' => 202, 'label' => 'Receiver Destination'],
        ]);
        OrderShippingLine::query()->create([
            'order_id' => $order->id,
            'provider_code' => 'rajaongkir_delivery',
            'provider_environment' => 'sandbox',
            'courier_code' => 'jne',
            'courier_name' => 'JNE',
            'service_code' => 'REG23',
            'service_name' => 'REG23',
            'service_category' => 'regular',
            'cost_amount' => 18000,
            'shipping_cost_gross_amount' => 18000,
            'shipping_cashback_amount' => 4000,
            'shipping_cost_net_amount' => 14000,
            'currency' => 'IDR',
            'origin_snapshot_json' => [
                'provider_destination_id' => 101,
                'contact_name' => 'Store Sender',
                'phone' => '0811111111',
                'email' => 'sender@example.test',
                'address_line_1' => 'Sender street',
            ],
            'destination_snapshot_json' => ['provider_destination_id' => 202],
        ]);
        OrderShipment::query()->create([
            'order_id' => $order->id,
            'status' => 'packed',
            'packed_at' => now(),
        ]);

        return $order->fresh(['store', 'items', 'shippingAddress', 'shippingLine', 'shipment']);
    }
}
