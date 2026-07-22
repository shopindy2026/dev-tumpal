<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_domain_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('managed_domain_id');
            $table->string('event_type', 80);
            $table->string('event_source', 50);
            $table->string('status_before', 50)->nullable();
            $table->string('status_after', 50)->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();

            $table->index(['managed_domain_id', 'store_id'], 'managed_domain_events_domain_store_idx');
            $table->index(['managed_domain_id', 'event_type']);
            $table->index(['store_id', 'event_source']);
            $table->foreign(['managed_domain_id', 'store_id'], 'managed_domain_events_domain_store_fk')
                ->references(['id', 'store_id'])
                ->on('managed_domains')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('managed_domain_events');
    }
};
