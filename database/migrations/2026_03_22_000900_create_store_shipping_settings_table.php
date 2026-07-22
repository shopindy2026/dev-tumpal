<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_shipping_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
            $table->boolean('domestic_shipping_enabled')->default(true);
            $table->string('origin_contact_name', 120)->nullable();
            $table->string('origin_phone', 40)->nullable();
            $table->string('origin_address_line_1', 255)->nullable();
            $table->string('origin_address_line_2', 255)->nullable();
            $table->string('origin_postal_code', 20)->nullable();
            $table->unsignedInteger('origin_province_id')->nullable();
            $table->string('origin_province_name', 120)->nullable();
            $table->unsignedInteger('origin_city_id')->nullable();
            $table->string('origin_city_name', 120)->nullable();
            $table->unsignedInteger('origin_district_id')->nullable();
            $table->string('origin_district_name', 120)->nullable();
            $table->unsignedInteger('origin_subdistrict_id')->nullable();
            $table->string('origin_subdistrict_name', 120)->nullable();
            $table->string('weight_unit', 10)->default('g');
            $table->boolean('dimensions_enabled')->default(false);
            $table->unsignedInteger('default_package_length')->nullable();
            $table->unsignedInteger('default_package_width')->nullable();
            $table->unsignedInteger('default_package_height')->nullable();
            $table->boolean('is_ready')->default(false);
            $table->timestamp('last_readiness_check_at')->nullable();
            $table->text('last_readiness_error')->nullable();
            $table->timestamp('last_rate_tested_at')->nullable();
            $table->timestamp('last_rate_test_succeeded_at')->nullable();
            $table->text('last_rate_test_error')->nullable();
            $table->json('last_rate_test_destination_json')->nullable();
            $table->json('last_rate_test_response_json')->nullable();
            $table->timestamps();

            $table->unique('store_id', 'sss_store_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_shipping_settings');
    }
};
