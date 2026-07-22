<?php

namespace App\Jobs;

use App\Models\ManagedDomain;
use App\Services\ManagedDomainDnsProvisioningService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProvisionManagedDomainDnsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $managedDomainId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->managedDomainId;
    }

    public function handle(ManagedDomainDnsProvisioningService $managedDomainDnsProvisioningService): void
    {
        $managedDomain = ManagedDomain::query()->find($this->managedDomainId);

        if (! $managedDomain instanceof ManagedDomain) {
            return;
        }

        $provisionedManagedDomain = $managedDomainDnsProvisioningService->provision($managedDomain);

        if (! $provisionedManagedDomain instanceof ManagedDomain) {
            return;
        }

        VerifyManagedDomainReadinessJob::dispatch($managedDomain->id)->afterCommit();
    }
}
