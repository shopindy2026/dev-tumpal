<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payout_channels', function (Blueprint $table): void {
            $table->id();
            $table->string('provider_code', 40);
            $table->string('channel_code', 40);
            $table->string('channel_name', 120);
            $table->string('channel_category', 40);
            $table->char('currency', 3);
            $table->unsignedBigInteger('minimum_amount')->nullable();
            $table->unsignedBigInteger('maximum_amount')->nullable();
            $table->unsignedInteger('minimum_increment')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->json('raw_payload_json')->nullable();
            $table->dateTime('last_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['provider_code', 'channel_code']);
            $table->index(['provider_code', 'channel_category', 'currency', 'is_enabled'], 'payout_channels_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payout_channels');
    }
};
