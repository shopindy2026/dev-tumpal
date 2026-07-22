<?php

namespace App\Services;

use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\PaymentProviderAccount;

class MerchantPaymentOnboardingRequirementsService
{
    /**
     * @return list<array{type: string, label: string, description: string, provider_submission: bool}>
     */
    public function requiredDocuments(): array
    {
        return [
            [
                'type' => MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
                'label' => 'Foto KTP',
                'description' => 'Upload the merchant KTP photo for platform review.',
                'provider_submission' => false,
            ],
            [
                'type' => MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO,
                'label' => 'Foto KTP dengan selfie',
                'description' => 'Upload the merchant selfie holding the KTP for platform review.',
                'provider_submission' => false,
            ],
        ];
    }

    /**
     * @return list<array{code: string, label: string, description: string}>
     */
    public function missingRequirements(PaymentProviderAccount $providerAccount, ?MerchantPaymentOnboardingProfile $profile = null): array
    {
        $profile ??= $providerAccount->onboardingProfile;

        return collect([
            $this->missingItem(
                'business_core',
                'Business profile',
                'Add the business name and business email Shopindy should use to create and manage your payment account.',
                blank($profile?->business_name)
                    || blank($profile?->business_email),
            ),
        ])
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array{code: string, label: string, description: string}|null
     */
    private function missingItem(string $code, string $label, string $description, bool $isMissing): ?array
    {
        if (! $isMissing) {
            return null;
        }

        return [
            'code' => $code,
            'label' => $label,
            'description' => $description,
        ];
    }
}
