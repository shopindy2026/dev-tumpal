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
        Schema::create('store_domains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->string('hostname')->unique();
            $table->enum('type', ['identity', 'custom']);
            $table->boolean('is_primary')->default(false);
            $table->enum('status', ['pending_dns', 'pending_ssl', 'active', 'failed']);
            $table->boolean('is_apex')->default(false);
            $table->timestamps();

            $table->index(['store_id', 'is_primary']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_domains');
    }
};
