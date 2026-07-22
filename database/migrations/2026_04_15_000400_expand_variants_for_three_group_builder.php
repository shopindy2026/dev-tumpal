<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->json('variant_builder_json')->nullable()->after('has_variants');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->string('option3_value', 60)->nullable()->after('option2_value');
            $table->unsignedBigInteger('compare_at_price_amount')->nullable()->after('cost_price');
            $table->unsignedInteger('weight_grams')->nullable()->after('compare_at_price_amount');
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropUnique('product_variants_product_id_option1_value_option2_value_unique');
            $table->unique(['product_id', 'option1_value', 'option2_value', 'option3_value'], 'product_variants_product_option_values_unique');
        });
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropUnique('product_variants_product_option_values_unique');
            $table->unique(['product_id', 'option1_value', 'option2_value']);
        });

        Schema::table('product_variants', function (Blueprint $table): void {
            $table->dropColumn([
                'option3_value',
                'compare_at_price_amount',
                'weight_grams',
            ]);
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('variant_builder_json');
        });
    }
};
