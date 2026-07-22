<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthDomainSplitCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_and_platform_login_surfaces_are_central_only(): void
    {
        $this->createPublishedStore(handle: 'storea', hostname: 'storea.localhost');

        $this->get('http://localhost/merchant/login')->assertOk();
        $this->get('http://localhost/platform/login')->assertOk();

        $this->get('http://storea.localhost/merchant/login')->assertNotFound();
        $this->get('http://storea.localhost/platform/login')->assertNotFound();
        $this->get('http://storea.localhost/admin/login')->assertNotFound();
    }

    public function test_non_tenant_local_central_aliases_can_still_serve_central_auth_routes(): void
    {
        $this->createPublishedStore(handle: 'storea', hostname: 'storea.localhost');

        $this->get('http://shopindy.localhost/merchant/login')->assertOk();
        $this->get('http://shopindy.localhost/platform/login')->assertOk();

        $this->get('http://storea.localhost/merchant/login')->assertNotFound();
        $this->get('http://storea.localhost/platform/login')->assertNotFound();
    }

    public function test_customer_auth_surfaces_remain_tenant_only(): void
    {
        $this->createPublishedStore(handle: 'storea', hostname: 'storea.localhost');

        $this->get('http://storea.localhost/account/login')->assertOk();
        $this->get('http://localhost/account/login')->assertNotFound();
    }

    public function test_authorized_merchant_can_authenticate_centrally_and_reach_admin(): void
    {
        $merchant = User::factory()->create([
            'email' => 'merchant@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        $this->createStoreForUser($merchant, handle: 'tokoku', hostname: 'tokoku.localhost');

        $this->post('http://localhost/merchant/login', [
            'email' => 'merchant@example.test',
            'password' => 'secret1234',
        ])->assertRedirect('/admin/onboarding');

        $this->assertAuthenticatedAs($merchant);

        $this->actingAs($merchant)
            ->get('http://localhost/admin/onboarding')
            ->assertOk();
    }

    public function test_merchant_from_store_b_cannot_authenticate_through_store_a_host_because_surface_is_absent(): void
    {
        $this->createPublishedStore(handle: 'storea', hostname: 'storea.localhost');

        $merchant = User::factory()->create([
            'email' => 'merchant-b@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        $this->createStoreForUser($merchant, handle: 'storeb', hostname: 'storeb.localhost');

        $this->post('http://storea.localhost/merchant/login', [
            'email' => 'merchant-b@example.test',
            'password' => 'secret1234',
        ])->assertNotFound();

        $this->assertGuest();
    }

    public function test_platform_routes_remain_central_only(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $this->createPublishedStore(handle: 'storea', hostname: 'storea.localhost');

        $this->actingAs($platformAdmin)
            ->get('http://localhost/platform/payout-requests')
            ->assertOk();

        $this->actingAs($platformAdmin)
            ->get('http://storea.localhost/platform/payout-requests')
            ->assertNotFound();
    }

    public function test_storefront_host_resolution_and_primary_domain_redirect_still_work(): void
    {
        $store = $this->createPublishedStore(handle: 'tokoku', hostname: 'tokoku.localhost');

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'alias-tokoku.localhost',
            'type' => 'custom',
            'is_primary' => false,
            'status' => 'active',
            'is_apex' => false,
        ]);

        $this->get('http://tokoku.localhost/')
            ->assertOk()
            ->assertSee('Tokoku');

        $this->get('http://alias-tokoku.localhost/?ref=test')
            ->assertStatus(301)
            ->assertRedirect('http://tokoku.localhost/?ref=test');
    }

    private function createPublishedStore(string $handle, string $hostname): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => null,
            'contact_phone' => null,
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        return $store;
    }

    private function createStoreForUser(User $user, string $handle, string $hostname): Store
    {
        $store = $this->createPublishedStore($handle, $hostname);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        return $store;
    }
}
