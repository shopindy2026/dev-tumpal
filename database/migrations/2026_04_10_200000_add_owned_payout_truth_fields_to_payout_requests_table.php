<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payout_requests', function (Blueprint $table): void {
            $table->string('xendit_for_user_id', 120)->nullable()->after('provider_payout_id');
            $table->string('failure_code', 120)->nullable()->after('failed_at');
        });
    }

    public function down(): void
    {
        Schema::table('payout_requests', function (Blueprint $table): void {
            $table->dropColumn([
                'xendit_for_user_id',
                'failure_code',
            ]);
        });
    }
};
