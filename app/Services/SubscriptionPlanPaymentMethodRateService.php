<?php

namespace App\Services;

use App\Models\Store;
use App\Models\SubscriptionPlan;

class SubscriptionPlanPaymentMethodRateService
{
    public function __construct(
        private readonly EnsureStoreBillingDefaultsService $billingDefaultsService,
        private readonly XenditOwnedPaymentMethodCatalogService $methodCatalogService,
    ) {
    }

    public function commissionPercentForStoreAndMethod(Store $store, string $methodCode): string
    {
        $methodCode = $this->methodCatalogService->assertMethodCodeConfigured($methodCode);
        $plan = $this->activePlanForStore($store);

        $rate = $plan->paymentMethodRates()
            ->where('method_code', $methodCode)
            ->first();

        if ($rate === null) {
            throw new \RuntimeException(sprintf(
                'No subscription plan commission rate is configured for method [%s] on plan [%s].',
                $methodCode,
                (string) ($plan->code ?? $plan->id),
            ));
        }

        return $this->formatCommissionPercent($rate->commission_percent);
    }

    private function activePlanForStore(Store $store): SubscriptionPlan
    {
        $store->loadMissing('subscription.subscriptionPlan');

        return $store->subscription?->subscriptionPlan
            ?? $this->billingDefaultsService->ensureDefaultPlan();
    }

    private function formatCommissionPercent(string|int|float $commissionPercent): string
    {
        return number_format((float) $commissionPercent, 2, '.', '');
    }
}
