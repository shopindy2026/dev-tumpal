<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPlan;
use Illuminate\Support\Carbon;

class EnsureStoreBillingDefaultsService
{
    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
        private readonly SyncSubscriptionPlanPaymentMethodRatesService $paymentMethodRatesService,
    ) {
    }

    public function ensureDefaultPlan(): SubscriptionPlan
    {
        $plan = $this->upsertDefaultPlan($this->systemSettingsService->billingDefaults());

        $this->paymentMethodRatesService->syncForPlan($plan);

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $billingSettings
     */
    public function syncDefaultPlanFromSettings(array $billingSettings): SubscriptionPlan
    {
        $plan = $this->upsertDefaultPlan($billingSettings);

        $this->paymentMethodRatesService->syncForActivePlans();

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $billingSettings
     */
    private function upsertDefaultPlan(array $billingSettings): SubscriptionPlan
    {
        return SubscriptionPlan::query()->updateOrCreate(
            ['code' => SubscriptionPlan::DEFAULT_CODE],
            [
                'name' => 'Basic',
                'billing_interval' => 'monthly',
                'currency' => 'IDR',
                'trial_days' => (int) ($billingSettings['trial_days'] ?? 7),
                'intro_duration_months' => (int) ($billingSettings['intro_duration_months'] ?? 3),
                'intro_monthly_amount' => (int) ($billingSettings['intro_price_amount'] ?? 10000),
                'standard_monthly_amount' => (int) ($billingSettings['standard_monthly_price_amount'] ?? 99000),
                'prepay_3_discount_bps' => 0,
                'prepay_6_discount_bps' => (int) round(((float) ($billingSettings['prepay_6m_discount_percent'] ?? 5)) * 100),
                'prepay_12_discount_bps' => (int) round(((float) ($billingSettings['prepay_12m_discount_percent'] ?? 10)) * 100),
                'is_active' => true,
            ],
        );
    }

    public function ensureForStore(Store $store): StoreSubscription
    {
        $plan = $this->ensureDefaultPlan();
        $startedAt = $store->created_at instanceof Carbon ? $store->created_at->copy() : now();
        $trialEndsAt = $startedAt->copy()->addDays((int) $plan->trial_days);
        $introEndsAt = $trialEndsAt->copy()->addMonths((int) $plan->intro_duration_months);

        return StoreSubscription::query()->firstOrCreate(
            ['store_id' => $store->id],
            [
                'subscription_plan_id' => $plan->id,
                'status' => StoreSubscription::STATUS_ACTIVE,
                'current_phase' => StoreSubscription::PHASE_TRIAL,
                'started_at' => $startedAt,
                'trial_ends_at' => $trialEndsAt,
                'intro_ends_at' => $introEndsAt,
                'current_period_starts_at' => null,
                'current_period_ends_at' => null,
                'prepaid_through_period_end' => null,
                'next_invoice_at' => $trialEndsAt,
                'past_due_since' => null,
                'past_due_days' => 0,
                'grace_ends_at' => null,
                'blocked_at' => null,
                'last_evaluated_at' => null,
            ],
        );
    }
}
