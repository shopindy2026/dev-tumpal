<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;
use App\Models\PaymentProviderAccountStatusLog;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

class SyncPaymentProviderAccountLifecycleService
{
    public function __construct(
        private readonly MerchantPaymentOnboardingRequirementsService $requirementsService,
        private readonly SyncProviderVerificationStateService $syncProviderVerificationStateService,
    ) {}

    /**
     * @param  array<string, mixed>  $providerPayload
     */
    public function applyProviderPayload(
        PaymentProviderAccount $providerAccount,
        array $providerPayload,
        string $source,
        ?string $reason = null,
        ?User $actor = null,
        bool $keepOnboardingSubmitted = false,
    ): PaymentProviderAccount {
        $providerAccount->loadMissing('onboardingProfile', 'onboardingRepresentatives', 'onboardingDocuments');

        $mapped = $this->mapProviderPayload($providerPayload, $providerAccount);
        $missingRequirements = $this->mergeMissingRequirements(
            $this->requirementsService->missingRequirements($providerAccount),
            $mapped['missing_requirements'],
        );
        $onboardingStatus = $this->resolveOnboardingStatus(
            $providerAccount,
            $mapped,
            $missingRequirements,
            $keepOnboardingSubmitted,
        );
        $legacyStatus = $this->projectLegacyStatus(
            $providerAccount,
            $onboardingStatus,
            $mapped['provider_status'],
            $mapped['verification_status'],
            $mapped['payments_enabled'],
            $mapped['needs_action_reason'],
            $mapped['rejection_reason'],
        );
        $webhookStatus = $this->resolveWebhookStatus(
            current: $providerAccount->webhook_status ?: PaymentProviderAccount::WEBHOOK_STATUS_UNKNOWN,
            incoming: $mapped['webhook_status'],
            source: $source,
            hasRealProviderIdentity: $providerAccount->hasRealProviderIdentity() || filled($mapped['account_holder_id']),
        );

        return $this->persist(
            $providerAccount,
            [
                'business_name' => $mapped['business_name'],
                'business_email' => $mapped['business_email'],
                'provider_account_type' => $mapped['provider_account_type'],
                'provider_verification_method' => $mapped['provider_verification_method'],
                'provider_next_action' => $mapped['provider_next_action'],
                'status' => $legacyStatus,
                'onboarding_status' => $onboardingStatus,
                'provider_status' => $mapped['provider_status'],
                'verification_status' => $mapped['verification_status'],
                'capabilities_status' => $mapped['capabilities_status'],
                'payments_enabled' => $mapped['payments_enabled'],
                'payouts_enabled' => $mapped['payouts_enabled'],
                'account_holder_id' => $mapped['account_holder_id'] ?? $providerAccount->account_holder_id,
                'provider_next_action_payload_json' => $mapped['provider_next_action_payload_json'],
                'webhook_status' => $webhookStatus,
                'webhook_configured_at' => $this->resolvedTimestamp(
                    $providerAccount->webhook_configured_at,
                    $mapped['webhook_configured_at'],
                    in_array($webhookStatus, [
                        PaymentProviderAccount::WEBHOOK_STATUS_CONFIGURED,
                        PaymentProviderAccount::WEBHOOK_STATUS_READY,
                        PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
                    ], true),
                ),
                'last_webhook_received_at' => str_contains($source, 'webhook')
                    ? now()
                    : $providerAccount->last_webhook_received_at,
                'submitted_at' => $providerAccount->submitted_at,
                'registered_at' => $this->resolvedTimestamp(
                    $providerAccount->registered_at,
                    $mapped['registered_at'],
                    in_array($mapped['provider_status'], [
                        PaymentProviderAccount::PROVIDER_REGISTERED,
                        PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION,
                        PaymentProviderAccount::PROVIDER_LIVE,
                        PaymentProviderAccount::PROVIDER_SUSPENDED,
                        PaymentProviderAccount::PROVIDER_REJECTED,
                    ], true),
                ),
                'activated_at' => $this->resolvedTimestamp(
                    $providerAccount->activated_at,
                    $mapped['activated_at'],
                    $mapped['payments_enabled'],
                ),
                'disabled_at' => in_array($mapped['provider_status'], [
                    PaymentProviderAccount::PROVIDER_SUSPENDED,
                    PaymentProviderAccount::PROVIDER_REJECTED,
                ], true)
                    ? $this->resolvedTimestamp($providerAccount->disabled_at, $mapped['disabled_at'], true)
                    : null,
                'last_provider_sync_at' => now(),
                'needs_action_reason' => $mapped['needs_action_reason'],
                'rejection_reason' => $mapped['rejection_reason'],
                'missing_requirements_json' => $missingRequirements === [] ? null : $missingRequirements,
                'provider_status_payload_json' => $providerPayload,
                'metadata_json' => array_merge($providerAccount->metadata_json ?? [], [
                    'merchant_status' => $legacyStatus,
                    'last_status_refresh_response' => $providerPayload,
                ]),
            ],
            $source,
            $reason,
            $providerPayload,
            $actor,
        );
    }

