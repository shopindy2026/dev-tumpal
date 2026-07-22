<?php

namespace App\Services;

use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\PaymentProviderAccount;
use App\Models\Store;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class MerchantPaymentOnboardingBusinessSaveService
{
    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly MerchantPaymentOnboardingDraftService $draftService,
        private readonly MerchantPaymentOnboardingDocumentService $documentService,
        private readonly MerchantPaymentOnboardingSubmissionService $submissionService,
        private readonly MerchantPaymentPlatformReviewService $platformReviewService,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{redirect: string, status: string}
     *
     * @throws ValidationException
     */
    public function save(Store $store, array $input, ?User $actor = null, string $intent = 'save_draft'): array
    {
        $input['ktp_photo'] = $this->normalizeUploadValue($input['ktp_photo'] ?? null);
        $input['ktp_selfie_photo'] = $this->normalizeUploadValue($input['ktp_selfie_photo'] ?? null);
        $defaults = $this->paymentCoreDefaultsService->ensureForStore($store, true);
        $providerAccount = $defaults['provider_account'];

        if ($this->isBusinessProfileLocked($providerAccount)) {
            throw ValidationException::withMessages([
                'business_profile' => 'This business profile cannot be changed while platform review is pending or approved.',
            ]);
        }

        $existingDocumentTypes = $providerAccount->onboardingDocuments()
            ->whereNotIn('status', [MerchantPaymentOnboardingDocument::STATUS_REPLACED])
            ->pluck('document_type');

        $validated = validator($input, [
            'business_name' => ['required', 'string', 'max:120'],
            'business_email' => ['required', 'email', 'max:255'],
            'ktp_number' => ['required', 'string', 'max:80'],
            'ktp_photo' => [
                ! $existingDocumentTypes->contains(MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO) ? 'required' : 'nullable',
                'file',
                'mimes:jpg,jpeg,png',
                'mimetypes:image/jpeg,image/png',
                'max:10240',
            ],
            'ktp_selfie_photo' => [
                ! $existingDocumentTypes->contains(MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO) ? 'required' : 'nullable',
                'file',
                'mimes:jpg,jpeg,png',
                'mimetypes:image/jpeg,image/png',
                'max:10240',
            ],
        ])->validate();

        $this->draftService->saveBusiness($store, $validated, $actor);

        if (($validated['ktp_photo'] ?? null) instanceof UploadedFile) {
            $this->documentService->upload(
                $store,
                MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
                $validated['ktp_photo'],
                $actor,
            );
        }

        if (($validated['ktp_selfie_photo'] ?? null) instanceof UploadedFile) {
            $this->documentService->upload(
                $store,
                MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO,
                $validated['ktp_selfie_photo'],
                $actor,
            );
        }

        if (in_array($intent, ['submit_for_approval', 'save_continue'], true)) {
            $this->submissionService->submit($store, $actor);

            return [
                'redirect' => '/admin/settings/payments/onboarding/status',
                'status' => 'Submitted for approval.',
            ];
        }

        return [
            'redirect' => '/admin/settings/payments/onboarding/business',
            'status' => 'Draft saved.',
        ];
    }

    private function normalizeUploadValue(mixed $value): mixed
    {
        if ($value instanceof UploadedFile) {
            return $value;
        }

        if (is_array($value)) {
            $value = collect($value)
                ->first(fn (mixed $item): bool => ! in_array($item, [null, '', [], false], true));

            return $this->normalizeUploadValue($value);
        }

        if ($value === null || $value === '' || $value === [] || $value === false) {
            return null;
        }

        return $value;
    }

    private function isBusinessProfileLocked(?PaymentProviderAccount $providerAccount): bool
    {
        if ($providerAccount === null) {
            return false;
        }

        $review = $this->platformReviewService->forProviderAccount($providerAccount);

        return in_array($review?->status, [
            MerchantPaymentPlatformReview::STATUS_PENDING,
            MerchantPaymentPlatformReview::STATUS_APPROVED,
        ], true);
    }
}
