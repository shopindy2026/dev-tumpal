<?php

namespace Tests\Feature;

use App\Filament\Pages\CollectionCreate;
use App\Filament\Pages\CollectionEdit;
use App\Filament\Pages\Collections;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\CollectionSaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class CollectionManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_collections_index_page_is_available_for_store_admin(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $collection = StoreCollection::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'name' => 'Summer Picks',
            'slug' => 'summer-picks',
            'description' => null,
            'image_url' => null,
            'manual_sort' => true,
            'rules_json' => null,
        ]);

        $response = $this->actingAs($user)->get('/admin/collections');

        $response
            ->assertOk()
            ->assertSee('Koleksi')
            ->assertSee('Kelompokkan produk untuk etalase dan bagian homepage.')
            ->assertSee('Buat koleksi')
            ->assertDontSee('Search by collection name')
            ->assertDontSee('Search collections quickly and jump into edit mode without leaving the merchant catalog workflow.');

        $this->actingAs($user);

        Livewire::test(Collections::class)
            ->assertCanSeeTableRecords([$collection])
            ->searchTable('Summer')
            ->assertCanSeeTableRecords([$collection]);
    }

    public function test_collections_create_page_renders_in_debug_mode_without_multiple_root_exception(): void
    {
        config(['app.debug' => true]);
        $this->withoutExceptionHandling();

        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->get('/admin/collections/create')
            ->assertOk()
            ->assertSee('Buat koleksi')
            ->assertSee('Kembali ke koleksi')
            ->assertSee('Info dasar')
            ->assertSee('Gambar koleksi')
            ->assertSee('Gambar')
            ->assertSee('Produk')
            ->assertSee('Publikasi')
            ->assertSee('Dipublikasikan')
            ->assertSee('Simpan')
            ->assertDontSee('collection-form', false)
            ->assertDontSee('Save draft')
            ->assertDontSee('Save active')
            ->assertDontSee('Status')
            ->assertDontSee('Current image')
            ->assertDontSee('Image URL');
    }

    public function test_collections_edit_page_renders_for_owned_collection_and_blocks_cross_store_access(): void
    {
        $owner = User::factory()->create();
        $ownerStore = $this->createStoreForUser($owner, 'tokoku');

        $collection = StoreCollection::query()->create([
            'store_id' => $ownerStore->id,
            'status' => 'draft',
            'name' => 'Featured',
            'slug' => 'featured',
            'description' => null,
            'image_url' => null,
            'manual_sort' => true,
            'rules_json' => null,
        ]);

        $this->actingAs($owner)
            ->get("/admin/collections/{$collection->id}/edit")
            ->assertOk()
            ->assertSee('Edit koleksi');

        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'otherstore');

        $foreignCollection = StoreCollection::query()->create([
            'store_id' => $otherStore->id,
            'status' => 'draft',
            'name' => 'Foreign',
            'slug' => 'foreign',
            'description' => null,
            'image_url' => null,
            'manual_sort' => true,
            'rules_json' => null,
        ]);

        $this->actingAs($owner)
            ->get("/admin/collections/{$foreignCollection->id}/edit")
            ->assertNotFound();
    }

    public function test_collections_table_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'otherstore');

        $this->actingAs($user);

        $component = Livewire::test(Collections::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_collection_edit_record_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $collection = $this->createCollection($store, 'Owned Collection');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'otherstore');
        $foreignCollection = $this->createCollection($otherStore, 'Foreign Collection');

        $this->actingAs($user);

        $component = Livewire::test(CollectionEdit::class, ['collection' => $collection->id]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('collectionId', $foreignCollection->id);
    }

    public function test_collections_page_rechecks_current_store_access_between_livewire_requests(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->createCollection($store, 'Stale Membership Collection');

        $this->actingAs($user);

        $component = Livewire::test(Collections::class);
        $queryMethod = new \ReflectionMethod(Collections::class, 'collectionsTableQuery');
        $queryMethod->setAccessible(true);

        self::assertSame(1, $queryMethod->invoke($component->instance())->count());

        $this->removeStoreMembership($store, $user);

        $this->expectException(NotFoundHttpException::class);

        $queryMethod->invoke($component->instance())->count();
    }

    public function test_collection_create_rechecks_current_store_access_before_saving(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        $component = Livewire::test(CollectionCreate::class);

        $this->removeStoreMembership($store, $user);

        $component
            ->fillForm([
                'name' => 'Stale Create Collection',
                'description' => null,
                'is_published' => true,
                'selected_products' => [],
            ])
            ->call('save')
            ->assertStatus(404);

        $this->assertDatabaseMissing('collections', [
            'store_id' => $store->id,
            'name' => 'Stale Create Collection',
        ]);
    }

    public function test_collection_edit_rechecks_current_store_access_before_saving(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $collection = $this->createCollection($store, 'Editable Collection');

        $this->actingAs($user);

        $component = Livewire::test(CollectionEdit::class, ['collection' => $collection->id]);

        $this->removeStoreMembership($store, $user);

        $component
            ->fillForm([
                'name' => 'Tampered Collection',
                'description' => null,
                'is_published' => true,
                'selected_products' => [],
            ])
            ->call('save')
            ->assertStatus(404);

        $this->assertDatabaseHas('collections', [
            'id' => $collection->id,
            'name' => 'Editable Collection',
        ]);
    }

    public function test_collection_save_service_rejects_foreign_collection_target(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'otherstore');
        $foreignCollection = $this->createCollection($otherStore, 'Foreign Service Target');

        $this->assertNotFoundThrown(
            fn (): StoreCollection => app(CollectionSaveService::class)->save($store, [
                'name' => 'Hijacked Collection',
                'status' => 'active',
                'selected_product_ids' => [],
            ], $foreignCollection),
        );

        $this->assertDatabaseHas('collections', [
            'id' => $foreignCollection->id,
            'store_id' => $otherStore->id,
            'name' => 'Foreign Service Target',
        ]);
    }

    public function test_store_admin_can_create_collection_with_manual_product_selection_and_order(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $disk = (string) config('media.disk', 'public');
        Storage::fake($disk);

        $productA = $this->createProduct($store, 'Product A', 'draft');
        $productB = $this->createProduct($store, 'Product B', 'active');

        $response = $this->actingAs($user)->post('/admin/collections', [
            'name' => 'Homepage Featured',
            'description' => 'Top products this week',
            'image_file' => UploadedFile::fake()->image('homepage-featured.jpg'),
            'status' => 'active',
            'selected_product_ids' => [$productB->id, $productA->id],
        ]);

        $collection = StoreCollection::query()->where('store_id', $store->id)->first();

        self::assertNotNull($collection);
        $response->assertRedirect("/admin/collections/{$collection->id}/edit");

        $this->assertDatabaseHas('collections', [
            'id' => $collection->id,
            'store_id' => $store->id,
            'status' => 'active',
            'name' => 'Homepage Featured',
            'slug' => 'homepage-featured',
            'manual_sort' => true,
            'rules_json' => null,
        ]);
        self::assertNotNull($collection->getRawOriginal('image_url'));
        $storedPath = (string) $collection->getRawOriginal('image_url');
        self::assertStringStartsWith("s/{$store->id}/collections/{$collection->id}/image/", $storedPath);
        Storage::disk($disk)->assertExists($storedPath);

        $this->assertDatabaseHas('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $productB->id,
            'position' => 0,
        ]);

        $this->assertDatabaseHas('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $productA->id,
            'position' => 1,
        ]);
    }

    public function test_collection_svg_image_upload_rejects_active_content(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $disk = (string) config('media.disk', 'public');
        Storage::fake($disk);

        $this->actingAs($user)
            ->from('/admin/collections/create')
            ->post('/admin/collections', [
                'name' => 'Unsafe Collection',
                'description' => 'Should not persist active SVG.',
                'image_file' => UploadedFile::fake()
                    ->createWithContent(
                        'collection.svg',
                        '<svg xmlns="http://www.w3.org/2000/svg"><a href="javascript:alert(1)"><rect width="120" height="120"/></a></svg>'
                    )
                    ->mimeType('image/svg+xml'),
                'status' => 'active',
                'selected_product_ids' => [],
            ])
            ->assertRedirect('/admin/collections/create')
            ->assertSessionHasErrors('image_file');

        $this->assertDatabaseMissing('collections', [
            'store_id' => $store->id,
            'name' => 'Unsafe Collection',
        ]);
        self::assertSame([], Storage::disk($disk)->allFiles("s/{$store->id}/collections"));
    }

    public function test_filament_collection_create_page_can_save_manual_product_selection_and_order(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $disk = (string) config('media.disk', 'public');
        Storage::fake($disk);

        $productA = $this->createProduct($store, 'Product A', 'draft');
        $productB = $this->createProduct($store, 'Product B', 'active');

        $this->actingAs($user);

        Livewire::test(CollectionCreate::class)
            ->fillForm([
                'name' => 'Homepage Featured',
                'description' => 'Top products this week',
                'image_file' => UploadedFile::fake()->image('homepage-featured.jpg'),
                'is_published' => true,
                'selected_products' => [
                    ['product_id' => $productB->id],
                    ['product_id' => $productA->id],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/collections/1/edit');

        $this->assertDatabaseHas('collections', [
            'store_id' => $store->id,
            'status' => 'active',
            'name' => 'Homepage Featured',
        ]);

        $collection = StoreCollection::query()->where('store_id', $store->id)->firstOrFail();
        self::assertNotNull($collection->getRawOriginal('image_url'));
        $storedPath = (string) $collection->getRawOriginal('image_url');
        self::assertStringStartsWith("s/{$store->id}/collections/{$collection->id}/image/", $storedPath);
        Storage::disk($disk)->assertExists($storedPath);

        $this->assertDatabaseHas('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $productB->id,
            'position' => 0,
        ]);
        $this->assertDatabaseHas('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $productA->id,
            'position' => 1,
        ]);
    }

    public function test_duplicate_selected_products_are_deduplicated_server_side(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = $this->createProduct($store, 'Single Product', 'active');

        $response = $this->actingAs($user)->post('/admin/collections', [
            'name' => 'Deduped Collection',
            'status' => 'draft',
            'selected_product_ids' => [$product->id, $product->id, $product->id],
        ]);

        $collection = StoreCollection::query()->where('store_id', $store->id)->first();

        self::assertNotNull($collection);
        $response->assertRedirect("/admin/collections/{$collection->id}/edit");

        $this->assertDatabaseCount('collection_products', 1);
        $this->assertDatabaseHas('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $product->id,
            'position' => 0,
        ]);
    }

    public function test_empty_rich_text_collection_description_is_stored_as_null(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->post('/admin/collections', [
            'name' => 'Empty Description',
            'description' => '<p></p>',
            'status' => 'draft',
            'selected_product_ids' => [],
        ]);

        $collection = StoreCollection::query()->where('store_id', $store->id)->first();

        self::assertNotNull($collection);
        $response->assertRedirect("/admin/collections/{$collection->id}/edit");

        $this->assertDatabaseHas('collections', [
            'id' => $collection->id,
            'description' => null,
        ]);
    }

    public function test_update_can_remove_and_reorder_products_inside_collection(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $productA = $this->createProduct($store, 'Product A', 'active');
        $productB = $this->createProduct($store, 'Product B', 'active');
        $productC = $this->createProduct($store, 'Product C', 'draft');

        $collection = StoreCollection::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'name' => 'Editable Collection',
            'slug' => 'editable-collection',
            'description' => null,
            'image_url' => null,
            'manual_sort' => true,
            'rules_json' => null,
        ]);

        $collection->items()->createMany([
            ['product_id' => $productA->id, 'position' => 0],
            ['product_id' => $productB->id, 'position' => 1],
            ['product_id' => $productC->id, 'position' => 2],
        ]);

        $response = $this->actingAs($user)->put("/admin/collections/{$collection->id}", [
            'name' => 'Editable Collection',
            'status' => 'active',
            'selected_product_ids' => [$productC->id, $productA->id],
        ]);

        $response->assertRedirect("/admin/collections/{$collection->id}/edit");

        $this->assertDatabaseHas('collections', [
            'id' => $collection->id,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $productC->id,
            'position' => 0,
        ]);

        $this->assertDatabaseHas('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $productA->id,
            'position' => 1,
        ]);

        $this->assertDatabaseMissing('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $productB->id,
        ]);
    }

    public function test_filament_collection_edit_page_can_update_product_selection_and_publish_state(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $productA = $this->createProduct($store, 'Product A', 'active');
        $productB = $this->createProduct($store, 'Product B', 'active');
        $productC = $this->createProduct($store, 'Product C', 'draft');

        $collection = StoreCollection::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'name' => 'Editable Collection',
            'slug' => 'editable-collection',
            'description' => null,
            'image_url' => null,
            'manual_sort' => true,
            'rules_json' => null,
        ]);

        $collection->items()->createMany([
            ['product_id' => $productA->id, 'position' => 0],
            ['product_id' => $productB->id, 'position' => 1],
        ]);

        $this->actingAs($user);

        Livewire::test(CollectionEdit::class, ['collection' => $collection->id])
            ->fillForm([
                'name' => 'Editable Collection',
                'description' => 'Updated collection',
                'is_published' => true,
                'selected_products' => [
                    ['product_id' => $productC->id],
                    ['product_id' => $productA->id],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect("/admin/collections/{$collection->id}/edit");

        $this->assertDatabaseHas('collections', [
            'id' => $collection->id,
            'status' => 'active',
            'description' => '<p>Updated collection</p>',
        ]);

        $this->assertDatabaseHas('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $productC->id,
            'position' => 0,
        ]);
        $this->assertDatabaseHas('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $productA->id,
            'position' => 1,
        ]);
        $this->assertDatabaseMissing('collection_products', [
            'collection_id' => $collection->id,
            'product_id' => $productB->id,
        ]);
    }

    public function test_search_and_status_filters_work_on_collections_list(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        StoreCollection::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'name' => 'Summer Picks',
            'slug' => 'summer-picks',
            'description' => null,
            'image_url' => null,
            'manual_sort' => true,
            'rules_json' => null,
        ]);

        StoreCollection::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'name' => 'Skincare Heroes',
            'slug' => 'skincare-heroes',
            'description' => null,
            'image_url' => null,
            'manual_sort' => true,
            'rules_json' => null,
        ]);

        $this->actingAs($user)
            ->get('/admin/collections?search=Summer')
            ->assertOk()
            ->assertSee('Summer Picks')
            ->assertDontSee('Skincare Heroes');

        $this->actingAs($user)
            ->get('/admin/collections?status=active')
            ->assertOk()
            ->assertSee('Skincare Heroes')
            ->assertDontSee('Summer Picks');
    }

    public function test_non_store_product_ids_are_rejected_on_collection_save(): void
    {
        $owner = User::factory()->create();
        $ownerStore = $this->createStoreForUser($owner, 'tokoku');
        $this->createProduct($ownerStore, 'Owner Product', 'active');

        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'otherstore');
        $otherProduct = $this->createProduct($otherStore, 'Foreign Product', 'active');

        $response = $this->actingAs($owner)
            ->from('/admin/collections/create')
            ->post('/admin/collections', [
                'name' => 'Unsafe Collection',
                'status' => 'draft',
                'selected_product_ids' => [$otherProduct->id],
            ]);

        $response->assertRedirect('/admin/collections/create');
        $response->assertSessionHasErrors([
            'selected_product_ids' => 'One or more selected products are invalid for this store.',
        ]);

        $this->assertDatabaseCount('collections', 0);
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

    private function createCollection(Store $store, string $name, string $status = 'draft'): StoreCollection
    {
        return StoreCollection::query()->create([
            'store_id' => $store->id,
            'status' => $status,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(5),
            'description' => null,
            'image_url' => null,
            'manual_sort' => true,
            'rules_json' => null,
        ]);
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
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);
    }

    private function removeStoreMembership(Store $store, User $user): void
    {
        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->delete();

        auth()->setUser($user->fresh());
    }

    private function assertNotFoundThrown(callable $callback): void
    {
        try {
            $callback();
        } catch (NotFoundHttpException) {
            $this->addToAssertionCount(1);

            return;
        }

        self::fail('Expected a 404 not found exception.');
    }
}
