<?php

namespace App\Services;

use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentOnboardingRepresentative;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\PaymentProviderAccount;
use App\Models\PaymentProviderAccountRequirement;
use App\Models\Store;
use Illuminate\Support\Collection;

class MerchantPaymentOnboardingReadService
{
    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly MerchantPaymentStatusService $merchantPaymentStatusService,
        private readonly MerchantPaymentOnboardingRequirementsService $requirementsService,
        private readonly MerchantPaymentPlatformReviewService $merchantPaymentPlatformReviewService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function forStore(Store $store): array
    {
        $defaults = $this->paymentCoreDefaultsService->ensureForStore($store, true);
        $providerAccount = $defaults['provider_account'] ?? $store->paymentProviderAccounts()
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->latest('id')
            ->first();

        $providerAccount?->loadMissing(['onboardingProfile', 'onboardingRepresentatives', 'onboardingDocuments', 'statusLogs', 'requirementRows']);

        $profile = $providerAccount?->onboardingProfile;
        $representative = $providerAccount?->onboardingRepresentatives->sortByDesc('id')->first();
        $platformReview = $providerAccount instanceof PaymentProviderAccount
            ? $this->merchantPaymentPlatformReviewService->forProviderAccount($providerAccount)
            : null;
        $documentRows = $this->documentRows($providerAccount);
        $missingRequirements = $this->missingRequirements($providerAccount);
        $requirementRows = $this->requirementRows($providerAccount);
        $summary = $this->merchantPaymentStatusService->summary($store);
        $steps = $this->steps($summary['paymentStatus'] ?? ['key' => 'draft'], $profile, $platformReview);

        return [
            'summary' => array_merge($summary, [
                'missingRequirements' => $missingRequirements,
            ]),
            'providerAccount' => $providerAccount,
            'platformReview' => $platformReview,
            'profile' => $profile,
            'representative' => $representative,
            'documents' => $documentRows,
            'missingRequirements' => $missingRequirements,
            'requirementRows' => $requirementRows,
            'steps' => $steps,
            'reviewSections' => $this->reviewSections($profile, $representative, $documentRows),
            'statusLogs' => $providerAccount?->statusLogs()
                ->latest('id')
                ->limit(8)
                ->get() ?? collect(),
            'countryOptions' => $this->countryOptions(),
            'nextStepUrl' => $this->nextStepUrl($steps),
        ];
    }

