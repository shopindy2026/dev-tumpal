<?php

namespace App\Services;

use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\PaymentProviderAccount;
use App\Models\PaymentProviderAccountRequirement;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class SyncProviderVerificationStateService
{
    public function __construct(
        private readonly MerchantPaymentOnboardingRequirementsService $requirementsService,
    ) {
    }

    /**
     * @return list<array{code: string, label: string, description: string, scope?: string, source?: string, status?: string, next_step?: string|null}>
     */
    public function sync(PaymentProviderAccount $providerAccount): array
    {
        $providerAccount->loadMissing(['onboardingProfile', 'onboardingRepresentatives', 'onboardingDocuments']);

        $payload = $providerAccount->provider_status_payload_json ?? [];
        $latestDocuments = $providerAccount->onboardingDocuments
            ->sortByDesc('id')
            ->groupBy('document_type')
            ->map
            ->first();

        $this->synchronizeDocumentTruth($providerAccount, $latestDocuments, $payload);
        $latestDocuments = $providerAccount->fresh()->loadMissing('onboardingDocuments')->onboardingDocuments
            ->sortByDesc('id')
            ->groupBy('document_type')
            ->map
            ->first();

        $rows = collect()
            ->concat($this->localRequirementRows($providerAccount))
            ->concat($this->providerRequirementRows($providerAccount, $payload))
            ->concat($this->documentRequirementRows($providerAccount, $latestDocuments))
            ->concat($this->connectionRequirementRows($providerAccount))
            ->values()
            ->all();

        $activeRows = $this->syncRequirementRows($providerAccount, $rows);

        $summary = $activeRows
            ->map(fn (PaymentProviderAccountRequirement $row): array => [
                'requirement_code' => $row->requirement_code,
                'merchant_label' => $row->merchant_label,
                'description' => $row->description,
                'scope' => $row->scope,
                'source' => $row->source,
                'status' => $row->status,
            ])
            ->filter(fn (array $row): bool => in_array($row['status'], [
                PaymentProviderAccountRequirement::STATUS_MISSING,
                PaymentProviderAccountRequirement::STATUS_NEEDS_ACTION,
                PaymentProviderAccountRequirement::STATUS_HANDOFF_REQUIRED,
                PaymentProviderAccountRequirement::STATUS_BLOCKED,
                PaymentProviderAccountRequirement::STATUS_PENDING_REVIEW,
            ], true))
            ->groupBy('requirement_code')
            ->map(function (Collection $group): array {
                $preferred = $group
                    ->sortByDesc(fn (array $row): int => match ($row['source']) {
                        PaymentProviderAccountRequirement::SOURCE_PROVIDER => 3,
                        PaymentProviderAccountRequirement::SOURCE_INFERRED => 2,
                        default => 1,
                    })
                    ->first();

                return [
                    'code' => $preferred['requirement_code'],
                    'label' => $preferred['merchant_label'],
                    'description' => $preferred['description'] ?? 'More information is still required.',
                    'scope' => $preferred['scope'],
                    'source' => $preferred['source'],
                    'status' => $preferred['status'],
                    'next_step' => $this->nextStepForStatus($preferred['status']),
                ];
            })
            ->values()
            ->all();

        $providerAccount->forceFill([
            'missing_requirements_json' => $summary === [] ? null : $summary,
        ])->save();

        return $summary;
    }

    private function synchronizeDocumentTruth(PaymentProviderAccount $providerAccount, Collection $latestDocuments, array $payload): void
    {
        $providerRequirementMap = collect($this->extractProviderRequirementItems($payload))
            ->keyBy(fn (array $item): string => (string) ($item['code'] ?? ''));
        $documentDefinitions = collect($this->requirementsService->requiredDocuments())
            ->keyBy(fn (array $item): string => (string) ($item['type'] ?? ''));
        $now = now();

        foreach ($latestDocuments as $documentType => $document) {
            if (! $document instanceof MerchantPaymentOnboardingDocument) {
                continue;
            }

            $documentDefinition = $documentDefinitions->get((string) $documentType, []);

            if (! (bool) ($documentDefinition['provider_submission'] ?? true)) {
                $document->forceFill([
                    'provider_last_synced_at' => $now,
                    'provider_payload_json' => null,
                    'provider_document_reference' => null,
                    'provider_file_id' => null,
                    'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_NOT_SUBMITTED,
                    'submitted_to_provider_at' => null,
                    'accepted_by_provider_at' => null,
                    'rejected_by_provider_at' => null,
                    'provider_rejection_reason' => null,
                ])->save();

                continue;
            }

            $normalizedType = 'document_'.$documentType;
            $providerRequirement = $providerRequirementMap->get($normalizedType)
                ?? $providerRequirementMap->get((string) $documentType);
            $providerReference = filled($providerRequirement['provider_reference'] ?? null)
                ? (string) $providerRequirement['provider_reference']
                : $document->provider_document_reference;
            $providerFileId = filled($providerRequirement['file_id'] ?? null)
                ? (string) $providerRequirement['file_id']
                : (filled($providerRequirement['provider_file_id'] ?? null)
                    ? (string) $providerRequirement['provider_file_id']
                    : $document->provider_file_id);

            $attributes = [
                'provider_last_synced_at' => $now,
                'provider_payload_json' => $providerRequirement,
                'provider_document_reference' => $providerReference,
                'provider_file_id' => $providerFileId,
            ];

            if ($providerAccount->isPaymentsEnabled()) {
                $attributes = array_merge($attributes, [
                    'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_ACCEPTED,
                    'accepted_by_provider_at' => $document->accepted_by_provider_at ?? $now,
                    'rejected_by_provider_at' => null,
                    'provider_rejection_reason' => null,
                ]);
            } elseif ($providerRequirement !== null && $this->providerRequirementNeedsAction($providerRequirement)) {
                $attributes = array_merge($attributes, [
                    'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_REJECTED,
                    'provider_rejection_reason' => (string) ($providerRequirement['description'] ?? $providerRequirement['label'] ?? 'Provider asked for an updated document.'),
                    'rejected_by_provider_at' => $document->rejected_by_provider_at ?? $now,
                    'accepted_by_provider_at' => null,
                ]);
            } elseif ($providerRequirement !== null) {
                $attributes = array_merge($attributes, [
                    'provider_submission_status' => PaymentProviderAccount::VERIFICATION_PENDING_REVIEW === $providerAccount->verification_status
                        ? MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_PENDING_REVIEW
                        : MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_SUBMITTED,
                    'submitted_to_provider_at' => $document->submitted_to_provider_at ?? $now,
                    'accepted_by_provider_at' => null,
                    'rejected_by_provider_at' => null,
                    'provider_rejection_reason' => null,
                ]);
            } elseif (
                filled($document->provider_document_reference)
                || filled($document->provider_file_id)
                || $document->submitted_to_provider_at !== null
            ) {
                $attributes = array_merge($attributes, [
                    'provider_submission_status' => PaymentProviderAccount::VERIFICATION_PENDING_REVIEW === $providerAccount->verification_status
                        ? MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_PENDING_REVIEW
                        : MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_SUBMITTED,
                    'accepted_by_provider_at' => null,
                    'rejected_by_provider_at' => null,
                    'provider_rejection_reason' => null,
                ]);
            } else {
                $attributes = array_merge($attributes, [
                    'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_NOT_SUBMITTED,
                    'submitted_to_provider_at' => null,
                    'accepted_by_provider_at' => null,
                    'rejected_by_provider_at' => null,
                ]);
            }

            $document->forceFill($attributes)->save();
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function localRequirementRows(PaymentProviderAccount $providerAccount): array
    {
        return collect($this->requirementsService->missingRequirements($providerAccount))
            ->reject(fn (array $item): bool => str_starts_with((string) ($item['code'] ?? ''), 'document_'))
            ->map(fn (array $item): array => $this->row(
                storeId: $providerAccount->store_id,
                providerAccountId: $providerAccount->id,
                documentId: null,
                scope: $this->scopeForCode((string) $item['code']),
                code: (string) $item['code'],
                label: (string) $item['label'],
                description: (string) $item['description'],
                status: PaymentProviderAccountRequirement::STATUS_MISSING,
                source: PaymentProviderAccountRequirement::SOURCE_LOCAL,
                providerReference: null,
                payload: null,
            ))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function providerRequirementRows(PaymentProviderAccount $providerAccount, array $payload): array
    {
        return collect($this->extractProviderRequirementItems($payload))
            ->map(function (array $item) use ($providerAccount): array {
                $status = $this->providerRequirementNeedsAction($item)
                    ? PaymentProviderAccountRequirement::STATUS_NEEDS_ACTION
                    : PaymentProviderAccountRequirement::STATUS_PENDING_REVIEW;

                return $this->row(
                    storeId: $providerAccount->store_id,
                    providerAccountId: $providerAccount->id,
                    documentId: null,
                    scope: $this->scopeForCode((string) ($item['code'] ?? 'provider_requirement')),
                    code: (string) ($item['code'] ?? 'provider_requirement'),
                    label: (string) ($item['label'] ?? 'Provider requirement'),
                    description: (string) ($item['description'] ?? 'The payment provider still needs more information before activation can continue.'),
                    status: $status,
                    source: PaymentProviderAccountRequirement::SOURCE_PROVIDER,
                    providerReference: (string) ($item['provider_reference'] ?? ''),
                    payload: $item,
                );
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<string, MerchantPaymentOnboardingDocument>  $latestDocuments
     * @return list<array<string, mixed>>
     */
    private function documentRequirementRows(PaymentProviderAccount $providerAccount, Collection $latestDocuments): array
    {
        return collect($this->requirementsService->requiredDocuments())
            ->map(function (array $documentDefinition) use ($providerAccount, $latestDocuments): array {
                $document = $latestDocuments->get($documentDefinition['type']);
                $providerSubmission = (bool) ($documentDefinition['provider_submission'] ?? true);
                $providerStatus = $document?->provider_submission_status;
                $status = $providerSubmission
                    ? match ($providerStatus) {
                        MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_ACCEPTED => PaymentProviderAccountRequirement::STATUS_SATISFIED,
                        MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_PENDING_REVIEW,
                        MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_SUBMITTED => PaymentProviderAccountRequirement::STATUS_PENDING_REVIEW,
                        MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_REJECTED => PaymentProviderAccountRequirement::STATUS_NEEDS_ACTION,
                        MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_HANDOFF_REQUIRED => PaymentProviderAccountRequirement::STATUS_HANDOFF_REQUIRED,
                        default => PaymentProviderAccountRequirement::STATUS_MISSING,
                    }
                    : ($document?->storage_path
                        ? PaymentProviderAccountRequirement::STATUS_SATISFIED
                        : PaymentProviderAccountRequirement::STATUS_MISSING);

                $description = $providerSubmission
                    ? match ($providerStatus) {
                        MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_ACCEPTED => 'This document has been accepted as part of provider verification.',
                        MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_PENDING_REVIEW,
                        MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_SUBMITTED => 'This document has been submitted to the provider and is still under review.',
                        MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_REJECTED => $document?->provider_rejection_reason ?: 'This document must be replaced or corrected before verification can continue.',
                        MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_HANDOFF_REQUIRED => 'This document still needs to be completed through the payment provider before activation can continue.',
                        default => $document?->storage_path
                            ? 'This document is uploaded on the platform but has not yet been accepted by the provider.'
                            : $documentDefinition['description'],
                    }
                    : ($document?->storage_path
                        ? 'This document is stored on the platform for manual admin review.'
                        : $documentDefinition['description']);

                return $this->row(
                    storeId: $providerAccount->store_id,
                    providerAccountId: $providerAccount->id,
                    documentId: $document?->id,
                    scope: 'document',
                    code: 'document_'.$documentDefinition['type'],
                    label: $documentDefinition['label'],
                    description: $description,
                    status: $status,
                    source: ! $providerSubmission || $providerStatus === null
                        ? PaymentProviderAccountRequirement::SOURCE_LOCAL
                        : PaymentProviderAccountRequirement::SOURCE_INFERRED,
                    providerReference: $providerSubmission ? $document?->provider_document_reference : null,
                    payload: $providerSubmission ? $document?->provider_payload_json : null,
                );
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function connectionRequirementRows(PaymentProviderAccount $providerAccount): array
    {
        $rows = [];

        $rows[] = $this->row(
            storeId: $providerAccount->store_id,
            providerAccountId: $providerAccount->id,
            documentId: null,
            scope: 'connection',
            code: 'platform_webhook_readiness',
            label: 'Platform webhook readiness',
            description: $providerAccount->isWebhookOperational()
                ? 'Payment account events are handled through Shopindy platform webhook endpoints.'
                : 'Platform-managed payment account event readiness is not confirmed yet, so payment status tracking remains blocked.',
            status: $providerAccount->isWebhookOperational()
                ? PaymentProviderAccountRequirement::STATUS_SATISFIED
                : PaymentProviderAccountRequirement::STATUS_BLOCKED,
            source: PaymentProviderAccountRequirement::SOURCE_INFERRED,
            providerReference: $providerAccount->provider_account_id,
            payload: [
                'webhook_status' => $providerAccount->webhook_status,
                'webhook_configured_at' => optional($providerAccount->webhook_configured_at)?->toIso8601String(),
                'last_webhook_received_at' => optional($providerAccount->last_webhook_received_at)?->toIso8601String(),
            ],
        );

        if ($providerAccount->isPaymentsEnabled()) {
            $rows[] = $this->row(
                storeId: $providerAccount->store_id,
                providerAccountId: $providerAccount->id,
                documentId: null,
                scope: 'capability',
                code: 'payments_enabled',
                label: 'Payments capability',
                description: 'Live customer payments are enabled for this provider account.',
                status: PaymentProviderAccountRequirement::STATUS_SATISFIED,
                source: PaymentProviderAccountRequirement::SOURCE_INFERRED,
                providerReference: $providerAccount->provider_account_id,
                payload: null,
            );
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return Collection<int, PaymentProviderAccountRequirement>
     */
    private function syncRequirementRows(PaymentProviderAccount $providerAccount, array $rows): Collection
    {
        $now = now();
        $existingRows = $providerAccount->requirementRows()->get()
            ->keyBy(fn (PaymentProviderAccountRequirement $row): string => $this->rowKey($row->source, $row->requirement_code));
        $normalizedRows = collect($rows)
            ->keyBy(fn (array $row): string => $this->rowKey((string) $row['source'], (string) $row['requirement_code']))
            ->values();
        $seenKeys = [];

        $activeRows = $normalizedRows->map(function (array $row) use ($providerAccount, $existingRows, $now, &$seenKeys): PaymentProviderAccountRequirement {
            $key = $this->rowKey((string) $row['source'], (string) $row['requirement_code']);
            $seenKeys[] = $key;
            $existing = $existingRows->get($key);
            $attributes = array_merge($row, [
                'last_seen_at' => $now,
                'resolved_at' => null,
            ]);

            if ($existing instanceof PaymentProviderAccountRequirement) {
                $existing->forceFill(array_merge($attributes, [
                    'first_seen_at' => $existing->first_seen_at ?? $now,
                ]))->save();

                return $existing->fresh();
            }

            return $providerAccount->requirementRows()->create(array_merge($attributes, [
                'first_seen_at' => $now,
            ]));
        });

        $existingRows
            ->except($seenKeys)
            ->each(function (PaymentProviderAccountRequirement $row) use ($now): void {
                $row->forceFill([
                    'last_seen_at' => $now,
                    'resolved_at' => $row->resolved_at ?? $now,
                ])->save();
            });

        return $activeRows->values();
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>
     */
    private function row(
        int $storeId,
        int $providerAccountId,
        ?int $documentId,
        string $scope,
        string $code,
        string $label,
        string $description,
        string $status,
        string $source,
        ?string $providerReference,
        ?array $payload,
    ): array {
        return [
            'store_id' => $storeId,
            'payment_provider_account_id' => $providerAccountId,
            'merchant_payment_onboarding_document_id' => $documentId,
            'scope' => $scope,
            'requirement_code' => $code,
            'merchant_label' => $label,
            'description' => $description,
            'status' => $status,
            'source' => $source,
            'provider_reference' => $providerReference,
            'provider_payload_json' => $payload,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function extractProviderRequirementItems(array $payload): array
    {
        return collect(Arr::get($payload, 'missing_requirements', Arr::get($payload, 'data.missing_requirements', [])))
            ->merge(collect(Arr::get($payload, 'failure_reasons', Arr::get($payload, 'data.failure_reasons', []))))
            ->filter()
            ->map(function (mixed $item): ?array {
                if (is_string($item)) {
                    $code = strtolower(str_replace(' ', '_', $item));

                    return [
                        'code' => $code,
                        'label' => ucwords(str_replace('_', ' ', $code)),
                        'description' => 'The payment provider still needs this item before activation can continue.',
                    ];
                }

                if (! is_array($item)) {
                    return null;
                }

                $code = strtolower(str_replace(' ', '_', (string) ($item['code'] ?? $item['field'] ?? $item['type'] ?? 'provider_requirement')));

                return [
                    'code' => $code,
                    'label' => (string) ($item['label'] ?? $item['field_label'] ?? ucwords(str_replace('_', ' ', $code))),
                    'description' => (string) ($item['description'] ?? $item['message'] ?? 'The payment provider still needs this item before activation can continue.'),
                    'provider_reference' => (string) ($item['id'] ?? $item['reference'] ?? ''),
                    'status' => strtolower((string) ($item['status'] ?? 'pending_review')),
                ];
            })
            ->filter()
            ->unique(fn (array $item): string => (string) $item['code'])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function providerRequirementNeedsAction(array $item): bool
    {
        $status = strtolower((string) ($item['status'] ?? ''));
        $description = strtolower((string) ($item['description'] ?? ''));

        return in_array($status, ['needs_action', 'rejected', 'failed'], true)
            || str_contains($description, 'replace')
            || str_contains($description, 'correct')
            || str_contains($description, 'resubmit');
    }

    private function scopeForCode(string $code): string
    {
        return match (true) {
            str_starts_with($code, 'business_address') => 'address',
            str_starts_with($code, 'business_') => 'business',
            str_starts_with($code, 'representative_') => 'representative',
            str_starts_with($code, 'document_') => 'document',
            str_contains($code, 'webhook') || str_contains($code, 'connection') => 'connection',
            str_contains($code, 'capability') || str_contains($code, 'payment') => 'capability',
            default => 'other',
        };
    }

    private function nextStepForStatus(string $status): ?string
    {
        return match ($status) {
            PaymentProviderAccountRequirement::STATUS_MISSING => 'Complete this on the platform before resubmitting.',
            PaymentProviderAccountRequirement::STATUS_PENDING_REVIEW => 'Wait for the provider to finish reviewing this step.',
            PaymentProviderAccountRequirement::STATUS_NEEDS_ACTION => 'Correct the information and submit the updated version again.',
            PaymentProviderAccountRequirement::STATUS_BLOCKED => 'Resolve the connection issue before live checkout can be enabled.',
            PaymentProviderAccountRequirement::STATUS_HANDOFF_REQUIRED => 'This step is deferred for a later payment-account verification phase.',
            default => null,
        };
    }

    private function rowKey(string $source, string $code): string
    {
        return $source.'|'.$code;
    }
}
