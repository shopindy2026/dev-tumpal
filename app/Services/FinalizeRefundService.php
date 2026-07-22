<?php

namespace App\Services;

use App\Models\MerchantWallet;
use App\Models\Refund;
use App\Models\Transaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FinalizeRefundService
{
    public function __construct(
        private readonly ProjectOrderPaymentStatusService $projectOrderPaymentStatusService,
        private readonly TransactionFinanceService $transactionFinanceService,
        private readonly WalletPostingService $walletPostingService,
    ) {
    }

    public function finalize(Refund $refund, array $providerPayload = []): void
    {
        DB::transaction(function () use ($refund, $providerPayload): void {
            /** @var Refund $lockedRefund */
            $lockedRefund = Refund::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();

            if (in_array($lockedRefund->status, [Refund::STATUS_SUCCEEDED, Refund::STATUS_FAILED], true)) {
                return;
            }

            $status = strtoupper((string) ($providerPayload['status'] ?? 'SUCCEEDED'));
            $xenditPaymentRequestId = $providerPayload['payment_request_id']
                ?? $lockedRefund->xendit_payment_request_id;
            $xenditForUserId = $providerPayload['xendit_for_user_id']
                ?? $providerPayload['for_user_id']
                ?? $lockedRefund->xendit_for_user_id;
            $failureCode = $providerPayload['failure_code'] ?? null;
            $failureMessage = $providerPayload['failure_message']
                ?? $providerPayload['message']
                ?? null;
            $completedAt = $this->resolveCompletedAt($providerPayload);

            if (in_array($status, ['PENDING', 'REQUESTED', 'APPROVED', 'PROCESSING'], true)) {
                $lockedRefund->forceFill([
                    'status' => Refund::STATUS_PROCESSING,
                    'xendit_payment_request_id' => $xenditPaymentRequestId,
                    'xendit_for_user_id' => $xenditForUserId,
                    'failure_code' => $failureCode,
                    'failure_message' => $failureMessage,
                    'raw_response_json' => array_merge($lockedRefund->raw_response_json ?? [], [
                        'provider_payload' => $providerPayload,
                    ]),
                ])->save();

                return;
            }

            if (in_array($status, ['FAILED', 'CANCELLED', 'REJECTED'], true)) {
                $lockedRefund->forceFill([
                    'status' => Refund::STATUS_FAILED,
                    'failed_at' => $completedAt ?? now(),
                    'xendit_payment_request_id' => $xenditPaymentRequestId,
                    'xendit_for_user_id' => $xenditForUserId,
                    'failure_code' => $failureCode,
                    'failure_message' => $failureMessage,
                    'raw_response_json' => array_merge($lockedRefund->raw_response_json ?? [], [
                        'provider_payload' => $providerPayload,
                    ]),
                ])->save();

                return;
            }

            $succeededAmount = (int) ($providerPayload['succeeded_amount'] ?? $providerPayload['amount'] ?? $lockedRefund->requested_amount);

            $lockedRefund->forceFill([
                'status' => Refund::STATUS_SUCCEEDED,
                'approved_amount' => $lockedRefund->approved_amount ?? $lockedRefund->requested_amount,
                'succeeded_amount' => $succeededAmount,
                'processed_at' => $completedAt ?? now(),
                'xendit_payment_request_id' => $xenditPaymentRequestId,
                'xendit_for_user_id' => $xenditForUserId,
                'failure_code' => null,
                'failure_message' => null,
            ])->save();

            /** @var Transaction $transaction */
            $transaction = Transaction::query()
                ->with('refunds', 'order')
                ->whereKey($lockedRefund->transaction_id)
                ->lockForUpdate()
                ->firstOrFail();
            /** @var MerchantWallet $merchantWallet */
            $merchantWallet = $transaction->store->merchantWallet()->lockForUpdate()->firstOrFail();

            $walletImpactAmount = $this->transactionFinanceService->walletImpactForRefund($transaction, $succeededAmount, $lockedRefund);
            $walletImpactBucket = $this->refundImpactBucket($transaction);

            $lockedRefund->forceFill([
                'raw_response_json' => array_merge($lockedRefund->raw_response_json ?? [], [
                    'provider_payload' => $providerPayload,
                    'wallet_impact_amount' => $walletImpactAmount,
                    'wallet_impact_bucket' => $walletImpactBucket,
                ]),
            ])->save();

            $this->walletPostingService->postRefundDeduction(
                $lockedRefund,
                $transaction,
                $merchantWallet,
                $walletImpactAmount,
                $walletImpactBucket,
            );

            $succeededTotal = (int) $transaction->refunds()->where('status', Refund::STATUS_SUCCEEDED)->sum('succeeded_amount');
            $remainingMerchantNet = $this->transactionFinanceService->remainingMerchantNetAfterRefunds($transaction);

            $transaction->forceFill([
                'status' => $succeededTotal >= (int) $transaction->gross_amount
                    ? Transaction::STATUS_REFUNDED
                    : Transaction::STATUS_PARTIALLY_REFUNDED,
                'release_status' => $transaction->release_status === Transaction::RELEASE_PENDING && $remainingMerchantNet === 0
                    ? Transaction::RELEASE_AVAILABLE
                    : $transaction->release_status,
                'released_to_available_at' => $transaction->release_status === Transaction::RELEASE_PENDING && $remainingMerchantNet === 0
                    ? now()
                    : $transaction->released_to_available_at,
            ])->save();

            $this->projectOrderPaymentStatusService->sync($transaction->order);
        });
    }

    private function refundImpactBucket(Transaction $transaction): string
    {
        return match ($transaction->release_status) {
            Transaction::RELEASE_AVAILABLE => 'available',
            Transaction::RELEASE_ON_HOLD => 'on_hold',
            default => 'pending',
        };
    }

    private function resolveCompletedAt(array $providerPayload): ?Carbon
    {
        foreach (['completed_at', 'updated', 'created'] as $key) {
            $value = $providerPayload[$key] ?? null;

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            try {
                return Carbon::parse($value);
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }
}
