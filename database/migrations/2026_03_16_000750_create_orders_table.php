<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('order_number', 30);
            $table->string('customer_email_snapshot', 190);
            $table->string('customer_phone_snapshot', 40);
            $table->char('currency', 3);
            $table->enum('status', ['open', 'cancelled', 'closed'])->default('open');
            $table->enum('payment_status', ['unpaid', 'pending', 'paid', 'expired', 'refunded', 'partially_refunded'])->default('unpaid');
            $table->enum('fulfillment_status', ['unfulfilled', 'packed', 'shipped'])->default('unfulfilled');
            $table->unsignedBigInteger('items_subtotal_amount');
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('shipping_amount')->default(0);
            $table->unsignedBigInteger('total_amount');
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 150)->nullable();
            $table->string('referrer', 500)->nullable();
            $table->timestamps();

            $table->unique(['store_id', 'order_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
