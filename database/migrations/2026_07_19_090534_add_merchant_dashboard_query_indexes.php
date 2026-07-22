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
        Schema::table('orders', function (Blueprint $table): void {
            $table->index(
                ['store_id', 'status', 'payment_status', 'fulfillment_status', 'created_at'],
                'orders_dashboard_processing_index',
            );
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->index(
                ['store_id', 'status', 'track_inventory', 'id'],
                'products_dashboard_inventory_index',
            );
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->index(
                ['product_id', 'stock_on_hand', 'reserved_quantity', 'id'],
                'product_variants_dashboard_stock_index',
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropIndex('product_variants_dashboard_stock_index');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropIndex('products_dashboard_inventory_index');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_dashboard_processing_index');
        });
    }
};
