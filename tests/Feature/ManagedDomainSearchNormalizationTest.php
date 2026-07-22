<?php

namespace Tests\Feature;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use App\Models\Store;
use App\Services\ManagedDomainCheckoutService;
use App\Services\ManagedDomainSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class ManagedDomainSearchNormalizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');
    }

    public function test_search_service_normalizes_pasted_urls_before_querying_the_resellercamp_gateway(): void
    {
        Http::fake([
            'https://api.resellercamp.test/domains/availability*' => Http::response([
                'data' => [
                    [
                        'domain' => 'brand.com',
                        'status' => 'available',
                        'price' => 175000,
                        'currency' => 'IDR',
                    ],
                ],
            ], 200),
        ]);

        $results = app(ManagedDomainSearchService::class)->search('https://brand.com/path?foo=bar#frag');

        $this->assertCount(1, $results);
        $this->assertSame('brand.com', $results[0]['domain']);
        $this->assertTrue($results[0]['available']);

        Http::assertSent(function (HttpRequest $request): bool {
            return $request->method() === 'GET'
                && str_contains($request->url(), 'https://api.resellercamp.test/domains/availability');
        });
    }

    public function test_checkout_service_reuses_same_store_managed_domain_draft_without_changing_provider(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $existingManagedDomain = ManagedDomain::query()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-old-123',
            'lifecycle_status' => 'failed',
            'is_storefront_ready' => true,
            'activated_at' => now()->subDays(4),
            'registration_expires_at' => now()->addDays(30),
            'last_synced_at' => now()->subHours(2),
            'failure_reason' => 'Old provisioning failure',
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('checkAvailability')
            ->once()
            ->with('brand.com')
            ->andReturn([[
                'domain' => 'brand.com',
                'status' => 'available',
                'available' => true,
                'price' => 175000,
                'currency' => 'IDR',
                'raw' => [],
            ]]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        $checkout = app(ManagedDomainCheckoutService::class)->startInitialPurchase(
            store: $store,
            domainName: 'https://brand.com/path?foo=bar#frag',
            amount: 175000,
            currency: 'IDR',
            contact: [
                'full_name' => 'Shop Owner',
                'email' => 'OWNER@example.test',
                'phone' => '+628111111111',
                'country_code' => 'ID',
            ],
            documents: [],
        );

        $this->assertSame($existingManagedDomain->id, $checkout['managedDomain']->id);
        $this->assertSame('pending_payment', $checkout['managedDomain']->lifecycle_status);
        $this->assertSame('resellercamp', $checkout['managedDomain']->registrar_provider);
        $this->assertFalse($checkout['managedDomain']->is_storefront_ready);
        $this->assertNull($checkout['managedDomain']->registrar_domain_id);
        $this->assertNull($checkout['managedDomain']->activated_at);
        $this->assertNull($checkout['managedDomain']->registration_expires_at);
        $this->assertNull($checkout['managedDomain']->last_synced_at);
        $this->assertNull($checkout['managedDomain']->failure_reason);
    }

    public function test_checkout_service_releases_stale_unpaid_managed_domain_claims_from_other_stores(): void
    {
        config()->set('services.domain_claims.pending_ttl_minutes', 30);

        $oldStore = Store::factory()->create();
        $newStore = Store::factory()->create();

        $staleManagedDomain = ManagedDomain::factory()->create([
            'store_id' => $oldStore->id,
            'domain_name' => 'brand.com',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'pending_payment',
            'created_at' => now()->subMinutes(45),
            'updated_at' => now()->subMinutes(45),
        ]);

        $staleManagedDomain->orders()->create([
            'currency' => 'IDR',
            'amount' => 175000,
            'payment_status' => 'awaiting_payment',
            'order_status' => 'awaiting_payment',
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('checkAvailability')
            ->once()
            ->with('brand.com')
            ->andReturn([[
                'domain' => 'brand.com',
                'status' => 'available',
                'available' => true,
                'price' => 175000,
                'currency' => 'IDR',
                'raw' => [],
            ]]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        $checkout = app(ManagedDomainCheckoutService::class)->startInitialPurchase(
            store: $newStore,
            domainName: 'brand.com',
            amount: 175000,
            currency: 'IDR',
            contact: [
                'full_name' => 'Shop Owner',
            ],
            documents: [],
        );

        $this->assertNotSame($staleManagedDomain->id, $checkout['managedDomain']->id);
        $this->assertSame($newStore->id, $checkout['managedDomain']->store_id);
        $this->assertDatabaseMissing('managed_domains', [
            'id' => $staleManagedDomain->id,
        ]);
    }

    public function test_search_service_rejects_blank_input(): void
    {
        $this->expectException(ValidationException::class);

        app(ManagedDomainSearchService::class)->search('   ');
    }
}
