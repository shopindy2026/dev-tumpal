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
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('handle')->unique();
            $table->enum('category_primary', ['fashion', 'skincare', 'other']);
            $table->enum('storefront_mode', ['catalog', 'single_product']);
            $table->enum('status', ['coming_soon', 'published', 'suspended']);
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            // TODO: Add a foreign key constraint to products when M3 products exist.
            $table->unsignedBigInteger('hero_product_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
