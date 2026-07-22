<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;
use App\Models\PayoutRequest;

class XenditGetPayoutStatusService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function get(PayoutRequest $payoutRequest): array
    {
        $providerAccountId = $payoutRequest->subAccountContext();

        if ($providerAccountId === null || $providerAccountId === '') {
            $providerAccountId = PaymentProviderAccount::query()
                ->where('store_id', $payoutRequest->store_id)
                ->where('provider_code', $payoutRequest->provider_code)
                ->value('provider_account_id');
        }

        $response = $this->xenditApiClient->get(
            '/v2/payouts/'.$payoutRequest->provider_payout_id,
            $providerAccountId,
        );

        return $this->xenditApiClient->ensureSuccessful($response, 'payout status lookup');
    }
}
