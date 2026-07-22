<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shipment_label_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('shipping_pickup_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_code', 40);
            $table->string('provider_environment', 20);
            $table->string('page_format', 20);
            $table->string('status', 30)->default('pending');
            $table->string('storage_disk', 50)->nullable();
            $table->string('storage_path', 500)->nullable();
            $table->char('content_sha256', 64)->nullable();
            $table->string('provider_path', 500)->nullable();
            $table->json('provider_order_numbers_json');
            $table->timestamp('generated_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->json('provider_response_json')->nullable();
            $table->timestamps();
        });

        Schema::create('shipment_label_document_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_label_document_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_shipment_id')->constrained()->cascadeOnDelete();
            $table->unique(['shipment_label_document_id', 'order_shipment_id'], 'label_document_shipment_unique');
        });

        Schema::create('shipment_tracking_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_shipment_id')->constrained()->cascadeOnDelete();
            $table->string('provider_code', 40);
            $table->char('provider_event_key', 64);
            $table->string('provider_status_code', 100)->nullable();
            $table->string('provider_status', 190)->nullable();
            $table->string('normalized_status', 30);
            $table->text('description')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->json('payload_json');
            $table->timestamps();
            $table->unique(['order_shipment_id', 'provider_event_key'], 'shipment_tracking_event_unique');
            $table->index(['store_id', 'occurred_at']);
            $table->index(['normalized_status', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_tracking_events');
        Schema::dropIfExists('shipment_label_document_items');
        Schema::dropIfExists('shipment_label_documents');
    }
};
