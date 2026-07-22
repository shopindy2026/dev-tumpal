<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_intents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('intent_number', 40)->unique();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->string('status', 40);
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('canceled_at')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->unique('order_id');
            $table->index(['store_id', 'status']);
        });

        Schema::create('wallet_ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('merchant_wallet_id')->constrained()->cascadeOnDelete();
            $table->string('entry_number', 40)->unique();
            $table->string('type', 60);
            $table->string('direction', 20);
            $table->string('from_bucket', 40)->nullable();
            $table->string('to_bucket', 40)->nullable();
            $table->unsignedBigInteger('amount');
            $table->nullableMorphs('reference');
            $table->string('provider_reference_id', 120)->nullable();
            $table->text('notes')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'type']);
        });

        Schema::create('payout_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('merchant_wallet_id')->constrained()->cascadeOnDelete();
            $table->string('payout_number', 40)->unique();
            $table->string('provider_code', 40)->nullable();
            $table->string('provider_payout_id', 120)->nullable();
            $table->unsignedBigInteger('amount');
            $table->char('currency', 3);
            $table->unsignedBigInteger('reserved_amount')->default(0);
            $table->string('status', 40);
            $table->string('bank_code', 40);
            $table->string('bank_account_name', 120);
            $table->string('bank_account_number', 60);
            $table->dateTime('requested_at');
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('processing_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('request_payload_json')->nullable();
            $table->json('raw_response_json')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'status']);
        });

        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_code', 40);
            $table->string('event_type', 120);
            $table->string('event_key', 190);
            $table->string('status', 40);
            $table->json('headers_json')->nullable();
            $table->json('payload_json');
            $table->text('failure_reason')->nullable();
            $table->dateTime('received_at');
            $table->dateTime('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider_code', 'event_key']);
            $table->index(['provider_code', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payout_requests');
        Schema::dropIfExists('wallet_ledger_entries');
        Schema::dropIfExists('payment_intents');
    }
};
