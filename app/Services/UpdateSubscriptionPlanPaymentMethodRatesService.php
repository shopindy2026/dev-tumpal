<?php

namespace App\Services;

use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPaymentMethodRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateSubscriptionPlanPaymentMethodRatesService
{
    public function __construct(
        private readonly XenditOwnedPaymentMethodCatalogService $methodCatalogService,
        private readonly SyncSubscriptionPlanPaymentMethodRatesService $syncSubscriptionPlanPaymentMethodRatesService,
        private readonly SyncXenditSplitRuleRegistryService $syncXenditSplitRuleRegistryService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $rates
     * @return array<string, array{sync_status: string, provider_split_rule_id: ?string, last_error_message: ?string}>
     */
    public function updateRates(SubscriptionPlan $plan, array $rates): array
    {
        $supportedCodes = $this->methodCatalogService->methodCodes();
        $normalizedRates = $this->normalizeRates($rates, $supportedCodes);

        DB::transaction(function () use ($plan, $normalizedRates): void {
            $this->syncSubscriptionPlanPaymentMethodRatesService->syncForPlan($plan);

            foreach ($normalizedRates as $methodCode => $commissionPercent) {
                SubscriptionPlanPaymentMethodRate::query()->updateOrCreate(
                    [
                        'subscription_plan_id' => $plan->id,
                        'method_code' => $methodCode,
                    ],
                    [
                        'commission_percent' => $commissionPercent,
                    ],
                );
            }
        });

        $statuses = [];

        foreach ($normalizedRates as $methodCode => $commissionPercent) {
            $row = $this->syncXenditSplitRuleRegistryService->ensureReady($methodCode, $commissionPercent);

            $statuses[$methodCode] = [
                'sync_status' => (string) $row->sync_status,
                'provider_split_rule_id' => filled($row->provider_split_rule_id) ? (string) $row->provider_split_rule_id : null,
                'last_error_message' => filled($row->last_error_message) ? (string) $row->last_error_message : null,
            ];
        }

        return $statuses;
    }

    /**
     * @param  array<string, mixed>  $rates
     * @param  list<string>  $supportedCodes
     * @return array<string, string>
     */
    private function normalizeRates(array $rates, array $supportedCodes): array
    {
        $errors = [];
        $normalized = [];

        foreach ($supportedCodes as $code) {
            if (! array_key_exists($code, $rates)) {
                $errors[$code] = 'A commission percentage is required for this payment method.';

                continue;
            }

            $rawValue = $rates[$code];

            if (! is_numeric($rawValue)) {
                $errors[$code] = 'Commission percentage must be a valid number.';

                continue;
            }

            $value = (float) $rawValue;
            $normalizedValue = number_format($value, 2, '.', '');

            if ($value < 0 || (float) $normalizedValue >= 100) {
                $errors[$code] = 'Commission percentage must be between 0.00 and 99.99.';

                continue;
            }

            $normalized[$code] = $normalizedValue;
        }

        $extraCodes = array_diff(array_keys($rates), $supportedCodes);

        foreach ($extraCodes as $extraCode) {
            $errors[(string) $extraCode] = 'This payment method is not supported.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $normalized;
    }
}
