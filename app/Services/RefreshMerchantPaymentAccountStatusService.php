<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;
use App\Models\Store;

class RefreshMerchantPaymentAccountStatusService
{
    public function __construct(
        private readonly XenditGetSubAccountStatusService $xenditGetSubAccountStatusService,
        private readonly SyncPaymentProviderAccountLifecycleService $syncPaymentProviderAccountLifecycleService,
    ) {
    }

    public function refresh(Store $store): ?PaymentProviderAccount
    {
        $providerAccount = $store->paymentProviderAccounts()
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->latest('id')
            ->first();

        if (! $providerAccount instanceof PaymentProviderAccount || ! $providerAccount->hasRealProviderIdentity()) {
            return $providerAccount;
        }

        $statusPayload = $this->xenditGetSubAccountStatusService->get($providerAccount);

        return $this->syncPaymentProviderAccountLifecycleService->applyProviderPayload(
            $providerAccount,
            $statusPayload,
            'provider_status_refresh',
            'Provider account status refreshed.',
            keepOnboardingSubmitted: true,
        );
    }
}
