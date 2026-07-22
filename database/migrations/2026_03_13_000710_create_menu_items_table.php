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
        Schema::create('menu_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('menu_items')->nullOnDelete();
            $table->unsignedInteger('position');
            $table->string('label', 80);
            $table->enum('link_type', ['home', 'collection', 'product', 'page', 'custom_url']);
            $table->unsignedBigInteger('link_ref_id')->nullable();
            $table->string('url', 500)->nullable();
            $table->boolean('open_new_tab')->default(false);

            $table->index(['menu_id', 'position']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('menu_items');
    }
};
