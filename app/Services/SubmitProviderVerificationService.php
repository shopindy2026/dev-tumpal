<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;

class SubmitProviderVerificationService
{
    public function __construct(
        private readonly XenditSubmitVerificationService $xenditSubmitVerificationService,
    ) {
    }

    public function submit(PaymentProviderAccount $providerAccount): PaymentProviderAccount
    {
        if ($providerAccount->provider_code !== EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
            return $providerAccount;
        }

        $attributes = $this->xenditSubmitVerificationService->submit($providerAccount);

        $providerAccount->forceFill($attributes)->save();

        return $providerAccount->fresh();
    }
}
