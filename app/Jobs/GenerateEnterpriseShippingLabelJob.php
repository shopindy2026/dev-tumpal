<?php

namespace App\Jobs;

use App\Models\ShippingPickupRequest;
use App\Services\EnterpriseShipmentLabelService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateEnterpriseShippingLabelJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $pickupRequestId, public readonly string $pageFormat = 'page_6') {}

    public function handle(EnterpriseShipmentLabelService $service): void
    {
        $pickup = ShippingPickupRequest::query()->find($this->pickupRequestId);

        if ($pickup !== null) {
            $service->generate($pickup, $this->pageFormat);
        }
    }
}
