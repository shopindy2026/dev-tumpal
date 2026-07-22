<?php

namespace App\Services;

use App\Contracts\ManagedShippingGateway;
use Illuminate\Support\Arr;

class RajaOngkirEnterpriseShippingGateway implements ManagedShippingGateway
{
    public function __construct(
        private readonly RajaOngkirEnterpriseApiClient $client,
        private readonly EnterpriseCourierCapabilityService $capabilities,
    ) {}

    public function searchDestinations(string $query): array
    {
        $query = trim($query);

        if (mb_strlen($query) < 3) {
            return [];
        }

        $response = $this->client->get('/tariff/api/v1/destination/search', ['keyword' => $query]);

        return collect(Arr::get($response, 'data', []))
            ->filter(static fn (mixed $row): bool => is_array($row))
            ->map(static fn (array $row): array => [
                'provider_destination_id' => (int) ($row['id'] ?? 0),
                'label' => (string) ($row['label'] ?? ''),
                'subdistrict_name' => (string) ($row['subdistrict_name'] ?? ''),
                'district_name' => (string) ($row['district_name'] ?? ''),
                'city_name' => (string) ($row['city_name'] ?? ''),
                'postal_code' => filled($row['zip_code'] ?? null) ? (string) $row['zip_code'] : null,
                'raw_payload' => $row,
            ])
            ->filter(fn (array $row): bool => $row['provider_destination_id'] > 0 && $row['label'] !== '')
            ->values()
            ->all();
    }

    public function calculate(array $request): array
    {
        $payload = [
            'shipper_destination_id' => (int) $request['shipper_destination_id'],
            'receiver_destination_id' => (int) $request['receiver_destination_id'],
            'weight' => $this->kilograms((int) $request['weight_grams']),
            'item_value' => (int) $request['item_value_amount'],
            'cod' => 'no',
        ];

        foreach (['origin_pin_point', 'destination_pin_point'] as $field) {
            if (filled($request[$field] ?? null)) {
                $payload[$field] = (string) $request[$field];
            }
        }

        $response = $this->client->get('/tariff/api/v1/calculate', $payload);
        $rates = collect(Arr::get($response, 'data.calculate_reguler', []))
            ->filter(static fn (mixed $rate): bool => is_array($rate))
            ->filter(fn (array $rate): bool => $this->capabilities->isApproved((string) ($rate['shipping_name'] ?? '')))
            ->reject(fn (array $rate): bool => $this->capabilities->normalize((string) ($rate['shipping_name'] ?? '')) === 'sicepat'
                && (int) ($rate['grandtotal'] ?? 0) > 500000)
            ->map(fn (array $rate): array => $this->normalizeRate($rate))
            ->filter(fn (array $rate): bool => $rate['cost_amount'] > 0 && $rate['service_code'] !== '')
            ->values()
            ->all();

        return ['rates' => $rates, 'request' => $payload, 'response' => $response];
    }

    public function createOrder(array $request): array
    {
        return $this->client->post('/order/api/v1/orders/store', $request);
    }

    public function orderDetail(string $providerOrderNumber): array
    {
        return $this->client->get('/order/api/v1/orders/detail', ['order_no' => $providerOrderNumber]);
    }

    public function cancelOrder(string $providerOrderNumber): array
    {
        return $this->client->put('/order/api/v1/orders/cancel', ['order_no' => $providerOrderNumber]);
    }

    public function requestPickup(array $request): array
    {
        return $this->client->post('/order/api/v1/pickup/request', $request);
    }

    public function generateLabel(array $providerOrderNumbers, string $pageFormat): array
    {
        return $this->client->post('/order/api/v1/orders/print-label', [], [
            'page' => $pageFormat,
            'order_no' => implode(',', $providerOrderNumbers),
        ]);
    }

    public function airwayBillHistory(string $courierCode, string $airwayBill): array
    {
        return $this->client->get('/order/api/v1/orders/history-airway-bill', [
            'shipping' => strtoupper($courierCode),
            'airway_bill' => $airwayBill,
        ]);
    }

    /** @param array<string, mixed> $rate @return array<string, mixed> */
    private function normalizeRate(array $rate): array
    {
        $courierName = (string) ($rate['shipping_name'] ?? '');
        $courierCode = $this->capabilities->normalize($courierName) ?? '';
        $serviceCode = (string) ($rate['service_name'] ?? '');

        return [
            'rate_key' => hash('sha256', implode('|', [$courierCode, $serviceCode, (string) ($rate['shipping_cost'] ?? 0)])),
            'provider_code' => 'rajaongkir_delivery',
            'courier_code' => $courierCode,
            'courier_name' => $courierName,
            'service_code' => $serviceCode,
            'service_name' => $serviceCode,
            'service_category' => 'regular',
            'etd_text' => filled($rate['etd'] ?? null) ? (string) $rate['etd'] : null,
            'cost_amount' => (int) ($rate['shipping_cost'] ?? 0),
            'shipping_cashback_amount' => (int) ($rate['shipping_cashback'] ?? 0),
            'shipping_cost_net_amount' => (int) ($rate['shipping_cost_net'] ?? $rate['shipping_cost'] ?? 0),
            'service_fee_amount' => 0,
            'currency' => 'IDR',
            'rate_payload_json' => $rate,
        ];
    }

    private function kilograms(int $grams): string
    {
        return number_format(max(1, $grams) / 1000, 3, '.', '');
    }
}
