<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_domain_transfer_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('managed_domain_id');
            $table->string('status', 40)->default('requested');
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('epp_code_revealed_at')->nullable();
            $table->text('notes')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->unique(['id', 'store_id'], 'managed_domain_transfer_requests_id_store_unique');
            $table->index(['managed_domain_id', 'status'], 'managed_domain_transfers_domain_status_idx');
            $table->index(['store_id', 'requested_at'], 'managed_domain_transfers_store_requested_idx');
            $table->index(['managed_domain_id', 'store_id'], 'managed_domain_transfer_requests_domain_store_idx');
            $table->foreign(['managed_domain_id', 'store_id'], 'managed_domain_transfer_requests_domain_store_fk')
                ->references(['id', 'store_id'])
                ->on('managed_domains')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('managed_domain_transfer_requests');
    }
};
