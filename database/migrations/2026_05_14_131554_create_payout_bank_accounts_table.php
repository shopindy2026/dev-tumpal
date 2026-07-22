<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payout_channel_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_code', 40);
            $table->string('bank_code', 40);
            $table->string('bank_name', 120);
            $table->string('account_holder_name', 120);
            $table->text('account_number');
            $table->string('account_number_last_four', 4);
            $table->string('status', 40)->default('active');
            $table->boolean('is_default')->default(false);
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'status']);
            $table->index(['provider_code', 'bank_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_bank_accounts');
    }
};
