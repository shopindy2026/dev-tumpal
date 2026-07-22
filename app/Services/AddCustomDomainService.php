<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreDomain;

class AddCustomDomainService
{
    public function __construct(
        private readonly ExternalDomainConnectionService $externalDomainConnectionService,
    ) {}

    public function add(Store $store, string $hostname): StoreDomain
    {
        return $this->externalDomainConnectionService->add($store, $hostname);
    }
}
