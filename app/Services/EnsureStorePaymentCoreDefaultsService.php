<?php

namespace App\Services;

use App\Models\MerchantWallet;
use App\Models\PaymentProviderAccount;
use App\Models\Store;
use App\Models\StorePaymentFeeProfile;
use App\Models\StoreWalletPolicy;

class EnsureStorePaymentCoreDefaultsService
{
    public const DEFAULT_PROVIDER = 'xendit';

    public function __construct(
        private readonly CreateSubAccountService $createSubAccountService,
        private readonly EnsureStoreBillingDefaultsService $billingDefaultsService,
        private readonly SyncSubscriptionPlanPaymentMethodRatesService $paymentMethodRatesService,
    ) {
    }

    /**
     * @return array{provider_account: ?PaymentProviderAccount, fee_profile: StorePaymentFeeProfile, wallet_policy: StoreWalletPolicy, merchant_wallet: MerchantWallet}
     */
    public function ensureForStore(Store $store, bool $ensureProviderAccount = false): array
    {
        $store->loadMissing('subscription.subscriptionPlan');
        $plan = $store->subscription?->subscriptionPlan
            ?? $this->billingDefaultsService->ensureDefaultPlan();

        $this->paymentMethodRatesService->syncForPlan($plan);

        $providerAccount = $ensureProviderAccount
            ? $this->createSubAccountService->ensureForStore($store, self::DEFAULT_PROVIDER)
            : PaymentProviderAccount::query()
                ->where('store_id', $store->id)
                ->where('provider_code', self::DEFAULT_PROVIDER)
                ->first();

        $feeProfile = StorePaymentFeeProfile::query()->firstOrCreate(
            [
                'store_id' => $store->id,
                'provider_code' => self::DEFAULT_PROVIDER,
                'version' => 1,
            ],
            [
                'platform_fee_mode' => 'percentage',
                'percentage_fee_bps' => 500,
                'fixed_fee' => 0,
                'minimum_fee' => 0,
                'maximum_fee' => null,
                'absorbs_provider_fee' => true,
                'currency' => 'IDR',
                'effective_from' => now(),
            ],
        );

        $walletPolicy = StoreWalletPolicy::query()->firstOrCreate(
            ['store_id' => $store->id],
            [
                'release_mode' => 'delay_days',
                'release_delay_days' => 7,
                'payout_mode' => 'manual',
                'risk_level' => 'medium',
                'requires_manual_review_on_stale_paid_attempt' => true,
                'is_active' => true,
                'notes' => null,
            ],
        );

        $merchantWallet = MerchantWallet::query()->firstOrCreate(
            ['store_id' => $store->id],
            [
                'pending_balance' => 0,
                'available_balance' => 0,
                'on_hold_balance' => 0,
                'withdrawn_balance' => 0,
                'net_balance' => 0,
            ],
        );

        return [
            'provider_account' => $providerAccount,
            'fee_profile' => $feeProfile,
            'wallet_policy' => $walletPolicy,
            'merchant_wallet' => $merchantWallet,
        ];
    }
}
