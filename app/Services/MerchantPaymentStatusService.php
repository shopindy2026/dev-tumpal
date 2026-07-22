<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\Store;

class MerchantPaymentStatusService
{
    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        private readonly StorePaymentReadinessService $storePaymentReadinessService,
        private readonly XenditOwnedPaymentTruthService $ownedPaymentTruthService,
        private readonly StorePaymentMethodAvailabilityService $storePaymentMethodAvailabilityService,
        private readonly MerchantPaymentPlatformReviewService $merchantPaymentPlatformReviewService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(Store $store): array
    {
        $defaults = $this->paymentCoreDefaultsService->ensureForStore($store, false);
        $providerAccount = $store->paymentProviderAccounts()
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->latest('id')
            ->first();
        $platformReview = $this->merchantPaymentPlatformReviewService->forStore($store);
        $paymentStatus = $this->paymentStatus($providerAccount, $platformReview);
        $checkoutEvaluation = $this->storePaymentReadinessService->evaluate($store);
        $storefrontPublished = (bool) $checkoutEvaluation['storefront_published'];
        $billingBlocked = (bool) $checkoutEvaluation['billing_blocked'];
        $checkoutReady = (bool) $checkoutEvaluation['overall_ready'];
        $missingRequirements = $providerAccount?->missing_requirements_json ?? [];
        $paymentMethodTruth = $this->storePaymentMethodAvailabilityService->truth($store);

        return [
            'providerAccount' => $providerAccount,
            'platformReview' => $platformReview,
            'providerLabel' => 'Xendit',
            'paymentStatus' => $paymentStatus,
            'connectedAccountSummary' => $this->connectedAccountSummary($providerAccount),
            'lastUpdatedAt' => $providerAccount?->last_provider_sync_at ?? $providerAccount?->updated_at,
            'submittedBusinessName' => $providerAccount?->business_name
                ?? $providerAccount?->onboardingProfile?->business_name
                ?? data_get($providerAccount?->metadata_json, 'submitted_business_name'),
            'submittedEmail' => $providerAccount?->business_email
                ?? $providerAccount?->onboardingProfile?->business_email
                ?? data_get($providerAccount?->metadata_json, 'submitted_email'),
            'nextRecommendedAction' => $this->nextRecommendedAction($providerAccount, $paymentStatus['key']),
            'providerConnection' => $this->providerConnection($providerAccount),
            'displayNameTruth' => $this->ownedPaymentTruthService->displayNameTruth(),
            'paymentMethodTruth' => $paymentMethodTruth,
            'paymentAccountTruth' => $this->ownedPaymentTruthService->paymentAccountTruth($providerAccount),
            'checkoutReadiness' => [
                'storefront' => [
                    'ready' => $storefrontPublished,
                    'label' => $storefrontPublished ? 'Published' : 'Not published',
                    'description' => $storefrontPublished
                        ? 'Your storefront is published and can accept checkout traffic.'
                        : 'Publish your storefront before customers can complete live checkout.',
                ],
                'payments' => [
                    'ready' => (bool) data_get($checkoutEvaluation, 'payments_ready', false),
                    'label' => $paymentStatus['label'],
                    'description' => (bool) data_get($checkoutEvaluation, 'payments_ready', false)
                        ? 'Your Owned payment account is active and Shopindy can route live customer payments through the platform account.'
                        : 'Checkout stays blocked until your Owned payment account is active and payment readiness is complete.',
                ],
                'billing' => [
                    'ready' => ! $billingBlocked,
                    'label' => $billingBlocked ? 'Blocked' : 'Not blocked',
                    'description' => $billingBlocked
                        ? 'Billing is currently blocking checkout for this store.'
                        : 'No billing block is currently applied to checkout.',
                ],
                'overall' => [
                    'ready' => $checkoutReady,
                    'label' => $checkoutReady ? 'Checkout ready' : 'Checkout not ready',
                    'description' => $checkoutReady
                        ? 'Customers can proceed through payment-enabled checkout.'
                        : 'Complete payment setup and publish your storefront before payment-enabled checkout is ready.',
                ],
            ],
            'platformFee' => $this->platformFeeSummary(),
            'support' => [
                'headline' => $this->supportHeadline($paymentStatus['key']),
                'body' => $this->supportBody($paymentStatus['key']),
            ],
            'missingRequirements' => $missingRequirements,
            'needsActionReason' => $providerAccount?->needs_action_reason,
            'rejectionReason' => $providerAccount?->rejection_reason,
            'platformReviewStatus' => $this->humanizeStatus($platformReview?->status ?? MerchantPaymentPlatformReview::STATUS_DRAFT),
            'platformReviewNote' => $platformReview?->rejection_note,
            'lifecycle' => [
                'onboarding' => $this->humanizeStatus($providerAccount?->onboarding_status ?? PaymentProviderAccount::ONBOARDING_NOT_STARTED),
                'provider' => $this->humanizeStatus($providerAccount?->provider_status ?? PaymentProviderAccount::PROVIDER_UNKNOWN),
                'verification' => $this->humanizeStatus($providerAccount?->verification_status ?? PaymentProviderAccount::VERIFICATION_NOT_STARTED),
                'capabilities' => $this->humanizeStatus($providerAccount?->capabilities_status ?? PaymentProviderAccount::CAPABILITIES_PENDING),
                'paymentsEnabled' => (bool) ($providerAccount?->payments_enabled ?? false),
                'payoutsEnabled' => (bool) ($providerAccount?->payouts_enabled ?? false),
                'connection' => $this->humanizeStatus($providerAccount?->webhook_status ?? PaymentProviderAccount::WEBHOOK_STATUS_UNKNOWN),
                'platformReview' => $this->humanizeStatus($platformReview?->status ?? MerchantPaymentPlatformReview::STATUS_DRAFT),
            ],
        ];
    }

