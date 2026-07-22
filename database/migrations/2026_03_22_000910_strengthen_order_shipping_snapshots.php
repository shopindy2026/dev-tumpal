<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_addresses', function (Blueprint $table): void {
            $table->string('province_name', 120)->nullable()->after('province_id');
            $table->string('city_name', 120)->nullable()->after('city_id');
            $table->unsignedInteger('district_id')->nullable()->after('city_name');
            $table->string('district_name', 120)->nullable()->after('district_id');
            $table->string('subdistrict_name', 120)->nullable()->after('subdistrict_id');
            $table->json('destination_snapshot_json')->nullable()->after('postal_code');
            $table->timestamp('created_at')->nullable()->after('destination_snapshot_json');
            $table->timestamp('updated_at')->nullable()->after('created_at');
        });

        Schema::table('order_shipping_lines', function (Blueprint $table): void {
            $table->string('provider_code', 40)->nullable()->after('order_id');
            $table->string('courier_name', 120)->nullable()->after('courier_code');
            $table->string('service_description', 255)->nullable()->after('service_name');
            $table->string('shipping_type', 40)->nullable()->after('service_description');
            $table->unsignedSmallInteger('etd_min_days')->nullable()->after('shipping_type');
            $table->unsignedSmallInteger('etd_max_days')->nullable()->after('etd_min_days');
            $table->string('currency', 10)->nullable()->after('cost_amount');
            $table->json('origin_snapshot_json')->nullable()->after('currency');
            $table->json('destination_snapshot_json')->nullable()->after('origin_snapshot_json');
            $table->json('rate_payload_json')->nullable()->after('destination_snapshot_json');
            $table->timestamp('created_at')->nullable()->after('rate_payload_json');
            $table->timestamp('updated_at')->nullable()->after('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('order_shipping_lines', function (Blueprint $table): void {
            $table->dropColumn([
                'provider_code',
                'courier_name',
                'service_description',
                'shipping_type',
                'etd_min_days',
                'etd_max_days',
                'currency',
                'origin_snapshot_json',
                'destination_snapshot_json',
                'rate_payload_json',
                'created_at',
                'updated_at',
            ]);
        });

        Schema::table('order_addresses', function (Blueprint $table): void {
            $table->dropColumn([
                'province_name',
                'city_name',
                'district_id',
                'district_name',
                'subdistrict_name',
                'destination_snapshot_json',
                'created_at',
                'updated_at',
            ]);
        });
    }
};
