<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_shipping_lines', function (Blueprint $table): void {
            $table->uuid('quote_key')->nullable();
            $table->char('rate_key', 64)->nullable();
            $table->string('provider_environment', 20)->nullable();
            $table->unsignedBigInteger('provider_destination_id')->nullable();
            $table->string('service_category', 30)->nullable();
            $table->unsignedBigInteger('shipping_cost_gross_amount')->nullable();
            $table->unsignedBigInteger('shipping_cashback_amount')->default(0);
            $table->unsignedBigInteger('shipping_cost_net_amount')->nullable();
            $table->unsignedBigInteger('service_fee_amount')->default(0);
            $table->unsignedBigInteger('additional_cost_amount')->default(0);
            $table->unsignedBigInteger('insurance_amount')->default(0);
            $table->json('provider_rate_snapshot_json')->nullable();
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->string('sku_snapshot', 80)->nullable();
            $table->unsignedInteger('weight_grams_snapshot')->nullable();
            $table->unsignedInteger('length_mm_snapshot')->nullable();
            $table->unsignedInteger('width_mm_snapshot')->nullable();
            $table->unsignedInteger('height_mm_snapshot')->nullable();
        });

        Schema::table('order_shipments', function (Blueprint $table): void {
            $table->string('provider_code', 40)->nullable();
            $table->string('provider_environment', 20)->nullable();
            $table->string('provider_order_id', 120)->nullable();
            $table->string('provider_order_number', 120)->nullable();
            $table->string('booking_status', 30)->default('not_booked');
            $table->string('pickup_status', 30)->default('not_requested');
            $table->string('delivery_status', 30)->default('pending');
            $table->string('tracking_source', 20)->default('manual');
            $table->string('awb_number', 160)->nullable();
            $table->string('provider_live_tracking_url', 500)->nullable();
            $table->string('provider_booking_id', 120)->nullable();
            $table->unsignedBigInteger('provider_shipping_cost_amount')->nullable();
            $table->unsignedBigInteger('provider_shipping_cashback_amount')->default(0);
            $table->unsignedBigInteger('provider_service_fee_amount')->default(0);
            $table->unsignedBigInteger('provider_additional_cost_amount')->default(0);
            $table->unsignedBigInteger('provider_insurance_amount')->default(0);
            $table->timestamp('booking_requested_at')->nullable();
            $table->timestamp('booked_at')->nullable();
            $table->timestamp('pickup_requested_at')->nullable();
            $table->timestamp('pickup_scheduled_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamp('last_provider_sync_at')->nullable();
            $table->text('last_provider_error')->nullable();
            $table->json('provider_payload_json')->nullable();
            $table->timestamps();

            $table->unique(['provider_code', 'provider_environment', 'provider_order_number'], 'shipments_provider_order_unique');
            $table->unique(['provider_code', 'awb_number'], 'shipments_provider_awb_unique');
            $table->index(['booking_status', 'pickup_status']);
            $table->index(['delivery_status', 'last_provider_sync_at']);
        });
    }

    public function down(): void
    {
        Schema::table('order_shipments', function (Blueprint $table): void {
            $table->dropUnique('shipments_provider_order_unique');
            $table->dropUnique('shipments_provider_awb_unique');
            $table->dropIndex(['booking_status', 'pickup_status']);
            $table->dropIndex(['delivery_status', 'last_provider_sync_at']);
            $table->dropColumn([
                'provider_code', 'provider_environment', 'provider_order_id', 'provider_order_number',
                'booking_status', 'pickup_status', 'delivery_status', 'tracking_source', 'awb_number',
                'provider_live_tracking_url', 'provider_booking_id', 'provider_shipping_cost_amount',
                'provider_shipping_cashback_amount', 'provider_service_fee_amount', 'provider_additional_cost_amount',
                'provider_insurance_amount', 'booking_requested_at', 'booked_at', 'pickup_requested_at',
                'pickup_scheduled_at', 'picked_up_at', 'delivered_at', 'canceled_at', 'last_provider_sync_at',
                'last_provider_error', 'provider_payload_json', 'created_at', 'updated_at',
            ]);
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn(['sku_snapshot', 'weight_grams_snapshot', 'length_mm_snapshot', 'width_mm_snapshot', 'height_mm_snapshot']);
        });

        Schema::table('order_shipping_lines', function (Blueprint $table): void {
            $table->dropColumn([
                'quote_key', 'rate_key', 'provider_environment', 'provider_destination_id', 'service_category',
                'shipping_cost_gross_amount', 'shipping_cashback_amount', 'shipping_cost_net_amount',
                'service_fee_amount', 'additional_cost_amount', 'insurance_amount', 'provider_rate_snapshot_json',
            ]);
        });
    }
};
