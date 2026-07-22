<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('managed_domains', function (Blueprint $table): void {
            $table->string('registrar_customer_id')->nullable()->index()->after('registrar_domain_id');
        });

        Schema::table('managed_domain_contacts', function (Blueprint $table): void {
            $table->string('registrar_contact_id')->nullable()->index()->after('contact_type');
        });
    }

    public function down(): void
    {
        Schema::table('managed_domain_contacts', function (Blueprint $table): void {
            $table->dropColumn('registrar_contact_id');
        });

        Schema::table('managed_domains', function (Blueprint $table): void {
            $table->dropColumn('registrar_customer_id');
        });
    }
};
