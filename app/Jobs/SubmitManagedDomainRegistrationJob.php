<?php

namespace App\Jobs;

use App\Models\ManagedDomainOrder;
use App\Services\ManagedDomainRegistrationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SubmitManagedDomainRegistrationJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(
        public readonly int $managedDomainOrderId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->managedDomainOrderId;
    }

    public function handle(ManagedDomainRegistrationService $managedDomainRegistrationService): void
    {
        $order = ManagedDomainOrder::query()->find($this->managedDomainOrderId);

        if (! $order instanceof ManagedDomainOrder) {
            return;
        }

        $managedDomainRegistrationService->submit($order);
    }
}
