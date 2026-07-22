<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('managed_domain_orders', function (Blueprint $table): void {
            $table->string('payment_provider', 40)->nullable()->after('order_type');
            $table->string('payment_link_reference', 120)->nullable()->after('payment_reference');
            $table->text('payment_link_url')->nullable()->after('payment_link_reference');
            $table->json('provider_payload_json')->nullable()->after('registrar_invoice_reference');

            $table->unique('payment_link_reference', 'managed_domain_orders_link_ref_unique');
        });
    }

    public function down(): void
    {
        Schema::table('managed_domain_orders', function (Blueprint $table): void {
            $table->dropUnique('managed_domain_orders_link_ref_unique');
            $table->dropColumn([
                'payment_provider',
                'payment_link_reference',
                'payment_link_url',
                'provider_payload_json',
            ]);
        });
    }
};
