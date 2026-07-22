<?php

namespace Tests\Feature;

use App\Filament\Pages\DiscountDetail;
use App\Filament\Pages\DiscountEdit;
use App\Filament\Pages\Discounts;
use App\Models\Discount;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\DiscountSaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class MerchantDiscountSecurityReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_discounts_table_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('warunglain', 'warunglain.localhost');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $ownDiscount = $this->createDiscount($store, [
            'code' => 'OWN10',
        ]);
        $foreignDiscount = $this->createDiscount($otherStore, [
            'code' => 'FOREIGN10',
        ]);

        $component = Livewire::actingAs($admin)
            ->test(Discounts::class)
            ->assertCanSeeTableRecords([$ownDiscount])
            ->assertCanNotSeeTableRecords([$foreignDiscount]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_discounts_page_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $this->createDiscount($store, [
            'code' => 'ACCESS10',
        ]);

        $component = Livewire::actingAs($admin)
            ->test(Discounts::class);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $admin->id)
            ->delete();
        auth()->setUser($admin->fresh());

        $thrown = false;

        try {
            $method = new \ReflectionMethod(Discounts::class, 'discountsTableQuery');
            $method->setAccessible(true);
            $method->invoke($component->instance())->count();
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
    }

    public function test_discount_edit_rechecks_current_store_access_before_saving(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $discount = $this->createDiscount($store, [
            'code' => 'KEEP10',
            'status' => Discount::STATUS_ACTIVE,
        ]);

        $component = Livewire::actingAs($admin)
            ->test(DiscountEdit::class, [
                'discount' => $discount->id,
            ]);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $admin->id)
            ->delete();
        auth()->setUser($admin->fresh());

        $thrown = false;

        try {
            $component
                ->fillForm([
                    'code' => 'CHANGED25',
                    'type' => Discount::TYPE_FIXED,
                    'value' => 25000,
                    'minimum_subtotal' => null,
                    'usage_limit_total' => null,
                    'starts_at' => null,
                    'ends_at' => null,
                ]);

            $component->instance()->save();
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        $this->assertDatabaseHas('discounts', [
            'id' => $discount->id,
            'store_id' => $store->id,
            'code' => 'KEEP10',
            'status' => Discount::STATUS_ACTIVE,
        ]);
        $this->assertDatabaseMissing('discounts', [
            'id' => $discount->id,
            'code' => 'CHANGED25',
        ]);
    }

    public function test_discount_detail_rechecks_current_store_access_before_status_actions(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $discount = $this->createDiscount($store, [
            'code' => 'ACTION10',
            'status' => Discount::STATUS_ACTIVE,
        ]);

        $component = Livewire::actingAs($admin)
            ->test(DiscountDetail::class, [
                'discount' => $discount->id,
            ]);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $admin->id)
            ->delete();
        auth()->setUser($admin->fresh());

        $thrown = false;

        try {
            $method = new \ReflectionMethod(DiscountDetail::class, 'updateStatus');
            $method->setAccessible(true);
            $method->invoke($component->instance(), Discount::STATUS_INACTIVE, __('Discount deactivated.'));
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        $this->assertDatabaseHas('discounts', [
            'id' => $discount->id,
            'status' => Discount::STATUS_ACTIVE,
        ]);
    }

    public function test_discount_save_service_rejects_foreign_discount_records(): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('warunglain', 'warunglain.localhost');
        $foreignDiscount = $this->createDiscount($otherStore, [
            'code' => 'FOREIGN10',
            'status' => Discount::STATUS_ACTIVE,
        ]);

        $thrown = false;

        try {
            app(DiscountSaveService::class)->save($store, [
                'code' => 'STEAL25',
                'type' => Discount::TYPE_FIXED,
                'value' => 25000,
                'minimum_subtotal' => null,
                'usage_limit_total' => null,
                'status' => Discount::STATUS_ACTIVE,
                'starts_at' => null,
                'ends_at' => null,
            ], $foreignDiscount);
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        $this->assertTrue($thrown);
        $this->assertDatabaseHas('discounts', [
            'id' => $foreignDiscount->id,
            'store_id' => $otherStore->id,
            'code' => 'FOREIGN10',
        ]);
        $this->assertDatabaseMissing('discounts', [
            'id' => $foreignDiscount->id,
            'store_id' => $store->id,
            'code' => 'STEAL25',
        ]);
    }

    private function createStore(string $handle, ?string $hostname = null): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => $handle.'@example.test',
            'contact_phone' => '628123456789',
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname ?? $handle.'.localhost',
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        return $store;
    }

    /**
     * @param  list<string>|null  $permissions
     */
    private function createMerchantMembership(Store $store, string $role, ?array $permissions = null): User
    {
        $user = User::factory()->create([
            'email' => $store->handle.'-'.$role.'-discount-security@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => $role,
            'permissions_json' => $role === StoreUser::ROLE_ADMIN ? null : ($permissions ?? []),
        ]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createDiscount(Store $store, array $attributes = []): Discount
    {
        return Discount::query()->create(array_merge([
            'store_id' => $store->id,
            'code' => 'WELCOME10',
            'type' => Discount::TYPE_PERCENT,
            'value' => 10,
            'applies_to' => 'items_subtotal',
            'minimum_subtotal' => null,
            'usage_limit_total' => null,
            'status' => Discount::STATUS_DRAFT,
            'notes' => null,
            'starts_at' => null,
            'ends_at' => null,
        ], $attributes));
    }
}
