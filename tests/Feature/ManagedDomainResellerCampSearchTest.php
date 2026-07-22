<?php

namespace Tests\Feature;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainContact;
use App\Models\ManagedDomainDocument;
use App\Models\ManagedDomainOrder;
use App\Models\Store;
use App\Models\SystemSetting;
use App\Services\ManagedDomainRegistrationService;
use App\Services\ManagedDomainSearchService;
use App\Services\ResellerCampApiClient;
use App\Services\ResellerCampRegistrarGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

class ManagedDomainResellerCampSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_managed_domain_search_service_uses_registrar_gateway_contract_and_returns_mocked_results(): void
    {
        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('searchCandidates')
            ->once()
            ->with('brand')
            ->andReturn([
                [
                    'domain' => 'brand.com',
                    'status' => 'available',
                    'available' => true,
                    'price' => 175000,
                    'currency' => 'IDR',
                    'raw' => [
                        'domain' => 'brand.com',
                    ],
                ],
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        $results = app(ManagedDomainSearchService::class)->search('brand');

        $this->assertSame([
            [
                'domain' => 'brand.com',
                'status' => 'available',
                'available' => true,
                'price' => 175000,
                'currency' => 'IDR',
                'raw' => [
                    'domain' => 'brand.com',
                ],
            ],
        ], $results);
    }

    public function test_registrar_gateway_contract_resolves_to_the_reseller_camp_gateway(): void
    {
        $gateway = app(RegistrarGateway::class);

        $this->assertInstanceOf(ResellerCampRegistrarGateway::class, $gateway);
    }

    public function test_resellercamp_registrar_gateway_search_candidates_normalizes_availability_results(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake([
            'https://api.resellercamp.test/*' => Http::response([
                'data' => [
                    [
                        'domain' => 'brand.com',
                        'status' => 'available',
                        'price' => '175000',
                        'currency' => 'IDR',
                    ],
                ],
            ], 200),
        ]);

        $results = app(ResellerCampRegistrarGateway::class)->searchCandidates('brand.com');

        $this->assertSame([
            [
                'domain' => 'brand.com',
                'status' => 'available',
                'available' => true,
                'price' => 175000,
                'currency' => 'IDR',
                'raw' => [
                    'domain' => 'brand.com',
                    'status' => 'available',
                    'price' => '175000',
                    'currency' => 'IDR',
                ],
            ],
        ], $results);
    }

    public function test_resellercamp_registrar_gateway_uses_suggestion_endpoint_for_bare_label_searches(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');
        config()->set('services.resellercamp.search_extensions', ['com', 'co.id']);

        Http::fake([
            'https://api.resellercamp.test/domains/suggestion*' => Http::response([
                'rband' => [
                    'com' => 'available',
                    'co.id' => 'available',
                ],
            ], 200),
            'https://api.resellercamp.test/account/prices' => Http::response([
                'com' => [
                    'price_new' => '169.00',
                    'currency' => 'IDR',
                    'tld_key' => 'com',
                ],
                'co.id' => [
                    'price_new' => '270.00',
                    'currency' => 'IDR',
                    'tld_key' => 'co.id',
                ],
            ], 200),
        ]);

        $results = app(ResellerCampRegistrarGateway::class)->searchCandidates('rband');

        $this->assertSame(['rband.com', 'rband.co.id'], array_column($results, 'domain'));
        $this->assertSame([169000, 270000], array_column($results, 'price'));

        Http::assertSentCount(2);
        Http::assertSent(function (HttpRequest $request): bool {
            return $request->method() === 'GET'
                && str_contains($request->url(), 'https://api.resellercamp.test/domains/suggestion')
                && str_contains($request->url(), 'keyword=rband')
                && str_contains($request->url(), 'tlds=com%2Cco.id')
                && str_contains($request->url(), 'limit=2');
        });
        Http::assertNotSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/domains/availability'));
        Http::assertNotSent(fn (HttpRequest $request): bool => str_contains($request->url(), '/domains/search'));
    }

    public function test_resellercamp_availability_requests_use_full_domain_query_parameter(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake([
            'https://api.resellercamp.test/domains/availability*' => Http::response([
                'data' => [
                    [
                        'domain' => 'brand.com',
                        'status' => 'available',
                    ],
                ],
            ], 200),
        ]);

        app(ResellerCampRegistrarGateway::class)->checkAvailability('brand.com');

        Http::assertSent(function (HttpRequest $request): bool {
            return str_contains($request->url(), 'domain=brand.com')
                && ! str_contains($request->url(), 'domain_name=')
                && ! str_contains($request->url(), 'domain_extension=');
        });
    }

    public function test_resellercamp_registrar_gateway_search_candidates_supports_keyed_availability_maps(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake([
            'https://api.resellercamp.test/domains/availability*' => Http::response([
                [
                    'brand.com' => [
                        'status' => 'available',
                    ],
                ],
            ], 200),
            'https://api.resellercamp.test/account/prices' => Http::response([
                'com' => [
                    'price_new' => '169.00',
                    'currency' => 'IDR',
                    'tld_key' => 'com',
                ],
            ], 200),
        ]);

        $results = app(ResellerCampRegistrarGateway::class)->searchCandidates('brand.com');

        $this->assertSame([
            [
                'domain' => 'brand.com',
                'status' => 'available',
                'available' => true,
                'price' => 169000,
                'currency' => 'IDR',
                'raw' => [
                    'status' => 'available',
                ],
            ],
        ], $results);
    }

    public function test_resellercamp_registrar_gateway_normalizes_regthroughothers_as_taken(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake([
            'https://api.resellercamp.test/domains/availability*' => Http::response([
                [
                    'brand.com' => [
                        'status' => 'Regthroughothers',
                    ],
                ],
            ], 200),
            'https://api.resellercamp.test/account/prices' => Http::response([
                'com' => [
                    'price_new' => '169.00',
                    'currency' => 'IDR',
                    'tld_key' => 'com',
                ],
            ], 200),
        ]);

        $results = app(ResellerCampRegistrarGateway::class)->searchCandidates('brand.com');

        $this->assertSame('taken', $results[0]['status']);
        $this->assertFalse($results[0]['available']);
    }

    public function test_resellercamp_prices_fall_back_to_platform_pricing_when_account_prices_are_unavailable(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');
        $this->seedManagedDomainPricing([
            'com' => 185000,
        ]);

        Http::fake([
            'https://api.resellercamp.test/domains/availability*' => Http::response([
                [
                    'brand.com' => [
                        'status' => 'available',
                    ],
                ],
            ], 200),
            'https://api.resellercamp.test/account/prices' => Http::response([
                'message' => 'temporarily unavailable',
            ], 500),
        ]);

        $results = app(ResellerCampRegistrarGateway::class)->searchCandidates('brand.com');

        $this->assertSame(185000, $results[0]['price']);
        $this->assertSame('IDR', $results[0]['currency']);
    }

    public function test_resellercamp_registrar_gateway_get_domain_info_uses_domain_route_when_domain_id_exists(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake([
            'https://api.resellercamp.test/domains/rc-domain-123*' => Http::response([
                'data' => [
                    'domain_id' => 'rc-domain-123',
                    'status' => 'active',
                ],
            ], 200),
        ]);

        $info = app(ResellerCampRegistrarGateway::class)->getDomainInfo('rc-domain-123', 'brand.com');

        $this->assertSame('rc-domain-123', $info['domain_id']);
        $this->assertSame('active', $info['status']);
    }

    public function test_resellercamp_registrar_gateway_get_domain_info_uses_details_by_name_when_domain_id_is_missing(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake([
            'https://api.resellercamp.test/domains/details-by-name*' => Http::response([
                'data' => [
                    'domain_name' => 'brand.com',
                    'status' => 'active',
                ],
            ], 200),
        ]);

        $info = app(ResellerCampRegistrarGateway::class)->getDomainInfo(null, 'brand.com');

        $this->assertSame('brand.com', $info['domain_name']);
        $this->assertSame('active', $info['status']);
    }

    public function test_managed_domain_registration_service_persists_resellercamp_customer_and_contact_ids(): void
    {
        $store = Store::factory()->create();

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'pending_registration',
            'is_storefront_ready' => false,
        ]);

        $contact = ManagedDomainContact::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'contact_type' => 'registrant',
            'full_name' => 'Test Owner',
            'email' => 'owner@example.test',
            'phone' => '08123456789',
            'company_name' => 'Test Commerce',
            'country_code' => 'ID',
            'address_line_1' => 'Jl. Merdeka 1',
            'address_line_2' => null,
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'postal_code' => '40111',
            'identity_document_type' => 'ktp',
            'identity_document_number' => '3201010101010001',
            'metadata' => null,
        ]);

        ManagedDomainDocument::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'managed_domain_contact_id' => $contact->id,
            'document_type' => 'ktp',
            'storage_path' => 'managed-domains/ktp.jpg',
            'review_status' => 'pending',
            'review_notes' => null,
            'uploaded_at' => now(),
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('createCustomer')
            ->once()
            ->with(Mockery::on(function (array $payload): bool {
                return $payload['name'] === 'Test Owner'
                    && $payload['email'] === 'owner@example.test'
                    && $payload['country_code'] === 'ID';
            }))
            ->andReturn('rc-customer-123');
        $gateway->shouldReceive('createContact')
            ->once()
            ->with('rc-customer-123', Mockery::on(function (array $payload): bool {
                return $payload['name'] === 'Test Owner'
                    && $payload['email'] === 'owner@example.test'
                    && $payload['country_code'] === 'ID';
            }))
            ->andReturn('rc-contact-456');
        $gateway->shouldReceive('uploadDomainDocument')
            ->once()
            ->with('brand.com', 'ktp', 'managed-domains/ktp.jpg')
            ->andReturn([
                'document_id' => 'rc-doc-123',
            ]);
        $gateway->shouldReceive('registerDomain')
            ->once()
            ->with(Mockery::on(function (array $payload): bool {
                return $payload['domain_name'] === 'brand.com'
                    && $payload['customer_reference'] === 'rc-customer-123'
                    && $payload['contact_reference'] === 'rc-contact-456'
                    && $payload['order_reference'] === 'managed-domain-order-1';
            }))
            ->andReturn([
                'domain_id' => 'rc-domain-123',
                'customer_id' => 'rc-customer-123',
                'reg_contact_id' => 'rc-contact-456',
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        $order = ManagedDomainOrder::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'domain_name' => $managedDomain->domain_name,
            'order_type' => 'registration',
            'currency' => 'IDR',
            'amount' => 175000,
            'payment_status' => 'paid',
            'order_status' => 'paid',
            'paid_at' => now(),
        ]);

        $submittedManagedDomain = app(ManagedDomainRegistrationService::class)->submit($order);

        $this->assertSame('rc-domain-123', $submittedManagedDomain->registrar_domain_id);
        $this->assertSame('rc-customer-123', $submittedManagedDomain->registrar_customer_id);
        $this->assertSame('resellercamp', $submittedManagedDomain->registrar_provider);
        $this->assertDatabaseHas('managed_domain_contacts', [
            'id' => $contact->id,
            'registrar_contact_id' => 'rc-contact-456',
        ]);
        $this->assertDatabaseHas('managed_domains', [
            'id' => $managedDomain->id,
            'registrar_provider' => 'resellercamp',
        ]);
    }

    public function test_registration_submission_marks_order_submitting_before_provider_calls_and_reuses_provider_step_ids(): void
    {
        $store = Store::factory()->create();

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'secure-brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'registrar_customer_id' => null,
            'lifecycle_status' => 'pending_registration',
        ]);

        $contact = ManagedDomainContact::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'contact_type' => 'registrant',
            'full_name' => 'Test Owner',
            'email' => 'owner@example.test',
            'phone' => '08123456789',
            'company_name' => 'Test Commerce',
            'country_code' => 'ID',
            'address_line_1' => 'Jl. Merdeka 1',
            'address_line_2' => null,
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'postal_code' => '40111',
            'identity_document_type' => 'ktp',
            'identity_document_number' => '3201010101010001',
            'metadata' => null,
        ]);

        $order = ManagedDomainOrder::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'domain_name' => $managedDomain->domain_name,
            'order_type' => 'registration',
            'currency' => 'IDR',
            'amount' => 175000,
            'payment_status' => 'paid',
            'order_status' => 'paid',
            'paid_at' => now(),
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('createCustomer')
            ->once()
            ->andReturnUsing(function () use ($order): string {
                $this->assertSame('submitting', $order->fresh()->order_status);

                return 'rc-customer-123';
            });
        $gateway->shouldReceive('createContact')
            ->once()
            ->andReturn('rc-contact-456');
        $gateway->shouldReceive('registerDomain')
            ->once()
            ->with(Mockery::on(function (array $payload): bool {
                return $payload['customer_reference'] === 'rc-customer-123'
                    && $payload['contact_reference'] === 'rc-contact-456'
                    && $payload['order_reference'] === 'managed-domain-order-1';
            }))
            ->andReturn([
                'domain_id' => 'rc-domain-123',
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        app(ManagedDomainRegistrationService::class)->submit($order);

        $this->assertDatabaseHas('managed_domains', [
            'id' => $managedDomain->id,
            'registrar_customer_id' => 'rc-customer-123',
            'registrar_domain_id' => 'rc-domain-123',
        ]);
        $this->assertDatabaseHas('managed_domain_contacts', [
            'id' => $contact->id,
            'registrar_contact_id' => 'rc-contact-456',
        ]);
        $this->assertDatabaseHas('managed_domain_orders', [
            'id' => $order->id,
            'order_status' => 'completed',
        ]);
    }

    public function test_registration_submission_does_not_duplicate_active_submissions(): void
    {
        $store = Store::factory()->create();

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'secure-brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'pending_registration',
        ]);

        ManagedDomainContact::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'contact_type' => 'registrant',
            'full_name' => 'Test Owner',
        ]);

        $order = ManagedDomainOrder::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'domain_name' => $managedDomain->domain_name,
            'order_type' => 'registration',
            'currency' => 'IDR',
            'amount' => 175000,
            'payment_status' => 'paid',
            'order_status' => 'submitting',
            'paid_at' => now(),
            'updated_at' => now(),
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldNotReceive('createCustomer');
        $gateway->shouldNotReceive('createContact');
        $gateway->shouldNotReceive('registerDomain');

        $this->app->instance(RegistrarGateway::class, $gateway);

        $result = app(ManagedDomainRegistrationService::class)->submit($order);

        $this->assertSame($managedDomain->id, $result->id);
        $this->assertSame('submitting', $order->fresh()->order_status);
    }

    public function test_resellercamp_api_client_reports_configuration_state(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        $client = app(ResellerCampApiClient::class);

        $this->assertTrue($client->isConfigured());
    }

    public function test_resellercamp_api_client_sends_form_requests_with_basic_auth(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake([
            'https://api.resellercamp.test/*' => Http::response(['ok' => true], 200),
        ]);

        $client = app(ResellerCampApiClient::class);

        $client->post('/domains/register', [
            'domain_name' => 'brand.com',
            'contact_reference' => 'contact-123',
        ]);

        Http::assertSent(function (HttpRequest $request): bool {
            return $request->method() === 'POST'
                && $request->url() === 'https://api.resellercamp.test/domains/register'
                && $request->hasHeader('Authorization')
                && $request->header('Authorization')[0] === 'Basic '.base64_encode('reseller-123:api-key-123')
                && str_starts_with((string) $request->header('Content-Type')[0], 'application/x-www-form-urlencoded')
                && $request->data()['domain_name'] === 'brand.com'
                && $request->data()['contact_reference'] === 'contact-123';
        });
    }

    public function test_resellercamp_api_client_delete_sends_query_parameters(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake([
            'https://api.resellercamp.test/*' => Http::response(['ok' => true], 200),
        ]);

        $client = app(ResellerCampApiClient::class);

        $client->delete('/domains/info', [
            'domain_id' => 'dom-123',
            'include' => 'dns',
        ]);

        Http::assertSent(function (HttpRequest $request): bool {
            return $request->method() === 'DELETE'
                && $request->url() === 'https://api.resellercamp.test/domains/info?domain_id=dom-123&include=dns';
        });
    }

    public function test_resellercamp_api_client_throws_when_response_is_not_successful(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake([
            'https://api.resellercamp.test/*' => Http::response(['message' => 'boom'], 500),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ResellerCamp register domain failed');

        app(ResellerCampApiClient::class)->ensureSuccessful(
            app(ResellerCampApiClient::class)->post('/domains/register', []),
            'register domain',
        );
    }

    public function test_resellercamp_api_client_throws_when_response_json_is_invalid(): void
    {
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');

        Http::fake([
            'https://api.resellercamp.test/*' => Http::response('not-json', 200, [
                'Content-Type' => 'text/plain',
            ]),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ResellerCamp register domain returned an invalid JSON payload.');

        app(ResellerCampApiClient::class)->ensureSuccessful(
            app(ResellerCampApiClient::class)->get('/domains/register'),
            'register domain',
        );
    }

    public function test_provider_ids_are_persisted_for_resellercamp_managed_domains(): void
    {
        $store = Store::factory()->create();

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
        ]);

        $contact = ManagedDomainContact::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'contact_type' => 'registrant',
            'full_name' => 'Test Owner',
            'email' => 'owner@example.test',
            'phone' => '08123456789',
            'company_name' => 'Test Commerce',
            'country_code' => 'ID',
            'address_line_1' => 'Jl. Merdeka 1',
            'address_line_2' => null,
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'postal_code' => '40111',
            'identity_document_type' => 'ktp',
            'identity_document_number' => '3201010101010001',
            'metadata' => null,
        ]);

        $managedDomain->forceFill([
            'registrar_customer_id' => 'rc-customer-123',
        ])->save();

        $contact->forceFill([
            'registrar_contact_id' => 'rc-contact-456',
        ])->save();

        $this->assertDatabaseHas('managed_domains', [
            'id' => $managedDomain->id,
            'registrar_customer_id' => 'rc-customer-123',
        ]);

        $this->assertDatabaseHas('managed_domain_contacts', [
            'id' => $contact->id,
            'registrar_contact_id' => 'rc-contact-456',
        ]);
    }

    /**
     * @param  array<string, int>  $renewalAmounts
     */
    private function seedManagedDomainPricing(array $renewalAmounts): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => 'managed_domains.currency'],
            [
                'group' => 'managed_domains',
                'value_type' => 'string',
                'value' => 'IDR',
            ],
        );

        SystemSetting::query()->updateOrCreate(
            ['key' => 'managed_domains.renewal_amounts'],
            [
                'group' => 'managed_domains',
                'value_type' => 'json',
                'value' => json_encode($renewalAmounts, JSON_THROW_ON_ERROR),
            ],
        );
    }
}
