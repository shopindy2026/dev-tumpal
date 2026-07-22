<?php

namespace App\Services;

class EnterpriseShippingStatusTranslator
{
    public function normalize(string $status): string
    {
        $status = strtolower(trim($status));

        return match ($status) {
            'diajukan', 'submitted', 'created', 'packing' => 'pending',
            'pickup scheduled', 'pickup_scheduled' => 'pickup_scheduled',
            'dijemput', 'picked up', 'picked_up' => 'picked_up',
            'dikirim', 'shipped', 'in transit', 'in_transit' => 'in_transit',
            'out for delivery', 'out_for_delivery' => 'out_for_delivery',
            'selesai', 'delivered', 'completed' => 'delivered',
            'failed', 'delivery failed', 'delivery_failed' => 'delivery_failed',
            'returning', 'returned' => $status === 'returned' ? 'returned' : 'returning',
            'dibatalkan', 'cancelled', 'canceled' => 'canceled',
            default => 'unknown',
        };
    }
}
