<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;
use App\Models\Store;
use App\Models\StoreRiskState;
use Illuminate\Validation\ValidationException;

class StorePaymentReadinessService
{
    public function __construct(
        private readonly MerchantBillingService $merchantBillingService,
        private readonly MerchantPaymentPlatformReviewService $merchantPaymentPlatformReviewService,
        private readonly StorePaymentMethodAvailabilityService $storePaymentMethodAvailabilityService,
    ) {
    }

    /**
     * @return array{
     *     provider_account: ?PaymentProviderAccount,
     *     storefront_published: bool,
     *     payments_ready: bool,
     *     billing_blocked: bool,
     *     risk_blocked: bool,
     *     overall_ready: bool,
     *     reasons: list<string>
     * }
     */
    public function evaluate(Store $store): array
    {
        $providerAccount = $store->paymentProviderAccounts()
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->latest('id')
            ->first();

        $storefrontPublished = $store->status === 'published';
        $billingState = $this->merchantBillingService->checkoutState($store);
        $billingBlocked = (bool) ($billingState['blocked'] ?? false);
        $riskBlocked = $store->riskState?->operator_state === StoreRiskState::STATE_CHECKOUT_BLOCKED;
        $paymentsReady = $providerAccount?->isPaymentsEnabled() ?? false;
        $hasBlockingRequirements = $providerAccount?->hasBlockingRequirementRows() ?? false;
        $webhookReady = $providerAccount?->isWebhookOperational() ?? false;
        $platformApproved = $this->merchantPaymentPlatformReviewService->isApproved(
            $this->merchantPaymentPlatformReviewService->forStore($store)
        );
        $hasAvailableCheckoutMethods = $this->storePaymentMethodAvailabilityService->checkoutAvailableMethodCodes($store) !== [];
        $reasons = [];

        if (! $storefrontPublished) {
            $reasons[] = 'Storefront must be published before checkout can go live.';
        }

        if (! $providerAccount instanceof PaymentProviderAccount) {
            $reasons[] = 'Payment onboarding has not been started for this store yet.';
        } elseif (! $providerAccount->hasRealProviderIdentity()) {
            $reasons[] = 'Payment account onboarding has not been completed yet.';
        } elseif (! $paymentsReady) {
            $reasons[] = 'The payment account is not ready for live customer payments yet.';
        } elseif ($hasBlockingRequirements) {
            $reasons[] = 'Payment-account activation still has unresolved requirements for this store.';
        } elseif (! $webhookReady) {
            $reasons[] = 'Platform-managed payment account event readiness is not confirmed for this store yet.';
        } elseif (! $platformApproved) {
            $reasons[] = 'Platform approval is still required before checkout can go live.';
        } elseif (! $hasAvailableCheckoutMethods) {
            $reasons[] = 'No payment methods are currently available for checkout on this store.';
        }

        if ($billingBlocked) {
            $reasons[] = 'Billing is currently blocking checkout for this store.';
        }

        if ($riskBlocked) {
            $reasons[] = 'Checkout is temporarily unavailable while this store is under platform review.';
        }

        return [
            'provider_account' => $providerAccount,
            'storefront_published' => $storefrontPublished,
            'payments_ready' => $paymentsReady && ! $hasBlockingRequirements && $webhookReady && $platformApproved && $hasAvailableCheckoutMethods,
            'billing_blocked' => $billingBlocked,
            'risk_blocked' => $riskBlocked,
            'overall_ready' => $storefrontPublished && $paymentsReady && ! $hasBlockingRequirements && $webhookReady && $platformApproved && $hasAvailableCheckoutMethods && ! $billingBlocked && ! $riskBlocked,
            'reasons' => $reasons,
        ];
    }

    /**
     * @throws ValidationException
     */
    public function assertCheckoutReady(Store $store): void
    {
        if ($this->shouldBypassCheckoutReadiness()) {
            return;
        }

        $evaluation = $this->evaluate($store);

        if ($evaluation['overall_ready']) {
            return;
        }

        if ((bool) ($evaluation['billing_blocked'] ?? false) || (bool) ($evaluation['risk_blocked'] ?? false)) {
            throw ValidationException::withMessages([
                'checkout' => 'Checkout is temporarily unavailable for this store.',
            ]);
        }

        throw ValidationException::withMessages([
            'checkout' => 'Checkout is temporarily unavailable while this store finishes payment setup.',
        ]);
    }

    public function shouldBypassCheckoutReadiness(): bool
    {
        return app()->environment(['local', 'testing', 'development'])
            && (bool) config('payments.checkout_payment_readiness_bypass', false);
    }
}