    public function markSubmitted(PaymentProviderAccount $providerAccount, ?User $actor = null): PaymentProviderAccount
    {
        $providerAccount->loadMissing('onboardingProfile', 'onboardingRepresentatives', 'onboardingDocuments');
        $missingRequirements = $this->requirementsService->missingRequirements($providerAccount);
        $legacyStatus = $this->projectLegacyStatus(
            $providerAccount,
            PaymentProviderAccount::ONBOARDING_SUBMITTED,
            $providerAccount->provider_status ?: PaymentProviderAccount::PROVIDER_UNKNOWN,
            $providerAccount->verification_status ?: PaymentProviderAccount::VERIFICATION_AWAITING_SUBMISSION,
            (bool) $providerAccount->payments_enabled,
            $providerAccount->needs_action_reason,
            $providerAccount->rejection_reason,
        );

        return $this->persist(
            $providerAccount,
            [
                'status' => $legacyStatus,
                'onboarding_status' => PaymentProviderAccount::ONBOARDING_SUBMITTED,
                'submitted_at' => $providerAccount->submitted_at ?? now(),
                'missing_requirements_json' => $missingRequirements === [] ? null : $missingRequirements,
                'metadata_json' => array_merge($providerAccount->metadata_json ?? [], [
                    'merchant_status' => $legacyStatus,
                    'merchant_onboarding' => array_merge(
                        data_get($providerAccount->metadata_json, 'merchant_onboarding', []),
                        ['submitted_at' => ($providerAccount->submitted_at ?? now())->toIso8601String()],
                    ),
                ]),
            ],
            'merchant_onboarding_submission',
            'Merchant payment onboarding submitted.',
            ['missing_requirements' => $missingRequirements],
            $actor,
        );
    }

    public function markDraft(PaymentProviderAccount $providerAccount, ?User $actor = null): PaymentProviderAccount
    {
        $providerAccount->loadMissing('onboardingProfile', 'onboardingRepresentatives', 'onboardingDocuments');
        $missingRequirements = $this->requirementsService->missingRequirements($providerAccount);
        $legacyStatus = $this->projectLegacyStatus(
            $providerAccount,
            PaymentProviderAccount::ONBOARDING_DRAFT,
            $providerAccount->provider_status ?: PaymentProviderAccount::PROVIDER_UNKNOWN,
            $providerAccount->verification_status ?: PaymentProviderAccount::VERIFICATION_NOT_STARTED,
            (bool) $providerAccount->payments_enabled,
            $providerAccount->needs_action_reason,
            $providerAccount->rejection_reason,
        );

        return $this->persist(
            $providerAccount,
            [
                'status' => $legacyStatus,
                'onboarding_status' => PaymentProviderAccount::ONBOARDING_DRAFT,
                'missing_requirements_json' => $missingRequirements === [] ? null : $missingRequirements,
                'metadata_json' => array_merge($providerAccount->metadata_json ?? [], [
                    'merchant_status' => $legacyStatus,
                ]),
            ],
            'merchant_onboarding_draft',
            'Merchant payment onboarding draft saved.',
            ['missing_requirements' => $missingRequirements],
            $actor,
        );
    }

