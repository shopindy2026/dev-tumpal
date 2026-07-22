<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_shipping_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('courier_code', 20);
            $table->string('service_code', 40);
            $table->string('service_name', 80)->nullable();
            $table->string('etd_text', 40)->nullable();
            $table->unsignedBigInteger('cost_amount');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_shipping_lines');
    }
};
