<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('payment_attempts', 'legacy_payment_attempts');

        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_intent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_provider_account_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->string('provider_code', 40);
            $table->string('payment_method_code', 80)->nullable();
            $table->string('provider_reference_id', 120)->nullable();
            $table->string('provider_payment_request_id', 120)->nullable();
            $table->string('provider_checkout_url', 600)->nullable();
            $table->string('status', 40);
            $table->unsignedBigInteger('requested_amount');
            $table->char('currency', 3);
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('expired_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->json('request_payload_json')->nullable();
            $table->json('raw_response_json')->nullable();
            $table->timestamps();

            $table->unique(['payment_intent_id', 'attempt_number'], 'pa_intent_attempt_unique');
            $table->index(['provider_code', 'provider_payment_request_id'], 'pa_provider_request_index');
            $table->index(['provider_code', 'provider_reference_id'], 'pa_provider_reference_index');
        });

        $legacyAttempts = DB::table('legacy_payment_attempts')
            ->join('orders', 'orders.id', '=', 'legacy_payment_attempts.order_id')
            ->select(
                'legacy_payment_attempts.*',
                'orders.store_id as order_store_id',
                'orders.customer_id as order_customer_id',
                'orders.currency as order_currency',
                'orders.order_number as order_number'
            )
            ->orderBy('legacy_payment_attempts.order_id')
            ->orderBy('legacy_payment_attempts.created_at')
            ->get();

        $intentIdsByOrder = [];
        $providerAccountIdsByStoreProvider = [];
        $attemptNumbersByIntent = [];

        foreach ($legacyAttempts as $legacyAttempt) {
            $providerCode = (string) ($legacyAttempt->provider ?? 'manual_local');
            $providerAccountCacheKey = $legacyAttempt->order_store_id.'|'.$providerCode;

            if (! isset($providerAccountIdsByStoreProvider[$providerAccountCacheKey])) {
                $existingProviderAccountId = DB::table('payment_provider_accounts')
                    ->where('store_id', $legacyAttempt->order_store_id)
                    ->where('provider_code', $providerCode)
                    ->value('id');

                if ($existingProviderAccountId === null) {
                    $existingProviderAccountId = DB::table('payment_provider_accounts')->insertGetId([
                        'store_id' => $legacyAttempt->order_store_id,
                        'provider_code' => $providerCode,
                        'provider_account_id' => 'legacy-'.Str::slug((string) $providerCode).'-store-'.$legacyAttempt->order_store_id,
                        'status' => 'active',
                        'metadata_json' => json_encode(['source' => 'legacy_payment_attempts_migration']),
                        'created_at' => $legacyAttempt->created_at ?? now(),
                        'updated_at' => $legacyAttempt->created_at ?? now(),
                    ]);
                }

                $providerAccountIdsByStoreProvider[$providerAccountCacheKey] = $existingProviderAccountId;
            }

            if (! isset($intentIdsByOrder[$legacyAttempt->order_id])) {
                $existingIntentId = DB::table('payment_intents')
                    ->where('order_id', $legacyAttempt->order_id)
                    ->value('id');

                if ($existingIntentId === null) {
                    $intentStatus = match ($legacyAttempt->status) {
                        'paid' => 'paid',
                        'expired' => 'expired',
                        default => 'payment_pending',
                    };

                    $existingIntentId = DB::table('payment_intents')->insertGetId([
                        'store_id' => $legacyAttempt->order_store_id,
                        'order_id' => $legacyAttempt->order_id,
                        'customer_id' => $legacyAttempt->order_customer_id,
                        'intent_number' => 'PI-LEGACY-'.$legacyAttempt->order_id,
                        'amount' => $legacyAttempt->amount,
                        'currency' => $legacyAttempt->order_currency ?? 'IDR',
                        'status' => $intentStatus,
                        'expires_at' => $legacyAttempt->expires_at,
                        'paid_at' => $legacyAttempt->paid_at,
                        'canceled_at' => null,
                        'metadata_json' => json_encode(['legacy_order_number' => $legacyAttempt->order_number]),
                        'created_at' => $legacyAttempt->created_at ?? now(),
                        'updated_at' => $legacyAttempt->created_at ?? now(),
                    ]);
                }

                $intentIdsByOrder[$legacyAttempt->order_id] = $existingIntentId;
                $attemptNumbersByIntent[$existingIntentId] = 0;
            }

            $intentId = $intentIdsByOrder[$legacyAttempt->order_id];
            $attemptNumbersByIntent[$intentId] = ($attemptNumbersByIntent[$intentId] ?? 0) + 1;
            $attemptNumber = $attemptNumbersByIntent[$intentId];

            DB::table('payment_attempts')->insert([
                'payment_intent_id' => $intentId,
                'payment_provider_account_id' => $providerAccountIdsByStoreProvider[$providerAccountCacheKey],
                'attempt_number' => $attemptNumber,
                'provider_code' => $providerCode,
                'payment_method_code' => $legacyAttempt->payment_method,
                'provider_reference_id' => $legacyAttempt->provider_invoice_id,
                'provider_payment_request_id' => $legacyAttempt->provider_invoice_id,
                'provider_checkout_url' => $legacyAttempt->payment_url,
                'status' => $legacyAttempt->status,
                'requested_amount' => $legacyAttempt->amount,
                'currency' => $legacyAttempt->order_currency ?? 'IDR',
                'expires_at' => $legacyAttempt->expires_at,
                'paid_at' => $legacyAttempt->paid_at,
                'expired_at' => $legacyAttempt->status === 'expired' ? $legacyAttempt->expires_at : null,
                'failed_at' => $legacyAttempt->status === 'failed' ? ($legacyAttempt->created_at ?? now()) : null,
                'request_payload_json' => null,
                'raw_response_json' => null,
                'created_at' => $legacyAttempt->created_at ?? now(),
                'updated_at' => $legacyAttempt->created_at ?? now(),
            ]);
        }

        Schema::drop('legacy_payment_attempts');
    }

    public function down(): void
    {
        Schema::rename('payment_attempts', 'payment_attempts_v2');

        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->enum('provider', ['xendit']);
            $table->string('provider_invoice_id', 120)->unique();
            $table->enum('status', ['pending', 'paid', 'expired', 'failed']);
            $table->string('payment_method', 80)->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('payment_url', 600);
            $table->dateTime('expires_at');
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('created_at');
        });

        $attempts = DB::table('payment_attempts_v2')
            ->join('payment_intents', 'payment_intents.id', '=', 'payment_attempts_v2.payment_intent_id')
            ->join('orders', 'orders.id', '=', 'payment_intents.order_id')
            ->select('payment_attempts_v2.*', 'orders.store_id', 'orders.id as order_id')
            ->orderBy('payment_attempts_v2.created_at')
            ->get();

        foreach ($attempts as $attempt) {
            DB::table('payment_attempts')->insert([
                'store_id' => $attempt->store_id,
                'order_id' => $attempt->order_id,
                'provider' => 'xendit',
                'provider_invoice_id' => $attempt->provider_payment_request_id ?? $attempt->provider_reference_id ?? ('legacy-'.$attempt->id),
                'status' => in_array($attempt->status, ['pending', 'paid', 'expired', 'failed'], true) ? $attempt->status : 'pending',
                'payment_method' => $attempt->payment_method_code,
                'amount' => $attempt->requested_amount,
                'payment_url' => $attempt->provider_checkout_url ?? '',
                'expires_at' => $attempt->expires_at ?? now(),
                'paid_at' => $attempt->paid_at,
                'created_at' => $attempt->created_at ?? now(),
            ]);
        }

        Schema::drop('payment_attempts_v2');
    }
};