    public function markNeedsAction(PaymentProviderAccount $providerAccount, string $reason, ?User $actor = null): PaymentProviderAccount
    {
        $providerAccount->loadMissing('onboardingProfile', 'onboardingRepresentatives', 'onboardingDocuments');
        $missingRequirements = $this->requirementsService->missingRequirements($providerAccount);

        return $this->persist(
            $providerAccount,
            [
                'status' => PaymentProviderAccount::STATUS_NEEDS_ACTION,
                'onboarding_status' => PaymentProviderAccount::ONBOARDING_NEEDS_ACTION,
                'verification_status' => PaymentProviderAccount::VERIFICATION_NEEDS_ACTION,
                'payments_enabled' => false,
                'payouts_enabled' => false,
                'needs_action_reason' => $reason,
                'missing_requirements_json' => $missingRequirements === [] ? null : $missingRequirements,
                'metadata_json' => array_merge($providerAccount->metadata_json ?? [], [
                    'merchant_status' => PaymentProviderAccount::STATUS_NEEDS_ACTION,
                    'last_setup_error' => $reason,
                ]),
            ],
            'merchant_onboarding_error',
            $reason,
            ['missing_requirements' => $missingRequirements],
            $actor,
        );
    }

    public function refreshRequirements(PaymentProviderAccount $providerAccount, ?User $actor = null, string $source = 'local_requirements_refresh'): PaymentProviderAccount
    {
        $providerAccount->loadMissing('onboardingProfile', 'onboardingRepresentatives', 'onboardingDocuments');
        $missingRequirements = $this->requirementsService->missingRequirements($providerAccount);

        return $this->persist(
            $providerAccount,
            [
                'missing_requirements_json' => $missingRequirements === [] ? null : $missingRequirements,
            ],
            $source,
            null,
            ['missing_requirements' => $missingRequirements],
            $actor,
        );
    }

