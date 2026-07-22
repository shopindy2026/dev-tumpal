<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->string('xendit_for_user_id', 120)->nullable()->after('provider_payment_request_id');
            $table->string('xendit_split_rule_id', 120)->nullable()->after('xendit_for_user_id');
            $table->string('xendit_session_id', 120)->nullable()->after('xendit_split_rule_id');
            $table->string('xendit_latest_payment_id', 120)->nullable()->after('xendit_session_id');
            $table->string('xendit_channel_code', 80)->nullable()->after('xendit_latest_payment_id');
            $table->string('xendit_capture_method', 40)->nullable()->after('xendit_channel_code');
            $table->unsignedBigInteger('gross_paid_amount')->nullable()->after('requested_amount');

            $table->index(['provider_code', 'xendit_session_id'], 'pa_provider_session_index');
            $table->index(['provider_code', 'xendit_latest_payment_id'], 'pa_provider_latest_payment_index');
        });

        $providerAccountIds = DB::table('payment_provider_accounts')
            ->pluck('provider_account_id', 'id');

        DB::table('payment_attempts')
            ->where('provider_code', 'xendit')
            ->orderBy('id')
            ->chunkById(200, function ($attempts) use ($providerAccountIds): void {
                foreach ($attempts as $attempt) {
                    $requestPayload = json_decode((string) $attempt->request_payload_json, true);
                    $rawResponse = json_decode((string) $attempt->raw_response_json, true);

                    if (! is_array($requestPayload)) {
                        $requestPayload = [];
                    }

                    if (! is_array($rawResponse)) {
                        $rawResponse = [];
                    }

                    $grossPaidAmount = null;

                    if ((string) $attempt->status === 'paid') {
                        $grossPaidAmount = data_get($rawResponse, 'provider_payload.gross_paid_amount')
                            ?? data_get($rawResponse, 'provider_payload.paid_amount')
                            ?? data_get($rawResponse, 'latest_webhook_payload.data.paid_amount')
                            ?? $attempt->requested_amount;
                    }

                    DB::table('payment_attempts')
                        ->where('id', $attempt->id)
                        ->update([
                            'xendit_for_user_id' => $providerAccountIds[$attempt->payment_provider_account_id] ?? null,
                            'xendit_split_rule_id' => data_get($requestPayload, 'metadata.xendit_split_rule_id'),
                            'xendit_session_id' => $attempt->provider_reference_id,
                            'xendit_latest_payment_id' => data_get($rawResponse, 'provider_payload.xendit_latest_payment_id')
                                ?? data_get($rawResponse, 'provider_payload.payment_id')
                                ?? data_get($rawResponse, 'latest_webhook_payload.data.payment_id'),
                            'xendit_channel_code' => data_get($rawResponse, 'provider_payload.xendit_channel_code')
                                ?? data_get($rawResponse, 'provider_payload.channel_code')
                                ?? data_get($rawResponse, 'latest_webhook_payload.data.channel_code')
                                ?? data_get($rawResponse, 'latest_webhook_payload.data.payment_channel'),
                            'xendit_capture_method' => data_get($requestPayload, 'xendit_capture_method')
                                ?? data_get($requestPayload, 'capture_method'),
                            'gross_paid_amount' => $grossPaidAmount,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table): void {
            $table->dropIndex('pa_provider_session_index');
            $table->dropIndex('pa_provider_latest_payment_index');

            $table->dropColumn([
                'xendit_for_user_id',
                'xendit_split_rule_id',
                'xendit_session_id',
                'xendit_latest_payment_id',
                'xendit_channel_code',
                'xendit_capture_method',
                'gross_paid_amount',
            ]);
        });
    }
};
