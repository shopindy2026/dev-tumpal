<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_shipping_settings', function (Blueprint $table): void {
            $table->string('delivery_provider_code', 40)->default('rajaongkir_delivery');
            $table->string('origin_email', 190)->nullable();
            $table->unsignedBigInteger('delivery_origin_destination_id')->nullable();
            $table->string('delivery_origin_label', 255)->nullable();
            $table->decimal('delivery_origin_latitude', 10, 7)->nullable();
            $table->decimal('delivery_origin_longitude', 10, 7)->nullable();
            $table->json('delivery_origin_payload_json')->nullable();
            $table->boolean('enterprise_delivery_enabled')->default(false);
            $table->timestamp('enterprise_certified_at')->nullable();
        });

        Schema::create('shipping_quote_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->uuid('quote_key')->unique();
            $table->string('provider_code', 40);
            $table->string('provider_environment', 20);
            $table->char('cart_fingerprint', 64);
            $table->json('origin_payload_json');
            $table->json('destination_payload_json');
            $table->json('package_payload_json');
            $table->unsignedBigInteger('item_value_amount');
            $table->char('currency', 3)->default('IDR');
            $table->json('rates_payload_json');
            $table->json('provider_request_json')->nullable();
            $table->json('provider_response_json')->nullable();
            $table->timestamp('quoted_at');
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'expires_at']);
            $table->index(['store_id', 'cart_fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipping_quote_snapshots');
        Schema::table('store_shipping_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'delivery_provider_code', 'origin_email', 'delivery_origin_destination_id',
                'delivery_origin_label', 'delivery_origin_latitude', 'delivery_origin_longitude',
                'delivery_origin_payload_json', 'enterprise_delivery_enabled', 'enterprise_certified_at',
            ]);
        });
    }
};
