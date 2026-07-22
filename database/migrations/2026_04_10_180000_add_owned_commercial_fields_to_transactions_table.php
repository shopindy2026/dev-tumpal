<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->unsignedBigInteger('merchant_entitlement_amount')->nullable()->after('gross_amount');
            $table->unsignedBigInteger('platform_gross_fee_amount')->nullable()->after('merchant_entitlement_amount');
            $table->unsignedBigInteger('processor_fee_amount')->nullable()->after('platform_gross_fee_amount');
            $table->bigInteger('platform_net_revenue_amount')->nullable()->after('processor_fee_amount');
        });

        DB::table('store_payment_fee_profiles')
            ->where('provider_code', 'xendit')
            ->update([
                'platform_fee_mode' => 'percentage',
                'percentage_fee_bps' => 500,
                'fixed_fee' => 0,
                'minimum_fee' => 0,
                'maximum_fee' => null,
                'absorbs_provider_fee' => true,
                'updated_at' => now(),
            ]);

        DB::table('transactions')
            ->orderBy('id')
            ->chunkById(200, function ($transactions): void {
                foreach ($transactions as $transaction) {
                    $grossAmount = (int) $transaction->gross_amount;
                    $platformGrossFeeAmount = (int) floor(($grossAmount * 500) / 10000);
                    $merchantEntitlementAmount = max(0, $grossAmount - $platformGrossFeeAmount);
                    $processorFeeAmount = (int) $transaction->provider_fee_amount > 0
                        ? (int) $transaction->provider_fee_amount
                        : null;

                    DB::table('transactions')
                        ->where('id', $transaction->id)
                        ->update([
                            'merchant_entitlement_amount' => $merchantEntitlementAmount,
                            'platform_gross_fee_amount' => $platformGrossFeeAmount,
                            'processor_fee_amount' => $processorFeeAmount,
                            'platform_net_revenue_amount' => $processorFeeAmount !== null
                                ? $platformGrossFeeAmount - $processorFeeAmount
                                : null,
                            'platform_fee_amount' => $platformGrossFeeAmount,
                            'net_amount' => $merchantEntitlementAmount,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropColumn([
                'merchant_entitlement_amount',
                'platform_gross_fee_amount',
                'processor_fee_amount',
                'platform_net_revenue_amount',
            ]);
        });
    }
};
