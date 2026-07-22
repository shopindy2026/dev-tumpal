<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('managed_domain_contacts', function (Blueprint $table): void {
            $table->text('full_name')->change();
            $table->text('email')->nullable()->change();
            $table->text('phone')->nullable()->change();
            $table->text('company_name')->nullable()->change();
            $table->text('country_code')->nullable()->change();
            $table->text('address_line_1')->nullable()->change();
            $table->text('address_line_2')->nullable()->change();
            $table->text('city')->nullable()->change();
            $table->text('province')->nullable()->change();
            $table->text('postal_code')->nullable()->change();
            $table->text('identity_document_type')->nullable()->change();
            $table->text('identity_document_number')->nullable()->change();
            $table->text('metadata')->nullable()->change();
        });

        Schema::table('managed_domain_documents', function (Blueprint $table): void {
            $table->text('storage_path')->change();
            $table->text('review_notes')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('managed_domain_contacts', function (Blueprint $table): void {
            $table->string('full_name')->change();
            $table->string('email')->nullable()->change();
            $table->string('phone')->nullable()->change();
            $table->string('company_name')->nullable()->change();
            $table->string('country_code', 2)->nullable()->change();
            $table->string('address_line_1')->nullable()->change();
            $table->string('address_line_2')->nullable()->change();
            $table->string('city')->nullable()->change();
            $table->string('province')->nullable()->change();
            $table->string('postal_code')->nullable()->change();
            $table->string('identity_document_type')->nullable()->change();
            $table->string('identity_document_number')->nullable()->change();
            $table->json('metadata')->nullable()->change();
        });

        Schema::table('managed_domain_documents', function (Blueprint $table): void {
            $table->string('storage_path')->change();
            $table->text('review_notes')->nullable()->change();
        });
    }
};
