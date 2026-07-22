<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['shipping', 'billing']);
            $table->string('recipient_name', 120);
            $table->string('phone', 40);
            $table->string('address_line1', 255);
            $table->string('address_line2', 255)->nullable();
            $table->unsignedInteger('province_id');
            $table->unsignedInteger('city_id');
            $table->unsignedInteger('subdistrict_id')->nullable();
            $table->string('postal_code', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_addresses');
    }
};
