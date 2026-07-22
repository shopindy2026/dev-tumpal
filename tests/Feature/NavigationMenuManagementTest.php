<?php

namespace Tests\Feature;

use App\Filament\Pages\Navigation as NavigationPage;
use App\Filament\Pages\NavigationEdit;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreDomain;
use App\Models\StoreMenu;
use App\Models\StorePage;
use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class NavigationMenuManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_navigation_overview_page_shows_main_and_footer_menus_and_bootstraps_defaults(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->get('/admin/navigation');

        $response
            ->assertOk()
            ->assertSee(__('merchant.pages.navigation.title'))
            ->assertSee(__('merchant.pages.navigation.subheading'))
            ->assertSee('merchant-admin-page-tabs', false)
            ->assertSee(__('Main menu'))
            ->assertSee(__('Footer menu'))
            ->assertSee(__('Used in your storefront header navigation.'))
            ->assertSee(__('Used in your storefront footer links.'));

        $this->assertDatabaseHas('menus', [
            'store_id' => $store->id,
            'key' => 'main',
        ]);

        $this->assertDatabaseHas('menus', [
            'store_id' => $store->id,
            'key' => 'footer',
        ]);

        $this->assertDatabaseHas('store_pages', [
            'store_id' => $store->id,
            'type' => 'shipping',
            'title' => 'Shipping Policy',
        ]);
    }

    public function test_navigation_edit_pages_render_for_main_and_footer_and_reject_invalid_key(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->get('/admin/navigation/main')
            ->assertOk()
            ->assertSee(__('merchant.pages.navigation.edit_main_title'))
            ->assertSee('merchant-admin-page-tabs', false)
            ->assertSee(__('Manage the links shown in this menu.'))
            ->assertSee(__('Add menu item'))
            ->assertSee(__('Save changes'));

        $this->actingAs($user)
            ->get('/admin/navigation/footer')
            ->assertOk()
            ->assertSee(__('merchant.pages.navigation.edit_footer_title'))
            ->assertSee(__('Add menu item'));

        $this->actingAs($user)
            ->get('/admin/navigation/invalid')
            ->assertNotFound();
    }

    public function test_navigation_overview_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'otherstore');

        $this->actingAs($user);

        $component = Livewire::test(NavigationPage::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_navigation_edit_route_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        $component = Livewire::test(NavigationEdit::class, ['menu' => 'main']);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('menuKey', 'footer');
    }

    public function test_navigation_overview_rechecks_current_store_access_between_livewire_requests(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        $component = Livewire::test(NavigationPage::class);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->delete();
        auth()->setUser($user->fresh());

        $this->expectException(NotFoundHttpException::class);

        $method = new ReflectionMethod(NavigationPage::class, 'getViewData');
        $method->setAccessible(true);
        $method->invoke($component->instance());
    }

    public function test_navigation_edit_rechecks_current_store_access_before_exposing_menu_data(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        $component = Livewire::test(NavigationEdit::class, ['menu' => 'main']);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->delete();
        auth()->setUser($user->fresh());

        $this->expectException(NotFoundHttpException::class);

        $method = new ReflectionMethod(NavigationEdit::class, 'getViewData');
        $method->setAccessible(true);
        $method->invoke($component->instance());
    }

    public function test_store_admin_can_save_menu_items_with_all_supported_link_types(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = $this->createProduct($store, 'Lip Serum', 'active');
        $collection = $this->createCollection($store, 'Summer Sale', 'active');

        $this->actingAs($user)->get('/admin/navigation/main')->assertOk();
        $policyPage = StorePage::query()
            ->where('store_id', $store->id)
            ->where('type', 'shipping')
            ->firstOrFail();

        $response = $this->actingAs($user)->put('/admin/navigation/main', [
            'items' => [
                ['id' => null, 'label' => 'Home', 'link_type' => 'home', 'link_ref_id' => null, 'url' => null, 'position' => 0],
                ['id' => null, 'label' => 'Summer', 'link_type' => 'collection', 'link_ref_id' => $collection->id, 'url' => null, 'position' => 1],
                ['id' => null, 'label' => 'Lip Serum', 'link_type' => 'product', 'link_ref_id' => $product->id, 'url' => null, 'position' => 2],
                ['id' => null, 'label' => 'Shipping Policy', 'link_type' => 'page', 'link_ref_id' => $policyPage->id, 'url' => null, 'position' => 3],
                ['id' => null, 'label' => 'Contact', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => '/contact', 'position' => 4],
            ],
        ]);

        $response
            ->assertRedirect('/admin/navigation/main')
            ->assertSessionHas('status', __('Menu updated'));

        $mainMenu = StoreMenu::query()->where('store_id', $store->id)->where('key', 'main')->firstOrFail();

        $this->assertDatabaseHas('menu_items', [
            'menu_id' => $mainMenu->id,
            'position' => 0,
            'label' => 'Home',
            'link_type' => 'home',
            'link_ref_id' => null,
            'url' => null,
        ]);

        $this->assertDatabaseHas('menu_items', [
            'menu_id' => $mainMenu->id,
            'position' => 1,
            'label' => 'Summer',
            'link_type' => 'collection',
            'link_ref_id' => $collection->id,
        ]);

        $this->assertDatabaseHas('menu_items', [
            'menu_id' => $mainMenu->id,
            'position' => 2,
            'label' => 'Lip Serum',
            'link_type' => 'product',
            'link_ref_id' => $product->id,
        ]);

        $this->assertDatabaseHas('menu_items', [
            'menu_id' => $mainMenu->id,
            'position' => 3,
            'label' => 'Shipping Policy',
            'link_type' => 'page',
            'link_ref_id' => $policyPage->id,
        ]);

        $this->assertDatabaseHas('menu_items', [
            'menu_id' => $mainMenu->id,
            'position' => 4,
            'label' => 'Contact',
            'link_type' => 'custom_url',
            'url' => '/contact',
        ]);
    }

    public function test_update_can_edit_remove_and_reorder_menu_items(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = $this->createProduct($store, 'Lip Serum', 'active');

        $this->actingAs($user)->put('/admin/navigation/main', [
            'items' => [
                ['id' => null, 'label' => 'Home', 'link_type' => 'home', 'link_ref_id' => null, 'url' => null, 'position' => 0],
                ['id' => null, 'label' => 'Catalog', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => '/catalog', 'position' => 1],
                ['id' => null, 'label' => 'Featured', 'link_type' => 'product', 'link_ref_id' => $product->id, 'url' => null, 'position' => 2],
            ],
        ])->assertRedirect('/admin/navigation/main');

        $response = $this->actingAs($user)->put('/admin/navigation/main', [
            'items' => [
                ['id' => null, 'label' => 'Featured Product', 'link_type' => 'product', 'link_ref_id' => $product->id, 'url' => null, 'position' => 0],
                ['id' => null, 'label' => 'Home', 'link_type' => 'home', 'link_ref_id' => null, 'url' => null, 'position' => 1],
            ],
        ]);

        $response->assertRedirect('/admin/navigation/main');

        $mainMenu = StoreMenu::query()->where('store_id', $store->id)->where('key', 'main')->firstOrFail();

        $labels = $mainMenu->items()->orderBy('position')->pluck('label')->all();

        self::assertSame(['Featured Product', 'Home'], $labels);

        $this->assertDatabaseMissing('menu_items', [
            'menu_id' => $mainMenu->id,
            'label' => 'Catalog',
        ]);
    }

    public function test_foreign_store_targets_are_rejected(): void
    {
        $owner = User::factory()->create();
        $ownerStore = $this->createStoreForUser($owner, 'tokoku');

        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'otherstore');

        $foreignProduct = $this->createProduct($otherStore, 'Foreign Product', 'active');
        $foreignCollection = $this->createCollection($otherStore, 'Foreign Collection', 'active');

        $this->actingAs($otherUser)->get('/admin/navigation/main')->assertOk();
        $foreignPage = StorePage::query()
            ->where('store_id', $otherStore->id)
            ->where('type', 'privacy')
            ->firstOrFail();

        $response = $this->actingAs($owner)
            ->from('/admin/navigation/main')
            ->put('/admin/navigation/main', [
                'items' => [
                    ['id' => null, 'label' => 'Foreign Product', 'link_type' => 'product', 'link_ref_id' => $foreignProduct->id, 'url' => null, 'position' => 0],
                    ['id' => null, 'label' => 'Foreign Collection', 'link_type' => 'collection', 'link_ref_id' => $foreignCollection->id, 'url' => null, 'position' => 1],
                    ['id' => null, 'label' => 'Foreign Page', 'link_type' => 'page', 'link_ref_id' => $foreignPage->id, 'url' => null, 'position' => 2],
                ],
            ]);

        $response
            ->assertRedirect('/admin/navigation/main')
            ->assertSessionHasErrors('items');

        $mainMenu = StoreMenu::query()->where('store_id', $ownerStore->id)->where('key', 'main')->firstOrFail();
        $this->assertDatabaseCount('menu_items', 0);

        $this->assertDatabaseHas('menus', [
            'id' => $mainMenu->id,
            'store_id' => $ownerStore->id,
            'key' => 'main',
        ]);
    }

    public function test_validation_errors_for_missing_label_missing_target_and_invalid_custom_url(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)
            ->from('/admin/navigation/main')
            ->put('/admin/navigation/main', [
                'items' => [
                    [
                        'id' => null,
                        'label' => '',
                        'link_type' => 'custom_url',
                        'link_ref_id' => null,
                        'url' => 'contact',
                        'position' => 0,
                    ],
                    [
                        'id' => null,
                        'label' => 'Needs Product',
                        'link_type' => 'product',
                        'link_ref_id' => null,
                        'url' => null,
                        'position' => 1,
                    ],
                ],
            ]);

        $response->assertRedirect('/admin/navigation/main');
        $response->assertSessionHasErrors([
            'items.0.label',
            'items.0.url',
            'items.1.link_ref_id',
        ]);
    }

    public function test_custom_url_validation_rejects_executable_protocol_relative_and_non_http_urls(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)
            ->from('/admin/navigation/main')
            ->put('/admin/navigation/main', [
                'items' => [
                    ['id' => null, 'label' => 'Protocol Relative', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => '//evil.example', 'position' => 0],
                    ['id' => null, 'label' => 'FTP', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => 'ftp://example.com/file', 'position' => 1],
                    ['id' => null, 'label' => 'Script', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => 'javascript://alert(1)', 'position' => 2],
                    ['id' => null, 'label' => 'Data', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => 'data:text/html,<script>alert(1)</script>', 'position' => 3],
                ],
            ]);

        $response
            ->assertRedirect('/admin/navigation/main')
            ->assertSessionHasErrors([
                'items.0.url',
                'items.1.url',
                'items.2.url',
                'items.3.url',
            ]);
    }

    public function test_custom_url_validation_allows_safe_anchor_relative_and_http_urls(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)
            ->put('/admin/navigation/footer', [
                'items' => [
                    ['id' => null, 'label' => 'Anchor', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => '#shipping', 'position' => 0],
                    ['id' => null, 'label' => 'Relative', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => '/collections', 'position' => 1],
                    ['id' => null, 'label' => 'HTTPS', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => 'https://example.com/page', 'position' => 2],
                    ['id' => null, 'label' => 'HTTP', 'link_type' => 'custom_url', 'link_ref_id' => null, 'url' => 'http://example.com/page', 'position' => 3],
                ],
            ]);

        $response->assertRedirect('/admin/navigation/footer');

        $footerMenu = StoreMenu::query()
            ->where('store_id', $store->id)
            ->where('key', 'footer')
            ->firstOrFail();

        self::assertSame(
            ['#shipping', '/collections', 'https://example.com/page', 'http://example.com/page'],
            $footerMenu->items()->orderBy('position')->pluck('url')->all(),
        );
    }

    public function test_hidden_form_targets_must_match_navigation_editor_available_targets(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $archivedProduct = $this->createProduct($store, 'Archived Product', 'archived');

        $this->actingAs($user)->get('/admin/navigation/main')->assertOk();
        $disabledPage = StorePage::query()
            ->where('store_id', $store->id)
            ->where('type', 'privacy')
            ->firstOrFail();
        $disabledPage->update(['is_enabled' => false]);

        $response = $this->actingAs($user)
            ->from('/admin/navigation/main')
            ->put('/admin/navigation/main', [
                'items' => [
                    ['id' => null, 'label' => 'Archived Product', 'link_type' => 'product', 'link_ref_id' => $archivedProduct->id, 'url' => null, 'position' => 0],
                    ['id' => null, 'label' => 'Disabled Page', 'link_type' => 'page', 'link_ref_id' => $disabledPage->id, 'url' => null, 'position' => 1],
                ],
            ]);

        $response
            ->assertRedirect('/admin/navigation/main')
            ->assertSessionHasErrors('items');
    }

    private function createStoreForUser(User $user, string $handle): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
            'contact_email' => null,
            'contact_phone' => null,
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $handle.'.localhost',
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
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

    private function createProduct(Store $store, string $title, string $status): Product
    {
        return Product::query()->create([
            'store_id' => $store->id,
            'status' => $status,
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::random(5),
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 120000,
            'compare_at_price_amount' => null,
            'weight_grams' => 150,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);
    }

    private function createCollection(Store $store, string $name, string $status): StoreCollection
    {
        return StoreCollection::query()->create([
            'store_id' => $store->id,
            'status' => $status,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(4),
            'description' => null,
            'image_url' => null,
            'manual_sort' => true,
            'rules_json' => null,
        ]);
    }
}
