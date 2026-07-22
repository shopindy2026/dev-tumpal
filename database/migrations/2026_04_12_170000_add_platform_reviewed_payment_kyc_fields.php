<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('merchant_payment_onboarding_profiles', 'ktp_number')) {
            Schema::table('merchant_payment_onboarding_profiles', function (Blueprint $table): void {
                $table->string('ktp_number', 80)->nullable()->after('business_email');
            });
        }

        if (! Schema::hasTable('merchant_payment_platform_reviews')) {
            Schema::create('merchant_payment_platform_reviews', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->unsignedBigInteger('payment_provider_account_id');
                $table->unsignedBigInteger('merchant_payment_onboarding_profile_id');
                $table->string('status', 40)->default('pending');
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->unsignedBigInteger('reviewed_by_user_id')->nullable();
                $table->text('rejection_note')->nullable();
                $table->timestamps();

                $table->unique('payment_provider_account_id', 'merchant_payment_platform_reviews_provider_unique');
                $table->index(['store_id', 'status'], 'merchant_payment_platform_reviews_store_status_idx');
                $table->foreign('store_id', 'merchant_payment_platform_reviews_store_fk')
                    ->references('id')
                    ->on('stores')
                    ->cascadeOnDelete();
                $table->foreign('payment_provider_account_id', 'merchant_payment_platform_reviews_provider_fk')
                    ->references('id')
                    ->on('payment_provider_accounts')
                    ->cascadeOnDelete();
                $table->foreign('merchant_payment_onboarding_profile_id', 'merchant_payment_platform_reviews_profile_fk')
                    ->references('id')
                    ->on('merchant_payment_onboarding_profiles')
                    ->cascadeOnDelete();
                $table->foreign('reviewed_by_user_id', 'merchant_payment_platform_reviews_reviewed_by_fk')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_payment_platform_reviews');

        if (Schema::hasColumn('merchant_payment_onboarding_profiles', 'ktp_number')) {
            Schema::table('merchant_payment_onboarding_profiles', function (Blueprint $table): void {
                $table->dropColumn('ktp_number');
            });
        }
    }
};
