<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->unsignedBigInteger('cost_price')->nullable()->after('price_amount');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->unsignedBigInteger('cost_price')->nullable()->after('price_amount');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn('cost_price');
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('cost_price');
        });
    }
};
