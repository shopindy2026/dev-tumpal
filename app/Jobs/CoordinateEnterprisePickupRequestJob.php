<?php

namespace App\Jobs;

use App\Models\ShippingPickupRequest;
use App\Services\EnterprisePickupService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CoordinateEnterprisePickupRequestJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $pickupRequestId) {}

    public function handle(EnterprisePickupService $service): void
    {
        $pickup = ShippingPickupRequest::query()->find($this->pickupRequestId);

        if ($pickup !== null && ! in_array($pickup->status, ['completed', 'partially_failed'], true)) {
            $service->process($pickup);
        }
    }
}
