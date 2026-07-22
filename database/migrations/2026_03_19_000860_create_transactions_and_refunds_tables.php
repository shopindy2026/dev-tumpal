<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_intent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_attempt_id')->constrained()->cascadeOnDelete();
            $table->string('transaction_number', 40)->unique();
            $table->string('provider_code', 40);
            $table->string('provider_reference_id', 120)->nullable();
            $table->string('provider_payment_request_id', 120)->nullable();
            $table->string('payment_method_code', 80)->nullable();
            $table->unsignedBigInteger('gross_amount');
            $table->unsignedBigInteger('provider_fee_amount')->default(0);
            $table->unsignedBigInteger('platform_fee_amount')->default(0);
            $table->unsignedBigInteger('net_amount');
            $table->char('currency', 3);
            $table->unsignedInteger('fee_rule_version');
            $table->string('status', 40);
            $table->string('release_mode_snapshot', 40);
            $table->unsignedInteger('release_delay_days_snapshot')->nullable();
            $table->boolean('requires_manual_review_snapshot')->default(false);
            $table->string('release_status', 40);
            $table->dateTime('expected_release_at')->nullable();
            $table->dateTime('released_to_available_at')->nullable();
            $table->dateTime('paid_at');
            $table->dateTime('settled_at')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->unique('payment_attempt_id');
            $table->index(['store_id', 'status']);
            $table->index(['store_id', 'release_status']);
        });

        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->string('refund_number', 40)->unique();
            $table->string('provider_code', 40);
            $table->string('provider_refund_id', 120)->nullable();
            $table->unsignedBigInteger('requested_amount');
            $table->unsignedBigInteger('approved_amount')->nullable();
            $table->unsignedBigInteger('succeeded_amount')->nullable();
            $table->char('currency', 3);
            $table->string('status', 40);
            $table->string('reason', 120)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('requested_at');
            $table->dateTime('processed_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->json('request_payload_json')->nullable();
            $table->json('raw_response_json')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('transactions');
    }
};
