<?php

namespace App\Services;

use Illuminate\Support\Arr;

class RajaOngkirLocationService
{
    public function __construct(
        private readonly RajaOngkirApiClient $client,
    ) {
    }

    /**
     * @return list<array{id:int, name:string, zip_code:?string}>
     */
    public function provinces(): array
    {
        $payload = $this->client->ensureSuccessful(
            $this->client->get('/destination/province'),
            'province lookup',
        );

        return collect($this->extractRows($payload))
            ->map(fn (array $row): array => [
                'id' => (int) Arr::get($row, 'id'),
                'name' => (string) Arr::get($row, 'name', Arr::get($row, 'province_name', '')),
                'zip_code' => Arr::get($row, 'zip_code'),
            ])
            ->filter(fn (array $row): bool => $row['id'] > 0 && $row['name'] !== '')
            ->values()
            ->all();
    }

    /**
     * @return list<array{id:int, name:string, zip_code:?string}>
     */
    public function cities(int $provinceId): array
    {
        $payload = $this->client->ensureSuccessful(
            $this->client->get('/destination/city/'.$provinceId),
            'city lookup',
        );

        return $this->mapSimpleRows($payload);
    }

    /**
     * @return list<array{id:int, name:string, zip_code:?string}>
     */
    public function districts(int $cityId): array
    {
        $payload = $this->client->ensureSuccessful(
            $this->client->get('/destination/district/'.$cityId),
            'district lookup',
        );

        return $this->mapSimpleRows($payload);
    }

    /**
     * @return list<array{id:int, name:string, zip_code:?string}>
     */
    public function subdistricts(int $districtId): array
    {
        $payload = $this->client->ensureSuccessful(
            $this->client->get('/destination/sub-district/'.$districtId),
            'subdistrict lookup',
        );

        return $this->mapSimpleRows($payload);
    }

    /**
     * @return list<array{id:int, name:string, zip_code:?string}>
     */
    private function mapSimpleRows(array $payload): array
    {
        return collect($this->extractRows($payload))
            ->map(fn (array $row): array => [
                'id' => (int) Arr::get($row, 'id'),
                'name' => (string) Arr::get($row, 'name', ''),
                'zip_code' => Arr::get($row, 'zip_code'),
            ])
            ->filter(fn (array $row): bool => $row['id'] > 0 && $row['name'] !== '')
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractRows(array $payload): array
    {
        $rows = Arr::get($payload, 'data');

        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }
}