    /**
     * @param  array<string, mixed>  $providerPayload
     * @return array{
     *     provider_account_type: string,
     *     business_name: string|null,
     *     business_email: string|null,
     *     provider_status: string,
     *     verification_status: string,
     *     capabilities_status: string,
     *     payments_enabled: bool,
     *     payouts_enabled: bool,
     *     account_holder_id: string|null,
     *     provider_verification_method: string,
     *     provider_next_action: string|null,
     *     provider_next_action_payload_json: array<string, mixed>|null,
     *     webhook_status: string,
     *     webhook_configured_at: mixed,
     *     registered_at: mixed,
     *     activated_at: mixed,
     *     disabled_at: mixed,
     *     needs_action_reason: string|null,
     *     rejection_reason: string|null,
     *     missing_requirements: list<array{code: string, label: string, description: string}>
     * }
     */
    public function mapProviderPayload(array $providerPayload, PaymentProviderAccount $providerAccount): array
    {
        $event = strtolower((string) ($providerPayload['event'] ?? $providerPayload['event_type'] ?? ''));
        $providerAccountType = strtoupper((string) (
            $providerPayload['type']
            ?? Arr::get($providerPayload, 'data.type')
            ?? $providerAccount->provider_account_type
            ?? PaymentProviderAccount::ACCOUNT_TYPE_OWNED
        ));
        $rawStatus = strtoupper((string) ($providerPayload['status']
            ?? Arr::get($providerPayload, 'data.status')
            ?? Arr::get($providerPayload, 'account_status')
            ?? ''));
        $kycStatus = strtoupper((string) ($providerPayload['kyc_status']
            ?? Arr::get($providerPayload, 'data.kyc.status')
            ?? Arr::get($providerPayload, 'kyc.status')
            ?? ''));
        $paymentEnablementProvided = Arr::has($providerPayload, 'payments_enabled')
            || Arr::has($providerPayload, 'data.account_info.payments_enabled')
            || Arr::has($providerPayload, 'account_info.payments_enabled')
            || Arr::has($providerPayload, 'capabilities.payments_enabled')
            || Arr::has($providerPayload, 'capabilities.accept_payments');
        $paymentsEnabled = $this->boolFromPayload(
            Arr::get($providerPayload, 'payments_enabled'),
            Arr::get($providerPayload, 'data.account_info.payments_enabled'),
            Arr::get($providerPayload, 'account_info.payments_enabled'),
            Arr::get($providerPayload, 'capabilities.payments_enabled'),
            Arr::get($providerPayload, 'capabilities.accept_payments'),
        );
        $payoutsEnabled = $this->boolFromPayload(
            Arr::get($providerPayload, 'payouts_enabled'),
            Arr::get($providerPayload, 'data.account_info.payouts_enabled'),
            Arr::get($providerPayload, 'account_info.payouts_enabled'),
        );

        $providerStatus = match (true) {
            $event === 'account.activated' => PaymentProviderAccount::PROVIDER_LIVE,
            $event === 'account.registered' => PaymentProviderAccount::PROVIDER_REGISTERED,
            $event === 'account.suspended' => PaymentProviderAccount::PROVIDER_SUSPENDED,
            in_array($rawStatus, ['ACTIVE', 'LIVE', 'APPROVED'], true) => PaymentProviderAccount::PROVIDER_LIVE,
            in_array($rawStatus, ['REGISTERED'], true) => PaymentProviderAccount::PROVIDER_REGISTERED,
            in_array($rawStatus, ['INVITED'], true) => PaymentProviderAccount::PROVIDER_INVITED,
            in_array($rawStatus, ['AWAITING_DOCS', 'INCOMPLETE'], true) => PaymentProviderAccount::PROVIDER_AWAITING_DOCS,
            in_array($rawStatus, ['PENDING_VERIFICATION', 'PENDING_REVIEW', 'UNDER_REVIEW', 'REVIEW'], true) => PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION,
            in_array($rawStatus, ['SUSPENDED', 'DISABLED'], true) => PaymentProviderAccount::PROVIDER_SUSPENDED,
            in_array($rawStatus, ['REJECTED', 'FAILED'], true) => PaymentProviderAccount::PROVIDER_REJECTED,
            default => $providerAccount->provider_status ?: PaymentProviderAccount::PROVIDER_UNKNOWN,
        };

        $verificationStatus = match (true) {
            $event === 'account.activated' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            $event === 'account.registered' => PaymentProviderAccount::VERIFICATION_SUBMITTED,
            $event === 'account.verification' && in_array($kycStatus, ['PASSED', 'VERIFIED'], true) => PaymentProviderAccount::VERIFICATION_VERIFIED,
            $event === 'account.verification' && $kycStatus === 'AWAITING_RESUBMISSION' => PaymentProviderAccount::VERIFICATION_NEEDS_ACTION,
            $event === 'account.verification' && $kycStatus === 'FAILED' => PaymentProviderAccount::VERIFICATION_REJECTED,
            $providerStatus === PaymentProviderAccount::PROVIDER_LIVE => PaymentProviderAccount::VERIFICATION_VERIFIED,
            $providerStatus === PaymentProviderAccount::PROVIDER_AWAITING_DOCS => PaymentProviderAccount::VERIFICATION_AWAITING_DOCS,
            $providerStatus === PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION => PaymentProviderAccount::VERIFICATION_PENDING_REVIEW,
            $providerStatus === PaymentProviderAccount::PROVIDER_REGISTERED => PaymentProviderAccount::VERIFICATION_SUBMITTED,
            $providerStatus === PaymentProviderAccount::PROVIDER_REJECTED => PaymentProviderAccount::VERIFICATION_REJECTED,
            default => $providerAccount->verification_status ?: PaymentProviderAccount::VERIFICATION_NOT_STARTED,
        };

        if (
            $providerAccount->isOwnedAccount()
            && $providerAccount->status === PaymentProviderAccount::STATUS_ACTIVE
            && $providerAccount->isPaymentsEnabled()
            && $providerStatus === PaymentProviderAccount::PROVIDER_REGISTERED
            && ! $paymentEnablementProvided
        ) {
            $verificationStatus = PaymentProviderAccount::VERIFICATION_VERIFIED;
            $paymentsEnabled = true;
        }

        if ($paymentsEnabled === null) {
            $paymentsEnabled = $event === 'account.activated'
                || ($providerStatus === PaymentProviderAccount::PROVIDER_LIVE && $providerAccount->payments_enabled);
        }

        if (
            $providerStatus === PaymentProviderAccount::PROVIDER_LIVE
            && $paymentsEnabled === false
            && in_array($rawStatus, ['ACTIVE', 'LIVE', 'APPROVED'], true)
        ) {
            $paymentsEnabled = true;
        }

        if ($payoutsEnabled === null) {
            $payoutsEnabled = $paymentsEnabled;
        }

        $businessName = Arr::get($providerPayload, 'public_profile.business_name')
            ?? Arr::get($providerPayload, 'data.public_profile.business_name')
            ?? Arr::get($providerPayload, 'business_name')
            ?? data_get($providerAccount->metadata_json, 'submitted_business_name')
            ?? $providerAccount->business_name;
        $businessEmail = Arr::get($providerPayload, 'email')
            ?? Arr::get($providerPayload, 'data.email')
            ?? data_get($providerAccount->metadata_json, 'submitted_email')
            ?? $providerAccount->business_email;

        $failureReasons = collect(Arr::get($providerPayload, 'failure_reasons', Arr::get($providerPayload, 'data.failure_reasons', [])))
            ->filter(fn (mixed $item): bool => is_array($item));

        $needsActionReason = $failureReasons->pluck('message')->filter()->implode(' ');
        $rejectionReason = null;

        if ($verificationStatus === PaymentProviderAccount::VERIFICATION_REJECTED || $providerStatus === PaymentProviderAccount::PROVIDER_REJECTED) {
            $rejectionReason = $needsActionReason !== ''
                ? $needsActionReason
                : (string) ($providerPayload['failure_message'] ?? $providerPayload['reason'] ?? 'Payment onboarding was rejected by the provider.');
            $needsActionReason = null;
        } elseif ($verificationStatus === PaymentProviderAccount::VERIFICATION_NEEDS_ACTION && $needsActionReason === '') {
            $needsActionReason = 'Additional payment onboarding details are required before activation can continue.';
        }

        $providerVerificationMethod = PaymentProviderAccount::VERIFICATION_METHOD_PLATFORM_MANAGED;

        $capabilitiesStatus = match (true) {
            (bool) $paymentsEnabled => PaymentProviderAccount::CAPABILITIES_ACTIVE,
            in_array($providerStatus, [PaymentProviderAccount::PROVIDER_REJECTED, PaymentProviderAccount::PROVIDER_SUSPENDED], true) => PaymentProviderAccount::CAPABILITIES_RESTRICTED,
            $verificationStatus === PaymentProviderAccount::VERIFICATION_VERIFIED => PaymentProviderAccount::CAPABILITIES_LIMITED,
            default => PaymentProviderAccount::CAPABILITIES_PENDING,
        };

        $providerNextAction = null;
        $providerNextActionPayload = null;

        if ($paymentsEnabled) {
            $providerNextAction = null;
        } elseif ($rejectionReason !== null) {
            $providerNextAction = 'contact_support';
            $providerNextActionPayload = [
                'reason' => $rejectionReason,
            ];
        } elseif ($needsActionReason !== null || $verificationStatus === PaymentProviderAccount::VERIFICATION_NEEDS_ACTION) {
            $providerNextAction = 'update_requested_information';
            $providerNextActionPayload = [
                'reason' => $needsActionReason,
            ];
        } elseif (in_array($verificationStatus, [
            PaymentProviderAccount::VERIFICATION_SUBMITTED,
            PaymentProviderAccount::VERIFICATION_PENDING_REVIEW,
            PaymentProviderAccount::VERIFICATION_AWAITING_DOCS,
        ], true)) {
            $providerNextAction = 'wait_for_platform_review';
        } else {
            $providerNextAction = 'complete_on_platform';
        }

        $webhookStatus = match (strtolower((string) (
            Arr::get($providerPayload, 'webhook_status')
            ?? Arr::get($providerPayload, 'data.webhook_status')
            ?? ''
        ))) {
            'ready', 'confirmed' => PaymentProviderAccount::WEBHOOK_STATUS_READY,
            'configured' => PaymentProviderAccount::WEBHOOK_STATUS_CONFIGURED,
            'broken', 'failed' => PaymentProviderAccount::WEBHOOK_STATUS_BROKEN,
            'pending' => PaymentProviderAccount::WEBHOOK_STATUS_PENDING,
            'platform_managed', 'master', 'master_webhook' => PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
            default => $providerAccount->webhook_status ?: PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
        };

        return [
            'provider_account_type' => $providerAccountType === 'MANAGED'
                ? PaymentProviderAccount::ACCOUNT_TYPE_OWNED
                : strtolower($providerAccountType),
            'business_name' => filled($businessName) ? (string) $businessName : null,
            'business_email' => filled($businessEmail) ? strtolower((string) $businessEmail) : null,
            'provider_status' => $providerStatus,
            'verification_status' => $verificationStatus,
            'capabilities_status' => $capabilitiesStatus,
            'payments_enabled' => (bool) $paymentsEnabled,
            'payouts_enabled' => (bool) $payoutsEnabled,
            'account_holder_id' => Arr::get($providerPayload, 'account_holder_id')
                ?? Arr::get($providerPayload, 'data.id')
                ?? $providerAccount->account_holder_id,
            'provider_verification_method' => $providerVerificationMethod,
            'provider_next_action' => $providerNextAction,
            'provider_next_action_payload_json' => $providerNextActionPayload,
            'webhook_status' => $webhookStatus,
            'webhook_configured_at' => Arr::get($providerPayload, 'webhook_configured_at')
                ?? Arr::get($providerPayload, 'data.webhook_configured_at'),
            'registered_at' => Arr::get($providerPayload, 'registered_at')
                ?? Arr::get($providerPayload, 'created')
                ?? Arr::get($providerPayload, 'data.created'),
            'activated_at' => Arr::get($providerPayload, 'activated_at')
                ?? Arr::get($providerPayload, 'updated')
                ?? Arr::get($providerPayload, 'data.updated'),
            'disabled_at' => Arr::get($providerPayload, 'disabled_at')
                ?? Arr::get($providerPayload, 'updated')
                ?? Arr::get($providerPayload, 'data.updated'),
            'needs_action_reason' => $needsActionReason !== '' ? $needsActionReason : null,
            'rejection_reason' => $rejectionReason,
            'missing_requirements' => $this->normalizeProviderMissingRequirements($providerPayload),
        ];
    }

