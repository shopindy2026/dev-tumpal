<?php

namespace App\Services;

use App\Contracts\ManagedShippingGateway;
use App\Models\OrderShipment;
use App\Models\ShipmentProviderAttempt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EnterpriseShipmentCancellationService
{
    public function __construct(private readonly ManagedShippingGateway $gateway) {}

    public function cancel(OrderShipment $shipment): OrderShipment
    {
        if (! filled($shipment->provider_order_number)
            || $shipment->booking_status === 'cancel_pending'
            || in_array($shipment->delivery_status, ['picked_up', 'in_transit', 'out_for_delivery', 'delivered'], true)) {
            throw ValidationException::withMessages(['shipment' => 'This courier shipment can no longer be canceled.']);
        }

        $shipment->loadMissing('order');
        $previousBookingStatus = (string) $shipment->booking_status;
        $attempt = ShipmentProviderAttempt::query()->create([
            'store_id' => $shipment->order->store_id,
            'order_shipment_id' => $shipment->id,
            'operation' => 'cancel_order',
            'attempt_key' => (string) Str::uuid(),
            'status' => 'processing',
            'request_json' => ['order_no' => $shipment->provider_order_number],
            'started_at' => now(),
        ]);
        $shipment->forceFill(['booking_status' => 'cancel_pending', 'last_provider_error' => null])->save();

        try {
            $response = $this->gateway->cancelOrder((string) $shipment->provider_order_number);
        } catch (ConnectionException $exception) {
            $shipment->forceFill(['last_provider_error' => 'Cancellation result is unknown and requires reconciliation.'])->save();
            $attempt->forceFill(['status' => 'ambiguous', 'failure_reason' => $exception->getMessage(), 'finished_at' => now()])->save();
            throw $exception;
        } catch (\Throwable $exception) {
            $shipment->forceFill(['booking_status' => $previousBookingStatus, 'last_provider_error' => $exception->getMessage()])->save();
            $attempt->forceFill(['status' => 'rejected', 'failure_reason' => $exception->getMessage(), 'finished_at' => now()])->save();
            throw $exception;
        }

        return DB::transaction(function () use ($shipment, $attempt, $response): OrderShipment {
            $locked = OrderShipment::query()->whereKey($shipment->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill([
                'booking_status' => 'canceled', 'pickup_status' => 'canceled', 'delivery_status' => 'canceled',
                'canceled_at' => now(), 'provider_payload_json' => array_merge($locked->provider_payload_json ?? [], ['cancellation' => $response]),
            ])->save();
            $attempt->forceFill(['status' => 'succeeded', 'response_json' => $response, 'finished_at' => now()])->save();

            return $locked->fresh();
        });
    }
}
