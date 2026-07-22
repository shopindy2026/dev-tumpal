<?php

namespace App\Services;

use App\Models\PaymentAttempt;
use App\Models\Transaction;

class XenditReconcileProviderStateService
{
    public function __construct(
        private readonly XenditGetPaymentStatusService $xenditGetPaymentStatusService,
        private readonly FinalizeSuccessfulPaymentService $finalizeSuccessfulPaymentService,
        private readonly ExpirePaymentAttemptService $expirePaymentAttemptService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $providerPayload
     */
    public function reconcile(array $providerPayload = []): void
    {
        $paymentAttempt = $providerPayload['payment_attempt'] ?? null;

        if (! $paymentAttempt instanceof PaymentAttempt) {
            return;
        }

        $statusPayload = $this->xenditGetPaymentStatusService->get($paymentAttempt);
        $status = strtoupper((string) ($statusPayload['status'] ?? ''));

        $paymentAttempt->forceFill([
            'provider_payment_request_id' => $statusPayload['payment_request_id'] ?? $paymentAttempt->provider_payment_request_id,
            'xendit_latest_payment_id' => $statusPayload['payment_id'] ?? $paymentAttempt->xendit_latest_payment_id,
            'xendit_channel_code' => $statusPayload['channel_code'] ?? $paymentAttempt->xendit_channel_code,
            'raw_response_json' => array_merge($paymentAttempt->raw_response_json ?? [], [
                'reconciled_status' => $statusPayload,
            ]),
        ])->save();

        match ($status) {
            'COMPLETED', 'SUCCEEDED' => $this->finalizeSuccessfulPaymentService->finalize($paymentAttempt, [
                'source' => 'reconciliation',
                'provider_payment_request_id' => $statusPayload['payment_request_id'] ?? $paymentAttempt->provider_payment_request_id,
                'xendit_latest_payment_id' => $statusPayload['payment_id'] ?? $paymentAttempt->xendit_latest_payment_id,
                'xendit_channel_code' => $statusPayload['channel_code'] ?? $paymentAttempt->xendit_channel_code,
                'gross_paid_amount' => $statusPayload['paid_amount'] ?? $statusPayload['request_amount'] ?? $paymentAttempt->requested_amount,
                'processor_fee_amount' => $statusPayload['processor_fee_amount'] ?? $statusPayload['provider_fee_amount'] ?? null,
                'provider_payload' => $statusPayload,
            ]),
            'EXPIRED', 'CANCELED' => $this->expirePaymentAttemptService->expire($paymentAttempt),
            default => $this->updateSettlementMetadata($paymentAttempt, $statusPayload),
        };
    }

    /**
     * @param  array<string, mixed>  $statusPayload
     */
    private function updateSettlementMetadata(PaymentAttempt $paymentAttempt, array $statusPayload): void
    {
        $transaction = Transaction::query()->where('payment_attempt_id', $paymentAttempt->id)->first();

        if ($transaction === null) {
            return;
        }

        $settledAt = $statusPayload['settled_at'] ?? null;

        if ($settledAt === null) {
            return;
        }

        $transaction->forceFill([
            'settled_at' => $settledAt,
            'metadata_json' => array_merge($transaction->metadata_json ?? [], [
                'reconciliation' => $statusPayload,
            ]),
        ])->save();
    }
}
