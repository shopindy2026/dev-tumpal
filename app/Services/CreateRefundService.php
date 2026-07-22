<?php

namespace App\Services;

use App\Models\OrderReturn;
use App\Models\Refund;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateRefundService
{
    public function __construct(
        private readonly XenditCreateRefundService $xenditCreateRefundService,
        private readonly FinalizeRefundService $finalizeRefundService,
    ) {}

    public function create(
        Transaction $transaction,
        int $requestedAmount,
        ?string $reason = null,
        ?string $notes = null,
        string $refundMode = Refund::MODE_AUTOMATIC,
        ?OrderReturn $returnRecord = null,
    ): Refund {
        $this->assertReturnRecordBelongsToTransaction($transaction, $returnRecord);

        if ($requestedAmount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Refund amount must be greater than zero.',
            ]);
        }

        if (! in_array($refundMode, [Refund::MODE_AUTOMATIC, Refund::MODE_MANUAL], true)) {
            throw ValidationException::withMessages([
                'mode' => 'Refund mode is invalid.',
            ]);
        }

        if ($refundMode === Refund::MODE_AUTOMATIC && ! $this->supportsAutomaticRefund($transaction)) {
            throw ValidationException::withMessages([
                'mode' => 'Automatic refund is not available for this payment path.',
            ]);
        }

        $alreadyRequested = (int) $transaction->refunds()
            ->whereIn('status', [Refund::STATUS_REQUESTED, Refund::STATUS_APPROVED, Refund::STATUS_PROCESSING, Refund::STATUS_SUCCEEDED])
            ->sum('requested_amount');

        if ($alreadyRequested + $requestedAmount > (int) $transaction->gross_amount) {
            throw ValidationException::withMessages([
                'amount' => 'Refund amount exceeds the paid transaction amount.',
            ]);
        }

        $paymentAttempt = $transaction->paymentAttempt()->with('paymentProviderAccount')->first();
        $xenditPaymentRequestId = (string) ($transaction->provider_payment_request_id ?? '');
        $xenditForUserId = (string) ($paymentAttempt?->xendit_for_user_id
            ?: $paymentAttempt?->paymentProviderAccount?->provider_account_id
            ?: '');
        $providerResult = null;

        $refund = DB::transaction(function () use (
            $transaction,
            $requestedAmount,
            $reason,
            $notes,
            $refundMode,
            $returnRecord,
            $xenditPaymentRequestId,
            $xenditForUserId,
            &$providerResult
        ): Refund {
            $refund = Refund::query()->create([
                'store_id' => $transaction->store_id,
                'transaction_id' => $transaction->id,
                'payment_attempt_id' => $transaction->payment_attempt_id,
                'return_id' => $returnRecord?->id,
                'refund_number' => 'REF-'.strtoupper(Str::random(12)),
                'provider_code' => $transaction->provider_code,
                'provider_refund_id' => null,
                'xendit_payment_request_id' => $xenditPaymentRequestId !== '' ? $xenditPaymentRequestId : null,
                'xendit_for_user_id' => $xenditForUserId !== '' ? $xenditForUserId : null,
                'refund_mode' => $refundMode,
                'requested_amount' => $requestedAmount,
                'approved_amount' => null,
                'succeeded_amount' => null,
                'currency' => $transaction->currency,
                'status' => Refund::STATUS_REQUESTED,
                'reason' => $reason,
                'notes' => $notes,
                'requested_at' => now(),
                'processed_at' => null,
                'failed_at' => null,
                'request_payload_json' => [
                    'source' => 'merchant_request',
                    'refund_mode' => $refundMode,
                    'return_id' => $returnRecord?->id,
                    'payment_request_id' => $xenditPaymentRequestId !== '' ? $xenditPaymentRequestId : null,
                    'xendit_for_user_id' => $xenditForUserId !== '' ? $xenditForUserId : null,
                ],
                'raw_response_json' => null,
            ]);

            if ($returnRecord instanceof OrderReturn && (string) $returnRecord->status === OrderReturn::STATUS_OPEN) {
                $returnRecord->forceFill([
                    'status' => OrderReturn::STATUS_PROCESSING,
                ])->save();
            }

            if ($refundMode === Refund::MODE_AUTOMATIC) {
                $providerResult = $this->xenditCreateRefundService->create($refund, $transaction);

                $refund->forceFill([
                    'provider_refund_id' => $providerResult['provider_refund_id'],
                    'xendit_payment_request_id' => $providerResult['xendit_payment_request_id'],
                    'xendit_for_user_id' => $providerResult['xendit_for_user_id'],
                    'status' => $this->pendingStatusFromProvider((string) $providerResult['provider_status']),
                    'failure_code' => $providerResult['failure_code'],
                    'failure_message' => $providerResult['failure_message'],
                    'request_payload_json' => array_merge($refund->request_payload_json ?? [], $providerResult['request_payload_json']),
                    'raw_response_json' => $providerResult['raw_response_json'],
                ])->save();
            }

            return $refund;
        });

        if ($refundMode === Refund::MODE_MANUAL) {
            $this->finalizeRefundService->finalize($refund, [
                'status' => 'succeeded',
                'amount' => $requestedAmount,
                'manual_refund' => true,
                'refund_mode' => Refund::MODE_MANUAL,
            ]);
        } elseif (is_array($providerResult) && $this->providerStatusIsFinal((string) ($providerResult['provider_status'] ?? ''))) {
            $this->finalizeRefundService->finalize($refund, array_merge(
                $providerResult['raw_response_json'],
                [
                    'status' => strtolower((string) $providerResult['provider_status']),
                    'amount' => $requestedAmount,
                    'payment_request_id' => $providerResult['xendit_payment_request_id'] ?? $xenditPaymentRequestId,
                    'xendit_for_user_id' => $providerResult['xendit_for_user_id'] ?? $xenditForUserId,
                    'failure_code' => $providerResult['failure_code'] ?? null,
                    'failure_message' => $providerResult['failure_message'] ?? null,
                ],
            ));
        }

        return $refund->fresh();
    }

    public function supportsAutomaticRefund(Transaction $transaction): bool
    {
        if ((string) $transaction->provider_code !== EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
            return false;
        }

        $paymentAttempt = $transaction->paymentAttempt()->with('paymentProviderAccount')->first();

        if ($paymentAttempt === null || ! filled($transaction->provider_payment_request_id)) {
            return false;
        }

        // TODO(Owned refunds): tighten this to an explicit Owned-channel eligibility matrix once
        // the supported automatic-refund channels are locked beyond the current payment-request truth.
        return $paymentAttempt->paymentProviderAccount?->hasRealProviderIdentity() === true;
    }

    private function assertReturnRecordBelongsToTransaction(Transaction $transaction, ?OrderReturn $returnRecord): void
    {
        if (! $returnRecord instanceof OrderReturn) {
            return;
        }

        abort_unless(
            (int) $returnRecord->store_id === (int) $transaction->store_id
                && (int) $returnRecord->order_id === (int) $transaction->order_id,
            404,
        );
    }

    private function pendingStatusFromProvider(string $providerStatus): string
    {
        return Refund::STATUS_PROCESSING;
    }

    private function providerStatusIsFinal(string $providerStatus): bool
    {
        return in_array(strtoupper($providerStatus), ['SUCCEEDED', 'FAILED', 'CANCELLED'], true);
    }
}
