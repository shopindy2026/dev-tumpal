<?php

namespace App\Services;

use App\Contracts\ManagedShippingGateway;
use App\Models\OrderShipment;
use App\Models\ShipmentTrackingEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class EnterpriseShipmentTrackingService
{
    public function __construct(
        private readonly ManagedShippingGateway $gateway,
        private readonly EnterpriseShippingStatusTranslator $translator,
    ) {}

    public function sync(OrderShipment $shipment): OrderShipment
    {
        if (! filled($shipment->provider_order_number)) {
            return $shipment;
        }

        $detail = $this->gateway->orderDetail((string) $shipment->provider_order_number);
        $data = data_get($detail, 'data', []);
        $awb = trim((string) data_get($data, 'awb', $shipment->awb_number));
        $rawStatus = (string) data_get($data, 'order_status', '');
        $normalized = $this->translator->normalize($rawStatus);

        DB::transaction(function () use ($shipment, $detail, $data, $awb, $normalized): void {
            $locked = OrderShipment::query()->whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $attributes = [
                'awb_number' => $awb !== '' ? $awb : $locked->awb_number,
                'tracking_number' => $awb !== '' ? $awb : $locked->tracking_number,
                'tracking_source' => $awb !== '' ? 'provider' : $locked->tracking_source,
                'provider_live_tracking_url' => $this->safeTrackingUrl(data_get($data, 'live_tracking_url')) ?? $locked->provider_live_tracking_url,
                'provider_booking_id' => data_get($data, 'booking_id', $locked->provider_booking_id),
                'delivery_status' => $normalized === 'unknown' ? $locked->delivery_status : $normalized,
                'last_provider_sync_at' => now(),
                'last_provider_error' => null,
                'provider_payload_json' => $detail,
            ];

            if (in_array($normalized, ['picked_up', 'in_transit', 'out_for_delivery', 'delivered'], true)) {
                $attributes['pickup_status'] = 'picked_up';
                $attributes['picked_up_at'] = $locked->picked_up_at ?? now();
                $attributes['status'] = 'shipped';
                $attributes['shipped_at'] = $locked->shipped_at ?? now();
                $locked->order()->update(['fulfillment_status' => 'shipped']);
            }

            if ($normalized === 'delivered') {
                $attributes['delivered_at'] = $locked->delivered_at ?? now();
            }

            if ($normalized === 'canceled') {
                $attributes['booking_status'] = 'canceled';
                $attributes['pickup_status'] = 'canceled';
                $attributes['canceled_at'] = $locked->canceled_at ?? now();
            }

            $locked->forceFill($attributes)->save();
        });

        if ($awb !== '') {
            $this->syncHistory($shipment->fresh(), $awb);
        }

        return $shipment->fresh(['trackingEvents']);
    }

    private function syncHistory(OrderShipment $shipment, string $awb): void
    {
        $history = $this->gateway->airwayBillHistory((string) $shipment->order->shippingLine?->courier_code, $awb);

        foreach ((array) data_get($history, 'data.history', []) as $event) {
            if (! is_array($event)) {
                continue;
            }

            $eventKey = hash('sha256', implode('|', [
                $awb, (string) ($event['code'] ?? ''), (string) ($event['status'] ?? ''),
                (string) ($event['desc'] ?? ''), (string) ($event['date'] ?? ''),
            ]));
            $rawStatus = (string) ($event['status'] ?? '');

            ShipmentTrackingEvent::query()->firstOrCreate(
                ['order_shipment_id' => $shipment->id, 'provider_event_key' => $eventKey],
                [
                    'store_id' => $shipment->order->store_id, 'provider_code' => 'rajaongkir_delivery',
                    'provider_status_code' => $event['code'] ?? null, 'provider_status' => $rawStatus,
                    'normalized_status' => $this->translator->normalize($rawStatus),
                    'description' => $event['desc'] ?? null,
                    'occurred_at' => filled($event['date'] ?? null) ? Carbon::parse($event['date']) : null,
                    'payload_json' => $event,
                ],
            );
        }
    }

    private function safeTrackingUrl(mixed $value): ?string
    {
        if (! is_string($value) || ! filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }

        return in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true) ? $value : null;
    }
}
