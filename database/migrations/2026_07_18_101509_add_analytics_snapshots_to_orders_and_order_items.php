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
        Schema::table('order_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('unit_cost_amount_snapshot')->nullable()->after('unit_price_amount');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->char('analytics_visitor_hash_snapshot', 64)->nullable()->after('referrer');
            $table->index(['store_id', 'created_at'], 'orders_store_created_at_index');
            $table->index(['store_id', 'analytics_visitor_hash_snapshot'], 'orders_store_analytics_visitor_index');
            $table->index('created_at', 'orders_analytics_retention_created_at_index');
        });

        Schema::table('stores', function (Blueprint $table): void {
            $table->timestamp('analytics_tracking_started_at')->nullable()->after('timezone');
        });

        DB::table('stores')->whereNull('analytics_tracking_started_at')->update([
            'analytics_tracking_started_at' => now('UTC'),
        ]);

        Schema::table('transactions', function (Blueprint $table): void {
            $table->index(['store_id', 'status', 'paid_at'], 'transactions_store_status_paid_at_index');
        });

        Schema::table('refunds', function (Blueprint $table): void {
            $table->index(['store_id', 'status', 'processed_at'], 'refunds_store_status_processed_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropIndex('refunds_store_status_processed_at_index');
        });

        Schema::table('transactions', function (Blueprint $table): void {
            $table->dropIndex('transactions_store_status_paid_at_index');
        });

        Schema::table('stores', function (Blueprint $table): void {
            $table->dropColumn('analytics_tracking_started_at');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_store_created_at_index');
            $table->dropIndex('orders_store_analytics_visitor_index');
            $table->dropIndex('orders_analytics_retention_created_at_index');
            $table->dropColumn('analytics_visitor_hash_snapshot');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('unit_cost_amount_snapshot');
        });
    }
};
