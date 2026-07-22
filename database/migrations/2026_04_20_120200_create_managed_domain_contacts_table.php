<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_domain_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('managed_domain_id');
            $table->string('contact_type', 50);
            $table->string('full_name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('company_name')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('address_line_1')->nullable();
            $table->string('address_line_2')->nullable();
            $table->string('city')->nullable();
            $table->string('province')->nullable();
            $table->string('postal_code')->nullable();
            $table->string('identity_document_type')->nullable();
            $table->string('identity_document_number')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['id', 'store_id'], 'managed_domain_contacts_id_store_unique');
            $table->unique(['id', 'managed_domain_id'], 'managed_domain_contacts_id_domain_unique');
            $table->index(['managed_domain_id', 'store_id'], 'managed_domain_contacts_domain_store_idx');
            $table->index(['managed_domain_id', 'contact_type']);
            $table->foreign(['managed_domain_id', 'store_id'], 'managed_domain_contacts_domain_store_fk')
                ->references(['id', 'store_id'])
                ->on('managed_domains')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('managed_domain_contacts');
    }
};
