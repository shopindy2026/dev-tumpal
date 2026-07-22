<?php

namespace App\Services;

use App\Contracts\ManagedShippingGateway;
use App\Models\Order;
use App\Models\OrderShipment;
use App\Models\ShipmentProviderAttempt;
use App\Models\Store;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EnterpriseShipmentBookingService
{
    public function __construct(private readonly ManagedShippingGateway $gateway) {}

    public function book(Order $order, Store $store): OrderShipment
    {
        [$shipment, $attempt, $payload] = DB::transaction(function () use ($order, $store): array {
            $locked = Order::query()->with(['shipment', 'items', 'shippingAddress', 'shippingLine'])->where('store_id', $store->id)->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->assertEligible($locked);
            $shipment = $locked->shipment;

            if (! $shipment instanceof OrderShipment) {
                throw ValidationException::withMessages(['shipment' => 'Mark the order as packed before generating an AWB.']);
            }

            if ($shipment->booking_status === 'booked') {
                return [$shipment, null, null];
            }

            if (in_array($shipment->booking_status, ['booking', 'unknown'], true)) {
                throw ValidationException::withMessages(['shipment' => 'An existing provider booking is still processing or has an unknown result.']);
            }

            $payload = $this->payload($locked);
            $attempt = ShipmentProviderAttempt::query()->create([
                'store_id' => $store->id, 'order_shipment_id' => $shipment->id, 'operation' => 'create_order',
                'attempt_key' => (string) Str::uuid(), 'status' => 'processing', 'request_json' => $payload, 'started_at' => now(),
            ]);
            $shipment->forceFill([
                'provider_code' => 'rajaongkir_delivery',
                'provider_environment' => config('services.rajaongkir_delivery.environment', 'sandbox'),
                'courier_name' => $locked->shippingLine?->courier_name,
                'booking_status' => 'booking', 'booking_requested_at' => now(), 'last_provider_error' => null,
            ])->save();

            return [$shipment, $attempt, $payload];
        });

        if ($attempt === null) {
            return $shipment;
        }

        try {
            $response = $this->gateway->createOrder($payload);
        } catch (ConnectionException $exception) {
            $this->fail($shipment, $attempt, 'unknown', $exception->getMessage(), 'ambiguous');
            throw ValidationException::withMessages(['shipment' => 'Shipment booking has an unknown provider result and needs reconciliation before retrying.']);
        } catch (\Throwable $exception) {
            $this->fail($shipment, $attempt, 'failed', $exception->getMessage(), 'rejected');
            throw $exception;
        }

        return DB::transaction(function () use ($shipment, $attempt, $response): OrderShipment {
            $locked = OrderShipment::query()->whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'provider_order_id' => (string) data_get($response, 'data.order_id'),
                'provider_order_number' => (string) data_get($response, 'data.order_no'),
                'booking_status' => 'booked', 'booked_at' => now(), 'provider_payload_json' => $response,
            ])->save();
            $attempt->forceFill(['status' => 'succeeded', 'response_json' => $response, 'finished_at' => now()])->save();

            return $locked->fresh();
        });
    }

    private function assertEligible(Order $order): void
    {
        if (! in_array((string) $order->payment_status, [Order::PAYMENT_STATUS_PAID, Order::PAYMENT_STATUS_PARTIALLY_REFUNDED], true)
            || $order->status !== 'open' || $order->fulfillment_status !== 'packed') {
            throw ValidationException::withMessages(['shipment' => 'Only paid, open, packed orders can generate an AWB.']);
        }

        if ($order->shippingLine?->provider_code !== 'rajaongkir_delivery' || $order->shippingLine?->service_category !== 'regular') {
            throw ValidationException::withMessages(['shipment' => 'This order does not have a managed Enterprise delivery service.']);
        }

        if ($order->items->contains(fn ($item): bool => (int) $item->weight_grams_snapshot <= 0 || (int) $item->length_mm_snapshot <= 0 || (int) $item->width_mm_snapshot <= 0 || (int) $item->height_mm_snapshot <= 0)) {
            throw ValidationException::withMessages(['shipment' => 'Item weight and dimensions must be snapshotted before provider booking.']);
        }
    }

    /** @return array<string,mixed> */
    private function payload(Order $order): array
    {
        $origin = $order->shippingLine->origin_snapshot_json ?? [];
        $destination = $order->shippingAddress->destination_snapshot_json ?? [];
        $shipping = $order->shippingLine;

        return [
            'order_date' => $order->created_at->format('Y-m-d'),
            'brand_name' => (string) $order->store->name,
            'shipper_name' => (string) ($origin['contact_name'] ?? ''),
            'shipper_phone' => $this->phone((string) ($origin['phone'] ?? '')),
            'shipper_destination_id' => (int) ($origin['provider_destination_id'] ?? 0),
            'shipper_address' => trim(implode(' ', array_filter([$origin['address_line_1'] ?? null, $origin['address_line_2'] ?? null]))),
            'shipper_email' => (string) ($origin['email'] ?? ''),
            'receiver_name' => (string) $order->shippingAddress->recipient_name,
            'receiver_phone' => $this->phone((string) $order->shippingAddress->phone),
            'receiver_destination_id' => (int) ($destination['provider_destination_id'] ?? 0),
            'receiver_address' => trim(implode(' ', array_filter([$order->shippingAddress->address_line1, $order->shippingAddress->address_line2]))),
            'receiver_email' => (string) $order->customer_email_snapshot,
            'shipping' => (string) ($shipping->courier_name ?: strtoupper((string) $shipping->courier_code)),
            'shipping_type' => (string) $shipping->service_code,
            'payment_method' => 'BANK TRANSFER',
            'shipping_cost' => (int) ($shipping->shipping_cost_gross_amount ?? $shipping->cost_amount),
            'shipping_cashback' => (int) $shipping->shipping_cashback_amount,
            'service_fee' => 0,
            'additional_cost' => (int) $shipping->additional_cost_amount,
            'grand_total' => (int) $order->items_subtotal_amount + (int) ($shipping->shipping_cost_gross_amount ?? $shipping->cost_amount) + (int) $shipping->additional_cost_amount,
            'cod_value' => 0,
            'insurance_value' => (int) $shipping->insurance_amount,
            'notes' => 'Shopindy order '.$order->order_number,
            'order_details' => $order->items->map(fn ($item): array => [
                'product_name' => (string) $item->title_snapshot,
                'product_variant_name' => (string) ($item->variant_snapshot ?: '-'),
                'product_price' => (int) $item->unit_price_amount,
                'product_weight' => (int) $item->weight_grams_snapshot,
                'product_width' => (int) ceil((int) $item->width_mm_snapshot / 10),
                'product_height' => (int) ceil((int) $item->height_mm_snapshot / 10),
                'product_length' => (int) ceil((int) $item->length_mm_snapshot / 10),
                'qty' => (int) $item->quantity,
                'subtotal' => (int) $item->line_subtotal_amount,
            ])->all(),
        ];
    }

    private function phone(string $phone): string
    {
        $phone = preg_replace('/\D+/', '', $phone) ?? '';

        return str_starts_with($phone, '62') ? $phone : (str_starts_with($phone, '0') ? $phone : '0'.$phone);
    }

    private function fail(OrderShipment $shipment, ShipmentProviderAttempt $attempt, string $bookingStatus, string $reason, string $attemptStatus): void
    {
        $shipment->forceFill(['booking_status' => $bookingStatus, 'last_provider_error' => $reason])->save();
        $attempt->forceFill(['status' => $attemptStatus, 'failure_reason' => $reason, 'finished_at' => now()])->save();
    }
}
