<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('refunds')) {
            return;
        }

        Schema::table('refunds', function (Blueprint $table): void {
            if (! Schema::hasColumn('refunds', 'xendit_payment_request_id')) {
                $table->string('xendit_payment_request_id', 120)->nullable()->after('provider_refund_id');
            }

            if (! Schema::hasColumn('refunds', 'xendit_for_user_id')) {
                $table->string('xendit_for_user_id', 120)->nullable()->after('xendit_payment_request_id');
            }

            if (! Schema::hasColumn('refunds', 'failure_code')) {
                $table->string('failure_code', 120)->nullable()->after('failed_at');
            }

            if (! Schema::hasColumn('refunds', 'failure_message')) {
                $table->text('failure_message')->nullable()->after('failure_code');
            }
        });

        Schema::table('refunds', function (Blueprint $table): void {
            $table->index(['store_id', 'xendit_payment_request_id'], 'refunds_store_payment_request_index');
        });

        DB::table('refunds')
            ->orderBy('id')
            ->chunkById(100, function ($refunds): void {
                foreach ($refunds as $refund) {
                    $requestPayload = $this->decodeJson($refund->request_payload_json ?? null);
                    $rawResponse = $this->decodeJson($refund->raw_response_json ?? null);
                    $providerPayload = $this->decodeProviderPayload($rawResponse);

                    $transaction = DB::table('transactions')
                        ->select(['provider_payment_request_id', 'payment_attempt_id'])
                        ->where('id', $refund->transaction_id)
                        ->first();

                    $paymentAttempt = null;
                    $providerAccount = null;

                    if ($transaction !== null && $transaction->payment_attempt_id !== null) {
                        $paymentAttempt = DB::table('payment_attempts')
                            ->select(['xendit_for_user_id', 'payment_provider_account_id'])
                            ->where('id', $transaction->payment_attempt_id)
                            ->first();
                    }

                    if ($paymentAttempt !== null && $paymentAttempt->payment_provider_account_id !== null) {
                        $providerAccount = DB::table('payment_provider_accounts')
                            ->select(['provider_account_id'])
                            ->where('id', $paymentAttempt->payment_provider_account_id)
                            ->first();
                    }

                    $xenditPaymentRequestId = $refund->xendit_payment_request_id
                        ?: $requestPayload['payment_request_id']
                        ?: $rawResponse['payment_request_id']
                        ?: $providerPayload['payment_request_id']
                        ?: ($transaction->provider_payment_request_id ?? null);

                    $xenditForUserId = $refund->xendit_for_user_id
                        ?: $requestPayload['xendit_for_user_id']
                        ?: ($requestPayload['metadata']['xendit_for_user_id'] ?? null)
                        ?: ($paymentAttempt->xendit_for_user_id ?? null)
                        ?: ($providerAccount->provider_account_id ?? null);

                    $failureCode = $refund->failure_code
                        ?: $rawResponse['failure_code']
                        ?: $providerPayload['failure_code']
                        ?: null;

                    $failureMessage = $refund->failure_message
                        ?: $rawResponse['failure_message']
                        ?: $providerPayload['failure_message']
                        ?: $providerPayload['message']
                        ?: null;

                    DB::table('refunds')
                        ->where('id', $refund->id)
                        ->update([
                            'xendit_payment_request_id' => $xenditPaymentRequestId,
                            'xendit_for_user_id' => $xenditForUserId,
                            'failure_code' => $failureCode,
                            'failure_message' => $failureMessage,
                        ]);
                }
            });
    }

    public function down(): void
    {
        if (! Schema::hasTable('refunds')) {
            return;
        }

        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropIndex('refunds_store_payment_request_index');
            $table->dropColumn([
                'xendit_payment_request_id',
                'xendit_for_user_id',
                'failure_code',
                'failure_message',
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $rawResponse
     * @return array<string, mixed>
     */
    private function decodeProviderPayload(array $rawResponse): array
    {
        $providerPayload = $rawResponse['provider_payload'] ?? null;

        return is_array($providerPayload) ? $providerPayload : [];
    }
};
