<?php

namespace App\Services;

use App\Models\Refund;
use App\Models\Transaction;

class TransactionFinanceService
{
    public function remainingMerchantNetAfterRefunds(Transaction $transaction): int
    {
        $transaction->loadMissing('refunds');
        $merchantEntitlementAmount = $transaction->merchantEntitlementAmount();

        $appliedWalletImpact = $transaction->refunds
            ->where('status', Refund::STATUS_SUCCEEDED)
            ->sum(fn (Refund $refund): int => $this->walletImpactFromRefund($refund));

        return max(0, $merchantEntitlementAmount - (int) $appliedWalletImpact);
    }

    public function walletImpactForRefund(Transaction $transaction, int $refundSucceededAmount, ?Refund $currentRefund = null): int
    {
        $transaction->loadMissing('refunds');

        $otherSucceededRefunds = $transaction->refunds
            ->where('status', Refund::STATUS_SUCCEEDED)
            ->when(
                $currentRefund instanceof Refund,
                fn ($refunds) => $refunds->where('id', '!=', $currentRefund->id),
            );

        $alreadyRefundedGross = (int) $otherSucceededRefunds->sum('succeeded_amount');
        $alreadyAppliedWalletImpact = (int) $otherSucceededRefunds
            ->sum(fn (Refund $refund): int => $this->walletImpactFromRefund($refund));
        $merchantEntitlementAmount = $transaction->merchantEntitlementAmount();

        $remainingNet = max(0, $merchantEntitlementAmount - $alreadyAppliedWalletImpact);
        $remainingGross = max(0, (int) $transaction->gross_amount - $alreadyRefundedGross);

        if ($remainingNet === 0 || $refundSucceededAmount <= 0) {
            return 0;
        }

        if ($refundSucceededAmount >= $remainingGross) {
            return $remainingNet;
        }

        $grossAmount = max(1, (int) $transaction->gross_amount);

        return min(
            $remainingNet,
            (int) floor(($merchantEntitlementAmount * $refundSucceededAmount) / $grossAmount),
        );
    }

    public function walletImpactFromRefund(Refund $refund): int
    {
        return (int) data_get($refund->raw_response_json, 'wallet_impact_amount', 0);
    }
}
