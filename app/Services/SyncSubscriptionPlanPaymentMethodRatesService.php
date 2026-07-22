<?php

namespace App\Services;

use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPaymentMethodRate;

class SyncSubscriptionPlanPaymentMethodRatesService
{
    public function __construct(
        private readonly XenditOwnedPaymentMethodCatalogService $methodCatalogService,
    ) {
    }

    public function syncForPlan(SubscriptionPlan $plan, string|int|float $defaultCommissionPercent = 5.00): void
    {
        $commissionPercent = $this->formatCommissionPercent($defaultCommissionPercent);
        $now = now();
        $rows = [];

        foreach ($this->methodCatalogService->methodCodes() as $methodCode) {
            $rows[] = [
                'subscription_plan_id' => $plan->id,
                'method_code' => $methodCode,
                'commission_percent' => $commissionPercent,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        SubscriptionPlanPaymentMethodRate::query()->insertOrIgnore($rows);
    }

    public function syncForActivePlans(string|int|float $defaultCommissionPercent = 5.00): void
    {
        SubscriptionPlan::query()
            ->where('is_active', true)
            ->get()
            ->each(function (SubscriptionPlan $plan) use ($defaultCommissionPercent): void {
                $this->syncForPlan($plan, $defaultCommissionPercent);
            });
    }

    private function formatCommissionPercent(string|int|float $commissionPercent): string
    {
        return number_format((float) $commissionPercent, 2, '.', '');
    }
}
