<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_domain_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('managed_domain_id');
            $table->foreignId('managed_domain_contact_id');
            $table->string('document_type', 50);
            $table->string('storage_path');
            $table->string('review_status', 50)->default('pending');
            $table->text('review_notes')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->timestamps();

            $table->index(['managed_domain_id', 'store_id'], 'managed_domain_documents_domain_store_idx');
            $table->index(['managed_domain_contact_id', 'managed_domain_id'], 'managed_domain_documents_contact_domain_idx');
            $table->index(['managed_domain_id', 'document_type']);
            $table->index(['store_id', 'review_status']);
            $table->foreign(['managed_domain_id', 'store_id'], 'managed_domain_documents_domain_store_fk')
                ->references(['id', 'store_id'])
                ->on('managed_domains')
                ->restrictOnDelete();
            $table->foreign(['managed_domain_contact_id', 'managed_domain_id'], 'managed_domain_documents_contact_domain_fk')
                ->references(['id', 'managed_domain_id'])
                ->on('managed_domain_contacts')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('managed_domain_documents');
    }
};
