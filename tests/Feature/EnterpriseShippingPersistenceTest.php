<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderShipment;
use App\Models\ShippingQuoteSnapshot;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnterpriseShippingPersistenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_enterprise_quote_is_store_scoped_and_expiring(): void
    {
        $store = Store::factory()->create();
        $quote = ShippingQuoteSnapshot::query()->create([
            'store_id' => $store->id,
            'quote_key' => (string) Str::uuid(),
            'provider_code' => 'rajaongkir_delivery',
            'provider_environment' => 'sandbox',
            'cart_fingerprint' => hash('sha256', 'cart'),
            'origin_payload_json' => ['provider_destination_id' => 1],
            'destination_payload_json' => ['provider_destination_id' => 2],
            'package_payload_json' => ['weight_grams' => 1000],
            'item_value_amount' => 100000,
            'rates_payload_json' => [['courier_code' => 'jne']],
            'quoted_at' => now(),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->assertTrue($quote->isUsable());
        $this->assertSame($store->id, $quote->store->id);
    }

    public function test_one_order_still_has_only_one_shipment_and_one_provider_awb(): void
    {
        $store = Store::factory()->create();
        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'name' => 'Delivery Customer',
            'email' => 'delivery@example.test',
            'phone_raw' => '08123456789',
            'phone_normalized' => '628123456789',
        ]);
        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-ENTERPRISE-1',
            'customer_email_snapshot' => $customer->email,
            'customer_phone_snapshot' => $customer->phone_raw,
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => 'paid',
            'fulfillment_status' => 'packed',
            'items_subtotal_amount' => 100000,
            'discount_amount' => 0,
            'shipping_amount' => 18000,
            'total_amount' => 118000,
        ]);
        OrderShipment::query()->create([
            'order_id' => $order->id,
            'status' => 'packed',
            'provider_code' => 'rajaongkir_delivery',
            'provider_environment' => 'sandbox',
            'provider_order_number' => 'KOM-ONE',
            'awb_number' => 'AWB-ONE',
            'tracking_source' => 'provider',
        ]);

        $this->assertDatabaseCount('order_shipments', 1);
        $this->assertSame('AWB-ONE', $order->fresh('shipment')->shipment?->awb_number);
    }
}
