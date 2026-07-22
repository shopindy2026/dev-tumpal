<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120)->nullable();
            $table->string('email', 190);
            $table->string('phone_raw', 40);
            $table->string('phone_normalized', 40);
            $table->boolean('whatsapp_opt_in')->default(true);
            $table->boolean('email_opt_in')->default(true);
            $table->timestamps();

            $table->unique(['store_id', 'email']);
            $table->unique(['store_id', 'phone_normalized']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
