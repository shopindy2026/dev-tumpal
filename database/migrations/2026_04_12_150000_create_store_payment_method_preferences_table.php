<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_payment_method_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete()->unique();
            $table->boolean('prefers_virtual_accounts')->default(true);
            $table->boolean('prefers_direct_debit')->default(true);
            $table->boolean('prefers_e_wallets')->default(true);
            $table->boolean('prefers_qr_codes')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_payment_method_preferences');
    }
};
