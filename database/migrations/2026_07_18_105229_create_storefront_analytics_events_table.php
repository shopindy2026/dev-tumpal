<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('storefront_analytics_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->char('visitor_hash', 64);
            $table->string('event_type', 32);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->char('event_key', 64);
            $table->timestamp('occurred_at');

            $table->unique(['store_id', 'event_key']);
            $table->index(['store_id', 'event_type', 'occurred_at'], 'storefront_events_type_time_index');
            $table->index(['store_id', 'visitor_hash', 'occurred_at'], 'storefront_events_visitor_time_index');
            $table->index('occurred_at');
        });

        Schema::table('stores', function (Blueprint $table) {
            $table->timestamp('analytics_funnel_tracking_started_at')->nullable()->after('analytics_tracking_started_at');
        });

        DB::table('stores')->whereNull('analytics_funnel_tracking_started_at')->update([
            'analytics_funnel_tracking_started_at' => now('UTC'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stores', function (Blueprint $table) {
            $table->dropColumn('analytics_funnel_tracking_started_at');
        });

        Schema::dropIfExists('storefront_analytics_events');
    }
};
