<?php

namespace Tests\Feature;

use App\Models\ManagedDomain;
use App\Models\Store;
use App\Models\StoreDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaddyTlsDomainAskEndpointTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.url', 'http://app-staging.shopindy.id');
        config()->set('app.identity_domain_suffix', 'app-staging.shopindy.id');
        config()->set('services.caddy.ask_token', 'caddy-ask-token');
    }

    public function test_it_allows_an_external_custom_domain_that_is_waiting_for_ssl(): void
    {
        $store = Store::factory()->create();

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'hexaindonesia.id',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        $this->get('http://app-staging.shopindy.id/internal/domains/tls-allowed?domain=hexaindonesia.id&token=caddy-ask-token')
            ->assertOk();
    }

    public function test_it_allows_the_www_alias_for_an_eligible_apex_custom_domain(): void
    {
        $store = Store::factory()->create();

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'hexaindonesia.id',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        $this->get('http://app-staging.shopindy.id/internal/domains/tls-allowed?domain=www.hexaindonesia.id&token=caddy-ask-token')
            ->assertOk();
    }

    public function test_it_allows_an_active_identity_storefront_domain(): void
    {
        $store = Store::factory()->create();

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'testing.app-staging.shopindy.id',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $this->get('http://app-staging.shopindy.id/internal/domains/tls-allowed?domain=testing.app-staging.shopindy.id&token=caddy-ask-token')
            ->assertOk();
    }

    public function test_it_allows_the_internal_loopback_host_for_the_caddy_ask_flow(): void
    {
        $store = Store::factory()->create();

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'testing.app-staging.shopindy.id',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $this->get('http://127.0.0.1/internal/domains/tls-allowed?domain=testing.app-staging.shopindy.id&token=caddy-ask-token')
            ->assertOk();
    }

    public function test_it_rejects_requests_with_an_invalid_token(): void
    {
        $store = Store::factory()->create();

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'hexaindonesia.id',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        $this->get('http://app-staging.shopindy.id/internal/domains/tls-allowed?domain=hexaindonesia.id&token=wrong-token')
            ->assertForbidden();
    }

    public function test_it_rejects_unknown_or_ineligible_domains(): void
    {
        $store = Store::factory()->create();
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'managed-brand.test',
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'testing.app-staging.shopindy.id',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'managed-brand.test',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => $managedDomain->id,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        $this->get('http://app-staging.shopindy.id/internal/domains/tls-allowed?domain=not-real-example.test&token=caddy-ask-token')
            ->assertForbidden();

        $this->get('http://app-staging.shopindy.id/internal/domains/tls-allowed?domain=managed-brand.test&token=caddy-ask-token')
            ->assertForbidden();
    }

    public function test_it_rejects_identity_domains_outside_the_configured_identity_suffix(): void
    {
        $store = Store::factory()->create();

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'testing.not-shopindy.test',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $this->get('http://app-staging.shopindy.id/internal/domains/tls-allowed?domain=testing.not-shopindy.test&token=caddy-ask-token')
            ->assertForbidden();
    }

    public function test_it_rate_limits_the_ask_endpoint(): void
    {
        $store = Store::factory()->create();

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'testing.app-staging.shopindy.id',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        for ($attempt = 0; $attempt < 120; $attempt++) {
            $this->get('http://app-staging.shopindy.id/internal/domains/tls-allowed?domain=testing.app-staging.shopindy.id&token=caddy-ask-token')
                ->assertOk();
        }

        $this->get('http://app-staging.shopindy.id/internal/domains/tls-allowed?domain=testing.app-staging.shopindy.id&token=caddy-ask-token')
            ->assertStatus(429);
    }

    public function test_it_is_not_available_on_tenant_hosts(): void
    {
        $store = Store::factory()->create();

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'testing.app-staging.shopindy.id',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $this->get('http://testing.app-staging.shopindy.id/internal/domains/tls-allowed?domain=hexaindonesia.id&token=caddy-ask-token')
            ->assertNotFound();
    }
}
