<?php

namespace App\Services;

use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\PaymentProviderAccount;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MerchantPaymentOnboardingSubmissionService
{
    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly MerchantPaymentOnboardingRequirementsService $requirementsService,
        private readonly MerchantPaymentPlatformReviewService $merchantPaymentPlatformReviewService,
        private readonly SyncPaymentProviderAccountLifecycleService $syncPaymentProviderAccountLifecycleService,
        private readonly SubmitMerchantPaymentOnboardingService $submitMerchantPaymentOnboardingService,
    ) {
    }

    /**
     * @throws ValidationException
     */
    public function submit(Store $store, ?User $actor = null): PaymentProviderAccount
    {
        $providerAccount = $this->providerAccount($store);
        $providerAccount->loadMissing(['onboardingProfile', 'onboardingRepresentatives', 'onboardingDocuments']);

        $profile = $providerAccount->onboardingProfile;
        $missingRequirements = $this->requirementsService->missingRequirements($providerAccount, $profile);
        $latestDocuments = $providerAccount->onboardingDocuments
            ->sortByDesc('id')
            ->groupBy('document_type')
            ->map
            ->first();

        if (
            ! filled($profile?->business_name)
            || ! filled($profile?->business_email)
            || ! filled($profile?->ktp_number)
        ) {
            throw ValidationException::withMessages([
                'onboarding' => 'Complete the business profile before submitting for approval.',
            ]);
        }

        if (
            $missingRequirements !== []
            || ! $latestDocuments->has(MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO)
            || ! $latestDocuments->has(MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO)
        ) {
            $this->syncPaymentProviderAccountLifecycleService->refreshRequirements($providerAccount, $actor, 'merchant_onboarding_submit_validation');

            throw ValidationException::withMessages([
                'onboarding' => 'Complete the required business details before submitting for approval.',
            ]);
        }

        DB::transaction(function () use ($store, $profile, $providerAccount, $actor): void {
            $profile?->forceFill([
                'status' => PaymentProviderAccount::ONBOARDING_SUBMITTED,
                'submitted_at' => now(),
                'last_updated_by_user_id' => $actor?->id,
            ])->save();

            $providerAccount->onboardingDocuments()->each(function (MerchantPaymentOnboardingDocument $document): void {
                $document->forceFill([
                    'status' => $document->status === MerchantPaymentOnboardingDocument::STATUS_VERIFIED
                        ? MerchantPaymentOnboardingDocument::STATUS_VERIFIED
                        : MerchantPaymentOnboardingDocument::STATUS_SUBMITTED,
                    'submitted_at' => now(),
                    ])->save();
            });

            $this->merchantPaymentPlatformReviewService->markPending($store, $providerAccount, $profile);
        });

        return $this->submitMerchantPaymentOnboardingService->submit(
            $store,
            (string) $profile->business_name,
            (string) $profile->business_email,
            $actor,
        );
    }

    private function providerAccount(Store $store): PaymentProviderAccount
    {
        $defaults = $this->paymentCoreDefaultsService->ensureForStore($store, true);

        return $defaults['provider_account'] ?? $store->paymentProviderAccounts()
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->latest('id')
            ->firstOrFail();
    }
}
