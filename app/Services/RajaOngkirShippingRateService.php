<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreShippingSetting;
use Illuminate\Support\Arr;
use RuntimeException;

class RajaOngkirShippingRateService
{
    public function __construct(
        private readonly RajaOngkirApiClient $client,
        private readonly StoreShippingSettingsService $settingsService,
    ) {
    }

    /**
     * @param  array<int, array<string, mixed>>  $cartItems
     * @param  array<string, mixed>  $destination
     * @return array{package: array<string, mixed>, rates: list<array<string, mixed>>, raw_response: array<string, mixed>}
     */
    public function calculateForCart(Store $store, array $cartItems, array $destination): array
    {
        $settings = $this->settingsService->ensureForStore($store);
        $package = $this->packageFromCartItems($settings, $cartItems);

        return $this->calculateForPackage($settings, $destination, $package);
    }

    /**
     * @param  array<string, mixed>  $destination
     * @param  array<string, mixed>  $package
     * @return array{package: array<string, mixed>, rates: list<array<string, mixed>>, raw_response: array<string, mixed>}
     */
    public function calculateForPackage(StoreShippingSetting $settings, array $destination, array $package): array
    {
        $originId = (int) ($settings->origin_subdistrict_id ?: $settings->origin_district_id);
        $destinationId = (int) ($destination['subdistrict_id'] ?? $destination['provider_destination_id'] ?? 0);
        $weightGrams = (int) ($package['weight_grams'] ?? 0);

        if ($originId <= 0 || $destinationId <= 0 || $weightGrams <= 0) {
            throw new RuntimeException('Shipping calculation is missing required origin, destination, or weight data.');
        }

        $payload = array_filter([
            'origin' => $originId,
            'destination' => $destinationId,
            'weight' => $weightGrams,
            'courier' => implode(':', config('services.rajaongkir.default_couriers', ['jne', 'sicepat', 'jnt'])),
            'price' => 'lowest',
            'length' => $package['length'] ?? null,
            'width' => $package['width'] ?? null,
            'height' => $package['height'] ?? null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');

        $response = $this->client->ensureSuccessful(
            $this->client->post('/calculate/domestic-cost', $payload),
            'domestic cost calculation',
        );

        $rates = collect(Arr::get($response, 'data', []))
            ->map(fn (array $row): array => $this->normalizeRate($row, $settings, $destination))
            ->filter(fn (array $row): bool => (int) $row['cost_amount'] > 0)
            ->values()
            ->all();

        return [
            'package' => $package,
            'rates' => $rates,
            'raw_response' => $response,
        ];
    }

    /**
     * @param  array<string, mixed>  $rate
     * @param  array<string, mixed>  $destination
     * @return array<string, mixed>
     */
    private function normalizeRate(array $rate, StoreShippingSetting $settings, array $destination): array
    {
        $serviceCode = (string) (Arr::get($rate, 'service') ?? Arr::get($rate, 'service_code') ?? '');
        $etd = (string) (Arr::get($rate, 'etd') ?? '');
        [$etdMinDays, $etdMaxDays] = $this->parseEtdRange($etd);

        return [
            'provider_code' => 'rajaongkir',
            'courier_code' => strtolower((string) (Arr::get($rate, 'code') ?? '')),
            'courier_name' => (string) (Arr::get($rate, 'name') ?? strtoupper((string) Arr::get($rate, 'code', ''))),
            'service_code' => $serviceCode,
            'service_name' => $serviceCode,
            'service_description' => (string) (Arr::get($rate, 'description') ?? ''),
            'shipping_type' => 'domestic',
            'etd_text' => $etd,
            'etd_min_days' => $etdMinDays,
            'etd_max_days' => $etdMaxDays,
            'cost_amount' => (int) (Arr::get($rate, 'cost') ?? Arr::get($rate, 'price') ?? 0),
            'currency' => 'IDR',
            'origin_snapshot_json' => [
                'province_id' => $settings->origin_province_id,
                'province_name' => $settings->origin_province_name,
                'city_id' => $settings->origin_city_id,
                'city_name' => $settings->origin_city_name,
                'district_id' => $settings->origin_district_id,
                'district_name' => $settings->origin_district_name,
                'subdistrict_id' => $settings->origin_subdistrict_id,
                'subdistrict_name' => $settings->origin_subdistrict_name,
                'postal_code' => $settings->origin_postal_code,
                'address_line_1' => $settings->origin_address_line_1,
                'address_line_2' => $settings->origin_address_line_2,
            ],
            'destination_snapshot_json' => $destination,
            'rate_payload_json' => $rate,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $cartItems
     * @return array<string, mixed>
     */
    private function packageFromCartItems(StoreShippingSetting $settings, array $cartItems): array
    {
        $weightGrams = (int) collect($cartItems)->sum(
            static fn (array $item): int => max(0, (int) ($item['weight_grams'] ?? 0)) * max(1, (int) ($item['quantity'] ?? 1))
        );

        if ($weightGrams <= 0) {
            throw new RuntimeException('Cart items do not have valid shipping weight.');
        }

        return [
            'weight_grams' => $weightGrams,
            'length' => $settings->dimensions_enabled ? $settings->default_package_length : null,
            'width' => $settings->dimensions_enabled ? $settings->default_package_width : null,
            'height' => $settings->dimensions_enabled ? $settings->default_package_height : null,
        ];
    }

    /**
     * @return array{0:?int,1:?int}
     */
    private function parseEtdRange(string $etd): array
    {
        preg_match_all('/\d+/', $etd, $matches);
        $numbers = array_map(static fn (string $value): int => (int) $value, $matches[0] ?? []);

        return match (count($numbers)) {
            0 => [null, null],
            1 => [$numbers[0], $numbers[0]],
            default => [$numbers[0], $numbers[1]],
        };
    }
}
