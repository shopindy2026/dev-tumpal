<?php

namespace App\Jobs;

use App\Models\OrderShipment;
use App\Services\EnterpriseShipmentTrackingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncEnterpriseShipmentDetailJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $shipmentId) {}

    public function handle(EnterpriseShipmentTrackingService $service): void
    {
        $shipment = OrderShipment::query()->find($this->shipmentId);

        if ($shipment !== null && ! in_array($shipment->delivery_status, ['delivered', 'returned', 'canceled'], true)) {
            $service->sync($shipment);
        }
    }
}
