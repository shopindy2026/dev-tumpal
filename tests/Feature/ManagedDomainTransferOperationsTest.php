<?php

namespace Tests\Feature;

use App\Models\ManagedDomain;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagedDomainTransferOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_managed_domain_model_does_not_expose_transfer_lock_as_runtime_state_anymore(): void
    {
        $managedDomain = ManagedDomain::factory()->make();

        $this->assertFalse(in_array('transfer_lock_enabled', $managedDomain->getFillable(), true));
        $this->assertArrayNotHasKey('transfer_lock_enabled', $managedDomain->getCasts());
        $this->assertFalse(method_exists(ManagedDomain::class, 'transferRequests'));
    }

    public function test_managed_domain_detail_page_does_not_surface_transfer_actions_for_managed_domains(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-managed-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/managed/'.$managedDomain->id)
            ->assertOk()
            ->assertSee('Registrar details')
            ->assertDontSee('Request transfer-out')
            ->assertDontSee('Reveal EPP code')
            ->assertDontSee('Lock transfer')
            ->assertDontSee('Unlock transfer lock');
    }

    private function createStoreForUser(User $user, string $handle): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
            'contact_email' => 'merchant@'.$handle.'.test',
            'contact_phone' => null,
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $handle.'.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        return $store;
    }
}
