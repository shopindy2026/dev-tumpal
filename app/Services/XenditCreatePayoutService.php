<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;
use App\Models\PayoutRequest;
use RuntimeException;

class XenditCreatePayoutService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
    ) {}

    /**
     * @return array{provider_payout_id: string, xendit_for_user_id: string, request_payload_json: array<string, mixed>, raw_response_json: array<string, mixed>}
     */
    public function create(PayoutRequest $payoutRequest, PaymentProviderAccount $providerAccount): array
    {
        $payload = [
            'reference_id' => $payoutRequest->payout_number,
            'channel_code' => $this->channelCode($payoutRequest->bank_code),
            'channel_properties' => [
                'account_number' => $payoutRequest->bank_account_number,
                'account_holder_name' => $payoutRequest->bank_account_name,
            ],
            'amount' => (int) $payoutRequest->amount,
            'description' => 'Merchant payout '.$payoutRequest->payout_number,
            'currency' => $payoutRequest->currency,
            'metadata' => [
                'store_id' => $payoutRequest->store_id,
                'payout_request_id' => $payoutRequest->id,
            ],
        ];

        $response = $this->xenditApiClient->post('/v2/payouts', $payload, $providerAccount, [
            'Idempotency-key' => $payoutRequest->payout_number,
        ]);

        $data = $this->xenditApiClient->ensureSuccessful($response, 'payout creation');
        $providerPayoutId = trim((string) ($data['id'] ?? ''));

        if ($providerPayoutId === '') {
            throw new RuntimeException('Xendit payout creation response is missing provider payout id.');
        }

        $storedPayload = $payload;
        $storedPayload['channel_properties']['account_number'] = $payoutRequest->maskedAccountNumber();

        return [
            'provider_payout_id' => $providerPayoutId,
            'xendit_for_user_id' => (string) $providerAccount->provider_account_id,
            'request_payload_json' => $storedPayload,
            'raw_response_json' => $data,
        ];
    }

    private function channelCode(string $bankCode): string
    {
        $bankCode = strtoupper(trim($bankCode));

        return str_starts_with($bankCode, 'ID_') ? $bankCode : 'ID_'.$bankCode;
    }
}
