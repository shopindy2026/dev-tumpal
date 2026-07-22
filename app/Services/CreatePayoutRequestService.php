<?php

namespace App\Services;

use App\Models\MerchantWallet;
use App\Models\PayoutBankAccount;
use App\Models\PayoutChannel;
use App\Models\PayoutRequest;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreatePayoutRequestService
{
    public const PLATFORM_MINIMUM_PAYOUT_AMOUNT = 25000;

    public const PLATFORM_MAXIMUM_PAYOUT_AMOUNT = 500000000;

    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly ReleasePendingBalanceService $releasePendingBalanceService,
        private readonly WalletPostingService $walletPostingService,
    ) {}

    public function create(
        Store $store,
        int $amount,
        PayoutBankAccount $payoutBankAccount,
        ?User $requestedBy = null,
    ): PayoutRequest {
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => __('merchant.finance.validation.amount_positive'),
            ]);
        }

        $this->releasePendingBalanceService->releaseEligibleForStore($store);

        abort_unless((int) $payoutBankAccount->store_id === (int) $store->id, 404);

        if (! $payoutBankAccount->isActive()) {
            throw ValidationException::withMessages([
                'payout_bank_account_id' => __('merchant.finance.validation.active_bank_account'),
            ]);
        }

        $amountLimits = $this->payoutAmountLimits($payoutBankAccount);
        $this->validateAmountAgainstLimits($amount, $amountLimits);

        $bankCode = $payoutBankAccount->bank_code;
        $bankAccountName = $payoutBankAccount->account_holder_name;
        $bankAccountNumber = (string) $payoutBankAccount->account_number;

        return DB::transaction(function () use ($store, $amount, $amountLimits, $bankCode, $bankAccountName, $bankAccountNumber, $requestedBy, $payoutBankAccount): PayoutRequest {
            $defaults = $this->paymentCoreDefaultsService->ensureForStore($store, false);
            $providerAccount = $defaults['provider_account'];
            /** @var MerchantWallet $wallet */
            $wallet = MerchantWallet::query()->whereKey($defaults['merchant_wallet']->id)->lockForUpdate()->firstOrFail();

            if ($providerAccount === null || ! $providerAccount->isReadyForPayouts()) {
                throw ValidationException::withMessages([
                    'amount' => __('merchant.finance.validation.payment_account_active'),
                ]);
            }

            if ((int) $wallet->available_balance < $amount) {
                throw ValidationException::withMessages([
                    'amount' => __('merchant.finance.validation.amount_exceeds_available'),
                ]);
            }

            $payoutRequest = PayoutRequest::query()->create([
                'store_id' => $store->id,
                'merchant_wallet_id' => $wallet->id,
                'payout_bank_account_id' => $payoutBankAccount->id,
                'payout_number' => 'PAYOUT-'.strtoupper(Str::random(10)),
                'provider_code' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
                'provider_payout_id' => null,
                'xendit_for_user_id' => $providerAccount->provider_account_id,
                'amount' => $amount,
                'currency' => 'IDR',
                'reserved_amount' => $amount,
                'status' => PayoutRequest::STATUS_REQUESTED,
                'bank_code' => trim($bankCode),
                'bank_account_name' => trim($bankAccountName),
                'bank_account_number' => trim($bankAccountNumber),
                'requested_at' => now(),
                'approved_at' => null,
                'processing_at' => null,
                'completed_at' => null,
                'failed_at' => null,
                'failure_code' => null,
                'failure_reason' => null,
                'request_payload_json' => [
                    'source' => 'merchant_request',
                    'payout_authority' => 'platform_triggered_only',
                    'provider_code' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
                    'xendit_for_user_id' => $providerAccount->provider_account_id,
                    'bank_code' => strtoupper(trim($bankCode)),
                    'bank_account_name' => trim($bankAccountName),
                    'bank_account_last_four' => substr(trim($bankAccountNumber), -4),
                    'payout_bank_account_id' => $payoutBankAccount->id,
                    'amount' => $amount,
                    'amount_limits' => $amountLimits,
                    'available_balance_snapshot' => (int) $wallet->available_balance,
                    'requested_by' => $requestedBy === null ? null : [
                        'id' => $requestedBy->id,
                        'name' => $requestedBy->name,
                        'email' => $requestedBy->email,
                    ],
                ],
                'raw_response_json' => null,
            ]);

            $this->walletPostingService->reservePayoutRequest($payoutRequest, $wallet);

            return $payoutRequest->fresh();
        });
    }

    /**
     * @return array{minimum_amount:int,maximum_amount:int,minimum_increment:int}
     */
    private function payoutAmountLimits(PayoutBankAccount $payoutBankAccount): array
    {
        $minimumAmount = self::PLATFORM_MINIMUM_PAYOUT_AMOUNT;
        $maximumAmount = self::PLATFORM_MAXIMUM_PAYOUT_AMOUNT;
        $minimumIncrement = 1;

        $channel = $payoutBankAccount->payoutChannel()->first();

        if ($channel instanceof PayoutChannel) {
            if ($channel->minimum_amount !== null) {
                $minimumAmount = max($minimumAmount, (int) $channel->minimum_amount);
            }

            if ($channel->maximum_amount !== null) {
                $maximumAmount = min($maximumAmount, (int) $channel->maximum_amount);
            }

            if ($channel->minimum_increment !== null && (int) $channel->minimum_increment > 1) {
                $minimumIncrement = (int) $channel->minimum_increment;
            }
        }

        return [
            'minimum_amount' => $minimumAmount,
            'maximum_amount' => $maximumAmount,
            'minimum_increment' => $minimumIncrement,
        ];
    }

    /**
     * @param  array{minimum_amount:int,maximum_amount:int,minimum_increment:int}  $amountLimits
     */
    private function validateAmountAgainstLimits(int $amount, array $amountLimits): void
    {
        if ($amount < $amountLimits['minimum_amount']) {
            throw ValidationException::withMessages([
                'amount' => __('merchant.finance.validation.minimum_amount', ['amount' => $this->money($amountLimits['minimum_amount'])]),
            ]);
        }

        if ($amount > $amountLimits['maximum_amount']) {
            throw ValidationException::withMessages([
                'amount' => __('merchant.finance.validation.maximum_amount', ['amount' => $this->money($amountLimits['maximum_amount'])]),
            ]);
        }

        if ($amountLimits['minimum_increment'] > 1 && $amount % $amountLimits['minimum_increment'] !== 0) {
            throw ValidationException::withMessages([
                'amount' => __('merchant.finance.validation.amount_increment', ['amount' => $this->money($amountLimits['minimum_increment'])]),
            ]);
        }
    }

    private function money(int $amount): string
    {
        return 'IDR '.number_format($amount);
    }
}
