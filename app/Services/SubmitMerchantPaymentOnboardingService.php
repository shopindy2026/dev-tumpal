<?php

namespace App\Services;

use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\PaymentProviderAccount;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubmitMerchantPaymentOnboardingService
{
    public function __construct(
        private readonly CreateSubAccountService $createSubAccountService,
        private readonly SubmitProviderVerificationService $submitProviderVerificationService,
        private readonly SyncPaymentProviderAccountLifecycleService $syncPaymentProviderAccountLifecycleService,
    ) {
    }

    /**
     * @throws ValidationException
     */
    public function submit(Store $store, string $businessName, string $email, ?User $actor = null): PaymentProviderAccount
    {
        $normalizedBusinessName = trim($businessName);
        $normalizedEmail = strtolower(trim($email));
        $providerAccount = $this->createSubAccountService->ensureForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        DB::transaction(function () use ($store, $providerAccount, $normalizedBusinessName, $normalizedEmail, $actor): void {
            $profile = MerchantPaymentOnboardingProfile::query()->updateOrCreate(
                ['payment_provider_account_id' => $providerAccount->id],
                [
                    'store_id' => $store->id,
                    'entity_type' => 'business',
                    'business_name' => $normalizedBusinessName,
                    'business_email' => $normalizedEmail,
                    'status' => PaymentProviderAccount::ONBOARDING_SUBMITTED,
                    'submitted_at' => now(),
                    'last_updated_by_user_id' => $actor?->id,
                ],
            );

        });

        if ($providerAccount->isPaymentsEnabled()) {
            return $this->syncPaymentProviderAccountLifecycleService
                ->refreshRequirements($providerAccount->fresh(), $actor, 'merchant_onboarding_resubmission')
                ->fresh();
        }

        $this->syncPaymentProviderAccountLifecycleService->markSubmitted($providerAccount->fresh(), $actor);

        try {
            $providerAccount = $providerAccount->hasRealProviderIdentity()
                ? $this->syncPaymentProviderAccountLifecycleService->refreshRequirements($providerAccount->fresh(), $actor, 'merchant_onboarding_existing_provider')
                : $this->createSubAccountService->provisionForStore(
                    $store,
                    EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
                    [
                        'business_name' => $normalizedBusinessName,
                        'email' => $normalizedEmail,
                    ],
                );

            $providerAccount = $this->submitProviderVerificationService->submit($providerAccount->fresh());
            $providerAccount = $this->syncPaymentProviderAccountLifecycleService->refreshRequirements(
                $providerAccount->fresh(),
                $actor,
                'merchant_provider_verification_submission',
            );
        } catch (\Throwable $throwable) {
            report($throwable);

            $this->syncPaymentProviderAccountLifecycleService->markNeedsAction(
                $providerAccount->fresh(),
                'We could not submit your payment account details right now. Please review your information and try again.',
                $actor,
            );

            throw ValidationException::withMessages([
                'email' => 'We could not submit your payment account details right now. Please try again or contact support.',
            ]);
        }

        return $providerAccount->fresh();
    }
}
