<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_domain_billing_cycles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('managed_domain_id');
            $table->string('cycle_type', 40)->default('renewal');
            $table->timestamp('period_start_at')->nullable();
            $table->timestamp('period_end_at')->nullable();
            $table->timestamp('renewal_due_at')->nullable();
            $table->string('reminder_status', 40)->default('pending');
            $table->string('billing_status', 40)->default('open');
            $table->unsignedInteger('retry_count')->default(0);
            $table->timestamp('last_retry_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'store_id'], 'managed_domain_billing_cycles_id_store_unique');
            $table->index(['managed_domain_id', 'renewal_due_at'], 'managed_domain_cycles_domain_due_idx');
            $table->index(['store_id', 'billing_status'], 'managed_domain_cycles_store_billing_idx');
            $table->index(['managed_domain_id', 'store_id'], 'managed_domain_billing_cycles_domain_store_idx');
            $table->foreign(['managed_domain_id', 'store_id'], 'managed_domain_billing_cycles_domain_store_fk')
                ->references(['id', 'store_id'])
                ->on('managed_domains')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('managed_domain_billing_cycles');
    }
};
