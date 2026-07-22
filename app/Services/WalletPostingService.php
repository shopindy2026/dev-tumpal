<?php

namespace App\Services;

use App\Models\MerchantWallet;
use App\Models\PayoutRequest;
use App\Models\Refund;
use App\Models\Transaction;
use App\Models\WalletLedgerEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WalletPostingService
{
    public function postSuccessfulPayment(Transaction $transaction, MerchantWallet $wallet): void
    {
        DB::transaction(function () use ($transaction, $wallet): void {
            $wallet = $this->lockWallet($wallet);
            $merchantEntitlementAmount = $transaction->merchantEntitlementAmount();

            $existingEntry = WalletLedgerEntry::query()
                ->where('merchant_wallet_id', $wallet->id)
                ->where('reference_type', Transaction::class)
                ->where('reference_id', $transaction->id)
                ->where('type', 'payment_received_pending')
                ->first();

            if ($existingEntry !== null) {
                return;
            }

            WalletLedgerEntry::query()->create([
                'store_id' => $transaction->store_id,
                'merchant_wallet_id' => $wallet->id,
                'entry_number' => $this->generateEntryNumber(),
                'type' => 'payment_received_pending',
                'direction' => 'credit',
                'from_bucket' => null,
                'to_bucket' => 'pending',
                'amount' => $merchantEntitlementAmount,
                'reference_type' => Transaction::class,
                'reference_id' => $transaction->id,
                'provider_reference_id' => $transaction->provider_reference_id,
                'notes' => 'Merchant entitlement from a successful payment posted to pending balance.',
                'metadata_json' => [
                    'transaction_number' => $transaction->transaction_number,
                    'gross_paid_amount' => (int) $transaction->gross_amount,
                    'merchant_entitlement_amount' => $merchantEntitlementAmount,
                    'platform_gross_fee_amount' => $transaction->platformGrossFeeAmount(),
                ],
            ]);

            $wallet->forceFill([
                'pending_balance' => (int) $wallet->pending_balance + $merchantEntitlementAmount,
                'net_balance' => (int) $wallet->net_balance + $merchantEntitlementAmount,
            ])->save();
        });
    }

    public function releasePendingToAvailable(Transaction $transaction, MerchantWallet $wallet, int $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        DB::transaction(function () use ($transaction, $wallet, $amount): void {
            $wallet = $this->lockWallet($wallet);

            $existingEntry = WalletLedgerEntry::query()
                ->where('merchant_wallet_id', $wallet->id)
                ->where('reference_type', Transaction::class)
                ->where('reference_id', $transaction->id)
                ->where('type', 'pending_released_available')
                ->first();

            if ($existingEntry !== null) {
                return;
            }

            WalletLedgerEntry::query()->create([
                'store_id' => $transaction->store_id,
                'merchant_wallet_id' => $wallet->id,
                'entry_number' => $this->generateEntryNumber(),
                'type' => 'pending_released_available',
                'direction' => 'credit',
                'from_bucket' => 'pending',
                'to_bucket' => 'available',
                'amount' => $amount,
                'reference_type' => Transaction::class,
                'reference_id' => $transaction->id,
                'provider_reference_id' => $transaction->provider_reference_id,
                'notes' => 'Pending funds became available for payout.',
                'metadata_json' => [
                    'transaction_number' => $transaction->transaction_number,
                ],
            ]);

            $wallet->forceFill([
                'pending_balance' => (int) $wallet->pending_balance - $amount,
                'available_balance' => (int) $wallet->available_balance + $amount,
            ])->save();
        });
    }

    public function reservePayoutRequest(PayoutRequest $payoutRequest, MerchantWallet $wallet): void
    {
        DB::transaction(function () use ($payoutRequest, $wallet): void {
            $wallet = $this->lockWallet($wallet);

            $existingEntry = WalletLedgerEntry::query()
                ->where('merchant_wallet_id', $wallet->id)
                ->where('reference_type', PayoutRequest::class)
                ->where('reference_id', $payoutRequest->id)
                ->where('type', 'payout_request_hold')
                ->first();

            if ($existingEntry !== null) {
                return;
            }

            WalletLedgerEntry::query()->create([
                'store_id' => $payoutRequest->store_id,
                'merchant_wallet_id' => $wallet->id,
                'entry_number' => $this->generateEntryNumber(),
                'type' => 'payout_request_hold',
                'direction' => 'debit',
                'from_bucket' => 'available',
                'to_bucket' => 'on_hold',
                'amount' => $payoutRequest->reserved_amount,
                'reference_type' => PayoutRequest::class,
                'reference_id' => $payoutRequest->id,
                'provider_reference_id' => null,
                'notes' => 'Reserved funds for payout request review.',
                'metadata_json' => [
                    'payout_number' => $payoutRequest->payout_number,
                ],
            ]);

            $wallet->forceFill([
                'available_balance' => (int) $wallet->available_balance - (int) $payoutRequest->reserved_amount,
                'on_hold_balance' => (int) $wallet->on_hold_balance + (int) $payoutRequest->reserved_amount,
            ])->save();
        });
    }

    public function completePayoutRequest(PayoutRequest $payoutRequest, MerchantWallet $wallet): void
    {
        DB::transaction(function () use ($payoutRequest, $wallet): void {
            $wallet = $this->lockWallet($wallet);

            $existingEntry = WalletLedgerEntry::query()
                ->where('merchant_wallet_id', $wallet->id)
                ->where('reference_type', PayoutRequest::class)
                ->where('reference_id', $payoutRequest->id)
                ->where('type', 'payout_completed_withdrawn')
                ->first();

            if ($existingEntry !== null) {
                return;
            }

            WalletLedgerEntry::query()->create([
                'store_id' => $payoutRequest->store_id,
                'merchant_wallet_id' => $wallet->id,
                'entry_number' => $this->generateEntryNumber(),
                'type' => 'payout_completed_withdrawn',
                'direction' => 'debit',
                'from_bucket' => 'on_hold',
                'to_bucket' => 'withdrawn',
                'amount' => (int) $payoutRequest->reserved_amount,
                'reference_type' => PayoutRequest::class,
                'reference_id' => $payoutRequest->id,
                'provider_reference_id' => $payoutRequest->provider_payout_id,
                'notes' => 'Completed payout moved reserved funds to withdrawn.',
                'metadata_json' => [
                    'payout_number' => $payoutRequest->payout_number,
                ],
            ]);

            $wallet->forceFill([
                'on_hold_balance' => (int) $wallet->on_hold_balance - (int) $payoutRequest->reserved_amount,
                'withdrawn_balance' => (int) $wallet->withdrawn_balance + (int) $payoutRequest->reserved_amount,
                'net_balance' => (int) $wallet->net_balance - (int) $payoutRequest->reserved_amount,
            ])->save();
        });
    }

    public function releasePayoutHold(PayoutRequest $payoutRequest, MerchantWallet $wallet, string $statusLabel): void
    {
        DB::transaction(function () use ($payoutRequest, $wallet, $statusLabel): void {
            $wallet = $this->lockWallet($wallet);
            $type = $this->payoutReleaseType($statusLabel);

            $existingEntry = WalletLedgerEntry::query()
                ->where('merchant_wallet_id', $wallet->id)
                ->where('reference_type', PayoutRequest::class)
                ->where('reference_id', $payoutRequest->id)
                ->where('type', $type)
                ->first();

            if ($existingEntry !== null) {
                return;
            }

            WalletLedgerEntry::query()->create([
                'store_id' => $payoutRequest->store_id,
                'merchant_wallet_id' => $wallet->id,
                'entry_number' => $this->generateEntryNumber(),
                'type' => $type,
                'direction' => 'credit',
                'from_bucket' => 'on_hold',
                'to_bucket' => 'available',
                'amount' => (int) $payoutRequest->reserved_amount,
                'reference_type' => PayoutRequest::class,
                'reference_id' => $payoutRequest->id,
                'provider_reference_id' => $payoutRequest->provider_payout_id,
                'notes' => sprintf(
                    'Reserved payout funds were returned to available balance after the payout was %s.',
                    strtolower($statusLabel),
                ),
                'metadata_json' => [
                    'payout_number' => $payoutRequest->payout_number,
                    'status' => $statusLabel,
                ],
            ]);

            $wallet->forceFill([
                'available_balance' => (int) $wallet->available_balance + (int) $payoutRequest->reserved_amount,
                'on_hold_balance' => (int) $wallet->on_hold_balance - (int) $payoutRequest->reserved_amount,
            ])->save();
        });
    }

    public function postRefundDeduction(
        Refund $refund,
        Transaction $transaction,
        MerchantWallet $wallet,
        int $amount,
        string $bucket
    ): void {
        if ($amount <= 0) {
            return;
        }

        DB::transaction(function () use ($refund, $transaction, $wallet, $amount, $bucket): void {
            $wallet = $this->lockWallet($wallet);
            $type = $this->refundType($wallet, $bucket, $amount);

            $existingEntry = WalletLedgerEntry::query()
                ->where('merchant_wallet_id', $wallet->id)
                ->where('reference_type', Refund::class)
                ->where('reference_id', $refund->id)
                ->where('type', $type)
                ->first();

            if ($existingEntry !== null) {
                return;
            }

            WalletLedgerEntry::query()->create([
                'store_id' => $refund->store_id,
                'merchant_wallet_id' => $wallet->id,
                'entry_number' => $this->generateEntryNumber(),
                'type' => $type,
                'direction' => 'debit',
                'from_bucket' => $bucket,
                'to_bucket' => null,
                'amount' => $amount,
                'reference_type' => Refund::class,
                'reference_id' => $refund->id,
                'provider_reference_id' => $refund->provider_refund_id,
                'notes' => sprintf(
                    'Provider-confirmed refund deducted funds from the %s balance.',
                    str_replace('_', ' ', $bucket),
                ),
                'metadata_json' => [
                    'refund_number' => $refund->refund_number,
                    'transaction_number' => $transaction->transaction_number,
                ],
            ]);

            $updates = [
                'net_balance' => (int) $wallet->net_balance - $amount,
            ];

            $balanceColumn = $this->refundBalanceColumn($bucket);
            $updates[$balanceColumn] = (int) $wallet->{$balanceColumn} - $amount;

            $wallet->forceFill($updates)->save();
        });
    }

    private function payoutReleaseType(string $statusLabel): string
    {
        return match (strtolower($statusLabel)) {
            'failed' => 'payout_failed_released',
            'rejected' => 'payout_rejected_released',
            'canceled', 'cancelled' => 'payout_canceled_released',
            default => 'payout_hold_released',
        };
    }

    private function refundType(MerchantWallet $wallet, string $bucket, int $amount): string
    {
        return match ($bucket) {
            'pending' => 'refund_processed_pending',
            'on_hold' => 'refund_processed_on_hold',
            'available' => (int) $wallet->available_balance < $amount
                ? 'refund_negative_balance_adjustment'
                : 'refund_processed_available',
            default => 'refund_negative_balance_adjustment',
        };
    }

    private function refundBalanceColumn(string $bucket): string
    {
        return match ($bucket) {
            'pending' => 'pending_balance',
            'on_hold' => 'on_hold_balance',
            default => 'available_balance',
        };
    }

    private function lockWallet(MerchantWallet $wallet): MerchantWallet
    {
        return MerchantWallet::query()->whereKey($wallet->id)->lockForUpdate()->firstOrFail();
    }

    private function generateEntryNumber(): string
    {
        return 'LED-'.strtoupper(Str::random(12));
    }
}
