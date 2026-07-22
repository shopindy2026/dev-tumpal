<?php

namespace App\Services;

class ReconcileProviderStateService
{
    public function __construct(
        private readonly XenditReconcileProviderStateService $xenditReconcileProviderStateService,
    ) {
    }

    public function reconcile(string $providerCode, array $providerPayload = []): void
    {
        if ($providerCode !== EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
            return;
        }

        $this->xenditReconcileProviderStateService->reconcile($providerPayload);
    }
}
