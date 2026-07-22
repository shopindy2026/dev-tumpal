<?php

namespace App\Services;

use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\PaymentProviderAccount;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MerchantPaymentPlatformReviewService
{
    public function forStore(Store $store): ?MerchantPaymentPlatformReview
    {
        return MerchantPaymentPlatformReview::query()
            ->where('store_id', $store->id)
            ->latest('id')
            ->first();
    }

    public function forProviderAccount(PaymentProviderAccount $providerAccount): ?MerchantPaymentPlatformReview
    {
        return MerchantPaymentPlatformReview::query()
            ->where('payment_provider_account_id', $providerAccount->id)
            ->latest('id')
            ->first();
    }

    public function markPending(
        Store $store,
        PaymentProviderAccount $providerAccount,
        MerchantPaymentOnboardingProfile $profile,
    ): MerchantPaymentPlatformReview {
        return DB::transaction(function () use ($store, $providerAccount, $profile): MerchantPaymentPlatformReview {
            return MerchantPaymentPlatformReview::query()->updateOrCreate(
                ['payment_provider_account_id' => $providerAccount->id],
                [
                    'store_id' => $store->id,
                    'merchant_payment_onboarding_profile_id' => $profile->id,
                    'status' => MerchantPaymentPlatformReview::STATUS_PENDING,
                    'submitted_at' => now(),
                    'reviewed_at' => null,
                    'reviewed_by_user_id' => null,
                    'rejection_note' => null,
                ],
            );
        })->fresh();
    }

    /**
     * @throws ValidationException
     */
    public function approve(MerchantPaymentPlatformReview $review, PaymentProviderAccount $providerAccount, ?User $actor = null): MerchantPaymentPlatformReview
    {
        if (! $this->canApprove($providerAccount)) {
            throw ValidationException::withMessages([
                'review' => 'Platform approval is only available after the Xendit account is registered.',
            ]);
        }

        $review->forceFill([
            'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
            'reviewed_at' => now(),
            'reviewed_by_user_id' => $actor?->id,
            'rejection_note' => null,
        ])->save();

        if ($providerAccount->isOwnedAccount()) {
            $providerAccount->forceFill([
                'status' => PaymentProviderAccount::STATUS_ACTIVE,
                'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
                'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
                'capabilities_status' => PaymentProviderAccount::CAPABILITIES_ACTIVE,
                'payments_enabled' => true,
                'payouts_enabled' => true,
                'provider_next_action' => null,
                'needs_action_reason' => null,
                'rejection_reason' => null,
                'missing_requirements_json' => null,
                'activated_at' => $providerAccount->activated_at ?? now(),
            ])->save();
        }

        return $review->fresh();
    }

    /**
     * @throws ValidationException
     */
    public function reject(MerchantPaymentPlatformReview $review, ?string $note, ?User $actor = null): MerchantPaymentPlatformReview
    {
        $normalizedNote = trim((string) $note);

        if ($normalizedNote === '') {
            throw ValidationException::withMessages([
                'rejection_note' => 'A rejection note is required.',
            ]);
        }

        $review->forceFill([
            'status' => MerchantPaymentPlatformReview::STATUS_REJECTED,
            'reviewed_at' => now(),
            'reviewed_by_user_id' => $actor?->id,
            'rejection_note' => $normalizedNote,
        ])->save();

        return $review->fresh();
    }

    public function isApproved(?MerchantPaymentPlatformReview $review): bool
    {
        return $review?->status === MerchantPaymentPlatformReview::STATUS_APPROVED;
    }

    public function canApprove(?PaymentProviderAccount $providerAccount): bool
    {
        return $providerAccount instanceof PaymentProviderAccount
            && $providerAccount->hasRealProviderIdentity()
            && in_array($providerAccount->provider_status, [
                PaymentProviderAccount::PROVIDER_REGISTERED,
                PaymentProviderAccount::PROVIDER_LIVE,
            ], true);
    }
}
