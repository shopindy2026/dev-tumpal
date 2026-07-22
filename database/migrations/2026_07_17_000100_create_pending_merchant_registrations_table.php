<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pending_merchant_registrations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_token')->unique();
            $table->string('email')->unique();
            $table->string('name');
            $table->string('store_name', 120);
            $table->string('password_hash');
            $table->string('verification_code_hash');
            $table->string('owner_token_hash', 64);
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->unsignedTinyInteger('resend_count')->default(0);
            $table->timestamp('verification_code_expires_at');
            $table->timestamp('last_code_sent_at');
            $table->timestamp('terms_accepted_at');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pending_merchant_registrations');
    }
};
