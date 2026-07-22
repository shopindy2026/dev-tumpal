<?php

namespace App\Jobs;

use App\Models\StoreDomain;
use App\Services\ExternalDomainConnectionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class VerifyExternalDomainJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $storeDomainId,
    ) {}

    public function handle(ExternalDomainConnectionService $externalDomainConnectionService): void
    {
        $storeDomain = StoreDomain::query()->find($this->storeDomainId);

        if (! $storeDomain instanceof StoreDomain) {
            return;
        }

        $externalDomainConnectionService->verify($storeDomain);
    }
}