    /**
     * @return array{key: string, label: string, color: string, description: string}
     */
    public function paymentStatus(?PaymentProviderAccount $providerAccount, ?MerchantPaymentPlatformReview $platformReview = null): array
    {
        $platformRejected = $platformReview?->status === MerchantPaymentPlatformReview::STATUS_REJECTED;
        $platformApproved = $this->merchantPaymentPlatformReviewService->isApproved($platformReview);
        $hasSubmission = $platformReview !== null
            || $providerAccount?->submitted_at !== null
            || in_array($providerAccount?->onboarding_status, [
                PaymentProviderAccount::ONBOARDING_SUBMITTED,
                PaymentProviderAccount::ONBOARDING_COMPLETED,
                PaymentProviderAccount::ONBOARDING_NEEDS_ACTION,
            ], true);

        if ($providerAccount === null) {
            return [
                'key' => 'draft',
                'label' => 'Draft',
                'color' => 'gray',
                'description' => 'Complete the business profile before submitting for approval.',
            ];
        }

        if ($platformRejected) {
            return [
                'key' => 'needs_action',
                'label' => 'Needs action',
                'color' => 'danger',
                'description' => 'Your payment submission needs updated details before approval can continue.',
            ];
        }

        if (
            $platformApproved
            && $providerAccount->isPaymentsEnabled()
            && $providerAccount->isWebhookOperational()
            && ! $providerAccount->hasBlockingRequirementRows()
        ) {
            return [
                'key' => 'active',
                'label' => 'Active',
                'color' => 'success',
                'description' => 'Your payment account is active and live payments are enabled through Shopindy.',
            ];
        }

        return match (true) {
            $providerAccount->provider_status === PaymentProviderAccount::PROVIDER_SUSPENDED => [
                'key' => 'needs_action',
                'label' => 'Needs action',
                'color' => 'danger',
                'description' => 'Your payment account cannot process payments right now and needs support review.',
            ],
            $providerAccount->provider_status === PaymentProviderAccount::PROVIDER_REJECTED
                || $providerAccount->verification_status === PaymentProviderAccount::VERIFICATION_REJECTED => [
                'key' => 'needs_action',
                'label' => 'Needs action',
                'color' => 'danger',
                'description' => 'Your payment setup could not be approved. Review the details and update the business information Shopindy is using.',
            ],
            $providerAccount->verification_status === PaymentProviderAccount::VERIFICATION_NEEDS_ACTION
                || $providerAccount->onboarding_status === PaymentProviderAccount::ONBOARDING_NEEDS_ACTION
                || $providerAccount->webhook_status === PaymentProviderAccount::WEBHOOK_STATUS_BROKEN => [
                'key' => 'needs_action',
                'label' => 'Needs action',
                'color' => 'danger',
                'description' => 'Your payment account needs updated information before approval can continue.',
            ],
            $hasSubmission || in_array($providerAccount->verification_status, [
                PaymentProviderAccount::VERIFICATION_PENDING_REVIEW,
                PaymentProviderAccount::VERIFICATION_AWAITING_DOCS,
                PaymentProviderAccount::VERIFICATION_SUBMITTED,
            ], true) || in_array($providerAccount->provider_status, [
                PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION,
                PaymentProviderAccount::PROVIDER_AWAITING_DOCS,
            ], true) => [
                'key' => 'pending_review',
                'label' => 'Pending for approval',
                'color' => 'warning',
                'description' => 'Pending for approval.',
            ],
            default => [
                'key' => 'draft',
                'label' => 'Draft',
                'color' => 'gray',
                'description' => 'Complete the business profile before submitting for approval.',
            ],
        };
    }

