<?php

namespace App\Services;

use App\Models\StorePaymentFeeProfile;

class FeeCalculationService
{
    /**
     * @return array{
     *     commission_percent: string,
     *     provider_fee_amount: int,
     *     platform_fee_amount: int,
     *     net_amount: int,
     *     merchant_entitlement_amount: int,
     *     platform_gross_fee_amount: int,
     *     processor_fee_amount: ?int,
     *     platform_net_revenue_amount: ?int,
     *     fee_rule_version: int
     * }
     */
    public function calculate(
        int $grossAmount,
        StorePaymentFeeProfile $feeProfile,
        string|int|float $commissionPercent,
        ?int $processorFeeAmount = null,
    ): array
    {
        $normalizedCommissionPercent = number_format((float) $commissionPercent, 2, '.', '');
        $commissionBasisPoints = (int) round(((float) $normalizedCommissionPercent) * 100);
        $platformFeeAmount = intdiv(max(0, $grossAmount) * $commissionBasisPoints, 10000);
        $merchantEntitlementAmount = max(0, $grossAmount - $platformFeeAmount);
        $normalizedProcessorFeeAmount = $processorFeeAmount !== null
            ? max(0, $processorFeeAmount)
            : null;
        $platformNetRevenueAmount = $normalizedProcessorFeeAmount !== null
            ? $platformFeeAmount - $normalizedProcessorFeeAmount
            : null;

        return [
            'provider_fee_amount' => $normalizedProcessorFeeAmount ?? 0,
            'platform_fee_amount' => $platformFeeAmount,
            'net_amount' => $merchantEntitlementAmount,
            'commission_percent' => $normalizedCommissionPercent,
            'merchant_entitlement_amount' => $merchantEntitlementAmount,
            'platform_gross_fee_amount' => $platformFeeAmount,
            'processor_fee_amount' => $normalizedProcessorFeeAmount,
            'platform_net_revenue_amount' => $platformNetRevenueAmount,
            'fee_rule_version' => (int) $feeProfile->version,
        ];
    }
}
