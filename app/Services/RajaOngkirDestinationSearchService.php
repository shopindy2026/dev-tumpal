<?php

namespace App\Services;

use Illuminate\Support\Arr;

class RajaOngkirDestinationSearchService
{
    public function __construct(
        private readonly RajaOngkirApiClient $client,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function search(string $query, ?int $limit = null): array
    {
        $query = trim($query);

        if (mb_strlen($query) < 3) {
            return [];
        }

        $payload = $this->client->ensureSuccessful(
            $this->client->get('/destination/domestic-destination', [
                'search' => $query,
                'limit' => $limit ?? (int) config('services.rajaongkir.destination_search_limit', 5),
                'offset' => 0,
            ]),
            'destination search',
        );

        return collect(Arr::get($payload, 'data', []))
            ->map(fn (array $row): array => $this->normalizeDestination($row))
            ->filter(fn (array $row): bool => (int) ($row['subdistrict_id'] ?? 0) > 0)
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function normalizeDestination(array $row): array
    {
        $provinceId = (int) (Arr::get($row, 'province_id') ?? Arr::get($row, 'province.id') ?? 0);
        $cityId = (int) (Arr::get($row, 'city_id') ?? Arr::get($row, 'city.id') ?? 0);
        $districtId = (int) (Arr::get($row, 'district_id') ?? Arr::get($row, 'district.id') ?? 0);
        $subdistrictId = (int) (Arr::get($row, 'subdistrict_id') ?? Arr::get($row, 'subdistrict.id') ?? Arr::get($row, 'id') ?? 0);
        $postalCode = (string) (Arr::get($row, 'zip_code') ?? Arr::get($row, 'postal_code') ?? '');

        $normalized = [
            'provider_code' => 'rajaongkir',
            'provider_destination_id' => $subdistrictId,
            'label' => (string) (Arr::get($row, 'label') ?? ''),
            'province_id' => $provinceId,
            'province_name' => (string) (Arr::get($row, 'province_name') ?? Arr::get($row, 'province.name') ?? ''),
            'city_id' => $cityId,
            'city_name' => (string) (Arr::get($row, 'city_name') ?? Arr::get($row, 'city.name') ?? ''),
            'district_id' => $districtId,
            'district_name' => (string) (Arr::get($row, 'district_name') ?? Arr::get($row, 'district.name') ?? ''),
            'subdistrict_id' => $subdistrictId,
            'subdistrict_name' => (string) (Arr::get($row, 'subdistrict_name') ?? Arr::get($row, 'subdistrict.name') ?? ''),
            'postal_code' => $postalCode !== '' ? $postalCode : null,
            'raw_payload' => $row,
        ];

        if ($normalized['label'] === '') {
            $normalized['label'] = collect([
                $normalized['subdistrict_name'],
                $normalized['district_name'],
                $normalized['city_name'],
                $normalized['province_name'],
                $normalized['postal_code'],
            ])->filter()->implode(', ');
        }

        return $normalized;
    }
}