    /**
     * @return array{summary: string, detail: string}
     */
    private function platformFeeSummary(): array
    {
        return [
            'summary' => 'Varies by subscription package and payment method',
            'detail' => 'Shopindy applies the commission configured for the selected payment method. Xendit processor fees are absorbed by the platform and are not deducted again from the merchant-facing entitlement amount.',
        ];
    }

    private function connectedAccountSummary(?PaymentProviderAccount $providerAccount): string
    {
        if ($providerAccount === null) {
            return 'No payment account record exists yet.';
        }

        if (! $providerAccount->hasRealProviderIdentity()) {
            return 'Shopindy has a local payment-account record for this store, but no live Owned account is ready yet.';
        }

        if ($this->isSimulatedProviderAccount($providerAccount)) {
            return 'Connected account: '.$providerAccount->provider_account_id.' (simulated for non-production launch-readiness testing)';
        }

        return 'Connected account: '.$providerAccount->provider_account_id;
    }

    /**
     * @return array{label: string, color: string, description: string}
     */
    private function providerConnection(?PaymentProviderAccount $providerAccount): array
    {
        if (! $providerAccount instanceof PaymentProviderAccount) {
            return [
                'label' => 'Not configured',
                'color' => 'gray',
                'description' => 'Platform-managed payment account event readiness has not been confirmed yet.',
            ];
        }

        if ($this->isSimulatedProviderAccount($providerAccount)) {
            return [
                'label' => 'Simulated',
                'color' => 'info',
                'description' => 'Non-production fallback mode is active. Merchant launch-readiness can be tested here, but real Owned account activation is still pending.',
            ];
        }

        return match ($providerAccount->webhook_status) {
            PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED => [
                'label' => 'Platform managed',
                'color' => 'info',
                'description' => 'Shopindy receives Owned account events through the platform webhook endpoints.',
            ],
            PaymentProviderAccount::WEBHOOK_STATUS_READY => [
                'label' => 'Ready',
                'color' => 'success',
                'description' => 'Shopindy is receiving payment-account events for this store.',
            ],
            PaymentProviderAccount::WEBHOOK_STATUS_CONFIGURED => [
                'label' => 'Configured',
                'color' => 'warning',
                'description' => 'Platform-managed payment account event routing is configured and waiting for confirmation.',
            ],
            PaymentProviderAccount::WEBHOOK_STATUS_BROKEN => [
                'label' => 'Needs attention',
                'color' => 'danger',
                'description' => 'Platform-managed payment account event readiness is broken and must be corrected before checkout can go live.',
            ],
            PaymentProviderAccount::WEBHOOK_STATUS_PENDING => [
                'label' => 'Pending',
                'color' => 'warning',
                'description' => 'Platform-managed payment account event readiness is still being completed for this store.',
            ],
            default => [
                'label' => 'Unknown',
                'color' => 'gray',
                'description' => 'Platform-managed payment account event readiness has not been confirmed yet.',
            ],
        };
    }

    private function supportHeadline(string $paymentStatusKey): string
    {
        return match ($paymentStatusKey) {
            'active' => 'Payments are connected',
            'needs_action' => 'Review your payment details',
            default => 'Finish payment setup',
        };
    }

    private function supportBody(string $paymentStatusKey): string
    {
        return match ($paymentStatusKey) {
            'active' => 'Review your Owned payment account details if you need to re-check readiness or domain setup.',
            'needs_action' => 'Update the business details Shopindy is using for your payment account, then review the status again.',
            default => 'Submit your business identity so Shopindy can finish setting up your Owned payment account.',
        };
    }

    private function nextRecommendedAction(?PaymentProviderAccount $providerAccount, string $paymentStatusKey): string
    {
        if ($providerAccount !== null && $this->isSimulatedProviderAccount($providerAccount)) {
            return 'Continue onboarding and internal flow testing here, then repeat Owned-account validation against real Xendit access later.';
        }

        if ($providerAccount !== null && ($providerAccount->missing_requirements_json ?? []) !== []) {
            return 'Review the concrete missing requirements, then refresh your payment status.';
        }

        return match ($paymentStatusKey) {
            'active' => 'Review payment details and confirm checkout readiness.',
            'pending_review' => 'Wait for approval, then refresh your payment status.',
            'needs_action' => 'Review your submitted details and continue setup to resolve the issue.',
            default => 'Add your business identity to start setting up customer payments.',
        };
    }

    private function humanizeStatus(string $value): string
    {
        return ucwords(str_replace('_', ' ', $value));
    }

    private function isSimulatedProviderAccount(PaymentProviderAccount $providerAccount): bool
    {
        return (bool) data_get($providerAccount->metadata_json, 'simulation.active', false);
    }
}
