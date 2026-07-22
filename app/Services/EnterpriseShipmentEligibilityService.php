<?php

namespace App\Services;

use App\Models\Order;

class EnterpriseShipmentEligibilityService
{
    /**
     * @return array{eligible: bool, reasons: list<string>}
     */
    public function evaluate(Order $order): array
    {
        $order->loadMissing(['items', 'shipment', 'shippingLine']);
        $reasons = [];

        if (! in_array((string) $order->payment_status, [Order::PAYMENT_STATUS_PAID, Order::PAYMENT_STATUS_PARTIALLY_REFUNDED], true)) {
            $reasons[] = 'Payment has not been completed.';
        }

        if ($order->status !== 'open') {
            $reasons[] = 'Order is no longer open.';
        }

        if ($order->fulfillment_status !== 'packed') {
            $reasons[] = 'Mark the order as packed first.';
        }

        if ($order->shippingLine?->provider_code !== 'rajaongkir_delivery' || $order->shippingLine?->service_category !== 'regular') {
            $reasons[] = 'The selected shipping service is not a managed regular delivery.';
        }

        if ($order->shipment === null) {
            $reasons[] = 'The shipment record has not been created yet.';
        }

        if ($order->items->contains(fn ($item): bool => (int) $item->weight_grams_snapshot <= 0
            || (int) $item->length_mm_snapshot <= 0
            || (int) $item->width_mm_snapshot <= 0
            || (int) $item->height_mm_snapshot <= 0)) {
            $reasons[] = 'A packed item is missing its weight or dimensions snapshot.';
        }

        if (filled($order->shipment?->awb_number)) {
            $reasons[] = 'An AWB has already been issued.';
        }

        if (in_array($order->shipment?->pickup_status, ['waiting_for_booking', 'requesting', 'scheduled'], true)) {
            $reasons[] = 'A pickup request is already active.';
        }

        if ($order->shipment?->pickup_status === 'unknown') {
            $reasons[] = 'The pickup result is unknown and must be reconciled before retrying.';
        }

        if ($order->shipment?->booking_status === 'booking') {
            $reasons[] = 'The provider booking is still processing.';
        }

        if ($order->shipment?->booking_status === 'unknown') {
            $reasons[] = 'The booking result is unknown and must be reconciled before retrying.';
        }

        return [
            'eligible' => $reasons === [],
            'reasons' => $reasons,
        ];
    }
}