    /**
     * @param  array<string, mixed>  $providerPayload
     * @return list<array{code: string, label: string, description: string}>
     */
    private function normalizeProviderMissingRequirements(array $providerPayload): array
    {
        $requirementList = collect(
            Arr::get($providerPayload, 'missing_requirements', Arr::get($providerPayload, 'data.missing_requirements', []))
        )->filter();

        return $requirementList
            ->map(function (mixed $item): ?array {
                if (is_string($item)) {
                    return [
                        'code' => strtolower(str_replace(' ', '_', $item)),
                        'label' => ucwords(str_replace('_', ' ', $item)),
                        'description' => 'This item is still required by the payment provider before activation can continue.',
                    ];
                }

                if (! is_array($item)) {
                    return null;
                }

                $code = (string) ($item['code'] ?? $item['field'] ?? 'provider_requirement');
                $label = (string) ($item['label'] ?? $item['field_label'] ?? ucwords(str_replace('_', ' ', $code)));
                $description = (string) ($item['description'] ?? $item['message'] ?? 'This item is still required by the payment provider before activation can continue.');

                return [
                    'code' => strtolower(str_replace(' ', '_', $code)),
                    'label' => $label,
                    'description' => $description,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  list<array{code: string, label: string, description: string}>  $localRequirements
     * @param  list<array{code: string, label: string, description: string}>  $providerRequirements
     * @return list<array{code: string, label: string, description: string}>
     */
    private function mergeMissingRequirements(array $localRequirements, array $providerRequirements): array
    {
        return collect([$localRequirements, $providerRequirements])
            ->flatten(1)
            ->filter(fn (mixed $item): bool => is_array($item) && filled($item['code'] ?? null))
            ->unique(fn (array $item): string => (string) $item['code'])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $mapped
     * @param  list<array{code: string, label: string, description: string}>  $missingRequirements
     */
    private function resolveOnboardingStatus(
        PaymentProviderAccount $providerAccount,
        array $mapped,
        array $missingRequirements,
        bool $keepOnboardingSubmitted,
    ): string {
        if ($mapped['payments_enabled']) {
            return PaymentProviderAccount::ONBOARDING_COMPLETED;
        }

        if ($mapped['rejection_reason'] !== null) {
            return PaymentProviderAccount::ONBOARDING_NEEDS_ACTION;
        }

        if ($mapped['needs_action_reason'] !== null) {
            return PaymentProviderAccount::ONBOARDING_NEEDS_ACTION;
        }

        if ($keepOnboardingSubmitted && $providerAccount->submitted_at !== null) {
            return PaymentProviderAccount::ONBOARDING_SUBMITTED;
        }

        if ($providerAccount->submitted_at !== null || in_array($mapped['provider_status'], [
            PaymentProviderAccount::PROVIDER_INVITED,
            PaymentProviderAccount::PROVIDER_REGISTERED,
            PaymentProviderAccount::PROVIDER_AWAITING_DOCS,
            PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION,
        ], true)) {
            return PaymentProviderAccount::ONBOARDING_SUBMITTED;
        }

        if ($missingRequirements !== []) {
            return PaymentProviderAccount::ONBOARDING_DRAFT;
        }

        return $providerAccount->onboarding_status ?: PaymentProviderAccount::ONBOARDING_NOT_STARTED;
    }

    private function projectLegacyStatus(
        PaymentProviderAccount $providerAccount,
        string $onboardingStatus,
        string $providerStatus,
        string $verificationStatus,
        bool $paymentsEnabled,
        ?string $needsActionReason,
        ?string $rejectionReason,
    ): string {
        if (! $providerAccount->hasRealProviderIdentity()) {
            return match ($onboardingStatus) {
                PaymentProviderAccount::ONBOARDING_NEEDS_ACTION => PaymentProviderAccount::STATUS_NEEDS_ACTION,
                PaymentProviderAccount::ONBOARDING_SUBMITTED => PaymentProviderAccount::STATUS_PENDING_REVIEW,
                default => PaymentProviderAccount::STATUS_PENDING_PROVIDER_ACCOUNT,
            };
        }

        if (
            $paymentsEnabled
            && (
                $providerStatus === PaymentProviderAccount::PROVIDER_LIVE
                || (
                    $providerAccount->isOwnedAccount()
                    && $providerStatus === PaymentProviderAccount::PROVIDER_REGISTERED
                    && $verificationStatus === PaymentProviderAccount::VERIFICATION_VERIFIED
                )
            )
        ) {
            return PaymentProviderAccount::STATUS_ACTIVE;
        }

        if ($providerStatus === PaymentProviderAccount::PROVIDER_SUSPENDED) {
            return PaymentProviderAccount::STATUS_SUSPENDED;
        }

        if ($rejectionReason !== null || in_array($providerStatus, [PaymentProviderAccount::PROVIDER_REJECTED], true) || $verificationStatus === PaymentProviderAccount::VERIFICATION_REJECTED) {
            return PaymentProviderAccount::STATUS_REJECTED;
        }

        if ($needsActionReason !== null || $verificationStatus === PaymentProviderAccount::VERIFICATION_NEEDS_ACTION || $onboardingStatus === PaymentProviderAccount::ONBOARDING_NEEDS_ACTION) {
            return PaymentProviderAccount::STATUS_NEEDS_ACTION;
        }

        if (in_array($providerStatus, [PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION, PaymentProviderAccount::PROVIDER_AWAITING_DOCS], true)
            || in_array($verificationStatus, [
                PaymentProviderAccount::VERIFICATION_PENDING_REVIEW,
                PaymentProviderAccount::VERIFICATION_AWAITING_DOCS,
                PaymentProviderAccount::VERIFICATION_SUBMITTED,
            ], true)) {
            return PaymentProviderAccount::STATUS_PENDING_VERIFICATION;
        }

        if (in_array($providerStatus, [PaymentProviderAccount::PROVIDER_INVITED, PaymentProviderAccount::PROVIDER_REGISTERED], true)
            || $onboardingStatus === PaymentProviderAccount::ONBOARDING_SUBMITTED) {
            return PaymentProviderAccount::STATUS_PENDING_REVIEW;
        }

        return PaymentProviderAccount::STATUS_PENDING_PROVIDER_ACCOUNT;
    }

    private function resolveWebhookStatus(string $current, string $incoming, string $source, bool $hasRealProviderIdentity): string
    {
        if (str_contains($source, 'webhook')) {
            return PaymentProviderAccount::WEBHOOK_STATUS_READY;
        }

        if ($incoming !== PaymentProviderAccount::WEBHOOK_STATUS_UNKNOWN) {
            return $incoming;
        }

        if ($current !== PaymentProviderAccount::WEBHOOK_STATUS_UNKNOWN) {
            return $current;
        }

        return $hasRealProviderIdentity
            ? PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED
            : PaymentProviderAccount::WEBHOOK_STATUS_UNKNOWN;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $payload
     */
    private function persist(
        PaymentProviderAccount $providerAccount,
        array $attributes,
        string $source,
        ?string $reason = null,
        array $payload = [],
        ?User $actor = null,
    ): PaymentProviderAccount {
        $providerAccount->refresh();

        $before = [
            'onboarding_status' => $providerAccount->onboarding_status,
            'provider_status' => $providerAccount->provider_status,
            'verification_status' => $providerAccount->verification_status,
            'payments_enabled' => (bool) $providerAccount->payments_enabled,
        ];

        $providerAccount->forceFill($attributes)->save();
        $providerAccount = $providerAccount->fresh();

        if ($providerAccount->onboardingProfile()->exists()) {
            $providerAccount->onboardingProfile()->update([
                'status' => $providerAccount->onboarding_status,
                'submitted_at' => $providerAccount->submitted_at,
            ]);
        }

        $this->syncProviderVerificationStateService->sync($providerAccount);
        $providerAccount = $providerAccount->fresh();

        $after = [
            'onboarding_status' => $providerAccount->onboarding_status,
            'provider_status' => $providerAccount->provider_status,
            'verification_status' => $providerAccount->verification_status,
            'payments_enabled' => (bool) $providerAccount->payments_enabled,
        ];

        if ($before !== $after || $reason !== null || $payload !== []) {
            PaymentProviderAccountStatusLog::query()->create([
                'payment_provider_account_id' => $providerAccount->id,
                'from_onboarding_status' => $before['onboarding_status'],
                'to_onboarding_status' => $after['onboarding_status'],
                'from_provider_status' => $before['provider_status'],
                'to_provider_status' => $after['provider_status'],
                'from_verification_status' => $before['verification_status'],
                'to_verification_status' => $after['verification_status'],
                'from_payments_enabled' => $before['payments_enabled'],
                'to_payments_enabled' => $after['payments_enabled'],
                'source' => $source,
                'actor_type' => $actor?->getMorphClass(),
                'actor_id' => $actor?->id,
                'reason' => $reason,
                'payload_json' => $payload === [] ? null : $payload,
            ]);
        }

        return $providerAccount;
    }

    private function resolvedTimestamp(mixed $existing, mixed $candidate, bool $shouldSet): mixed
    {
        if (! $shouldSet) {
            return null;
        }

        return $existing ?? ($candidate ? Carbon::parse((string) $candidate) : now());
    }

    private function boolFromPayload(mixed ...$values): ?bool
    {
        foreach ($values as $value) {
            if (is_bool($value)) {
                return $value;
            }

            if (is_string($value) && in_array(strtolower($value), ['true', 'false'], true)) {
                return strtolower($value) === 'true';
            }

            if (is_int($value) && in_array($value, [0, 1], true)) {
                return $value === 1;
            }
        }

        return null;
    }
}
