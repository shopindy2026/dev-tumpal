<?php

namespace Tests\Feature;

use App\Services\EnterpriseCourierCapabilityService;
use App\Services\RajaOngkirEnterpriseShippingGateway;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RajaOngkirEnterpriseGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.rajaongkir_delivery.enabled', true);
        config()->set('services.rajaongkir_delivery.api_key', 'enterprise-test-key');
        config()->set('services.rajaongkir_delivery.environment', 'sandbox');
        config()->set('services.rajaongkir_delivery.sandbox_base_url', 'https://enterprise.test');
    }

    public function test_only_locked_regular_enterprise_couriers_are_normalized(): void
    {
        $capabilities = app(EnterpriseCourierCapabilityService::class);

        $this->assertSame('jne', $capabilities->normalize('JNE'));
        $this->assertSame('idexpress', $capabilities->normalize('IDEXPRESS'));
        $this->assertSame('sicepat', $capabilities->normalize('SiCepat'));
        $this->assertSame('jnt', $capabilities->normalize('J&T'));
        $this->assertSame('ninja', $capabilities->normalize('NINJA'));
        $this->assertNull($capabilities->normalize('SAP'));
        $this->assertNull($capabilities->normalize('LION'));
        $this->assertNull($capabilities->normalize('GOSEND'));
    }

    public function test_calculate_returns_only_approved_regular_services(): void
    {
        Http::fake([
            'https://enterprise.test/tariff/api/v1/calculate*' => Http::response([
                'meta' => ['status' => 'success', 'code' => 200],
                'data' => [
                    'calculate_reguler' => [
                        ['shipping_name' => 'JNE', 'service_name' => 'REG23', 'shipping_cost' => 18000, 'shipping_cashback' => 4000, 'shipping_cost_net' => 14000, 'etd' => '2-3 day'],
                        ['shipping_name' => 'SAP', 'service_name' => 'REG', 'shipping_cost' => 15000, 'shipping_cashback' => 0, 'shipping_cost_net' => 15000, 'etd' => '2 day'],
                    ],
                    'calculate_cargo' => [
                        ['shipping_name' => 'JNE', 'service_name' => 'JTR', 'shipping_cost' => 10000],
                    ],
                ],
            ]),
        ]);

        $result = app(RajaOngkirEnterpriseShippingGateway::class)->calculate([
            'shipper_destination_id' => 100,
            'receiver_destination_id' => 200,
            'weight_grams' => 1500,
            'item_value_amount' => 300000,
        ]);

        $this->assertCount(1, $result['rates']);
        $this->assertSame('jne', $result['rates'][0]['courier_code']);
        $this->assertSame('regular', $result['rates'][0]['service_category']);
        $this->assertSame(18000, $result['rates'][0]['cost_amount']);

        Http::assertSent(fn ($request): bool => $request->hasHeader('x-api-key', 'enterprise-test-key')
            && $request['cod'] === 'no'
            && $request['weight'] === '1.500');
    }

    public function test_destination_search_normalizes_enterprise_identity(): void
    {
        Http::fake([
            'https://enterprise.test/tariff/api/v1/destination/search*' => Http::response([
                'meta' => ['status' => 'success'],
                'data' => [[
                    'id' => 72910,
                    'label' => 'KEDUNGWULUH, PURWOKERTO BARAT, BANYUMAS, 53131',
                    'subdistrict_name' => 'KEDUNGWULUH',
                    'district_name' => 'PURWOKERTO BARAT',
                    'city_name' => 'BANYUMAS',
                    'zip_code' => '53131',
                ]],
            ]),
        ]);

        $results = app(RajaOngkirEnterpriseShippingGateway::class)->searchDestinations('53131');

        $this->assertSame(72910, $results[0]['provider_destination_id']);
        $this->assertSame('53131', $results[0]['postal_code']);
    }
}
