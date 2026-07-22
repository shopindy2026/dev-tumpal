<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('order_items')
            ->whereNull('product_id_snapshot')
            ->update(['product_id_snapshot' => DB::raw('product_id')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The following schema rollback removes the snapshot column.
    }
};
