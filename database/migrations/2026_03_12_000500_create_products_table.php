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
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->enum('status', ['draft', 'active', 'archived'])->default('draft');
            $table->string('title', 180);
            $table->string('slug', 200);
            $table->longText('description_html')->nullable();
            $table->enum('product_type', ['fashion', 'skincare', 'general'])->default('general');
            $table->boolean('has_variants')->default(false);
            $table->string('option1_name', 40)->nullable();
            $table->string('option2_name', 40)->nullable();
            $table->unsignedBigInteger('price_amount');
            $table->unsignedBigInteger('compare_at_price_amount')->nullable();
            $table->unsignedInteger('weight_grams');
            $table->unsignedInteger('length_mm')->nullable();
            $table->unsignedInteger('width_mm')->nullable();
            $table->unsignedInteger('height_mm')->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'slug']);
            $table->index(['store_id', 'status']);
            $table->index(['store_id', 'product_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
