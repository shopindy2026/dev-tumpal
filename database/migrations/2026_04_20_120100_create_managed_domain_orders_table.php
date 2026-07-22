<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('managed_domain_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->foreignId('managed_domain_id')->nullable();
            $table->string('domain_name');
            $table->string('order_type', 40)->default('initial_purchase');
            $table->string('currency', 3)->default('IDR');
            $table->unsignedBigInteger('amount');
            $table->string('payment_status', 40)->default('awaiting_payment');
            $table->string('order_status', 40)->default('draft');
            $table->string('payment_reference')->nullable()->index();
            $table->string('registrar_invoice_reference')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();

            $table->unique(['id', 'store_id'], 'managed_domain_orders_id_store_unique');
            $table->index(['managed_domain_id', 'store_id'], 'managed_domain_orders_domain_store_idx');
            $table->index(['store_id', 'payment_status']);
            $table->index(['managed_domain_id', 'order_status']);
            $table->foreign(['managed_domain_id', 'store_id'], 'managed_domain_orders_domain_store_fk')
                ->references(['id', 'store_id'])
                ->on('managed_domains')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('managed_domain_orders');
    }
};
