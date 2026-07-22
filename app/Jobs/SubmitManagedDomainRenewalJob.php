<?php

namespace App\Jobs;

use App\Models\ManagedDomainOrder;
use App\Services\ManagedDomainRenewalService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SubmitManagedDomainRenewalJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $managedDomainOrderId,
    ) {}

    public function handle(ManagedDomainRenewalService $managedDomainRenewalService): void
    {
        $order = ManagedDomainOrder::query()
            ->find($this->managedDomainOrderId);

        if (! $order instanceof ManagedDomainOrder) {
            return;
        }

        $managedDomainRenewalService->submit($order);
    }
}
