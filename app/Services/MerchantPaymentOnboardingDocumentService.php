<?php

namespace App\Services;

use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\PaymentProviderAccount;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class MerchantPaymentOnboardingDocumentService
{
    /**
     * @var list<string>
     */
    private const ALLOWED_DOCUMENT_TYPES = [
        MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
        MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO,
    ];

    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly SyncPaymentProviderAccountLifecycleService $syncPaymentProviderAccountLifecycleService,
    ) {}

    public function upload(Store $store, string $documentType, UploadedFile $file, ?User $actor = null): MerchantPaymentOnboardingDocument
    {
        if (! in_array($documentType, self::ALLOWED_DOCUMENT_TYPES, true)) {
            throw ValidationException::withMessages([
                'document_type' => 'The selected document type is invalid.',
            ]);
        }

        validator([
            'document_file' => $file,
        ], [
            'document_file' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png',
                'mimetypes:image/jpeg,image/png',
                'max:10240',
            ],
        ])->validate();

        $providerAccount = $this->providerAccount($store);
        $profile = MerchantPaymentOnboardingProfile::query()->firstOrCreate(
            ['payment_provider_account_id' => $providerAccount->id],
            [
                'store_id' => $store->id,
                'payment_provider_account_id' => $providerAccount->id,
                'status' => 'draft',
                'last_updated_by_user_id' => $actor?->id,
            ],
        );

        $path = $file->store(
            sprintf('merchant-payment-onboarding/%d/%s', $store->id, $documentType),
            ['disk' => config('filesystems.default', 'local')],
        );

        MerchantPaymentOnboardingDocument::query()
            ->where('payment_provider_account_id', $providerAccount->id)
            ->where('merchant_payment_onboarding_profile_id', $profile->id)
            ->where('document_type', $documentType)
            ->whereNotIn('status', [
                MerchantPaymentOnboardingDocument::STATUS_REPLACED,
            ])
            ->update([
                'status' => MerchantPaymentOnboardingDocument::STATUS_REPLACED,
                'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_SUPERSEDED,
            ]);

        $document = MerchantPaymentOnboardingDocument::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'merchant_payment_onboarding_profile_id' => $profile->id,
            'document_type' => $documentType,
            'storage_disk' => config('filesystems.default', 'local'),
            'storage_path' => $path,
            'provider_file_id' => null,
            'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_NOT_SUBMITTED,
            'provider_document_reference' => null,
            'status' => MerchantPaymentOnboardingDocument::STATUS_UPLOADED,
            'uploaded_at' => now(),
            'submitted_at' => null,
            'verified_at' => null,
            'rejected_at' => null,
            'rejection_reason' => null,
            'provider_rejection_reason' => null,
            'provider_last_synced_at' => null,
            'submitted_to_provider_at' => null,
            'accepted_by_provider_at' => null,
            'rejected_by_provider_at' => null,
            'provider_payload_json' => null,
        ]);

        if (in_array($providerAccount->onboarding_status, [
            PaymentProviderAccount::ONBOARDING_NOT_STARTED,
            PaymentProviderAccount::ONBOARDING_DRAFT,
        ], true)) {
            $this->syncPaymentProviderAccountLifecycleService->markDraft($providerAccount->fresh(), $actor);
        } else {
            $this->syncPaymentProviderAccountLifecycleService->refreshRequirements($providerAccount->fresh(), $actor, 'merchant_onboarding_document_upload');
        }

        return $document->fresh();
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
