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
        Schema::create('store_pages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['shipping', 'returns', 'privacy', 'terms', 'contact']);
            $table->boolean('is_enabled')->default(true);
            $table->string('title', 120);
            $table->longText('content_html')->nullable();
            $table->timestamp('updated_at')->nullable();

            $table->unique(['store_id', 'type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_pages');
    }
};
