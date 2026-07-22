<?php

namespace App\Services;

use App\Jobs\SyncEnterpriseShipmentDetailJob;
use App\Models\OrderShipment;

class EnterpriseShipmentSyncDispatcher
{
    public function dispatchActive(): int
    {
        $count = 0;
        OrderShipment::query()
            ->where('provider_code', 'rajaongkir_delivery')
            ->where('booking_status', 'booked')
            ->whereNotIn('delivery_status', ['delivered', 'returned', 'canceled'])
            ->where(fn ($query) => $query->whereNull('last_provider_sync_at')->orWhere('last_provider_sync_at', '<=', now()->subMinutes(15)))
            ->orderBy('id')
            ->chunkById(100, function ($shipments) use (&$count): void {
                foreach ($shipments as $shipment) {
                    SyncEnterpriseShipmentDetailJob::dispatch($shipment->id);
                    $count++;
                }
            });

        return $count;
    }
}
