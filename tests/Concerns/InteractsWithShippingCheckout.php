<?php

namespace Tests\Concerns;

use App\Models\Store;
use App\Services\StoreShippingReadinessService;
use App\Services\StoreShippingSettingsService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

trait InteractsWithShippingCheckout
{
    protected function configureRajaOngkir(): void
    {
        config()->set('services.rajaongkir.base_url', 'https://rajaongkir.test');
        config()->set('services.rajaongkir.api_key', 'rajaongkir-test-key');
        config()->set('services.rajaongkir.default_couriers', ['jne', 'sicepat']);
        config()->set('services.rajaongkir.destination_search_limit', 5);
    }

    protected function fakeRajaOngkirResponse(HttpRequest $request): mixed
    {
        $url = $request->url();

        return match (true) {
            $request->method() === 'GET' && $url === 'https://rajaongkir.test/destination/province' => Http::response([
                'data' => [
                    ['id' => 1, 'name' => 'DKI Jakarta'],
                    ['id' => 2, 'name' => 'Jawa Barat'],
                ],
            ], 200),
            $request->method() === 'GET' && $url === 'https://rajaongkir.test/destination/city/1' => Http::response([
                'data' => [
                    ['id' => 10, 'name' => 'Jakarta Selatan'],
                ],
            ], 200),
            $request->method() === 'GET' && $url === 'https://rajaongkir.test/destination/district/10' => Http::response([
                'data' => [
                    ['id' => 100, 'name' => 'Cilandak'],
                ],
            ], 200),
            $request->method() === 'GET' && $url === 'https://rajaongkir.test/destination/sub-district/100' => Http::response([
                'data' => [
                    ['id' => 1001, 'name' => 'Cilandak Barat', 'zip_code' => '12430'],
                ],
            ], 200),
            $request->method() === 'GET' && str_starts_with($url, 'https://rajaongkir.test/destination/domestic-destination') => Http::response([
                'data' => [
                    [
                        'id' => 1001,
                        'label' => 'Cilandak Barat, Cilandak, Jakarta Selatan, DKI Jakarta, 12430',
                        'province_id' => 1,
                        'province_name' => 'DKI Jakarta',
                        'city_id' => 10,
                        'city_name' => 'Jakarta Selatan',
                        'district_id' => 100,
                        'district_name' => 'Cilandak',
                        'subdistrict_id' => 1001,
                        'subdistrict_name' => 'Cilandak Barat',
                        'zip_code' => '12430',
                    ],
                ],
            ], 200),
            $request->method() === 'POST' && $url === 'https://rajaongkir.test/calculate/domestic-cost' => Http::response([
                'data' => [
                    [
                        'code' => 'jne',
                        'name' => 'JNE',
                        'service' => 'REG',
                        'description' => 'Regular Service',
                        'cost' => 18000,
                        'etd' => '2-3 days',
                    ],
                    [
                        'code' => 'sicepat',
                        'name' => 'SiCepat',
                        'service' => 'BEST',
                        'description' => 'Best Service',
                        'cost' => 24000,
                        'etd' => '1-2 days',
                    ],
                ],
            ], 200),
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    protected function sampleShippingDestination(): array
    {
        return [
            'provider_code' => 'rajaongkir',
            'provider_destination_id' => 1001,
            'label' => 'Cilandak Barat, Cilandak, Jakarta Selatan, DKI Jakarta, 12430',
            'province_id' => 1,
            'province_name' => 'DKI Jakarta',
            'city_id' => 10,
            'city_name' => 'Jakarta Selatan',
            'district_id' => 100,
            'district_name' => 'Cilandak',
            'subdistrict_id' => 1001,
            'subdistrict_name' => 'Cilandak Barat',
            'postal_code' => '12430',
            'raw_payload' => [
                'id' => 1001,
                'label' => 'Cilandak Barat, Cilandak, Jakarta Selatan, DKI Jakarta, 12430',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function checkoutShippingFields(?array $destination = null, string $courierCode = 'jne', string $serviceCode = 'REG'): array
    {
        return [
            'shipping_destination_payload' => json_encode($destination ?? $this->sampleShippingDestination(), JSON_THROW_ON_ERROR),
            'shipping_courier_code' => $courierCode,
            'shipping_service_code' => $serviceCode,
        ];
    }

    protected function prepareStoreShipping(Store $store): void
    {
        app(StoreShippingSettingsService::class)->updateOrigin($store, [
            'origin_contact_name' => 'Tokoku Warehouse',
            'origin_phone' => '628123456789',
            'origin_address_line_1' => 'Jl. Gudang Utama No. 1',
            'origin_address_line_2' => 'Blok A',
            'origin_postal_code' => '40111',
            'origin_province_id' => 2,
            'origin_province_name' => 'Jawa Barat',
            'origin_city_id' => 20,
            'origin_city_name' => 'Bandung',
            'origin_district_id' => 200,
            'origin_district_name' => 'Coblong',
            'origin_subdistrict_id' => 2001,
            'origin_subdistrict_name' => 'Dago',
        ]);

        app(StoreShippingSettingsService::class)->updatePackageDefaults($store, [
            'weight_unit' => 'g',
            'dimensions_enabled' => false,
        ]);

        app(StoreShippingReadinessService::class)->sync($store);
    }
}
