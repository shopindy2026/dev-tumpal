<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderShipment;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class MerchantFulfillmentService
{
    public function __construct(
        private readonly EnqueueNotificationOutboxService $enqueueNotificationOutboxService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Order $order): array
    {
        $shipment = $order->shipment;
        $canFulfill = $this->isFulfillable($order);
        $managedProviderShipment = $order->shippingLine?->provider_code === 'rajaongkir_delivery';

        return [
            'shipment' => $shipment,
            'status_label' => $shipment?->statusLabel() ?? $order->fulfillmentStatusLabel(),
            'status_color' => $shipment?->statusColor() ?? $order->fulfillmentStatusColor(),
            'courier_name' => $shipment?->courier_name,
            'tracking_number' => $shipment?->tracking_number,
            'tracking_url' => $shipment?->tracking_url,
            'notes' => $shipment?->notes,
            'packed_at' => $shipment?->packed_at,
            'shipped_at' => $shipment?->shipped_at,
            'can_mark_packed' => $canFulfill && (string) $order->fulfillment_status === 'unfulfilled',
            'can_save_tracking' => (string) $order->status === 'open' && ! $managedProviderShipment && ! $shipment?->hasProviderAwb(),
            'can_mark_shipped' => $canFulfill && (string) $order->fulfillment_status !== 'shipped' && ! $managedProviderShipment,
            'helper' => $canFulfill
                ? 'Single-shipment fulfillment can move through packed and shipped states with manual tracking.'
                : ((string) $order->status === 'open'
                    ? 'Tracking can still be saved here, but shipment completion stays locked until payment is confirmed and the order remains open.'
                    : 'Fulfillment stays locked because this order is no longer open.'),
        ];
    }

    public function markPacked(Order $order, ?Store $store = null): void
    {
        DB::transaction(function () use ($order, $store): void {
            $lockedOrder = $this->lockOrderForFulfillment($order, $store);

            $this->assertEligible($lockedOrder);

            if ((string) $lockedOrder->fulfillment_status === 'packed') {
                return;
            }

            $shipment = OrderShipment::query()
                ->where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->first();

            if (! $shipment instanceof OrderShipment) {
                $shipment = new OrderShipment([
                    'order_id' => $lockedOrder->id,
                ]);
            }

            $shipment->status = 'packed';

            if ($this->hasShipmentColumn('packed_at')) {
                $shipment->packed_at ??= now();
            }

            $shipment->save();

            $lockedOrder->forceFill([
                'fulfillment_status' => 'packed',
            ])->save();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function saveTracking(Order $order, array $data, bool $markAsShipped = false, ?Store $store = null): void
    {
        DB::transaction(function () use ($order, $data, $markAsShipped, $store): void {
            $lockedOrder = $this->lockOrderForFulfillment($order, $store);

            if ($markAsShipped) {
                $this->assertEligible($lockedOrder);
            } else {
                $this->assertTrackingEditable($lockedOrder);
            }

            $this->assertManualDelivery($lockedOrder);

            if ($lockedOrder->shipment?->hasProviderAwb()) {
                throw ValidationException::withMessages([
                    'tracking_number' => 'Provider-issued AWB tracking cannot be edited manually.',
                ]);
            }

            $shipment = OrderShipment::query()
                ->where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->first();

            if (! $shipment instanceof OrderShipment) {
                $shipment = new OrderShipment([
                    'order_id' => $lockedOrder->id,
                    'status' => (string) $lockedOrder->fulfillment_status ?: 'unfulfilled',
                ]);
            }

            if (array_key_exists('courier_name', $data)) {
                $shipment->courier_name = filled($data['courier_name'] ?? null) ? (string) $data['courier_name'] : null;
            }

            if (array_key_exists('tracking_number', $data)) {
                $shipment->tracking_number = filled($data['tracking_number'] ?? null) ? (string) $data['tracking_number'] : null;
            }

            if (array_key_exists('tracking_url', $data)) {
                if ($this->hasShipmentColumn('tracking_url')) {
                    $shipment->tracking_url = filled($data['tracking_url'] ?? null) ? (string) $data['tracking_url'] : null;
                }
            }

            if (array_key_exists('notes', $data)) {
                if ($this->hasShipmentColumn('notes')) {
                    $shipment->notes = filled($data['notes'] ?? null) ? (string) $data['notes'] : null;
                }
            }

            if ($markAsShipped) {
                $shipment->status = 'shipped';

                if ($this->hasShipmentColumn('packed_at')) {
                    $shipment->packed_at ??= now();
                }

                $shipment->shipped_at ??= now();

                $lockedOrder->forceFill([
                    'fulfillment_status' => 'shipped',
                ])->save();
            }

            $shipment->save();

            if ($markAsShipped) {
                $this->enqueueNotificationOutboxService->orderShipped($lockedOrder->fresh(['store', 'customer', 'shipment', 'shippingLine']));
            }
        });
    }

    public function markShipped(Order $order, ?Store $store = null): void
    {
        DB::transaction(function () use ($order, $store): void {
            $lockedOrder = $this->lockOrderForFulfillment($order, $store);

            $this->assertEligible($lockedOrder);
            $this->assertManualDelivery($lockedOrder);

            if ((string) $lockedOrder->fulfillment_status === 'shipped') {
                return;
            }

            $shipment = OrderShipment::query()
                ->where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->first();

            if (! $shipment instanceof OrderShipment) {
                $shipment = new OrderShipment([
                    'order_id' => $lockedOrder->id,
                ]);
            }

            $shipment->status = 'shipped';

            if ($this->hasShipmentColumn('packed_at')) {
                $shipment->packed_at ??= now();
            }

            $shipment->shipped_at ??= now();
            $shipment->save();

            $lockedOrder->forceFill([
                'fulfillment_status' => 'shipped',
            ])->save();

            $this->enqueueNotificationOutboxService->orderShipped($lockedOrder->fresh(['store', 'customer', 'shipment', 'shippingLine']));
        });
    }

    public function assertEligible(Order $order): void
    {
        $paymentStatus = strtolower((string) $order->payment_status);
        $isPaid = in_array($paymentStatus, [
            Order::PAYMENT_STATUS_PAID,
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
        ], true);

        if (! $isPaid) {
            throw ValidationException::withMessages([
                'order' => 'Fulfillment is available only after the order is paid.',
            ]);
        }

        if ((string) $order->status !== 'open') {
            throw ValidationException::withMessages([
                'order' => 'This order is no longer open for fulfillment changes.',
            ]);
        }
    }

    public function assertTrackingEditable(Order $order): void
    {
        if ((string) $order->status !== 'open') {
            throw ValidationException::withMessages([
                'order' => 'Tracking can be updated only while the order remains open.',
            ]);
        }
    }

    private function assertManualDelivery(Order $order): void
    {
        if ($order->shippingLine?->provider_code === 'rajaongkir_delivery') {
            throw ValidationException::withMessages([
                'shipment' => 'Managed delivery tracking and shipment completion are controlled by the courier workflow.',
            ]);
        }
    }

    public function isFulfillable(Order $order): bool
    {
        $paymentStatus = strtolower((string) $order->payment_status);

        return in_array($paymentStatus, [
            Order::PAYMENT_STATUS_PAID,
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
        ], true) && (string) $order->status === 'open';
    }

    protected function hasShipmentColumn(string $column): bool
    {
        return Schema::hasColumn('order_shipments', $column);
    }

    private function lockOrderForFulfillment(Order $order, ?Store $store): Order
    {
        $query = Order::query()
            ->with(['shipment', 'shippingLine'])
            ->whereKey($order->id)
            ->lockForUpdate();

        if ($store instanceof Store) {
            $query->where('store_id', $store->id);
        }

        return $query->firstOrFail();
    }
}
