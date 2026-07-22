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
        Schema::table('storefront_analytics_events', function (Blueprint $table) {
            $table->index(
                ['store_id', 'event_type', 'subject_id', 'occurred_at', 'visitor_hash'],
                'storefront_events_product_perf_index',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('storefront_analytics_events', function (Blueprint $table) {
            $table->dropIndex('storefront_events_product_perf_index');
        });
    }
};
