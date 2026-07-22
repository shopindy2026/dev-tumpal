<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('storefront_analytics_events', function (Blueprint $table): void {
            $table->index(
                ['store_id', 'event_type', 'occurred_at', 'visitor_hash'],
                'storefront_events_funnel_cover_index',
            );
        });

        Schema::table('transactions', function (Blueprint $table): void {
            $table->index(
                ['store_id', 'status', 'order_id', 'paid_at'],
                'transactions_first_paid_cover_index',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('storefront_analytics_events', function (Blueprint $table): void {
            $table->dropIndex('storefront_events_funnel_cover_index');
        });

        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropIndex('transactions_first_paid_cover_index');
        });
    }
};
