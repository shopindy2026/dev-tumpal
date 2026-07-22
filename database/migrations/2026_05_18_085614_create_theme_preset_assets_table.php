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
        Schema::create('theme_preset_assets', function (Blueprint $table) {
            $table->id();
            $table->string('preset_key', 64)->unique();
            $table->string('thumbnail_path', 500)->nullable();
            $table->boolean('is_published')->default(true)->index();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('theme_preset_assets');
    }
};
