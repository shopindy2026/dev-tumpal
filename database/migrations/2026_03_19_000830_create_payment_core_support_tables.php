<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_provider_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('provider_code', 40);
            $table->string('provider_account_id', 120);
            $table->string('status', 40);
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'provider_code'], 'ppa_store_provider_unique');
            $table->unique(['provider_code', 'provider_account_id'], 'ppa_provider_account_unique');
        });

        Schema::create('store_payment_fee_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('provider_code', 40);
            $table->string('platform_fee_mode', 40);
            $table->unsignedInteger('percentage_fee_bps')->default(0);
            $table->unsignedBigInteger('fixed_fee')->default(0);
            $table->unsignedBigInteger('minimum_fee')->default(0);
            $table->unsignedBigInteger('maximum_fee')->nullable();
            $table->boolean('absorbs_provider_fee')->default(false);
            $table->char('currency', 3);
            $table->unsignedInteger('version')->default(1);
            $table->dateTime('effective_from');
            $table->timestamps();

            $table->unique(['store_id', 'provider_code', 'version'], 'spfp_store_provider_version_unique');
        });

        Schema::create('store_wallet_policies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('release_mode', 40);
            $table->unsignedInteger('release_delay_days')->nullable();
            $table->string('payout_mode', 40);
            $table->string('risk_level', 40);
            $table->boolean('requires_manual_review_on_stale_paid_attempt')->default(true);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique('store_id', 'swp_store_unique');
        });

        Schema::create('merchant_wallets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('pending_balance')->default(0);
            $table->bigInteger('available_balance')->default(0);
            $table->bigInteger('on_hold_balance')->default(0);
            $table->bigInteger('withdrawn_balance')->default(0);
            $table->bigInteger('net_balance')->default(0);
            $table->timestamps();

            $table->unique('store_id', 'mw_store_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_wallets');
        Schema::dropIfExists('store_wallet_policies');
        Schema::dropIfExists('store_payment_fee_profiles');
        Schema::dropIfExists('payment_provider_accounts');
    }
};
