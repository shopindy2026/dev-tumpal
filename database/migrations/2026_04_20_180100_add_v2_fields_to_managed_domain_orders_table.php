<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('managed_domain_orders', function (Blueprint $table): void {
            $table->timestamp('due_at')->nullable()->after('amount');
            $table->timestamp('completed_at')->nullable()->after('paid_at');
            $table->string('provider_invoice_reference')->nullable()->after('registrar_invoice_reference');
        });
    }

    public function down(): void
    {
        Schema::table('managed_domain_orders', function (Blueprint $table): void {
            $table->dropColumn([
                'due_at',
                'completed_at',
                'provider_invoice_reference',
            ]);
        });
    }
};
