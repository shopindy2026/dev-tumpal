<?php

namespace App\Services;

use App\Models\Refund;
use App\Models\Transaction;

class XenditCreateRefundService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
    ) {
    }

    /**
     * @return array{
     *     provider_refund_id: string,
     *     xendit_payment_request_id: string,
     *     xendit_for_user_id: string,
     *     provider_status: string,
     *     failure_code: ?string,
     *     failure_message: ?string,
     *     request_payload_json: array<string, mixed>,
     *     raw_response_json: array<string, mixed>
     * }
     */
    public function create(Refund $refund, Transaction $transaction): array
    {
        $paymentAttempt = $transaction->paymentAttempt()->with('paymentProviderAccount')->firstOrFail();
        $providerAccount = $paymentAttempt->paymentProviderAccount;
        $paymentRequestId = (string) ($transaction->provider_payment_request_id ?: $refund->xendit_payment_request_id);

        if ($paymentRequestId === '') {
            throw new \RuntimeException('Xendit refund creation requires the original payment request id.');
        }

        $forUserId = (string) ($paymentAttempt->xendit_for_user_id ?: $providerAccount?->provider_account_id);

        if ($forUserId === '') {
            throw new \RuntimeException('Xendit refund creation requires the merchant sub-account context.');
        }

        $payload = [
            'reference_id' => $refund->refund_number,
            'payment_request_id' => $paymentRequestId,
            'currency' => $refund->currency,
            'amount' => (int) $refund->requested_amount,
            'reason' => $this->normalizeReason($refund->reason),
            'metadata' => [
                'store_id' => $transaction->store_id,
                'transaction_id' => $transaction->id,
                'refund_id' => $refund->id,
                'xendit_for_user_id' => $forUserId,
            ],
        ];

        $response = $this->xenditApiClient->post('/refunds', $payload, $providerAccount, [
            'Idempotency-key' => $refund->refund_number,
        ]);

        $data = $this->xenditApiClient->ensureSuccessful($response, 'refund creation');
        $providerRefundId = (string) ($data['id'] ?? '');

        if ($providerRefundId === '') {
            throw new \RuntimeException('Xendit refund creation did not return a refund id.');
        }

        return [
            'provider_refund_id' => $providerRefundId,
            'xendit_payment_request_id' => (string) ($data['payment_request_id'] ?? $paymentRequestId),
            'xendit_for_user_id' => $forUserId,
            'provider_status' => strtoupper((string) ($data['status'] ?? 'PENDING')),
            'failure_code' => filled($data['failure_code'] ?? null) ? (string) $data['failure_code'] : null,
            'failure_message' => filled($data['failure_message'] ?? null) ? (string) $data['failure_message'] : null,
            'request_payload_json' => $payload,
            'raw_response_json' => $data,
        ];
    }

    private function normalizeReason(?string $reason): string
    {
        return match (strtolower((string) $reason)) {
            'duplicate', 'duplicate_charge' => 'DUPLICATE',
            'fraud', 'fraudulent' => 'FRAUDULENT',
            default => 'REQUESTED_BY_CUSTOMER',
        };
    }
}
