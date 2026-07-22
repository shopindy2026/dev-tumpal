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
        Schema::create('storefront_visit_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->char('visitor_hash', 64);
            $table->char('session_key', 64);
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at');

            $table->unique(['store_id', 'session_key']);
            $table->index(['store_id', 'started_at']);
            $table->index(['store_id', 'last_seen_at']);
            $table->index(['store_id', 'visitor_hash', 'started_at']);
            $table->index('last_seen_at', 'storefront_visits_retention_last_seen_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('storefront_visit_sessions');
    }
};
