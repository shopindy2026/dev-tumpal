<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipping_pickup_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->string('provider_code', 40);
            $table->string('provider_environment', 20);
            $table->string('status', 30)->default('pending');
            $table->date('pickup_date');
            $table->time('pickup_time');
            $table->string('pickup_timezone', 50)->default('Asia/Jakarta');
            $table->string('pickup_vehicle', 20);
            $table->json('origin_snapshot_json');
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('provider_request_json')->nullable();
            $table->json('provider_response_json')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'status']);
        });

        Schema::create('shipping_pickup_request_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipping_pickup_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_shipment_id')->constrained()->cascadeOnDelete();
            $table->string('status', 30)->default('waiting_for_booking');
            $table->string('provider_order_number', 120)->nullable();
            $table->string('awb_number', 160)->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
            $table->unique(['shipping_pickup_request_id', 'order_shipment_id'], 'pickup_items_request_shipment_unique');
        });

        Schema::create('shipment_provider_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_shipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipping_pickup_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('operation', 30);
            $table->uuid('attempt_key')->unique();
            $table->string('status', 30)->default('pending');
            $table->json('request_json')->nullable();
            $table->json('response_json')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('provider_error_code', 100)->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['order_shipment_id', 'operation', 'status'], 'shipment_attempt_operation_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_provider_attempts');
        Schema::dropIfExists('shipping_pickup_request_items');
        Schema::dropIfExists('shipping_pickup_requests');
    }
};