    /**
     * @return list<array{code: string, label: string, description: string}>
     */
    public function missingRequirements(?PaymentProviderAccount $providerAccount): array
    {
        if (! $providerAccount instanceof PaymentProviderAccount) {
            return [];
        }

        return collect($providerAccount->missing_requirements_json ?? [])
            ->filter(fn (mixed $item): bool => is_array($item) && filled($item['label'] ?? null))
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function documentRows(?PaymentProviderAccount $providerAccount): array
    {
        $existing = $providerAccount?->onboardingDocuments
            ? $providerAccount->onboardingDocuments
                ->sortByDesc('id')
                ->groupBy('document_type')
                ->map
                ->first()
            : collect();

        return collect($this->requirementsService->requiredDocuments())
            ->map(function (array $document) use ($existing): array {
                /** @var MerchantPaymentOnboardingDocument|null $storedDocument */
                $storedDocument = $existing->get($document['type']);
                $platformStatus = $this->platformDocumentDisplayStatus($storedDocument);
                $providerStatus = $this->providerDocumentDisplayStatus($storedDocument);

                return [
                    'type' => $document['type'],
                    'label' => $document['label'],
                    'helper' => $document['description'],
                    'record' => $storedDocument,
                    'status' => $platformStatus,
                    'on_platform' => $platformStatus,
                    'at_provider' => $providerStatus,
                    'file_reference' => $storedDocument?->storage_path ? basename($storedDocument->storage_path) : null,
                    'rejection_reason' => $storedDocument?->rejection_reason,
                    'provider_rejection_reason' => $storedDocument?->provider_rejection_reason,
                    'uploaded_at' => $storedDocument?->uploaded_at,
                    'provider_last_synced_at' => $storedDocument?->provider_last_synced_at,
                    'next_step' => $this->documentNextStep($storedDocument),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function requirementRows(?PaymentProviderAccount $providerAccount): array
    {
        if (! $providerAccount instanceof PaymentProviderAccount) {
            return [];
        }

        return $providerAccount->requirementRows
            ->filter(fn (PaymentProviderAccountRequirement $row): bool => $row->resolved_at === null)
            ->groupBy('requirement_code')
            ->map(function (Collection $group) use ($providerAccount): array {
                /** @var PaymentProviderAccountRequirement|null $local */
                $local = $group->firstWhere('source', PaymentProviderAccountRequirement::SOURCE_LOCAL);
                /** @var PaymentProviderAccountRequirement|null $provider */
                $provider = $group->firstWhere('source', PaymentProviderAccountRequirement::SOURCE_PROVIDER)
                    ?? $group->firstWhere('source', PaymentProviderAccountRequirement::SOURCE_INFERRED);
                /** @var PaymentProviderAccountRequirement $base */
                $base = $provider ?? $local ?? $group->first();

                return [
                    'scope' => $base->scope,
                    'label' => $base->merchant_label,
                    'description' => $base->description,
                    'on_platform' => $local ? $this->requirementStatusPresentation($local) : ['key' => 'complete', 'label' => 'Complete', 'color' => 'success'],
                    'at_provider' => $provider ? $this->requirementStatusPresentation($provider) : ['key' => 'not_sent', 'label' => 'Not yet sent to provider', 'color' => 'gray'],
                    'source' => $base->source,
                    'next_step' => data_get(
                        collect($providerAccount->missing_requirements_json ?? [])->firstWhere('code', $base->requirement_code),
                        'next_step'
                    ),
                ];
            })
            ->sortBy(fn (array $row): string => sprintf('%s-%s', $row['scope'], $row['label']))
            ->values()
            ->all();
    }

    /**
     * @param  array{key: string, label?: string, color?: string}  $paymentStatus
     * @return list<array<string, mixed>>
     */
    private function steps(array $paymentStatus, ?MerchantPaymentOnboardingProfile $profile, ?MerchantPaymentPlatformReview $platformReview): array
    {
        $businessComplete = $this->businessStepComplete($profile);
        $businessStarted = $this->businessStepStarted($profile);
        $approvalState = $platformReview?->status === MerchantPaymentPlatformReview::STATUS_REJECTED
            ? ['key' => 'needs_action', 'label' => 'Needs action', 'color' => 'danger']
            : match ($paymentStatus['key'] ?? 'draft') {
                'active' => ['key' => 'complete', 'label' => 'Active', 'color' => 'success'],
                'pending_review' => ['key' => 'in_progress', 'label' => 'Pending for approval', 'color' => 'warning'],
                'needs_action' => ['key' => 'needs_action', 'label' => 'Needs action', 'color' => 'danger'],
                default => ['key' => 'not_started', 'label' => 'Not started', 'color' => 'gray'],
            };

        return [
            [
                'key' => 'business',
                'label' => 'Business profile',
                'url' => url('/admin/settings/payments/onboarding/business'),
                'state' => $this->stepState($businessComplete, $businessStarted, false),
            ],
            [
                'key' => 'verification',
                'label' => 'Approval status',
                'url' => url('/admin/settings/payments/onboarding/status'),
                'state' => $approvalState,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @return array<string, array<string, mixed>>
     */
    private function reviewSections(?MerchantPaymentOnboardingProfile $profile, ?MerchantPaymentOnboardingRepresentative $representative, array $documents): array
    {
        return [
            'business' => [
                'heading' => 'Business profile summary',
                'rows' => [
                    ['label' => 'Business name', 'value' => $profile?->business_name],
                    ['label' => 'Business email', 'value' => $profile?->business_email],
                    ['label' => 'No KTP', 'value' => $profile?->ktp_number],
                ],
            ],
            'documents' => [
                'heading' => 'Local KYC documents',
                'rows' => collect($documents)->map(fn (array $document): array => [
                    'label' => $document['label'],
                    'value' => $document['file_reference'] ?? 'Not uploaded yet',
                    'status_label' => data_get($document, 'status.label'),
                    'status_color' => data_get($document, 'status.color'),
                ])->all(),
            ],
        ];
    }

    private function businessStepComplete(?MerchantPaymentOnboardingProfile $profile): bool
    {
        return $profile instanceof MerchantPaymentOnboardingProfile
            && filled($profile->business_name)
            && filled($profile->business_email);
    }

    private function businessStepStarted(?MerchantPaymentOnboardingProfile $profile): bool
    {
        return $profile instanceof MerchantPaymentOnboardingProfile
            && collect([
                $profile->business_name,
                $profile->business_email,
            ])->filter(fn (mixed $value): bool => filled($value))->isNotEmpty();
    }

    private function addressStepComplete(?MerchantPaymentOnboardingProfile $profile): bool
    {
        return $profile instanceof MerchantPaymentOnboardingProfile
            && filled($profile->address_line1)
            && filled($profile->city)
            && filled($profile->province)
            && filled($profile->postal_code)
            && filled($profile->country_code);
    }

    private function addressStepStarted(?MerchantPaymentOnboardingProfile $profile): bool
    {
        return $profile instanceof MerchantPaymentOnboardingProfile
            && collect([
                $profile->address_line1,
                $profile->address_line2,
                $profile->city,
                $profile->province,
                $profile->postal_code,
                $profile->country_code,
            ])->filter(fn (mixed $value): bool => filled($value))->isNotEmpty();
    }

    private function representativeStepComplete(?MerchantPaymentOnboardingRepresentative $representative): bool
    {
        return $representative instanceof MerchantPaymentOnboardingRepresentative
            && filled($representative->full_name)
            && filled($representative->email)
            && filled($representative->phone)
            && filled($representative->role_title)
            && filled($representative->date_of_birth)
            && filled($representative->nationality)
            && filled($representative->id_document_type)
            && filled($representative->id_document_number);
    }

    private function representativeStepStarted(?MerchantPaymentOnboardingRepresentative $representative): bool
    {
        return $representative instanceof MerchantPaymentOnboardingRepresentative
            && collect([
                $representative->full_name,
                $representative->email,
                $representative->phone,
                $representative->role_title,
                $representative->date_of_birth,
                $representative->nationality,
                $representative->id_document_type,
                $representative->id_document_number,
            ])->filter(fn (mixed $value): bool => filled($value))->isNotEmpty();
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     */
    private function documentsStepComplete(array $documents): bool
    {
        return collect($documents)->every(function (array $document): bool {
            return in_array(data_get($document, 'status.key'), ['uploaded', 'submitted', 'verified'], true)
                && filled($document['file_reference'] ?? null);
        });
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     */
    private function documentsStepStarted(array $documents): bool
    {
        return collect($documents)->contains(fn (array $document): bool => filled($document['file_reference'] ?? null));
    }

    /**
     * @return array{key: string, label: string, color: string}
     */
    private function stepState(bool $complete, bool $started, bool $needsAction): array
    {
        if ($needsAction) {
            return ['key' => 'needs_action', 'label' => 'Needs action', 'color' => 'danger'];
        }

        if ($complete) {
            return ['key' => 'complete', 'label' => 'Complete', 'color' => 'success'];
        }

        if ($started) {
            return ['key' => 'in_progress', 'label' => 'In progress', 'color' => 'warning'];
        }

        return ['key' => 'not_started', 'label' => 'Not started', 'color' => 'gray'];
    }

    /**
     * @return array{key: string, label: string, color: string}
     */
    private function verificationStepState(?PaymentProviderAccount $providerAccount): array
    {
        if (! $providerAccount instanceof PaymentProviderAccount) {
            return ['key' => 'not_started', 'label' => 'Not started', 'color' => 'gray'];
        }

        if ($providerAccount->isPaymentsEnabled()) {
            return ['key' => 'complete', 'label' => 'Active', 'color' => 'success'];
        }

        if (in_array($providerAccount->provider_status, [
            PaymentProviderAccount::PROVIDER_REJECTED,
            PaymentProviderAccount::PROVIDER_SUSPENDED,
        ], true) || in_array($providerAccount->verification_status, [
            PaymentProviderAccount::VERIFICATION_NEEDS_ACTION,
            PaymentProviderAccount::VERIFICATION_REJECTED,
        ], true)) {
            return ['key' => 'needs_action', 'label' => 'Needs action', 'color' => 'danger'];
        }

        if ($providerAccount->submitted_at !== null || $providerAccount->hasRealProviderIdentity()) {
            return ['key' => 'in_progress', 'label' => 'Pending verification', 'color' => 'warning'];
        }

        return ['key' => 'not_started', 'label' => 'Not started', 'color' => 'gray'];
    }

    /**
     * @return array{key: string, label: string, color: string}
     */
    private function platformDocumentDisplayStatus(?MerchantPaymentOnboardingDocument $document): array
    {
        if (! $document instanceof MerchantPaymentOnboardingDocument || blank($document->storage_path)) {
            return ['key' => 'not_uploaded', 'label' => 'Not uploaded', 'color' => 'gray'];
        }

        return match ($document->status) {
            MerchantPaymentOnboardingDocument::STATUS_REJECTED => ['key' => 'rejected', 'label' => 'Rejected', 'color' => 'danger'],
            MerchantPaymentOnboardingDocument::STATUS_VERIFIED => ['key' => 'verified', 'label' => 'Verified', 'color' => 'success'],
            MerchantPaymentOnboardingDocument::STATUS_SUBMITTED => ['key' => 'submitted', 'label' => 'Submitted', 'color' => 'warning'],
            default => ['key' => 'uploaded', 'label' => 'Uploaded', 'color' => 'info'],
        };
    }

    /**
     * @return array{key: string, label: string, color: string}
     */
    private function providerDocumentDisplayStatus(?MerchantPaymentOnboardingDocument $document): array
    {
        if (! $document instanceof MerchantPaymentOnboardingDocument) {
            return ['key' => 'not_sent', 'label' => 'Not yet sent to provider', 'color' => 'gray'];
        }

        return match ($document->provider_submission_status) {
            MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_ACCEPTED => ['key' => 'accepted', 'label' => 'Accepted by provider', 'color' => 'success'],
            MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_PENDING_REVIEW => ['key' => 'pending_review', 'label' => 'Under review', 'color' => 'warning'],
            MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_SUBMITTED => ['key' => 'submitted', 'label' => 'Sent to provider', 'color' => 'info'],
            MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_REJECTED => ['key' => 'rejected', 'label' => 'Rejected by provider', 'color' => 'danger'],
            MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_HANDOFF_REQUIRED => ['key' => 'handoff_required', 'label' => 'Provider handoff required', 'color' => 'warning'],
            default => ['key' => 'not_sent', 'label' => 'Not yet sent to provider', 'color' => 'gray'],
        };
    }

    /**
     * @return array{key: string, label: string, color: string}
     */
    private function requirementStatusPresentation(PaymentProviderAccountRequirement $requirement): array
    {
        return match ($requirement->status) {
            PaymentProviderAccountRequirement::STATUS_SATISFIED => ['key' => 'satisfied', 'label' => 'Satisfied', 'color' => 'success'],
            PaymentProviderAccountRequirement::STATUS_PENDING_REVIEW => ['key' => 'pending_review', 'label' => 'Pending review', 'color' => 'warning'],
            PaymentProviderAccountRequirement::STATUS_NEEDS_ACTION => ['key' => 'needs_action', 'label' => 'Needs action', 'color' => 'danger'],
            PaymentProviderAccountRequirement::STATUS_HANDOFF_REQUIRED => ['key' => 'handoff_required', 'label' => 'Provider handoff required', 'color' => 'warning'],
            PaymentProviderAccountRequirement::STATUS_BLOCKED => ['key' => 'blocked', 'label' => 'Blocked', 'color' => 'danger'],
            default => ['key' => 'missing', 'label' => 'Missing', 'color' => 'gray'],
        };
    }

    private function documentNextStep(?MerchantPaymentOnboardingDocument $document): string
    {
        return match ($document?->provider_submission_status) {
            MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_REJECTED => 'Replace file',
            MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_HANDOFF_REQUIRED => 'Deferred for later phase',
            MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_PENDING_REVIEW,
            MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_SUBMITTED,
            MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_ACCEPTED => 'Review status',
            default => $document?->storage_path ? 'Replace file' : 'Upload',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     */
    private function nextStepUrl(array $steps): string
    {
        $businessStep = collect($steps)->firstWhere('key', 'business');

        if (data_get($businessStep, 'state.key') !== 'complete') {
            return url('/admin/settings/payments/onboarding/business');
        }

        $verificationStep = collect($steps)->firstWhere('key', 'verification');

        if (in_array(data_get($verificationStep, 'state.key'), ['in_progress', 'complete'], true)) {
            return url('/admin/settings/payments/onboarding/status');
        }

        if (data_get($verificationStep, 'state.key') === 'needs_action') {
            return url('/admin/settings/payments/onboarding/status');
        }

        return url('/admin/settings/payments/onboarding/status');
    }

    /**
     * @return array<string, string>
     */
    private function countryOptions(): array
    {
        return [
            'ID' => 'Indonesia',
            'MY' => 'Malaysia',
            'PH' => 'Philippines',
            'TH' => 'Thailand',
            'VN' => 'Vietnam',
        ];
    }
}
