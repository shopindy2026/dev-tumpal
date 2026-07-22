<?php

namespace App\Services;

use App\Models\PayoutBankAccount;
use App\Models\PayoutChannel;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreatePayoutBankAccountService
{
    public function create(Store $store, int $payoutChannelId, string $accountHolderName, string $accountNumber): PayoutBankAccount
    {
        $accountNumber = preg_replace('/\s+/', '', $accountNumber) ?? '';
        $accountHolderName = trim($accountHolderName);

        if ($accountHolderName === '') {
            throw ValidationException::withMessages([
                'account_holder_name' => 'Account holder name is required.',
            ]);
        }

        if ($accountNumber === '') {
            throw ValidationException::withMessages([
                'account_number' => 'Account number is required.',
            ]);
        }

        if (! preg_match('/^\d{4,60}$/', $accountNumber)) {
            throw ValidationException::withMessages([
                'account_number' => 'Account number must contain digits only.',
            ]);
        }

        /** @var PayoutChannel $channel */
        $channel = PayoutChannel::query()
            ->enabledBanks(EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->whereKey($payoutChannelId)
            ->firstOrFail();

        return DB::transaction(function () use ($store, $channel, $accountHolderName, $accountNumber): PayoutBankAccount {
            $hasActiveAccount = PayoutBankAccount::query()
                ->where('store_id', $store->id)
                ->where('status', PayoutBankAccount::STATUS_ACTIVE)
                ->exists();

            return PayoutBankAccount::query()->create([
                'store_id' => $store->id,
                'payout_channel_id' => $channel->id,
                'provider_code' => $channel->provider_code,
                'bank_code' => $channel->channel_code,
                'bank_name' => $channel->channel_name,
                'account_holder_name' => $accountHolderName,
                'account_number' => $accountNumber,
                'account_number_last_four' => substr($accountNumber, -4),
                'status' => PayoutBankAccount::STATUS_ACTIVE,
                'is_default' => ! $hasActiveAccount,
                'metadata_json' => [
                    'source' => 'merchant_admin',
                ],
            ]);
        });
    }
}
