<?php

namespace App\Services;

use App\Models\StoreDomain;

class RetryStoreDomainVerificationService
{
    public function __construct(
        private readonly ExternalDomainConnectionService $externalDomainConnectionService,
    ) {}

    public function retry(StoreDomain $domain): StoreDomain
    {
        return $this->externalDomainConnectionService->verify($domain);
    }
}
