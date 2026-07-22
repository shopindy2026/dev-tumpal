<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class TenantDomainResolutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.identity_domain_suffix', 'localhost');
    }

    public function test_hostname_resolves_the_correct_store(): void
    {
        $this->createStore(
            name: 'Tokoku',
            handle: 'tokoku',
            status: 'published',
            hostname: 'tokoku.localhost',
            isPrimary: true,
        );

        $this->createStore(
            name: 'Other Store',
            handle: 'other-store',
            status: 'published',
            hostname: 'other-store.localhost',
            isPrimary: true,
        );

        $response = $this->get('http://tokoku.localhost/');

        $response
            ->assertOk()
            ->assertSee('Tokoku')
            ->assertDontSee('Other Store');
    }

    public function test_coming_soon_page_is_shown_for_coming_soon_store(): void
    {
        $this->createStore(
            name: 'Tokoku',
            handle: 'tokoku',
            status: 'coming_soon',
            hostname: 'tokoku.localhost',
            isPrimary: true,
        );

        $response = $this->get('http://tokoku.localhost/');

        $response
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'StorefrontStatus')
                ->where('store.name', 'Tokoku')
                ->where('storefrontStatus.title', 'Tokoku is coming soon')
                ->where('storefrontStatus.message', 'We are getting everything ready for launch. Check back soon.'));
    }

    public function test_published_storefront_homepage_is_shown_for_published_store(): void
    {
        $this->createStore(
            name: 'Tokoku',
            handle: 'tokoku',
            status: 'published',
            hostname: 'tokoku.localhost',
            isPrimary: true,
        );

        $response = $this->get('http://tokoku.localhost/');

        $response
            ->assertOk()
            ->assertSee('Tokoku')
            ->assertSee('Storefront')
            ->assertSee('Cart')
            ->assertDontSee('Storefront published placeholder page.');
    }

    public function test_unavailable_page_is_shown_for_suspended_store(): void
    {
        $this->createStore(
            name: 'Tokoku',
            handle: 'tokoku',
            status: 'suspended',
            hostname: 'tokoku.localhost',
            isPrimary: true,
        );

        $response = $this->get('http://tokoku.localhost/');

        $response
            ->assertOk()
            ->assertSee('Store Unavailable')
            ->assertSee('This storefront is currently unavailable.');
    }

    public function test_non_primary_domain_redirects_to_active_primary_with_301_preserving_query(): void
    {
        $store = $this->createStore(
            name: 'Tokoku',
            handle: 'tokoku',
            status: 'published',
            hostname: 'tokoku.localhost',
            isPrimary: true,
        );

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku-alias.localhost',
            'type' => 'custom',
            'is_primary' => false,
            'status' => 'active',
            'is_apex' => false,
        ]);

        $response = $this->get('http://tokoku-alias.localhost/?ref=test');

        $response->assertStatus(301);
        $response->assertRedirect('http://tokoku.localhost/?ref=test');
    }

    public function test_pending_ssl_custom_domain_is_served_without_redirecting_to_identity_primary(): void
    {
        $store = $this->createStore(
            name: 'Tokoku',
            handle: 'tokoku',
            status: 'published',
            hostname: 'tokoku.localhost',
            isPrimary: true,
        );

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        $response = $this->get('http://brand.com/');

        $response
            ->assertOk()
            ->assertSee('Tokoku');
    }

    public function test_www_host_resolves_through_pending_apex_custom_domain_during_verification(): void
    {
        $store = $this->createStore(
            name: 'Tokoku',
            handle: 'tokoku',
            status: 'published',
            hostname: 'tokoku.localhost',
            isPrimary: true,
        );

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        $response = $this->get('http://www.brand.com/');

        $response
            ->assertOk()
            ->assertSee('Tokoku');
    }

    public function test_non_primary_domain_redirect_uses_forwarded_https_scheme_from_trusted_proxy(): void
    {
        $store = $this->createStore(
            name: 'Tokoku',
            handle: 'tokoku',
            status: 'published',
            hostname: 'tokoku.localhost',
            isPrimary: true,
        );

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku-alias.localhost',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $response = $this
            ->withServerVariables([
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'tokoku-alias.localhost',
                'HTTP_X_FORWARDED_PORT' => '443',
            ])
            ->get('http://tokoku-alias.localhost/?ref=test');

        $response->assertStatus(301);
        $response->assertRedirect('https://tokoku.localhost/?ref=test');
    }

    public function test_non_primary_domain_ignores_forwarded_scheme_from_untrusted_client(): void
    {
        $store = $this->createStore(
            name: 'Tokoku',
            handle: 'tokoku',
            status: 'published',
            hostname: 'tokoku.localhost',
            isPrimary: true,
        );

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku-alias.localhost',
            'type' => 'custom',
            'is_primary' => false,
            'status' => 'active',
            'is_apex' => false,
        ]);

        $response = $this
            ->withServerVariables([
                'REMOTE_ADDR' => '203.0.113.10',
                'HTTP_X_FORWARDED_PROTO' => 'https',
                'HTTP_X_FORWARDED_HOST' => 'attacker.example',
                'HTTP_X_FORWARDED_PORT' => '443',
            ])
            ->get('http://tokoku-alias.localhost/?ref=test');

        $response->assertStatus(301);
        $response->assertRedirect('http://tokoku.localhost/?ref=test');
    }

    public function test_unknown_storefront_hostname_returns_404(): void
    {
        config()->set('app.identity_domain_suffix', 'shopindy.test');

        $response = $this->get('http://unknown-shop.shopindy.test/');

        $response->assertNotFound();
    }

    public function test_admin_route_still_works_on_main_host(): void
    {
        $response = $this->get('http://localhost/admin');

        $response->assertRedirect('http://localhost/merchant/login');
        $this->get('http://localhost/admin/login')->assertNotFound();
    }

    private function createStore(
        string $name,
        string $handle,
        string $status,
        string $hostname,
        bool $isPrimary,
    ): Store {
        $store = Store::query()->create([
            'name' => $name,
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => $status,
            'contact_email' => null,
            'contact_phone' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => 'identity',
            'is_primary' => $isPrimary,
            'status' => 'active',
            'is_apex' => false,
        ]);

        return $store;
    }
}
