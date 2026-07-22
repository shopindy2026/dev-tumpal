<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_shipments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();
            $table->enum('status', ['unfulfilled', 'packed', 'shipped'])->default('unfulfilled');
            $table->string('courier_name', 80)->nullable();
            $table->string('tracking_number', 120)->nullable();
            $table->dateTime('shipped_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_shipments');
    }
};
