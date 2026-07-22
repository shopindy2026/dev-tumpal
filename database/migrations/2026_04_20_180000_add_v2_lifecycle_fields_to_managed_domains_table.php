<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('managed_domains', function (Blueprint $table): void {
            $table->boolean('auto_renew_enabled')->default(false)->after('is_storefront_ready');
            $table->boolean('transfer_lock_enabled')->default(true)->after('auto_renew_enabled');
            $table->boolean('privacy_enabled')->default(false)->after('transfer_lock_enabled');
            $table->string('expiry_status', 50)->nullable()->after('lifecycle_status');
            $table->timestamp('expiring_soon_at')->nullable()->after('registration_expires_at');
            $table->timestamp('grace_period_ends_at')->nullable()->after('expiring_soon_at');
            $table->timestamp('redemption_ends_at')->nullable()->after('grace_period_ends_at');
            $table->timestamp('last_renewed_at')->nullable()->after('redemption_ends_at');
            $table->timestamp('last_renewal_failed_at')->nullable()->after('last_renewed_at');
            $table->timestamp('last_restored_at')->nullable()->after('last_renewal_failed_at');
        });
    }

    public function down(): void
    {
        Schema::table('managed_domains', function (Blueprint $table): void {
            $table->dropColumn([
                'auto_renew_enabled',
                'transfer_lock_enabled',
                'privacy_enabled',
                'expiry_status',
                'expiring_soon_at',
                'grace_period_ends_at',
                'redemption_ends_at',
                'last_renewed_at',
                'last_renewal_failed_at',
                'last_restored_at',
            ]);
        });
    }
};
