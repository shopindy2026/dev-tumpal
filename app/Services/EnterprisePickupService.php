<?php

namespace App\Services;

use App\Contracts\ManagedShippingGateway;
use App\Jobs\CoordinateEnterprisePickupRequestJob;
use App\Jobs\GenerateEnterpriseShippingLabelJob;
use App\Models\Order;
use App\Models\OrderShipment;
use App\Models\ShipmentProviderAttempt;
use App\Models\ShippingPickupRequest;
use App\Models\ShippingPickupRequestItem;
use App\Models\Store;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EnterprisePickupService
{
    public function __construct(
        private readonly EnterpriseShipmentBookingService $bookingService,
        private readonly ManagedShippingGateway $gateway,
        private readonly EnterpriseShipmentEligibilityService $eligibilityService,
    ) {}

    /** @param list<int> $orderIds */
    public function createRequest(Store $store, array $orderIds, array $schedule, ?int $userId): ShippingPickupRequest
    {
        $orderIds = collect($orderIds)->map(fn (mixed $id): int => (int) $id)->filter()->unique()->values();

        if ($orderIds->isEmpty()) {
            throw ValidationException::withMessages(['orders' => 'Select at least one eligible order.']);
        }

        $pickup = DB::transaction(function () use ($store, $orderIds, $schedule, $userId): ShippingPickupRequest {
            $orders = Order::query()
                ->with(['shipment', 'shippingLine'])
                ->where('store_id', $store->id)
                ->whereIn('id', $orderIds)
                ->lockForUpdate()
                ->get();

            if ($orders->count() !== $orderIds->count()) {
                throw ValidationException::withMessages(['orders' => 'One or more selected orders are unavailable.']);
            }

            foreach ($orders as $order) {
                $eligibility = $this->eligibilityService->evaluate($order);

                if (! $eligibility['eligible']) {
                    throw ValidationException::withMessages([
                        'orders' => $order->order_number.': '.implode(' ', $eligibility['reasons']),
                    ]);
                }
            }

            $origin = $orders->first()?->shippingLine?->origin_snapshot_json ?? [];
            $pickup = ShippingPickupRequest::query()->create([
                'store_id' => $store->id,
                'provider_code' => 'rajaongkir_delivery',
                'provider_environment' => config('services.rajaongkir_delivery.environment', 'sandbox'),
                'status' => 'waiting_for_booking',
                'pickup_date' => $schedule['pickup_date'],
                'pickup_time' => $schedule['pickup_time'],
                'pickup_timezone' => 'Asia/Jakarta',
                'pickup_vehicle' => $schedule['pickup_vehicle'],
                'origin_snapshot_json' => $origin,
                'requested_by_user_id' => $userId,
            ]);

            foreach ($orders as $order) {
                $shipment = $order->shipment;

                if (! $shipment instanceof OrderShipment) {
                    throw ValidationException::withMessages(['orders' => 'Every selected order must be marked packed first.']);
                }

                ShippingPickupRequestItem::query()->create([
                    'shipping_pickup_request_id' => $pickup->id,
                    'order_shipment_id' => $shipment->id,
                    'status' => $shipment->booking_status === 'booked' ? 'booked' : 'waiting_for_booking',
                    'provider_order_number' => $shipment->provider_order_number,
                ]);
                $shipment->forceFill(['pickup_status' => 'waiting_for_booking'])->save();
            }

            return $pickup;
        });

        CoordinateEnterprisePickupRequestJob::dispatch($pickup->id);

        return $pickup;
    }

    public function process(ShippingPickupRequest $pickup): ShippingPickupRequest
    {
        $pickup->load(['items.shipment.order']);

        foreach ($pickup->items as $item) {
            if ($item->status !== 'waiting_for_booking') {
                continue;
            }

            try {
                $shipment = $this->bookingService->book($item->shipment->order, $pickup->store);
                $item->forceFill(['status' => 'booked', 'provider_order_number' => $shipment->provider_order_number, 'failure_reason' => null])->save();
            } catch (\Throwable $exception) {
                report($exception);
                $item->forceFill(['status' => 'booking_failed', 'failure_reason' => $exception->getMessage()])->save();
                $item->shipment->refresh();
                $ambiguous = $item->shipment->booking_status === 'unknown';
                $item->shipment->forceFill([
                    'pickup_status' => $ambiguous ? 'unknown' : 'failed',
                    'last_provider_error' => $exception->getMessage(),
                ])->save();
            }
        }

        $pickup->refresh()->load(['items.shipment']);
        $eligible = $pickup->items->where('status', 'booked')->filter(fn (ShippingPickupRequestItem $item): bool => filled($item->provider_order_number));

        if ($eligible->isEmpty()) {
            return $this->finishAggregate($pickup, 'failed', 'No selected shipment could be booked.');
        }

        $request = [
            'pickup_date' => $pickup->pickup_date->format('Y-m-d'),
            'pickup_time' => (string) $pickup->pickup_time,
            'pickup_vehicle' => $pickup->pickup_vehicle,
            'orders' => $eligible->map(fn (ShippingPickupRequestItem $item): array => ['order_no' => $item->provider_order_number])->values()->all(),
        ];

        $attempts = $eligible->mapWithKeys(function (ShippingPickupRequestItem $item) use ($pickup, $request): array {
            $attempt = ShipmentProviderAttempt::query()->create([
                'store_id' => $pickup->store_id,
                'order_shipment_id' => $item->order_shipment_id,
                'shipping_pickup_request_id' => $pickup->id,
                'operation' => 'pickup',
                'attempt_key' => (string) Str::uuid(),
                'status' => 'processing',
                'request_json' => $request,
                'started_at' => now(),
            ]);
            $item->shipment->forceFill(['pickup_status' => 'requesting', 'pickup_requested_at' => now()])->save();

            return [$item->order_shipment_id => $attempt];
        });

        $pickup->forceFill(['status' => 'requesting', 'requested_at' => now(), 'provider_request_json' => $request])->save();

        try {
            $response = $this->gateway->requestPickup($request);
        } catch (ConnectionException $exception) {
            foreach ($eligible as $item) {
                $item->forceFill(['status' => 'pickup_unknown', 'failure_reason' => $exception->getMessage()])->save();
                $item->shipment->forceFill(['pickup_status' => 'unknown', 'last_provider_error' => $exception->getMessage()])->save();
                $attempts[$item->order_shipment_id]->forceFill(['status' => 'ambiguous', 'failure_reason' => $exception->getMessage(), 'finished_at' => now()])->save();
            }

            return $this->finishAggregate($pickup, 'failed', 'Pickup result is unknown and must be reconciled before retrying.');
        } catch (\Throwable $exception) {
            foreach ($eligible as $item) {
                $item->forceFill(['status' => 'pickup_failed', 'failure_reason' => $exception->getMessage()])->save();
                $item->shipment->forceFill(['pickup_status' => 'failed', 'last_provider_error' => $exception->getMessage()])->save();
                $attempts[$item->order_shipment_id]->forceFill(['status' => 'rejected', 'failure_reason' => $exception->getMessage(), 'finished_at' => now()])->save();
            }

            return $this->finishAggregate($pickup, 'failed', $exception->getMessage());
        }

        $results = collect(data_get($response, 'data', []))->keyBy(fn (array $row): string => (string) ($row['order_no'] ?? ''));
        $successCount = 0;

        foreach ($eligible as $item) {
            $result = $results->get((string) $item->provider_order_number, []);
            $awb = trim((string) ($result['awb'] ?? ''));
            $success = strtolower((string) ($result['status'] ?? '')) === 'success' && $awb !== '';
            $attempt = $attempts[$item->order_shipment_id];

            if ($success) {
                $successCount++;
                $item->forceFill(['status' => 'scheduled', 'awb_number' => $awb, 'failure_reason' => null])->save();
                $item->shipment->forceFill([
                    'pickup_status' => 'scheduled', 'delivery_status' => 'pickup_scheduled',
                    'awb_number' => $awb, 'tracking_number' => $awb, 'tracking_source' => 'provider',
                    'pickup_scheduled_at' => $pickup->pickup_date
                        ->setTimezone($pickup->pickup_timezone)
                        ->setTimeFromTimeString((string) $pickup->pickup_time)
                        ->utc(),
                    'last_provider_error' => null,
                ])->save();
                $attempt->forceFill(['status' => 'succeeded', 'response_json' => $result, 'finished_at' => now()])->save();
            } else {
                $reason = (string) ($result['message'] ?? 'Provider did not return an AWB.');
                $item->forceFill(['status' => 'pickup_failed', 'failure_reason' => $reason])->save();
                $item->shipment->forceFill(['pickup_status' => 'failed', 'last_provider_error' => $reason])->save();
                $attempt->forceFill(['status' => 'rejected', 'response_json' => $result, 'failure_reason' => $reason, 'finished_at' => now()])->save();
            }
        }

        $status = $successCount === $eligible->count() && $pickup->items->where('status', 'booking_failed')->isEmpty()
            ? 'completed'
            : ($successCount > 0 ? 'partially_failed' : 'failed');
        $pickup->forceFill(['status' => $status, 'completed_at' => now(), 'provider_response_json' => $response])->save();

        if ($successCount > 0) {
            GenerateEnterpriseShippingLabelJob::dispatch($pickup->id);
        }

        return $pickup->fresh('items');
    }

    private function finishAggregate(ShippingPickupRequest $pickup, string $status, string $reason): ShippingPickupRequest
    {
        $pickup->forceFill(['status' => $status, 'failure_reason' => $reason, 'completed_at' => now()])->save();

        return $pickup->fresh('items');
    }
}
