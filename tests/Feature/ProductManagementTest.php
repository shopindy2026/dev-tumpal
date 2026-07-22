<?php

namespace Tests\Feature;

use App\Filament\Pages\Inventory;
use App\Filament\Pages\ProductCreate;
use App\Filament\Pages\ProductEdit;
use App\Filament\Pages\Products;
use App\Http\Controllers\Admin\ProductController;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Models\VariantImage;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_index_page_is_available_for_store_admin(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Catalog Product',
            'kode_barang' => 'BRG-CATALOG',
            'slug' => 'catalog-product',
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

        $response = $this->actingAs($user)->get('/admin/products');

        $response
            ->assertOk()
            ->assertSee('Produk')
            ->assertSee('Kelola katalog dan varian produk.')
            ->assertSee('Semua produk')
            ->assertSee('Draft')
            ->assertSee('Diarsipkan')
            ->assertSee('Tambah produk')
            ->assertSee('Lihat inventori')
            ->assertDontSee('Image')
            ->assertDontSee('Variants')
            ->assertDontSee('Choose action')
            ->assertDontSee('Select all on this page')
            ->assertDontSee('bulk_action_value', false)
            ->assertDontSee('bulk-actions-menu', false)
            ->assertDontSee('data-product-row', false);
    }

    public function test_products_table_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');

        $this->actingAs($user);

        $component = Livewire::test(Products::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_product_edit_record_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Owned Product',
            'kode_barang' => 'BRG-OWNED-SECURITY',
            'slug' => 'owned-product-security',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 100000,
            'cost_price' => 60000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $foreignProduct = Product::query()->create([
            'store_id' => $otherStore->id,
            'status' => 'draft',
            'title' => 'Foreign Product',
            'kode_barang' => 'BRG-FOREIGN-SECURITY',
            'slug' => 'foreign-product-security',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 100000,
            'cost_price' => 60000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $this->actingAs($user);

        $component = Livewire::test(ProductEdit::class, ['product' => $product]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('productId', $foreignProduct->id);
    }

    public function test_products_page_rechecks_current_store_access_between_livewire_requests(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->createSimpleProduct($store, [
            'title' => 'Stale Membership Product',
            'kode_barang' => 'BRG-STALE-TABLE',
            'slug' => 'stale-membership-product',
        ]);

        $this->actingAs($user);

        $component = Livewire::test(Products::class);
        $queryMethod = new \ReflectionMethod(Products::class, 'productsTableQuery');
        $queryMethod->setAccessible(true);

        self::assertSame(1, $queryMethod->invoke($component->instance())->count());

        $this->removeStoreMembership($store, $user);

        $this->expectException(NotFoundHttpException::class);

        $queryMethod->invoke($component->instance())->count();
    }

    public function test_product_create_rechecks_current_store_access_before_saving(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        $component = Livewire::test(ProductCreate::class);

        $this->removeStoreMembership($store, $user);

        $component
            ->set('data.title', 'Stale Create Product')
            ->set('data.kode_barang', 'BRG-STALE-CREATE')
            ->set('data.price_amount', 100000)
            ->set('data.cost_price', 60000)
            ->set('data.weight_grams', 200)
            ->set('data.product_type', 'general')
            ->set('data.simple_stock', 5)
            ->call('save')
            ->assertStatus(404);

        $this->assertDatabaseMissing('products', [
            'store_id' => $store->id,
            'kode_barang' => 'BRG-STALE-CREATE',
        ]);
    }

    public function test_product_edit_rechecks_current_store_access_before_saving(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $product = $this->createSimpleProduct($store, [
            'title' => 'Editable Security Product',
            'kode_barang' => 'BRG-STALE-EDIT',
            'slug' => 'editable-security-product',
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'BRG-STALE-EDIT-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 4,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        $this->actingAs($user);

        $component = Livewire::test(ProductEdit::class, ['product' => $product]);

        $this->removeStoreMembership($store, $user);

        $component
            ->set('data.title', 'Tampered Edit Product')
            ->call('save')
            ->assertStatus(404);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'title' => 'Editable Security Product',
        ]);
    }

    public function test_variant_option_upload_rechecks_current_store_access_before_writing_media(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        $page = new ProductCreate;
        $page->store = $store;

        $this->removeStoreMembership($store, $user);

        $uploadMethod = new \ReflectionMethod(ProductCreate::class, 'storeVariantOptionUploadedFile');
        $uploadMethod->setAccessible(true);

        $this->assertNotFoundThrown(
            fn (): mixed => $uploadMethod->invoke($page, UploadedFile::fake()->image('variant.png')),
        );

        self::assertSame([], Storage::disk('public')->allFiles("s/{$store->id}"));
    }

    public function test_duplicate_product_service_rejects_foreign_product_source(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');
        $foreignProduct = $this->createSimpleProduct($otherStore, [
            'title' => 'Foreign Duplicate Source',
            'kode_barang' => 'BRG-FOREIGN-DUPLICATE',
            'slug' => 'foreign-duplicate-source',
        ]);

        $this->assertNotFoundThrown(
            fn (): Product => app(ProductController::class)->duplicateProduct($foreignProduct, $store),
        );

        $this->assertDatabaseMissing('products', [
            'store_id' => $store->id,
            'title' => 'Foreign Duplicate Source',
        ]);
    }

    public function test_product_action_routes_reject_foreign_product_ids(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');
        $foreignProduct = $this->createSimpleProduct($otherStore, [
            'title' => 'Foreign Route Product',
            'kode_barang' => 'BRG-FOREIGN-ROUTE',
            'slug' => 'foreign-route-product',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->post("/admin/products/{$foreignProduct->id}/duplicate")
            ->assertNotFound();

        $this->actingAs($user)
            ->post("/admin/products/{$foreignProduct->id}/archive")
            ->assertNotFound();

        $this->actingAs($user)
            ->delete("/admin/products/{$foreignProduct->id}")
            ->assertNotFound();

        $this->actingAs($user)
            ->put("/admin/products/{$foreignProduct->id}", [
                'title' => 'Tampered Foreign Product',
                'kode_barang' => 'BRG-TAMPERED-FOREIGN',
                'description_html' => null,
                'price_amount' => 120000,
                'cost_price' => 70000,
                'compare_at_price_amount' => null,
                'weight_grams' => 250,
                'status' => 'draft',
                'product_type' => 'general',
                'simple_stock' => 3,
                'simple_sku' => 'BRG-TAMPERED-FOREIGN',
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('products', [
            'id' => $foreignProduct->id,
            'store_id' => $otherStore->id,
            'title' => 'Foreign Route Product',
            'status' => 'active',
        ]);
    }

    public function test_product_update_rejects_variant_row_ids_outside_the_product(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $product = $this->createSimpleProduct($store, [
            'title' => 'Variant Row Guard Product',
            'kode_barang' => 'BRG-VARIANT-ROW-GUARD',
            'slug' => 'variant-row-guard-product',
            'product_type' => 'fashion',
            'has_variants' => true,
            'option1_name' => 'Color',
        ]);

        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');
        $foreignProduct = $this->createSimpleProduct($otherStore, [
            'title' => 'Foreign Variant Owner',
            'kode_barang' => 'BRG-FOREIGN-VARIANT-OWNER',
            'slug' => 'foreign-variant-owner',
            'product_type' => 'fashion',
            'has_variants' => true,
            'option1_name' => 'Color',
        ]);
        $foreignVariant = ProductVariant::query()->create([
            'product_id' => $foreignProduct->id,
            'sku' => 'FOREIGN-VARIANT-ID',
            'option1_value' => 'Red',
            'option2_value' => null,
            'price_amount' => 120000,
            'cost_price' => 70000,
            'weight_grams' => 250,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user)
            ->from("/admin/products/{$product->id}/edit")
            ->put("/admin/products/{$product->id}", [
                'title' => 'Variant Row Guard Product',
                'kode_barang' => 'BRG-VARIANT-ROW-GUARD',
                'description_html' => null,
                'price_amount' => 120000,
                'cost_price' => 70000,
                'compare_at_price_amount' => null,
                'weight_grams' => 250,
                'status' => 'active',
                'product_type' => 'fashion',
                'has_variants' => '1',
                'option1_name' => 'Color',
                'variant_rows' => [
                    [
                        'id' => $foreignVariant->id,
                        'option1_value' => 'Black',
                        'option2_value' => null,
                        'sku' => 'FORGED-BLACK',
                        'price_amount' => 125000,
                        'cost_price' => 72000,
                        'weight_grams' => 250,
                        'stock_on_hand' => 4,
                    ],
                ],
            ])
            ->assertRedirect("/admin/products/{$product->id}/edit")
            ->assertSessionHasErrors('variant_rows.0.id');

        $this->assertDatabaseMissing('product_variants', [
            'product_id' => $product->id,
            'sku' => 'FORGED-BLACK',
        ]);
        $this->assertDatabaseHas('product_variants', [
            'id' => $foreignVariant->id,
            'product_id' => $foreignProduct->id,
            'stock_on_hand' => 5,
        ]);
    }

    public function test_product_media_rejects_protocol_relative_urls(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->post('/admin/products', [
                'title' => 'Protocol Relative Product',
                'kode_barang' => 'BRG-PROTOCOL-RELATIVE',
                'description_html' => null,
                'price_amount' => 100000,
                'cost_price' => 60000,
                'weight_grams' => 200,
                'status' => 'draft',
                'product_type' => 'general',
                'simple_stock' => 5,
                'simple_sku' => 'BRG-PROTOCOL-RELATIVE-DEFAULT',
                'product_images' => [
                    ['url' => '//evil.example/tracker.jpg', 'alt_text' => 'Unsafe', 'position' => 0],
                ],
            ])
            ->assertSessionHasErrors('product_images');

        $this->assertDatabaseMissing('products', [
            'store_id' => $store->id,
            'kode_barang' => 'BRG-PROTOCOL-RELATIVE',
        ]);
    }

    public function test_inventory_page_is_available_for_store_admin(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->get('/admin/inventory')
            ->assertOk()
            ->assertSee(__('merchant.pages.inventory.title'))
            ->assertSee(__('merchant.pages.inventory.subheading'))
            ->assertSee(__('Current stock'))
            ->assertSee(__('Inventory history'));
    }

    public function test_inventory_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');

        $this->actingAs($user);

        $component = Livewire::test(Inventory::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_inventory_selected_product_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');
        $foreignProduct = $this->createSimpleProduct($otherStore, [
            'title' => 'Foreign Product',
            'kode_barang' => 'FOREIGN-INVENTORY',
            'slug' => 'foreign-inventory-product',
        ]);

        $this->actingAs($user);

        $component = Livewire::test(Inventory::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('selectedProductId', $foreignProduct->id);
    }

    public function test_products_index_see_inventory_link_points_to_the_product_scoped_inventory_view(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Scoped Inventory Product',
            'kode_barang' => 'INV-LINK-001',
            'slug' => 'scoped-inventory-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'price_amount' => 100000,
            'cost_price' => 64000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $this->actingAs($user)
            ->get('/admin/products')
            ->assertOk()
            ->assertSee(url('/admin/inventory?product='.$product->id), false);
    }

    public function test_inventory_page_lists_product_and_variant_stock_rows_for_current_store_only(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Main Shirt',
            'kode_barang' => 'INV-001',
            'slug' => 'main-shirt',
            'description_html' => null,
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'option1_name' => 'Color',
            'option2_name' => 'Size',
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'INV-001-BLK-M',
            'option1_value' => 'Black',
            'option2_value' => 'M',
            'price_amount' => null,
            'stock_on_hand' => 7,
            'reserved_quantity' => 2,
            'is_default' => false,
        ]);

        $foreignProduct = Product::query()->create([
            'store_id' => $otherStore->id,
            'status' => 'active',
            'title' => 'Foreign Product',
            'kode_barang' => 'INV-999',
            'slug' => 'foreign-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 50000,
            'compare_at_price_amount' => null,
            'weight_grams' => 100,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $foreignProduct->id,
            'sku' => 'INV-999-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 4,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        $this->actingAs($user)
            ->get('/admin/inventory')
            ->assertOk()
            ->assertSee('Main Shirt')
            ->assertSee('Black / M')
            ->assertSee('INV-001-BLK-M')
            ->assertSee('7')
            ->assertSee('2')
            ->assertDontSee('Foreign Product');
    }

    public function test_inventory_page_can_be_scoped_to_a_specific_product(): void
    {
        $user = User::factory()->create(['name' => 'Inventory User']);
        $store = $this->createStoreForUser($user, 'tokoku');

        $targetProduct = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Filtered Product',
            'kode_barang' => 'INV-FILTER-001',
            'slug' => 'filtered-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'price_amount' => 110000,
            'cost_price' => 72000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $targetVariant = ProductVariant::query()->create([
            'product_id' => $targetProduct->id,
            'sku' => 'INV-FILTER-001-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'cost_price' => null,
            'stock_on_hand' => 9,
            'reserved_quantity' => 1,
            'is_default' => true,
        ]);

        StockMovement::query()->create([
            'store_id' => $store->id,
            'product_id' => $targetProduct->id,
            'variant_id' => $targetVariant->id,
            'actor_user_id' => $user->id,
            'event_type' => 'manual_add',
            'quantity_delta' => 4,
            'stock_before' => 5,
            'stock_after' => 9,
            'reserved_before' => 0,
            'reserved_after' => 1,
            'reference_type' => Product::class,
            'reference_id' => $targetProduct->id,
            'notes' => 'Target product movement',
        ]);

        $otherProduct = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Other Product',
            'kode_barang' => 'INV-FILTER-002',
            'slug' => 'other-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'price_amount' => 90000,
            'cost_price' => 55000,
            'compare_at_price_amount' => null,
            'weight_grams' => 180,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $otherVariant = ProductVariant::query()->create([
            'product_id' => $otherProduct->id,
            'sku' => 'INV-FILTER-002-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'cost_price' => null,
            'stock_on_hand' => 3,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        StockMovement::query()->create([
            'store_id' => $store->id,
            'product_id' => $otherProduct->id,
            'variant_id' => $otherVariant->id,
            'actor_user_id' => $user->id,
            'event_type' => 'manual_remove',
            'quantity_delta' => -1,
            'stock_before' => 4,
            'stock_after' => 3,
            'reserved_before' => 0,
            'reserved_after' => 0,
            'reference_type' => Product::class,
            'reference_id' => $otherProduct->id,
            'notes' => 'Other product movement',
        ]);

        $this->actingAs($user)
            ->get('/admin/inventory?product='.$targetProduct->id)
            ->assertOk()
            ->assertSee(__('Active filters'))
            ->assertSee(__('Product: :product', ['product' => 'Filtered Product']))
            ->assertSee('Filtered Product')
            ->assertSee('Target product movement')
            ->assertDontSee('Other Product')
            ->assertDontSee('Other product movement')
            ->assertSee(__('Clear'))
            ->assertSee('value="'.$targetProduct->id.'"', false)
            ->assertDontSee('Product inventory filter');
    }

    public function test_inventory_page_lists_recent_movement_history_for_current_store_only(): void
    {
        $user = User::factory()->create([
            'name' => 'Tokoku Admin',
        ]);
        $store = $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Tracked Hoodie',
            'kode_barang' => 'INV-HOODIE',
            'slug' => 'tracked-hoodie',
            'description_html' => null,
            'product_type' => 'fashion',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 150000,
            'compare_at_price_amount' => null,
            'weight_grams' => 250,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'INV-HOODIE-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 8,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        StockMovement::query()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'actor_user_id' => $user->id,
            'event_type' => 'manual_add',
            'quantity_delta' => 3,
            'stock_before' => 5,
            'stock_after' => 8,
            'reserved_before' => 0,
            'reserved_after' => 0,
            'reference_type' => Product::class,
            'reference_id' => $product->id,
            'notes' => 'Initial stock sync',
            'metadata_json' => null,
        ]);

        $foreignProduct = Product::query()->create([
            'store_id' => $otherStore->id,
            'status' => 'active',
            'title' => 'Foreign Product',
            'kode_barang' => 'INV-OTHER',
            'slug' => 'foreign-product-history',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 50000,
            'compare_at_price_amount' => null,
            'weight_grams' => 100,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $foreignVariant = ProductVariant::query()->create([
            'product_id' => $foreignProduct->id,
            'sku' => 'INV-OTHER-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 4,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        StockMovement::query()->create([
            'store_id' => $otherStore->id,
            'product_id' => $foreignProduct->id,
            'variant_id' => $foreignVariant->id,
            'actor_user_id' => null,
            'event_type' => 'manual_remove',
            'quantity_delta' => -1,
            'stock_before' => 5,
            'stock_after' => 4,
            'reserved_before' => 0,
            'reserved_after' => 0,
            'reference_type' => Product::class,
            'reference_id' => $foreignProduct->id,
            'notes' => 'Foreign stock update',
            'metadata_json' => null,
        ]);

        $this->actingAs($user)
            ->get('/admin/inventory')
            ->assertOk()
            ->assertSee('Tracked Hoodie')
            ->assertSee(__('Manual add'))
            ->assertSee('Tokoku Admin')
            ->assertSee('Initial stock sync')
            ->assertDontSee('Foreign stock update')
            ->assertDontSee('INV-OTHER');
    }

    public function test_inventory_page_manual_add_and_remove_actions_update_stock_and_write_movements(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Manual Product',
            'kode_barang' => 'INV-010',
            'slug' => 'manual-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 50000,
            'compare_at_price_amount' => null,
            'weight_grams' => 100,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'INV-010-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        $this->actingAs($user)
            ->post('/admin/inventory/adjust', [
                'variant_id' => $variant->id,
                'direction' => 'add',
                'quantity' => 3,
                'notes' => 'Manual recount',
            ])->assertRedirect('/admin/inventory');

        $this->assertSame(8, (int) $variant->fresh()->stock_on_hand);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'actor_user_id' => $user->id,
            'event_type' => 'manual_add',
            'quantity_delta' => 3,
            'stock_before' => 5,
            'stock_after' => 8,
            'notes' => 'Manual recount',
        ]);

        $this->actingAs($user)
            ->post('/admin/inventory/adjust', [
                'variant_id' => $variant->id,
                'direction' => 'remove',
                'quantity' => 2,
                'notes' => 'Damaged item',
            ])->assertRedirect('/admin/inventory');

        $this->assertSame(6, (int) $variant->fresh()->stock_on_hand);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'actor_user_id' => $user->id,
            'event_type' => 'manual_remove',
            'quantity_delta' => -2,
            'stock_before' => 8,
            'stock_after' => 6,
            'notes' => 'Damaged item',
        ]);
    }

    public function test_inventory_adjustment_route_is_store_scoped(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');

        $foreignProduct = Product::query()->create([
            'store_id' => $otherStore->id,
            'status' => 'active',
            'title' => 'Foreign Product',
            'kode_barang' => 'INV-011',
            'slug' => 'foreign-product-adjustment',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 50000,
            'compare_at_price_amount' => null,
            'weight_grams' => 100,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $foreignVariant = ProductVariant::query()->create([
            'product_id' => $foreignProduct->id,
            'sku' => 'INV-011-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        $this->actingAs($user)
            ->post('/admin/inventory/adjust', [
                'variant_id' => $foreignVariant->id,
                'direction' => 'add',
                'quantity' => 1,
                'notes' => 'Should not work',
            ])->assertNotFound();

        $this->assertSame(5, (int) $foreignVariant->fresh()->stock_on_hand);
        $this->assertDatabaseMissing('stock_movements', [
            'variant_id' => $foreignVariant->id,
            'notes' => 'Should not work',
        ]);
    }

    public function test_inventory_page_history_filters_by_event_type_and_actor(): void
    {
        $user = User::factory()->create(['name' => 'Merchant Actor']);
        $store = $this->createStoreForUser($user, 'tokoku');
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'History Product',
            'kode_barang' => 'INV-020',
            'slug' => 'history-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 50000,
            'compare_at_price_amount' => null,
            'weight_grams' => 100,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'INV-020-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        StockMovement::query()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'actor_user_id' => $user->id,
            'event_type' => 'manual_add',
            'quantity_delta' => 2,
            'stock_before' => 5,
            'stock_after' => 7,
            'reserved_before' => 0,
            'reserved_after' => 0,
            'reference_type' => Product::class,
            'reference_id' => $product->id,
            'notes' => 'Actor event',
        ]);

        StockMovement::query()->create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'actor_user_id' => null,
            'event_type' => 'reservation_created',
            'quantity_delta' => 0,
            'stock_before' => 7,
            'stock_after' => 7,
            'reserved_before' => 0,
            'reserved_after' => 1,
            'reference_type' => Product::class,
            'reference_id' => $product->id,
            'notes' => 'System event',
        ]);

        $this->actingAs($user)
            ->get('/admin/inventory?event=manual_add&actor='.$user->id)
            ->assertOk()
            ->assertSee(__('Manual add'))
            ->assertSee('Merchant Actor')
            ->assertSee('Actor event')
            ->assertDontSee('System event');
    }

    public function test_products_create_page_renders_in_debug_mode_without_multiple_root_exception(): void
    {
        config(['app.debug' => true]);
        $this->withoutExceptionHandling();

        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->get('/admin/products/create')
            ->assertOk()
            ->assertSee('Buat produk')
            ->assertSee('Kembali ke produk')
            ->assertSee('Info dasar')
            ->assertSee('Media')
            ->assertSee('Harga')
            ->assertSee('Harga modal')
            ->assertSee('Inventori &amp; pengiriman', false)
            ->assertSee('Publikasi')
            ->assertSee('Dipublikasikan')
            ->assertSee('Produk ini memiliki varian')
            ->assertSee('Simpan')
            ->assertDontSee('This product has variants')
            ->assertDontSee('Status')
            ->assertDontSee('Detail produk')
            ->assertDontSee('.m3-product-shell .layout > * {', false)
            ->assertDontSee('status-picker', false);
    }

    public function test_filament_product_create_defaults_to_published(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        Livewire::test(ProductCreate::class)
            ->assertSet('data.is_published', true);
    }

    public function test_filament_product_create_requires_cost_price_in_the_form(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        Livewire::test(ProductCreate::class)
            ->set('data.title', 'Missing Cost Product')
            ->set('data.kode_barang', 'BRG-MISSING-COST')
            ->set('data.price_amount', 125000)
            ->set('data.weight_grams', 240)
            ->set('data.simple_stock', 7)
            ->set('data.simple_sku', 'BRG-MISSING-COST-DEFAULT')
            ->call('save')
            ->assertHasErrors(['data.cost_price' => 'required']);

        $this->assertDatabaseMissing('products', [
            'store_id' => $store->id,
            'kode_barang' => 'BRG-MISSING-COST',
        ]);
    }

    public function test_filament_product_create_can_save_with_only_required_fields(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        Livewire::test(ProductCreate::class)
            ->set('data.title', 'Required Fields Product')
            ->set('data.kode_barang', 'BRG-REQUIRED-ONLY')
            ->set('data.price_amount', 125000)
            ->set('data.cost_price', 72000)
            ->set('data.weight_grams', 240)
            ->call('save')
            ->assertRedirect('/admin/products/1/edit');

        $product = Product::query()
            ->where('store_id', $store->id)
            ->where('kode_barang', 'BRG-REQUIRED-ONLY')
            ->firstOrFail();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'kode_barang' => 'BRG-REQUIRED-ONLY',
            'status' => 'active',
            'price_amount' => 125000,
            'cost_price' => 72000,
            'weight_grams' => 240,
        ]);

        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'stock_on_hand' => 0,
            'is_default' => true,
        ]);
    }

    public function test_filament_product_create_page_can_save_draft_simple_product(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        Livewire::test(ProductCreate::class)
            ->set('data.title', 'Filament Draft Product')
            ->set('data.kode_barang', 'BRG-FILAMENT')
            ->set('data.price_amount', 125000)
            ->set('data.cost_price', 72000)
            ->set('data.weight_grams', 240)
            ->set('data.simple_stock', 7)
            ->set('data.simple_sku', 'BRG-FILAMENT-DEFAULT')
            ->set('data.is_published', false)
            ->call('save')
            ->assertRedirect('/admin/products/1/edit');

        $product = Product::query()->where('store_id', $store->id)->where('title', 'Filament Draft Product')->first();

        self::assertNotNull($product);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'store_id' => $store->id,
            'kode_barang' => 'BRG-FILAMENT',
            'cost_price' => 72000,
            'status' => 'draft',
        ]);

        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'sku' => 'BRG-FILAMENT-DEFAULT',
            'stock_on_hand' => 7,
            'is_default' => true,
        ]);
    }

    public function test_store_admin_must_provide_cost_price_when_creating_a_product(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->post('/admin/products', [
                'title' => 'Missing Cost Product',
                'kode_barang' => 'BRG-NO-COST',
                'price_amount' => 125000,
                'weight_grams' => 240,
                'status' => 'draft',
                'product_type' => 'general',
                'simple_stock' => 3,
                'simple_sku' => 'NO-COST-DEFAULT',
            ])
            ->assertSessionHasErrors([
                'cost_price' => 'The cost price field is required.',
            ]);
    }

    public function test_products_edit_page_renders_in_debug_mode_without_multiple_root_exception(): void
    {
        config(['app.debug' => true]);
        $this->withoutExceptionHandling();

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Debug Product',
            'slug' => 'debug-product',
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

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'DEBUG-1',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 1,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        $this->actingAs($user)
            ->get("/admin/products/{$product->id}/edit")
            ->assertOk()
            ->assertSee('Edit produk');
    }

    public function test_products_edit_page_uses_filament_form_structure_and_keeps_variant_image_management(): void
    {
        config(['app.debug' => true]);
        $this->withoutExceptionHandling();

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Filament Edit Product',
            'slug' => 'filament-edit-product',
            'kode_barang' => 'BRG-EDIT-FILAMENT',
            'description_html' => 'Existing product description',
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'option1_name' => 'Color',
            'option2_name' => 'Size',
            'price_amount' => 125000,
            'compare_at_price_amount' => 150000,
            'weight_grams' => 240,
            'length_mm' => 100,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'EDIT-BLK-M',
            'option1_value' => 'Black',
            'option2_value' => 'M',
            'price_amount' => 125000,
            'stock_on_hand' => 6,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user)
            ->get("/admin/products/{$product->id}/edit")
            ->assertOk()
            ->assertSee('Edit produk')
            ->assertSee('Kembali ke produk')
            ->assertSee('Info dasar')
            ->assertSee('Media')
            ->assertSee('Harga')
            ->assertSee('Harga modal')
            ->assertSee('Inventori &amp; pengiriman', false)
            ->assertSee('Varian')
            ->assertSee('Tambah opsi varian')
            ->assertSee('Publikasi')
            ->assertSee('Dipublikasikan')
            ->assertSee('Spesifikasi')
            ->assertSeeInOrder(['Kombinasi varian', 'Tambah opsi varian'])
            ->assertSee('Simpan')
            ->assertDontSee('Status')
            ->assertDontSee('Detail produk')
            ->assertDontSee('Opsi varian')
            ->assertDontSee('Gambar khusus kombinasi varian')
            ->assertDontSee('0 gambar khusus')
            ->assertDontSee('Atur gambar')
            ->assertDontSee('.m3-product-shell .layout > * {', false)
            ->assertDontSee('status-picker', false);
    }

    public function test_products_edit_page_separates_variant_options_from_combination_image_overrides(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Variant Option Product',
            'slug' => 'variant-option-product',
            'kode_barang' => 'BRG-VARIANT-OPTION',
            'description_html' => null,
            'product_type' => 'fashion',
            'has_variants' => true,
            'variant_builder_json' => [
                'active_groups' => ['ukuran'],
                'warna' => [],
                'ukuran' => [
                    ['value' => 'XS', 'image_url' => 'https://cdn.local/size-xs.jpg', 'image_alt_text' => 'XS'],
                ],
                'lainnya' => [],
            ],
            'option1_name' => 'Ukuran',
            'option2_name' => null,
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'weight_grams' => 500,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'SIZE-XS',
            'option1_value' => 'XS',
            'option2_value' => null,
            'price_amount' => 100000,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user)
            ->get("/admin/products/{$product->id}/edit")
            ->assertOk()
            ->assertSeeInOrder(['Kombinasi varian', 'Tambah opsi varian', 'Kelola Ukuran', 'Foto varian'])
            ->assertSee('Kelola Ukuran')
            ->assertSee('XS')
            ->assertSee('Foto opsi')
            ->assertSee('Ganti foto')
            ->assertSee("wire:click=\"mountAction('editVariantGroup_ukuran', {}, { schemaComponent: 'form' })\"", false)
            ->assertSee('ukuran', false)
            ->assertSee('https://cdn.local/size-xs.jpg', false)
            ->assertDontSee('Opsi varian')
            ->assertDontSee('Gambar khusus kombinasi varian')
            ->assertDontSee('Menggunakan gambar opsi varian')
            ->assertDontSee('0 gambar khusus')
            ->assertDontSee('Pengaturan gambar varian');
    }

    public function test_variant_photo_group_editor_action_mounts_with_form_context(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Replace Variant Option Image',
            'slug' => 'replace-variant-option-image',
            'kode_barang' => 'BRG-REPLACE-VARIANT-IMAGE',
            'description_html' => 'Replace variant option image',
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'option1_name' => 'Warna',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'variant_builder_json' => [
                'active_groups' => ['warna'],
                'warna' => [
                    [
                        'color_key' => 'black',
                        'value' => 'Black',
                        'image_url' => 'https://cdn.local/black.jpg',
                    ],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'REPLACE-BLK',
            'option1_value' => 'Black',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user);

        $component = Livewire::test(ProductEdit::class, ['product' => $product])
            ->mountAction(TestAction::make('editVariantGroup_warna')->schemaComponent(true, 'form'));

        self::assertSame('editVariantGroup_warna', $component->instance()->mountedActions[0]['name'] ?? null);
        self::assertSame(['schemaComponent' => 'form'], $component->instance()->mountedActions[0]['context'] ?? null);
    }

    public function test_variant_photo_replace_button_mounts_the_matching_filament_action(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Variant Photo Modal Product',
            'slug' => 'variant-photo-modal-product',
            'kode_barang' => 'BRG-VARIANT-PHOTO-MODAL',
            'description_html' => null,
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'option1_name' => 'Warna',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'variant_builder_json' => [
                'active_groups' => ['warna'],
                'warna' => [
                    [
                        'color_key' => 'black',
                        'value' => 'Black',
                        'image_url' => 'https://cdn.local/black.jpg',
                    ],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'PHOTO-MODAL-BLK',
            'option1_value' => 'Black',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user)
            ->get("/admin/products/{$product->id}/edit")
            ->assertOk()
            ->assertSee('Ganti foto')
            ->assertSee("wire:click=\"mountAction('editVariantGroup_warna', {}, { schemaComponent: 'form' })\"", false);
    }

    public function test_variant_image_assignment_data_separates_exact_images_from_fallback_images(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Variant Image Product',
            'slug' => 'variant-image-product',
            'kode_barang' => 'BRG-VARIANT-IMAGE',
            'description_html' => null,
            'product_type' => 'fashion',
            'has_variants' => true,
            'variant_builder_json' => [
                'active_groups' => ['warna', 'ukuran'],
                'warna' => [
                    ['value' => 'Blue', 'image_url' => 'https://cdn.local/blue-option.jpg', 'image_alt_text' => 'Blue option'],
                ],
                'ukuran' => [
                    ['value' => 'XS', 'image_url' => null, 'image_alt_text' => null],
                ],
                'lainnya' => [],
            ],
            'option1_name' => 'Warna',
            'option2_name' => 'Ukuran',
            'price_amount' => 20000,
            'compare_at_price_amount' => null,
            'weight_grams' => 500,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => 'https://cdn.local/product-fallback.jpg',
            'position' => 0,
            'alt_text' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'BLUE-XS',
            'option1_value' => 'Blue',
            'option2_value' => 'XS',
            'price_amount' => 20000,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user);

        $component = Livewire::test(ProductEdit::class, ['product' => $product]);
        $assignment = $component->instance()->variantImageAssignments()[0];

        self::assertSame(0, $assignment['image_count']);
        self::assertNull($assignment['preview_url']);
        self::assertSame('https://cdn.local/blue-option.jpg', $assignment['fallback_preview_url']);
        self::assertSame('Menggunakan gambar opsi varian', $assignment['fallback_label']);

        VariantImage::query()->create([
            'variant_id' => $variant->id,
            'url' => 'https://cdn.local/blue-xs-exact.jpg',
            'position' => 0,
            'alt_text' => 'Blue XS exact',
        ]);

        $component = Livewire::test(ProductEdit::class, ['product' => $product->fresh()]);
        $assignment = $component->instance()->variantImageAssignments()[0];

        self::assertSame(1, $assignment['image_count']);
        self::assertSame('https://cdn.local/blue-xs-exact.jpg', $assignment['preview_url']);
        self::assertNull($assignment['fallback_preview_url']);
        self::assertNull($assignment['fallback_label']);
    }

    public function test_filament_product_edit_page_can_save_active_simple_product(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Editable Product',
            'slug' => 'editable-product',
            'kode_barang' => 'BRG-EDITABLE',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'cost_price' => 65000,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'EDITABLE-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 3,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(ProductEdit::class, ['product' => (string) $product->getKey()])
            ->set('data.title', 'Edited Product Name')
            ->set('data.kode_barang', 'BRG-EDITED')
            ->set('data.price_amount', 135000)
            ->set('data.cost_price', 81000)
            ->set('data.weight_grams', 260)
            ->set('data.simple_stock', 9)
            ->set('data.simple_sku', 'EDITED-DEFAULT')
            ->set('data.is_published', true)
            ->call('save')
            ->assertRedirect("/admin/products/{$product->id}/edit");

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'store_id' => $store->id,
            'title' => 'Edited Product Name',
            'kode_barang' => 'BRG-EDITED',
            'status' => 'active',
            'price_amount' => 135000,
            'cost_price' => 81000,
            'weight_grams' => 260,
        ]);

        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'sku' => 'EDITED-DEFAULT',
            'stock_on_hand' => 9,
            'is_default' => true,
        ]);
    }

    public function test_filament_product_create_page_generates_three_group_variant_rows_without_resetting_existing_values(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        Livewire::test(ProductCreate::class)
            ->set('data.has_variants', true)
            ->call('activateVariantGroup', 'warna')
            ->call('activateVariantGroup', 'ukuran')
            ->call('activateVariantGroup', 'lainnya')
            ->set('data.variant_builder.warna', [
                ['value' => 'Black', 'image' => null],
            ])
            ->set('data.variant_builder.ukuran', [
                ['value' => 'M', 'image' => null],
            ])
            ->set('data.variant_builder.lainnya', [
                ['group_name' => 'Material', 'value' => 'Cotton', 'image' => null],
            ])
            ->call('syncVariantRowsFromBuilder')
            ->assertSet('data.variant_rows.0.option1_value', 'Black')
            ->assertSet('data.variant_rows.0.option2_value', 'M')
            ->assertSet('data.variant_rows.0.option3_value', 'Cotton')
            ->set('data.variant_rows.0.sku', 'BLACK-M-COTTON')
            ->set('data.variant_rows.0.price_amount', 140000)
            ->set('data.variant_rows.0.cost_price', 85000)
            ->set('data.variant_rows.0.compare_at_price_amount', 160000)
            ->set('data.variant_rows.0.weight_grams', 320)
            ->set('data.variant_rows.0.stock_on_hand', 11)
            ->set('data.variant_builder.warna', [
                ['value' => 'Black', 'image' => null],
                ['value' => 'White', 'image' => null],
            ])
            ->call('syncVariantRowsFromBuilder')
            ->assertSet('data.variant_rows.0.sku', 'BLACK-M-COTTON')
            ->assertSet('data.variant_rows.0.price_amount', 140000)
            ->assertSet('data.variant_rows.0.cost_price', 85000)
            ->assertSet('data.variant_rows.0.compare_at_price_amount', 160000)
            ->assertSet('data.variant_rows.0.weight_grams', 320)
            ->assertSet('data.variant_rows.0.stock_on_hand', 11)
            ->assertCount('data.variant_rows', 2)
            ->assertSet('data.variant_rows.1.option1_value', 'White')
            ->assertSet('data.variant_rows.1.option2_value', 'M')
            ->assertSet('data.variant_rows.1.option3_value', 'Cotton');
    }

    public function test_filament_product_create_extends_variant_rows_without_resetting_pricing_values(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        Livewire::test(ProductCreate::class)
            ->set('data.has_variants', true)
            ->call('activateVariantGroup', 'warna')
            ->set('data.variant_builder.warna', [
                ['value' => 'Blue', 'image' => null],
            ])
            ->call('syncVariantRowsFromBuilder')
            ->assertSet('data.variant_rows.0.option1_value', 'Blue')
            ->set('data.variant_rows.0.sku', 'BLUE')
            ->set('data.variant_rows.0.price_amount', 20000)
            ->set('data.variant_rows.0.cost_price', 12000)
            ->set('data.variant_rows.0.compare_at_price_amount', 24000)
            ->set('data.variant_rows.0.weight_grams', 500)
            ->set('data.variant_rows.0.stock_on_hand', 9)
            ->call('activateVariantGroup', 'ukuran')
            ->set('data.variant_builder.ukuran', [
                ['value' => 'XS', 'image' => null],
            ])
            ->call('syncVariantRowsFromBuilder')
            ->assertCount('data.variant_rows', 1)
            ->assertSet('data.variant_rows.0.option1_value', 'Blue')
            ->assertSet('data.variant_rows.0.option2_value', 'XS')
            ->assertSet('data.variant_rows.0.sku', null)
            ->assertSet('data.variant_rows.0.price_amount', 20000)
            ->assertSet('data.variant_rows.0.cost_price', 12000)
            ->assertSet('data.variant_rows.0.compare_at_price_amount', 24000)
            ->assertSet('data.variant_rows.0.weight_grams', 500)
            ->assertSet('data.variant_rows.0.stock_on_hand', 9)
            ->call('activateVariantGroup', 'lainnya')
            ->set('data.variant_builder.lainnya', [
                ['group_name' => 'Material', 'value' => 'Cotton', 'image' => null],
            ])
            ->call('syncVariantRowsFromBuilder')
            ->assertCount('data.variant_rows', 1)
            ->assertSet('data.variant_rows.0.option1_value', 'Blue')
            ->assertSet('data.variant_rows.0.option2_value', 'XS')
            ->assertSet('data.variant_rows.0.option3_value', 'Cotton')
            ->assertSet('data.variant_rows.0.sku', null)
            ->assertSet('data.variant_rows.0.price_amount', 20000)
            ->assertSet('data.variant_rows.0.cost_price', 12000)
            ->assertSet('data.variant_rows.0.compare_at_price_amount', 24000)
            ->assertSet('data.variant_rows.0.weight_grams', 500)
            ->assertSet('data.variant_rows.0.stock_on_hand', 9);
    }

    public function test_filament_product_create_can_apply_variant_group_draft_without_repeater_desync(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        Livewire::test(ProductCreate::class)
            ->set('data.has_variants', true)
            ->call('applyVariantGroupDraft', 'warna', [
                'rows' => [
                    [
                        'color_key' => 'black',
                        'value' => 'Black',
                    ],
                ],
            ])
            ->assertSet('data.variant_builder.active_groups', ['warna'])
            ->assertSet('data.variant_builder.warna.0.value', 'Black')
            ->assertSet('data.variant_rows.0.option1_value', 'Black');
    }

    public function test_filament_product_create_saves_variant_group_modal_upload_array_state(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        $component = new ProductCreate;
        $component->store = $store;

        $requestMethod = new \ReflectionMethod(ProductCreate::class, 'makeStoreRequest');
        $requestMethod->setAccessible(true);

        $request = $requestMethod->invoke($component, [
            'title' => 'Variant Option Image Product',
            'kode_barang' => 'BRG-VARIANT-OPTION-IMAGE',
            'description_html' => '<p>Variant option image product</p>',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'is_published' => false,
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'simple_stock' => 0,
            'simple_sku' => null,
            'variant_builder' => [
                'active_groups' => ['warna'],
                'warna' => [
                    [
                        'color_key' => 'black',
                        'value' => 'Black',
                        'upload' => [
                            UploadedFile::fake()->image('black.png', 800, 800),
                        ],
                    ],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
            'variant_rows' => [
                [
                    'option1_value' => 'Black',
                    'sku' => 'OPTION-BLK',
                    'price_amount' => 125000,
                    'cost_price' => 70000,
                    'weight_grams' => 500,
                    'stock_on_hand' => 5,
                ],
            ],
            'specs' => [],
            'custom_specs' => [],
            'product_images' => [],
        ]);

        self::assertTrue($request->hasFile('variant_builder.warna.0.upload'));

        $saveMethod = new \ReflectionMethod(app(ProductController::class), 'saveProduct');
        $saveMethod->setAccessible(true);
        $product = $saveMethod->invoke(app(ProductController::class), $request, $store, null);

        self::assertInstanceOf(Product::class, $product);

        $imageUrl = $product->variant_builder_json['warna'][0]['image_url'] ?? null;

        self::assertIsString($imageUrl);
        self::assertStringStartsWith("s/{$store->id}/products/{$product->id}/images/", $imageUrl);
        Storage::disk('public')->assertExists($imageUrl);
    }

    public function test_filament_product_edit_preserves_existing_variant_group_image_when_modal_is_confirmed(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $existingImageUrl = "s/{$store->id}/products/1/images/existing-black.jpg";

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Existing Variant Option Image',
            'slug' => 'existing-variant-option-image',
            'kode_barang' => 'BRG-EXISTING-VARIANT-IMAGE',
            'description_html' => 'Existing variant option image',
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'option1_name' => 'Warna',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'variant_builder_json' => [
                'active_groups' => ['warna'],
                'warna' => [
                    [
                        'color_key' => 'black',
                        'value' => 'Black',
                        'image_url' => $existingImageUrl,
                    ],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'EXISTING-BLK',
            'option1_value' => 'Black',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(ProductEdit::class, ['product' => $product])
            ->call('applyVariantGroupDraft', 'warna', [
                'rows' => [
                    [
                        'color_key' => 'black',
                        'value' => 'Black',
                        'existing_url' => $existingImageUrl,
                    ],
                ],
            ])
            ->assertSet('data.variant_builder.warna.0.existing_url', $existingImageUrl)
            ->call('save')
            ->assertRedirect("/admin/products/{$product->id}/edit");

        $product->refresh();

        self::assertSame($existingImageUrl, $product->variant_builder_json['warna'][0]['image_url'] ?? null);
    }

    public function test_filament_product_edit_preserves_multiple_variant_option_images_when_modal_is_confirmed(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $frontImageUrl = "s/{$store->id}/products/1/images/size-50-front.jpg";
        $detailImageUrl = "s/{$store->id}/products/1/images/size-50-detail.jpg";

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Skincare Variant Option Gallery',
            'slug' => 'skincare-variant-option-gallery',
            'kode_barang' => 'BRG-SKINCARE-GALLERY',
            'description_html' => 'Skincare variant option gallery',
            'product_type' => 'skincare',
            'has_variants' => true,
            'track_inventory' => true,
            'option1_name' => 'Ukuran',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'variant_builder_json' => [
                'active_groups' => ['ukuran'],
                'warna' => [],
                'ukuran' => [
                    [
                        'value' => '50ml',
                        'image_url' => $frontImageUrl,
                        'images' => [
                            ['url' => $frontImageUrl, 'alt_text' => '50ml front', 'position' => 0],
                            ['url' => $detailImageUrl, 'alt_text' => '50ml detail', 'position' => 1],
                        ],
                    ],
                ],
                'lainnya' => [],
            ],
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'SKIN-50',
            'option1_value' => '50ml',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(ProductEdit::class, ['product' => $product])
            ->call('applyVariantGroupDraft', 'ukuran', [
                'rows' => [
                    [
                        'value' => '50ml',
                        'size_value' => '50ml',
                        'images' => [
                            ['existing_url' => $frontImageUrl, 'alt_text' => '50ml front', 'position' => 0],
                            ['existing_url' => $detailImageUrl, 'alt_text' => '50ml detail', 'position' => 1],
                        ],
                    ],
                ],
            ])
            ->assertSet('data.variant_builder.ukuran.0.images.0.existing_url', $frontImageUrl)
            ->assertSet('data.variant_builder.ukuran.0.images.1.existing_url', $detailImageUrl)
            ->call('save')
            ->assertRedirect("/admin/products/{$product->id}/edit");

        $product->refresh();

        self::assertSame($frontImageUrl, $product->variant_builder_json['ukuran'][0]['image_url'] ?? null);
        self::assertSame([
            ['url' => $frontImageUrl, 'alt_text' => '50ml front', 'position' => 0],
            ['url' => $detailImageUrl, 'alt_text' => '50ml detail', 'position' => 1],
        ], $product->variant_builder_json['ukuran'][0]['images'] ?? null);
    }

    public function test_filament_product_edit_stores_variant_group_upload_for_immediate_photo_preview(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Immediate Variant Option Image',
            'slug' => 'immediate-variant-option-image',
            'kode_barang' => 'BRG-IMMEDIATE-VARIANT-IMAGE',
            'description_html' => 'Immediate variant option image',
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'option1_name' => 'Warna',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'variant_builder_json' => [
                'active_groups' => ['warna'],
                'warna' => [
                    [
                        'color_key' => 'black',
                        'value' => 'Black',
                    ],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'IMMEDIATE-BLK',
            'option1_value' => 'Black',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user);

        $component = Livewire::test(ProductEdit::class, ['product' => $product])
            ->mountAction(TestAction::make('editVariantGroup_warna')->schemaComponent(true, 'form'));

        $rowKey = array_key_first($component->instance()->mountedActions[0]['data']['rows']);

        $component
            ->set("mountedActions.0.data.rows.{$rowKey}.upload", [
                UploadedFile::fake()->image('black.png', 800, 800),
            ])
            ->callMountedAction()
            ->assertSet('data.variant_builder.warna.0.upload', null);

        $storedImageUrl = $component->instance()->data['variant_builder']['warna'][0]['image_url'] ?? null;

        self::assertIsString($storedImageUrl);
        self::assertStringStartsWith("s/{$store->id}/products/{$product->id}/images/", $storedImageUrl);
        Storage::disk('public')->assertExists($storedImageUrl);
        self::assertSame(Storage::disk('public')->url($storedImageUrl), $component->instance()->variantOptionGroups()[0]['items'][0]['image_url']);
    }

    public function test_filament_product_edit_resolves_managed_variant_option_images_for_admin_preview(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $imagePath = "s/{$store->id}/products/1/images/black.jpg";

        Storage::disk('public')->put($imagePath, 'image');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Stored Variant Option Image',
            'slug' => 'stored-variant-option-image',
            'kode_barang' => 'BRG-STORED-VARIANT-IMAGE',
            'description_html' => 'Stored variant option image',
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'option1_name' => 'Warna',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'variant_builder_json' => [
                'active_groups' => ['warna'],
                'warna' => [
                    [
                        'color_key' => 'black',
                        'value' => 'Black',
                        'image_url' => $imagePath,
                    ],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'STORED-BLK',
            'option1_value' => 'Black',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user);

        $component = Livewire::test(ProductEdit::class, ['product' => $product]);

        self::assertSame(
            Storage::disk('public')->url($imagePath),
            $component->instance()->variantOptionGroups()[0]['items'][0]['image_url'],
        );
    }

    public function test_filament_product_create_keeps_unsaved_variant_option_upload_when_reopening_group_editor(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        self::assertStringContainsString(
            "->addActionLabel('Tambah Variant Lagi')",
            file_get_contents(app_path('Filament/Pages/ProductFormPage.php')),
        );

        $component = Livewire::test(ProductCreate::class)
            ->set('data.has_variants', true)
            ->mountAction(TestAction::make('addVariantGroup')->schemaComponent(true, 'form'))
            ->set('mountedActions.0.data.group', 'warna')
            ->set('mountedActions.0.data.rows', [
                [
                    'color_key' => 'black',
                    'value' => 'Black',
                ],
            ]);

        $rowKey = array_key_first($component->instance()->mountedActions[0]['data']['rows']);

        $component
            ->set("mountedActions.0.data.rows.{$rowKey}.upload", [
                UploadedFile::fake()->image('black.png', 800, 800),
            ])
            ->callMountedAction()
            ->mountAction(TestAction::make('editVariantGroup_warna')->schemaComponent(true, 'form'));

        $rowKey = array_key_first($component->instance()->mountedActions[0]['data']['rows']);
        $imageUrl = $component->instance()->mountedActions[0]['data']['rows'][$rowKey]['image_url'] ?? null;

        self::assertIsString($imageUrl);
        self::assertStringStartsWith("s/{$store->id}/products/pending/images/", $imageUrl);
        Storage::disk('public')->assertExists($imageUrl);
    }

    public function test_filament_product_create_keeps_variant_box_compact_after_group_is_added(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        Livewire::test(ProductCreate::class)
            ->set('data.has_variants', true)
            ->call('applyVariantGroupDraft', 'warna', [
                'rows' => [
                    [
                        'color_key' => 'black',
                        'value' => 'Black',
                    ],
                ],
            ])
            ->assertSee('Tambah opsi varian')
            ->assertSee('Warna')
            ->assertSee('Kombinasi varian')
            ->assertDontSee('Color label')
            ->assertDontSee('Current photo')
            ->assertDontSee('Foto varian')
            ->assertDontSee('Belum ada foto')
            ->assertDontSee('Select option')
            ->assertDontSee('Nama varian');
    }

    public function test_store_admin_cannot_save_variant_product_without_required_variant_combination_fields(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->post('/admin/products', [
            'title' => 'Variant Product',
            'kode_barang' => 'BRG-VARIANT-REQ',
            'description_html' => '<p>Variant product</p>',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 250,
            'status' => 'draft',
            'product_type' => 'general',
            'has_variants' => true,
            'track_inventory' => true,
            'variant_builder' => [
                'active_groups' => ['warna'],
                'warna' => [
                    ['value' => 'Black'],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
            'variant_rows' => [
                [
                    'option1_value' => 'Black',
                    'sku' => null,
                    'price_amount' => null,
                    'cost_price' => null,
                    'weight_grams' => null,
                    'stock_on_hand' => null,
                ],
            ],
        ]);

        $response->assertSessionHasErrors([
            'variant_rows.0.sku',
            'variant_rows.0.price_amount',
            'variant_rows.0.cost_price',
            'variant_rows.0.stock_on_hand',
        ]);
        $response->assertSessionDoesntHaveErrors([
            'variant_rows.0.weight_grams',
        ]);
    }

    public function test_store_admin_normalizes_comma_formatted_prices_and_defaults_product_weight(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->post('/admin/products', [
            'title' => 'Formatted Price Product',
            'kode_barang' => 'BRG-FORMATTED',
            'description_html' => '<p>Formatted money values</p>',
            'price_amount' => '500,000',
            'cost_price' => '250,000',
            'compare_at_price_amount' => '550,000',
            'status' => 'draft',
            'product_type' => 'general',
            'simple_stock' => 4,
            'simple_sku' => 'FORMATTED-001',
        ]);

        $product = Product::query()
            ->where('store_id', $store->id)
            ->where('title', 'Formatted Price Product')
            ->first();

        self::assertNotNull($product);
        $response->assertRedirect("/admin/products/{$product->id}/edit");
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'price_amount' => 500000,
            'cost_price' => 250000,
            'compare_at_price_amount' => 550000,
            'weight_grams' => 500,
        ]);
    }

    public function test_store_admin_defaults_missing_variant_weight_to_500_grams(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->post('/admin/products', [
            'title' => 'Default Variant Weight',
            'kode_barang' => 'BRG-VARIANT-WEIGHT',
            'description_html' => '<p>Variant default weight</p>',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'status' => 'draft',
            'product_type' => 'general',
            'has_variants' => true,
            'track_inventory' => true,
            'variant_builder' => [
                'active_groups' => ['warna'],
                'warna' => [
                    ['value' => 'Black'],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
            'variant_rows' => [
                [
                    'option1_value' => 'Black',
                    'sku' => 'DEFAULT-WEIGHT-BLK',
                    'price_amount' => 125000,
                    'cost_price' => 70000,
                    'stock_on_hand' => 5,
                ],
            ],
        ]);

        $product = Product::query()
            ->where('store_id', $store->id)
            ->where('title', 'Default Variant Weight')
            ->first();

        self::assertNotNull($product);
        $response->assertRedirect("/admin/products/{$product->id}/edit");
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'weight_grams' => 500,
        ]);
        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'sku' => 'DEFAULT-WEIGHT-BLK',
            'weight_grams' => 500,
        ]);
    }

    public function test_filament_product_edit_deduplicates_existing_product_image_rows_on_load_and_save(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Duplicate Image Product',
            'slug' => 'duplicate-image-product',
            'kode_barang' => 'BRG-DUPLICATE-IMAGE',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
        ]);

        $imagePath = "s/{$store->id}/products/{$product->id}/images/duplicate.png";
        Storage::disk('public')->put($imagePath, 'image');

        foreach (range(0, 3) as $position) {
            ProductImage::query()->create([
                'product_id' => $product->id,
                'url' => $imagePath,
                'position' => $position,
                'alt_text' => null,
            ]);
        }

        $this->actingAs($user);

        Livewire::test(ProductEdit::class, ['product' => $product])
            ->assertCount('data.product_images', 1)
            ->call('save')
            ->assertRedirect("/admin/products/{$product->id}/edit");

        self::assertSame(1, ProductImage::query()->where('product_id', $product->id)->count());
        $this->assertDatabaseHas('product_images', [
            'product_id' => $product->id,
            'url' => $imagePath,
            'position' => 0,
        ]);
    }

    public function test_filament_product_edit_repeated_save_is_idempotent_for_child_records(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Stable Save Product',
            'slug' => 'stable-save-product',
            'kode_barang' => 'BRG-STABLE-SAVE',
            'description_html' => null,
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'option1_name' => 'Warna',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'variant_builder_json' => [
                'active_groups' => ['warna'],
                'warna' => [
                    ['value' => 'Black'],
                    ['value' => 'White'],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => "s/{$store->id}/products/{$product->id}/images/main.png",
            'position' => 0,
            'alt_text' => 'Main',
        ]);

        $product->specs()->createMany([
            ['key' => 'material', 'value' => 'Cotton', 'position' => 0],
            ['key' => 'origin', 'value' => 'Bandung', 'position' => 1],
        ]);

        $blackVariant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'STABLE-BLK',
            'option1_value' => 'Black',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'STABLE-WHT',
            'option1_value' => 'White',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'stock_on_hand' => 7,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user);

        $originalVariantIds = ProductVariant::query()
            ->where('product_id', $product->id)
            ->orderBy('id')
            ->pluck('id')
            ->all();

        Livewire::test(ProductEdit::class, ['product' => $product])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect("/admin/products/{$product->id}/edit");

        Livewire::test(ProductEdit::class, ['product' => $product->fresh()])
            ->call('save')
            ->assertRedirect("/admin/products/{$product->id}/edit");

        self::assertSame(1, ProductImage::query()->where('product_id', $product->id)->count());
        self::assertSame(2, ProductVariant::query()->where('product_id', $product->id)->count());
        self::assertSame(2, $product->specs()->count());
        self::assertSame(
            $originalVariantIds,
            ProductVariant::query()
                ->where('product_id', $product->id)
                ->orderBy('id')
                ->pluck('id')
                ->all(),
        );
        self::assertSame(0, StockMovement::query()->where('variant_id', $blackVariant->id)->count());
    }

    public function test_variant_image_assignment_deduplicates_existing_image_rows_on_save(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Variant Duplicate Image Product',
            'slug' => 'variant-duplicate-image-product',
            'kode_barang' => 'BRG-VARIANT-DUPLICATE-IMAGE',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => true,
            'track_inventory' => true,
            'option1_name' => 'Warna',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'VARIANT-DUP-BLK',
            'option1_value' => 'Black',
            'price_amount' => 125000,
            'cost_price' => 70000,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $imagePath = "s/{$store->id}/products/{$product->id}/variants/{$variant->id}/images/duplicate.png";
        Storage::disk('public')->put($imagePath, 'image');

        foreach (range(0, 1) as $position) {
            VariantImage::query()->create([
                'variant_id' => $variant->id,
                'url' => $imagePath,
                'position' => $position,
                'alt_text' => null,
            ]);
        }

        $this->actingAs($user)
            ->put("/admin/products/{$product->id}/variants/{$variant->id}/images", [
                'images' => [
                    ['existing_url' => $imagePath, 'alt_text' => 'Black', 'position' => 0],
                    ['existing_url' => $imagePath, 'alt_text' => 'Black duplicate', 'position' => 1],
                ],
                'primary_row' => '0',
            ])
            ->assertRedirect("/admin/products/{$product->id}/edit");

        self::assertSame(1, VariantImage::query()->where('variant_id', $variant->id)->count());
        $this->assertDatabaseHas('variant_images', [
            'variant_id' => $variant->id,
            'url' => $imagePath,
            'position' => 0,
        ]);
    }

    public function test_store_admin_can_save_three_group_variant_builder_rows(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        Livewire::test(ProductCreate::class)
            ->set('data.title', 'Three Group Variant Product')
            ->set('data.kode_barang', 'BRG-THREE-GROUP')
            ->set('data.description_html', '<p>Three group variant product</p>')
            ->set('data.price_amount', 125000)
            ->set('data.cost_price', 70000)
            ->set('data.compare_at_price_amount', 145000)
            ->set('data.weight_grams', 240)
            ->set('data.is_published', false)
            ->set('data.product_type', 'fashion')
            ->set('data.has_variants', true)
            ->call('activateVariantGroup', 'warna')
            ->call('activateVariantGroup', 'ukuran')
            ->call('activateVariantGroup', 'lainnya')
            ->set('data.variant_builder.warna', [
                ['value' => 'Black', 'image' => null],
                ['value' => 'White', 'image' => null],
            ])
            ->set('data.variant_builder.ukuran', [
                ['value' => 'M', 'image' => null],
            ])
            ->set('data.variant_builder.lainnya', [
                ['group_name' => 'Material', 'value' => 'Cotton', 'image' => null],
            ])
            ->call('syncVariantRowsFromBuilder')
            ->set('data.variant_rows.0.sku', 'COST-BLK-M-COTTON')
            ->set('data.variant_rows.0.price_amount', 125000)
            ->set('data.variant_rows.0.cost_price', 72000)
            ->set('data.variant_rows.0.compare_at_price_amount', 145000)
            ->set('data.variant_rows.0.weight_grams', 240)
            ->set('data.variant_rows.0.stock_on_hand', 8)
            ->set('data.variant_rows.1.sku', 'COST-WHT-M-COTTON')
            ->set('data.variant_rows.1.price_amount', 130000)
            ->set('data.variant_rows.1.cost_price', 71000)
            ->set('data.variant_rows.1.compare_at_price_amount', 150000)
            ->set('data.variant_rows.1.weight_grams', 250)
            ->set('data.variant_rows.1.stock_on_hand', 5)
            ->call('save')
            ->assertRedirect('/admin/products/1/edit');

        $product = Product::query()->where('store_id', $store->id)->latest('id')->first();

        self::assertNotNull($product);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'cost_price' => 70000,
        ]);

        self::assertSame(['warna', 'ukuran', 'lainnya'], $product->variant_builder_json['active_groups'] ?? []);

        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'sku' => 'COST-BLK-M-COTTON',
            'option1_value' => 'Black',
            'option2_value' => 'M',
            'option3_value' => 'Cotton',
            'price_amount' => 125000,
            'cost_price' => 72000,
            'compare_at_price_amount' => 145000,
            'weight_grams' => 240,
        ]);

        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'sku' => 'COST-WHT-M-COTTON',
            'option1_value' => 'White',
            'option2_value' => 'M',
            'option3_value' => 'Cotton',
            'cost_price' => 71000,
            'compare_at_price_amount' => 150000,
            'weight_grams' => 250,
        ]);
    }

    public function test_filament_product_edit_persists_deleted_variant_rows(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Variant Delete Product',
            'kode_barang' => 'BRG-VARIANT-DELETE',
            'slug' => 'variant-delete-product',
            'description_html' => null,
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'variant_builder_json' => [
                'active_groups' => ['warna'],
                'warna' => [
                    ['value' => 'Black'],
                    ['value' => 'White'],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
            'option1_name' => 'Warna',
            'option2_name' => null,
            'price_amount' => 120000,
            'cost_price' => 70000,
            'compare_at_price_amount' => null,
            'weight_grams' => 500,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $blackVariant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'DELETE-BLK',
            'option1_value' => 'Black',
            'option2_value' => null,
            'option3_value' => null,
            'price_amount' => 120000,
            'cost_price' => 70000,
            'compare_at_price_amount' => null,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'DELETE-WHT',
            'option1_value' => 'White',
            'option2_value' => null,
            'option3_value' => null,
            'price_amount' => 120000,
            'cost_price' => 70000,
            'compare_at_price_amount' => null,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(ProductEdit::class, ['product' => $product])
            ->set('data.variant_rows', [[
                'id' => $blackVariant->id,
                'option1_value' => 'Black',
                'option2_value' => null,
                'option3_value' => null,
                'sku' => 'DELETE-BLK',
                'price_amount' => 120000,
                'cost_price' => 70000,
                'compare_at_price_amount' => null,
                'weight_grams' => 500,
                'stock_on_hand' => 5,
            ]])
            ->call('save')
            ->assertRedirect("/admin/products/{$product->id}/edit");

        self::assertSame(
            ['DELETE-BLK'],
            $product->variants()->orderBy('sku')->pluck('sku')->all(),
        );
    }

    public function test_filament_product_edit_converts_to_simple_product_when_last_variant_is_deleted(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Last Variant Delete Product',
            'kode_barang' => 'BRG-LAST-VARIANT-DELETE',
            'slug' => 'last-variant-delete-product',
            'description_html' => null,
            'product_type' => 'fashion',
            'has_variants' => true,
            'track_inventory' => true,
            'variant_builder_json' => [
                'active_groups' => ['warna'],
                'warna' => [
                    ['value' => 'Black'],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
            'option1_name' => 'Warna',
            'option2_name' => null,
            'price_amount' => 120000,
            'cost_price' => 70000,
            'compare_at_price_amount' => null,
            'weight_grams' => 500,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'LAST-BLK',
            'option1_value' => 'Black',
            'option2_value' => null,
            'option3_value' => null,
            'price_amount' => 120000,
            'cost_price' => 70000,
            'compare_at_price_amount' => null,
            'weight_grams' => 500,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user);

        Livewire::test(ProductEdit::class, ['product' => $product])
            ->set('data.variant_rows', [])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect("/admin/products/{$product->id}/edit");

        $product->refresh();

        self::assertFalse($product->has_variants);
        self::assertNull($product->variant_builder_json);
        self::assertSame(1, $product->variants()->count());

        $defaultVariant = $product->variants()->sole();

        self::assertTrue($defaultVariant->is_default);
        self::assertNull($defaultVariant->option1_value);
    }

    public function test_store_admin_can_create_simple_product_with_images_specs_and_default_variant(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->post('/admin/products', [
            'title' => 'Everyday Tee',
            'kode_barang' => 'BRG-001',
            'description_html' => 'Soft cotton t-shirt',
            'price_amount' => 120000,
            'cost_price' => 70000,
            'compare_at_price_amount' => 150000,
            'weight_grams' => 250,
            'status' => 'draft',
            'product_type' => 'fashion',
            'simple_stock' => 12,
            'simple_sku' => 'TEE-DEFAULT',
            'product_images' => [
                ['url' => 'https://cdn.local/tee-main.jpg', 'alt_text' => 'Front', 'position' => 0],
                ['url' => 'https://cdn.local/tee-back.jpg', 'alt_text' => 'Back', 'position' => 1],
            ],
            'specs' => [
                'material' => '100% cotton',
                'fit_model' => 'Regular fit',
                'length' => 'Standard',
                'care_instructions' => 'Machine wash cold',
            ],
        ]);

        $product = Product::query()->where('store_id', $store->id)->first();

        self::assertNotNull($product);
        $response->assertRedirect("/admin/products/{$product->id}/edit");

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'store_id' => $store->id,
            'title' => 'Everyday Tee',
            'kode_barang' => 'BRG-001',
            'status' => 'draft',
            'has_variants' => false,
            'product_type' => 'fashion',
            'price_amount' => 120000,
            'weight_grams' => 250,
        ]);

        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'sku' => 'TEE-DEFAULT',
            'stock_on_hand' => 12,
            'is_default' => true,
        ]);

        $this->assertDatabaseHas('product_images', [
            'product_id' => $product->id,
            'url' => 'https://cdn.local/tee-main.jpg',
            'position' => 0,
        ]);

        $this->assertDatabaseHas('product_attributes', [
            'product_id' => $product->id,
            'key' => 'material',
            'value' => '100% cotton',
        ]);
    }

    public function test_creating_simple_product_persists_track_inventory_default_true(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->post('/admin/products', [
            'title' => 'Tracked Product',
            'kode_barang' => 'TRK-001',
            'description_html' => null,
            'price_amount' => 100000,
            'cost_price' => 55000,
            'weight_grams' => 250,
            'status' => 'draft',
            'product_type' => 'general',
            'simple_stock' => 5,
            'simple_sku' => 'TRK-SIMPLE',
        ]);

        $product = Product::query()->where('store_id', $store->id)->where('title', 'Tracked Product')->firstOrFail();

        $this->assertTrue((bool) $product->track_inventory);
    }

    public function test_creating_simple_product_can_persist_track_inventory_false(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->post('/admin/products', [
            'title' => 'Untracked Product',
            'kode_barang' => 'TRK-002',
            'description_html' => null,
            'price_amount' => 100000,
            'cost_price' => 55000,
            'weight_grams' => 250,
            'status' => 'draft',
            'product_type' => 'general',
            'track_inventory' => '0',
            'simple_stock' => 5,
            'simple_sku' => 'TRK-SIMPLE-2',
        ]);

        $product = Product::query()->where('store_id', $store->id)->where('title', 'Untracked Product')->firstOrFail();

        $this->assertFalse((bool) $product->track_inventory);
    }

    public function test_updating_simple_product_stock_writes_manual_remove_stock_movement(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Tracked Product',
            'kode_barang' => 'TRK-003',
            'slug' => 'tracked-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'TRK-003-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 8,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        $this->actingAs($user)->put('/admin/products/'.$product->id, [
            'title' => 'Tracked Product',
            'kode_barang' => 'TRK-003',
            'description_html' => null,
            'price_amount' => 100000,
            'cost_price' => 60000,
            'weight_grams' => 200,
            'status' => 'draft',
            'product_type' => 'general',
            'track_inventory' => '0',
            'simple_stock' => 3,
            'simple_sku' => 'TRK-003-DEFAULT',
        ])->assertRedirect('/admin/products/'.$product->id.'/edit');

        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'actor_user_id' => $user->id,
            'event_type' => 'manual_remove',
            'quantity_delta' => -5,
            'stock_before' => 8,
            'stock_after' => 3,
            'reserved_before' => 0,
            'reserved_after' => 0,
            'reference_type' => Product::class,
            'reference_id' => $product->id,
        ]);
    }

    public function test_kode_barang_is_required_when_saving_a_product(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)
            ->from('/admin/products/create')
            ->post('/admin/products', [
                'title' => 'Missing Code Product',
                'price_amount' => 120000,
                'cost_price' => 70000,
                'weight_grams' => 250,
                'status' => 'draft',
                'product_type' => 'fashion',
            ]);

        $response->assertRedirect('/admin/products/create');
        $response->assertSessionHasErrors(['kode_barang']);
    }

    public function test_variant_generation_persists_submitted_variant_rows_from_builder_combinations(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->post('/admin/products', [
            'title' => 'Variant Tee',
            'kode_barang' => 'BRG-VARIANT',
            'price_amount' => 130000,
            'cost_price' => 72000,
            'weight_grams' => 300,
            'status' => 'active',
            'product_type' => 'fashion',
            'has_variants' => '1',
            'variant_builder' => [
                'active_groups' => ['warna', 'ukuran'],
                'warna' => [
                    ['value' => 'Red'],
                    ['value' => 'Blue'],
                ],
                'ukuran' => [
                    ['value' => 'S'],
                    ['value' => 'M'],
                ],
            ],
            'variant_rows' => [
                [
                    'option1_value' => 'Red',
                    'option2_value' => 'S',
                    'sku' => 'TEE-RED-S',
                    'price_amount' => 130000,
                    'cost_price' => 72000,
                    'weight_grams' => 300,
                    'stock_on_hand' => 8,
                ],
                [
                    'option1_value' => 'Red',
                    'option2_value' => 'M',
                    'sku' => 'TEE-RED-M',
                    'price_amount' => 132000,
                    'cost_price' => 73000,
                    'weight_grams' => 305,
                    'stock_on_hand' => 6,
                ],
                [
                    'option1_value' => 'Blue',
                    'option2_value' => 'S',
                    'sku' => 'TEE-BLUE-S',
                    'price_amount' => 131000,
                    'cost_price' => 72500,
                    'weight_grams' => 302,
                    'stock_on_hand' => 5,
                ],
                [
                    'option1_value' => 'Blue',
                    'option2_value' => 'M',
                    'sku' => 'TEE-BLUE-M',
                    'price_amount' => 133000,
                    'cost_price' => 73500,
                    'weight_grams' => 307,
                    'stock_on_hand' => 4,
                ],
            ],
        ]);

        $product = Product::query()->where('store_id', $store->id)->where('title', 'Variant Tee')->first();

        self::assertNotNull($product);
        $response->assertRedirect("/admin/products/{$product->id}/edit");

        $this->assertDatabaseCount('product_variants', 4);
        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'option1_value' => 'Red',
            'option2_value' => 'S',
        ]);
        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'option1_value' => 'Blue',
            'option2_value' => 'M',
        ]);
    }

    public function test_three_connected_variant_groups_are_accepted_with_required_variant_fields(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)
            ->post('/admin/products', [
                'title' => 'Three Group Product',
                'kode_barang' => 'BRG-THREE-GROUP-HTTP',
                'price_amount' => 90000,
                'cost_price' => 45000,
                'weight_grams' => 250,
                'status' => 'draft',
                'product_type' => 'general',
                'has_variants' => '1',
                'variant_builder' => [
                    'active_groups' => ['warna', 'ukuran', 'lainnya'],
                    'warna' => [
                        ['value' => 'Black'],
                    ],
                    'ukuran' => [
                        ['value' => 'M'],
                    ],
                    'lainnya' => [
                        ['group_name' => 'Material', 'value' => 'Cotton'],
                    ],
                ],
                'variant_rows' => [
                    [
                        'option1_value' => 'Black',
                        'option2_value' => 'M',
                        'option3_value' => 'Cotton',
                        'sku' => 'THREE-BLK-M-COTTON',
                        'price_amount' => 90000,
                        'cost_price' => 45000,
                        'weight_grams' => 250,
                        'stock_on_hand' => 7,
                    ],
                ],
            ]);

        $product = Product::query()
            ->where('store_id', $store->id)
            ->where('title', 'Three Group Product')
            ->first();

        self::assertNotNull($product);
        $response->assertRedirect("/admin/products/{$product->id}/edit");
        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'option1_value' => 'Black',
            'option2_value' => 'M',
            'option3_value' => 'Cotton',
        ]);
    }

    public function test_variant_image_resolution_uses_product_fallback_when_variant_has_no_images(): void
    {
        $product = Product::query()->create([
            'store_id' => $this->createStoreForUser(User::factory()->create(), 'tokoku')->id,
            'status' => 'active',
            'title' => 'Fallback Product',
            'slug' => 'fallback-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => true,
            'option1_name' => 'Size',
            'option2_name' => null,
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => 'https://cdn.local/fallback-a.jpg',
            'position' => 0,
            'alt_text' => null,
        ]);
        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => 'https://cdn.local/fallback-b.jpg',
            'position' => 1,
            'alt_text' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'SKU-1',
            'option1_value' => 'One Size',
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $resolvedFallbackUrls = $variant->fresh()->load('images', 'product.images')
            ->resolvedImages()
            ->pluck('url')
            ->all();

        self::assertSame([
            'https://cdn.local/fallback-a.jpg',
            'https://cdn.local/fallback-b.jpg',
        ], $resolvedFallbackUrls);

        VariantImage::query()->create([
            'variant_id' => $variant->id,
            'url' => 'https://cdn.local/variant-only.jpg',
            'position' => 0,
            'alt_text' => null,
        ]);

        $resolvedVariantUrls = $variant->fresh()->load('images', 'product.images')
            ->resolvedImages()
            ->pluck('url')
            ->all();

        self::assertSame([
            'https://cdn.local/variant-only.jpg',
        ], $resolvedVariantUrls);
    }

    public function test_variant_image_resolution_uses_variant_builder_images_before_product_fallback(): void
    {
        $product = Product::query()->create([
            'store_id' => $this->createStoreForUser(User::factory()->create(), 'tokoku')->id,
            'status' => 'active',
            'title' => 'Builder Image Product',
            'slug' => 'builder-image-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => true,
            'variant_builder_json' => [
                'active_groups' => ['warna', 'ukuran'],
                'warna' => [
                    ['value' => 'Black', 'image_url' => 'https://cdn.local/builder-black.jpg', 'image_alt_text' => 'Black'],
                ],
                'ukuran' => [
                    ['value' => 'M', 'image_url' => 'https://cdn.local/builder-size-m.jpg', 'image_alt_text' => 'Size M'],
                ],
                'lainnya' => [],
            ],
            'option1_name' => 'Warna',
            'option2_name' => 'Ukuran',
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => 'https://cdn.local/product-fallback.jpg',
            'position' => 0,
            'alt_text' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'BUILDER-BLK-M',
            'option1_value' => 'Black',
            'option2_value' => 'M',
            'price_amount' => null,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $resolvedUrls = $variant->fresh()->load('images', 'product.images')
            ->resolvedImages()
            ->pluck('url')
            ->all();

        self::assertSame([
            'https://cdn.local/builder-black.jpg',
            'https://cdn.local/builder-size-m.jpg',
        ], $resolvedUrls);
    }

    public function test_variant_image_resolution_uses_multiple_variant_builder_option_images(): void
    {
        $product = Product::query()->create([
            'store_id' => $this->createStoreForUser(User::factory()->create(), 'tokoku')->id,
            'status' => 'active',
            'title' => 'Builder Option Gallery Product',
            'slug' => 'builder-option-gallery-product',
            'description_html' => null,
            'product_type' => 'skincare',
            'has_variants' => true,
            'variant_builder_json' => [
                'active_groups' => ['ukuran'],
                'warna' => [],
                'ukuran' => [
                    [
                        'value' => '50ml',
                        'image_url' => 'https://cdn.local/50-front.jpg',
                        'image_alt_text' => '50ml front',
                        'images' => [
                            ['url' => 'https://cdn.local/50-front.jpg', 'alt_text' => '50ml front', 'position' => 0],
                            ['url' => 'https://cdn.local/50-detail.jpg', 'alt_text' => '50ml detail', 'position' => 1],
                        ],
                    ],
                ],
                'lainnya' => [],
            ],
            'option1_name' => 'Ukuran',
            'option2_name' => null,
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => 'https://cdn.local/product-fallback.jpg',
            'position' => 0,
            'alt_text' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'BUILDER-50',
            'option1_value' => '50ml',
            'price_amount' => null,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $resolvedUrls = $variant->fresh()->load('images', 'product.images')
            ->resolvedImages()
            ->pluck('url')
            ->all();

        self::assertSame([
            'https://cdn.local/50-front.jpg',
            'https://cdn.local/50-detail.jpg',
        ], $resolvedUrls);
    }

    public function test_variant_image_resolution_respects_variant_builder_group_order(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Size First Variant Image Product',
            'slug' => 'size-first-variant-image-product',
            'description_html' => null,
            'product_type' => 'fashion',
            'has_variants' => true,
            'variant_builder_json' => [
                'active_groups' => ['ukuran'],
                'warna' => [],
                'ukuran' => [
                    ['value' => 'XS', 'image_url' => 'https://cdn.local/size-xs.jpg', 'image_alt_text' => 'XS'],
                ],
                'lainnya' => [],
            ],
            'option1_name' => 'Ukuran',
            'option2_name' => null,
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'weight_grams' => 500,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => 'https://cdn.local/product-fallback.jpg',
            'position' => 0,
            'alt_text' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'SIZE-XS',
            'option1_value' => 'XS',
            'option2_value' => null,
            'price_amount' => 100000,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        self::assertSame(
            ['https://cdn.local/size-xs.jpg'],
            $variant->fresh()->load('images', 'product.images')
                ->resolvedImages()
                ->pluck('url')
                ->all(),
        );

        $this->actingAs($user)
            ->get("/admin/products/{$product->id}/edit")
            ->assertOk()
            ->assertSee('Foto varian')
            ->assertSee('https://cdn.local/size-xs.jpg', false);
    }

    public function test_products_index_thumbnail_uses_variant_builder_image_when_product_has_no_product_image(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Builder Thumbnail Product',
            'slug' => 'builder-thumbnail-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => true,
            'variant_builder_json' => [
                'active_groups' => ['warna'],
                'warna' => [
                    ['value' => 'Black', 'image_url' => 'https://cdn.local/builder-thumbnail.jpg', 'image_alt_text' => 'Black'],
                ],
                'ukuran' => [],
                'lainnya' => [],
            ],
            'option1_name' => 'Warna',
            'option2_name' => null,
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'BUILDER-THUMB-BLK',
            'option1_value' => 'Black',
            'price_amount' => null,
            'stock_on_hand' => 5,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user)
            ->get('/admin/products')
            ->assertOk()
            ->assertSee('https://cdn.local/builder-thumbnail.jpg', false);
    }

    public function test_products_index_can_search_by_kode_barang(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'First Product',
            'kode_barang' => 'BRG-ALPHA',
            'slug' => 'first-product',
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

        Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Second Product',
            'kode_barang' => 'BRG-BETA',
            'slug' => 'second-product',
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

        $this->actingAs($user)
            ->get('/admin/products?search=BRG-BETA')
            ->assertOk()
            ->assertSee('Second Product')
            ->assertDontSee('First Product');
    }

    public function test_products_index_is_paginated(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        foreach (range(1, 16) as $index) {
            Product::query()->create([
                'store_id' => $store->id,
                'status' => 'active',
                'title' => sprintf('Paged Product [%02d]', $index),
                'kode_barang' => 'BRG-'.$index,
                'slug' => sprintf('paged-product-%02d', $index),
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
                'created_at' => now()->startOfDay()->addSeconds($index),
                'updated_at' => now()->startOfDay()->addSeconds($index),
            ]);
        }

        $pageOne = $this->actingAs($user)->get('/admin/products');
        $pageOne
            ->assertOk()
            ->assertSee('Paged Product [16]')
            ->assertSee('Paged Product [02]')
            ->assertDontSee('Paged Product [01]');

        $pageTwo = $this->actingAs($user)->get('/admin/products?page=2');
        $pageTwo
            ->assertOk()
            ->assertSee('Paged Product [01]')
            ->assertDontSee('Paged Product [16]');
    }

    public function test_single_product_mode_can_assign_and_clear_homepage_main_product(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku', 'single_product');

        $this->actingAs($user)->post('/admin/products', [
            'title' => 'Hero Product',
            'kode_barang' => 'BRG-HERO',
            'price_amount' => 250000,
            'cost_price' => 140000,
            'weight_grams' => 350,
            'status' => 'active',
            'product_type' => 'general',
            'set_as_homepage_main_product' => '1',
        ])->assertRedirect();

        $product = Product::query()->where('store_id', $store->id)->first();

        self::assertNotNull($product);
        $store->refresh();
        self::assertSame($product->id, $store->hero_product_id);

        $this->actingAs($user)->put("/admin/products/{$product->id}", [
            'title' => 'Hero Product',
            'kode_barang' => 'BRG-HERO',
            'price_amount' => 250000,
            'cost_price' => 140000,
            'weight_grams' => 350,
            'status' => 'active',
            'product_type' => 'general',
        ])->assertRedirect("/admin/products/{$product->id}/edit");

        $store->refresh();
        self::assertNull($store->hero_product_id);
    }

    public function test_variant_image_assignment_endpoint_saves_multiple_images_with_primary_marker(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Variant Image Product',
            'slug' => 'variant-image-product',
            'description_html' => null,
            'product_type' => 'fashion',
            'has_variants' => true,
            'option1_name' => 'Color',
            'option2_name' => 'Size',
            'price_amount' => 120000,
            'compare_at_price_amount' => null,
            'weight_grams' => 240,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'RED-S',
            'option1_value' => 'Red',
            'option2_value' => 'S',
            'price_amount' => null,
            'stock_on_hand' => 8,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $response = $this->actingAs($user)->put("/admin/products/{$product->id}/variants/{$variant->id}/images", [
            'images' => [
                'row_a' => ['url' => 'https://cdn.local/a.jpg', 'alt_text' => 'A', 'position' => 3],
                'row_b' => ['url' => 'https://cdn.local/b.jpg', 'alt_text' => 'B', 'position' => 1],
            ],
            'primary_row' => 'row_a',
        ]);

        $response->assertRedirect("/admin/products/{$product->id}/edit");

        $savedUrls = VariantImage::query()
            ->where('variant_id', $variant->id)
            ->orderBy('position')
            ->pluck('url')
            ->all();

        self::assertSame([
            'https://cdn.local/a.jpg',
            'https://cdn.local/b.jpg',
        ], $savedUrls);
    }

    public function test_store_admin_can_duplicate_a_product_and_duplicate_clears_kode_barang(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Original Product',
            'kode_barang' => 'BRG-ORIGINAL',
            'slug' => 'original-product',
            'description_html' => 'Original description',
            'product_type' => 'fashion',
            'has_variants' => true,
            'option1_name' => 'Color',
            'option2_name' => 'Size',
            'price_amount' => 120000,
            'compare_at_price_amount' => 150000,
            'weight_grams' => 240,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => 'https://cdn.local/original.jpg',
            'position' => 0,
            'alt_text' => 'Original',
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'ORIGINAL-S',
            'option1_value' => 'Black',
            'option2_value' => 'S',
            'price_amount' => 125000,
            'stock_on_hand' => 8,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        VariantImage::query()->create([
            'variant_id' => $variant->id,
            'url' => 'https://cdn.local/original-variant.jpg',
            'position' => 0,
            'alt_text' => 'Original variant',
        ]);

        $product->specs()->create([
            'key' => 'material',
            'value' => 'Cotton',
            'position' => 0,
        ]);

        $response = $this->actingAs($user)->post("/admin/products/{$product->id}/duplicate");

        $duplicate = Product::query()
            ->where('store_id', $store->id)
            ->where('id', '!=', $product->id)
            ->latest('id')
            ->first();

        self::assertNotNull($duplicate);
        $response->assertRedirect("/admin/products/{$duplicate->id}/edit");

        $this->assertDatabaseHas('products', [
            'id' => $duplicate->id,
            'store_id' => $store->id,
            'title' => 'Original Product',
            'kode_barang' => null,
            'status' => 'draft',
            'product_type' => 'fashion',
        ]);

        self::assertNotSame($product->slug, $duplicate->slug);
        self::assertSame(1, $duplicate->images()->count());
        self::assertSame(1, $duplicate->variants()->count());
        self::assertSame(1, $duplicate->specs()->count());
        self::assertSame(1, $duplicate->variants()->first()->images()->count());
    }

    public function test_filament_products_table_duplicate_action_redirects_without_type_error(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Action Duplicate Product',
            'kode_barang' => 'BRG-ACTION-DUPLICATE',
            'slug' => 'action-duplicate-product',
            'description_html' => 'Original description',
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 120000,
            'compare_at_price_amount' => null,
            'weight_grams' => 240,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'ACTION-DUPLICATE-DEFAULT',
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 8,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(Products::class)
            ->callTableAction('duplicate', $product)
            ->assertHasNoErrors()
            ->assertRedirect('/admin/products/2/edit');

        $duplicate = Product::query()
            ->where('store_id', $store->id)
            ->where('id', '!=', $product->id)
            ->latest('id')
            ->first();

        self::assertNotNull($duplicate);
        self::assertSame('Action Duplicate Product', $duplicate->title);
        self::assertNull($duplicate->kode_barang);
    }

    public function test_store_admin_can_archive_and_delete_products(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Manageable Product',
            'kode_barang' => 'BRG-MANAGE',
            'slug' => 'manageable-product',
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

        $this->actingAs($user)
            ->post("/admin/products/{$product->id}/archive")
            ->assertRedirect('/admin/products');

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'status' => 'archived',
        ]);

        $this->actingAs($user)
            ->delete("/admin/products/{$product->id}")
            ->assertRedirect('/admin/products');

        $this->assertDatabaseMissing('products', [
            'id' => $product->id,
        ]);
    }

    public function test_store_admin_can_run_bulk_archive_and_bulk_delete_actions(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $archiveA = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Archive A',
            'kode_barang' => 'BRG-A',
            'slug' => 'archive-a',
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

        $archiveB = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Archive B',
            'kode_barang' => 'BRG-B',
            'slug' => 'archive-b',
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

        $deleteTarget = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Delete Target',
            'kode_barang' => 'BRG-DELETE',
            'slug' => 'delete-target',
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

        $this->actingAs($user)
            ->post('/admin/products/bulk', [
                'action' => 'archive',
                'product_ids' => [$archiveA->id, $archiveB->id],
            ])
            ->assertRedirect('/admin/products');

        $this->assertDatabaseHas('products', [
            'id' => $archiveA->id,
            'status' => 'archived',
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $archiveB->id,
            'status' => 'archived',
        ]);

        $this->actingAs($user)
            ->post('/admin/products/bulk', [
                'action' => 'delete',
                'product_ids' => [$deleteTarget->id],
            ])
            ->assertRedirect('/admin/products');

        $this->assertDatabaseMissing('products', [
            'id' => $deleteTarget->id,
        ]);
    }

    public function test_product_bulk_route_rejects_foreign_ids_without_partial_action(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');

        $ownedProduct = $this->createSimpleProduct($store, [
            'title' => 'Owned Bulk Product',
            'kode_barang' => 'BRG-OWNED-BULK',
            'slug' => 'owned-bulk-product',
            'status' => 'active',
        ]);
        $foreignProduct = $this->createSimpleProduct($otherStore, [
            'title' => 'Foreign Bulk Product',
            'kode_barang' => 'BRG-FOREIGN-BULK',
            'slug' => 'foreign-bulk-product',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->post('/admin/products/bulk', [
                'action' => 'archive',
                'product_ids' => [$ownedProduct->id, $foreignProduct->id],
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('products', [
            'id' => $ownedProduct->id,
            'store_id' => $store->id,
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('products', [
            'id' => $foreignProduct->id,
            'store_id' => $otherStore->id,
            'status' => 'active',
        ]);
    }

    private function createStoreForUser(User $user, string $handle, string $storefrontMode = 'catalog'): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => $storefrontMode,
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createSimpleProduct(Store $store, array $attributes = []): Product
    {
        return Product::query()->create(array_merge([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => 'Security Product',
            'kode_barang' => 'BRG-SECURITY',
            'slug' => 'security-product',
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'track_inventory' => true,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 100000,
            'cost_price' => 60000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ], $attributes));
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
