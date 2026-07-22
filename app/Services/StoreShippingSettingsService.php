<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreShippingSetting;

class StoreShippingSettingsService
{
    public function ensureForStore(Store $store): StoreShippingSetting
    {
        return StoreShippingSetting::query()->firstOrCreate(
            ['store_id' => $store->id],
            [
                'domestic_shipping_enabled' => true,
                'weight_unit' => 'g',
                'dimensions_enabled' => false,
                'is_ready' => false,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateOrigin(Store $store, array $attributes): StoreShippingSetting
    {
        $settings = $this->ensureForStore($store);

        $settings->fill([
            'origin_contact_name' => $attributes['origin_contact_name'] ?? null,
            'origin_phone' => $attributes['origin_phone'] ?? null,
            'origin_email' => $attributes['origin_email'] ?? null,
            'origin_address_line_1' => $attributes['origin_address_line_1'] ?? null,
            'origin_address_line_2' => $attributes['origin_address_line_2'] ?? null,
            'origin_postal_code' => $attributes['origin_postal_code'] ?? null,
            'origin_province_id' => $attributes['origin_province_id'] ?? null,
            'origin_province_name' => $attributes['origin_province_name'] ?? null,
            'origin_city_id' => $attributes['origin_city_id'] ?? null,
            'origin_city_name' => $attributes['origin_city_name'] ?? null,
            'origin_district_id' => $attributes['origin_district_id'] ?? null,
            'origin_district_name' => $attributes['origin_district_name'] ?? null,
            'origin_subdistrict_id' => $attributes['origin_subdistrict_id'] ?? null,
            'origin_subdistrict_name' => $attributes['origin_subdistrict_name'] ?? null,
            'delivery_origin_destination_id' => $attributes['delivery_origin_destination_id'] ?? null,
            'delivery_origin_label' => $attributes['delivery_origin_label'] ?? null,
            'delivery_origin_latitude' => $attributes['delivery_origin_latitude'] ?? null,
            'delivery_origin_longitude' => $attributes['delivery_origin_longitude'] ?? null,
            'delivery_origin_payload_json' => $attributes['delivery_origin_payload_json'] ?? null,
            'enterprise_delivery_enabled' => (bool) ($attributes['enterprise_delivery_enabled'] ?? false),
            'last_rate_tested_at' => null,
            'last_rate_test_succeeded_at' => null,
            'last_rate_test_error' => null,
            'last_rate_test_destination_json' => null,
            'last_rate_test_response_json' => null,
        ]);

        $settings->save();

        return $settings->fresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updatePackageDefaults(Store $store, array $attributes): StoreShippingSetting
    {
        $settings = $this->ensureForStore($store);

        $dimensionsEnabled = (bool) ($attributes['dimensions_enabled'] ?? false);

        $settings->fill([
            'weight_unit' => $attributes['weight_unit'] ?? 'g',
            'dimensions_enabled' => $dimensionsEnabled,
            'default_package_length' => $dimensionsEnabled ? ($attributes['default_package_length'] ?? null) : null,
            'default_package_width' => $dimensionsEnabled ? ($attributes['default_package_width'] ?? null) : null,
            'default_package_height' => $dimensionsEnabled ? ($attributes['default_package_height'] ?? null) : null,
            'last_rate_tested_at' => null,
            'last_rate_test_succeeded_at' => null,
            'last_rate_test_error' => null,
            'last_rate_test_destination_json' => null,
            'last_rate_test_response_json' => null,
        ]);

        $settings->save();

        return $settings->fresh();
    }

    /**
     * @param  array<string, mixed>  $destination
     * @param  array<string, mixed>  $response
     */
    public function recordRateTestSuccess(Store $store, array $destination, array $response): StoreShippingSetting
    {
        $settings = $this->ensureForStore($store);

        $settings->forceFill([
            'last_rate_tested_at' => now(),
            'last_rate_test_succeeded_at' => now(),
            'last_rate_test_error' => null,
            'last_rate_test_destination_json' => $destination,
            'last_rate_test_response_json' => $response,
        ])->save();

        return $settings->fresh();
    }

    public function recordRateTestFailure(Store $store, ?array $destination, string $message): StoreShippingSetting
    {
        $settings = $this->ensureForStore($store);

        $settings->forceFill([
            'last_rate_tested_at' => now(),
            'last_rate_test_error' => $message,
            'last_rate_test_destination_json' => $destination,
            'last_rate_test_response_json' => null,
        ])->save();

        return $settings->fresh();
    }
}
