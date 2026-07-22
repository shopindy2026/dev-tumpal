<?php

namespace Tests\Feature;

use App\Filament\Pages\StoreSettings;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Models\VariantImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MerchantMediaUploadHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'media.disk' => 'public',
            'app.url' => 'http://localhost',
        ]);
    }

    public function test_merchant_can_upload_store_logo_and_persist_a_storage_key(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->put('/admin/settings/store', [
                'store_name' => 'Tokoku',
                'contact_email' => 'owner@tokoku.test',
                'contact_phone' => '08123456789',
                'logo_file' => UploadedFile::fake()->image('logo.png', 240, 240),
            ])
            ->assertRedirect('/admin/settings/store')
            ->assertSessionHas('status', 'Store settings updated');

        $store->refresh();
        $logoPath = $store->getRawOriginal('logo_path');

        self::assertIsString($logoPath);
        self::assertStringStartsWith("s/{$store->id}/branding/logo/", $logoPath);
        self::assertStringNotContainsString('http://', $logoPath);
        self::assertStringNotContainsString('https://', $logoPath);
        Storage::disk('public')->assertExists($logoPath);
        self::assertSame(Storage::disk('public')->url($logoPath), $store->logo_url);
    }

    public function test_store_logo_can_be_replaced_and_removed_safely(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->put('/admin/settings/store', [
            'store_name' => 'Tokoku',
            'contact_email' => null,
            'contact_phone' => null,
            'logo_file' => UploadedFile::fake()->image('logo-a.png', 240, 240),
        ]);

        $store->refresh();
        $firstPath = $store->getRawOriginal('logo_path');

        $this->actingAs($user)->put('/admin/settings/store', [
            'store_name' => 'Tokoku',
            'contact_email' => null,
            'contact_phone' => null,
            'logo_file' => UploadedFile::fake()->image('logo-b.png', 240, 240),
        ]);

        $store->refresh();
        $secondPath = $store->getRawOriginal('logo_path');

        self::assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);

        $this->actingAs($user)->put('/admin/settings/store', [
            'store_name' => 'Tokoku',
            'contact_email' => null,
            'contact_phone' => null,
            'remove_logo' => '1',
        ]);

        $store->refresh();
        self::assertNull($store->getRawOriginal('logo_path'));
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_store_logo_existing_path_must_belong_to_current_store_branding_media(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');
        $foreignPath = "s/{$otherStore->id}/branding/logo/foreign.png";

        Storage::disk('public')->put($foreignPath, 'foreign-logo');

        $this->actingAs($user)
            ->from('/admin/settings/store')
            ->put('/admin/settings/store', [
                'store_name' => 'Tokoku',
                'contact_email' => null,
                'contact_phone' => null,
                'logo_path' => $foreignPath,
            ])
            ->assertRedirect('/admin/settings/store')
            ->assertSessionHasErrors('logo_path');

        self::assertNull($store->fresh()->getRawOriginal('logo_path'));
    }

    public function test_store_logo_existing_path_rejects_unsafe_url_shapes(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        foreach (['//evil.example/logo.png', 'javascript://alert(1)', 'data:image/svg+xml,<svg></svg>', 'ftp://example.com/logo.png'] as $logoPath) {
            $this->actingAs($user)
                ->from('/admin/settings/store')
                ->put('/admin/settings/store', [
                    'store_name' => 'Tokoku',
                    'contact_email' => null,
                    'contact_phone' => null,
                    'logo_path' => $logoPath,
                ])
                ->assertRedirect('/admin/settings/store')
                ->assertSessionHasErrors('logo_path');
        }

        self::assertNull($store->fresh()->getRawOriginal('logo_path'));
    }

    public function test_store_logo_existing_path_accepts_current_store_branding_media_and_legacy_http_url(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $ownPath = "s/{$store->id}/branding/logo/existing.png";

        Storage::disk('public')->put($ownPath, 'own-logo');

        $this->actingAs($user)
            ->put('/admin/settings/store', [
                'store_name' => 'Tokoku',
                'contact_email' => null,
                'contact_phone' => null,
                'logo_path' => $ownPath,
            ])
            ->assertRedirect('/admin/settings/store');

        self::assertSame($ownPath, $store->fresh()->getRawOriginal('logo_path'));

        $this->actingAs($user)
            ->put('/admin/settings/store', [
                'store_name' => 'Tokoku',
                'contact_email' => null,
                'contact_phone' => null,
                'logo_path' => 'https://cdn.example.test/logo.png',
            ])
            ->assertRedirect('/admin/settings/store');

        self::assertSame('https://cdn.example.test/logo.png', $store->fresh()->getRawOriginal('logo_path'));
    }

    public function test_store_settings_screen_renders_existing_logo_preview(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $path = 's/'.$store->id.'/branding/logo/logo-preview.png';
        Storage::disk('public')->put($path, 'preview');

        $store->forceFill(['logo_path' => $path])->save();

        $this->actingAs($user)
            ->get('/admin/settings/store')
            ->assertOk()
            ->assertSee('Back to Settings')
            ->assertSee('/admin/settings', false)
            ->assertSee(__('Current logo'))
            ->assertSee('/storage/'.$path, false);
    }

    public function test_merchant_can_upload_svg_store_logo_and_persist_a_storage_key(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->put('/admin/settings/store', [
                'store_name' => 'Tokoku',
                'contact_email' => 'owner@tokoku.test',
                'contact_phone' => '08123456789',
                'logo_file' => UploadedFile::fake()
                    ->createWithContent(
                        'logo.svg',
                        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" rx="24" fill="#14532d"/></svg>'
                    )
                    ->mimeType('image/svg+xml'),
            ])
            ->assertRedirect('/admin/settings/store')
            ->assertSessionHas('status', 'Store settings updated');

        $store->refresh();
        $logoPath = $store->getRawOriginal('logo_path');

        self::assertIsString($logoPath);
        self::assertStringEndsWith('.svg', $logoPath);
        self::assertStringStartsWith("s/{$store->id}/branding/logo/", $logoPath);
        Storage::disk('public')->assertExists($logoPath);
        self::assertSame(Storage::disk('public')->url($logoPath), $store->logo_url);
    }

    public function test_store_logo_svg_upload_rejects_active_content(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->from('/admin/settings/store')
            ->put('/admin/settings/store', [
                'store_name' => 'Tokoku',
                'contact_email' => 'owner@tokoku.test',
                'contact_phone' => '08123456789',
                'logo_file' => UploadedFile::fake()
                    ->createWithContent(
                        'logo.svg',
                        '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><script>alert(1)</script><rect width="120" height="120"/></svg>'
                    )
                    ->mimeType('image/svg+xml'),
            ])
            ->assertRedirect('/admin/settings/store')
            ->assertSessionHasErrors('logo_file');

        self::assertNull($store->fresh()->getRawOriginal('logo_path'));
        self::assertSame([], Storage::disk('public')->allFiles("s/{$store->id}/branding/logo"));
    }

    public function test_store_settings_screen_advertises_svg_logo_upload_support(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->get('/admin/settings/store')
            ->assertOk()
            ->assertSee('SVG')
            ->assertSee('WEBP');
    }

    public function test_filament_store_settings_page_can_update_basic_store_fields(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        Livewire::actingAs($user)
            ->test(StoreSettings::class)
            ->fillForm([
                'store_name' => 'Tokoku Updated',
                'contact_email' => 'owner@tokoku.test',
                'contact_phone' => '08123456789',
                'remove_logo' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/settings/store');

        $this->assertDatabaseHas('stores', [
            'id' => $store->id,
            'name' => 'Tokoku Updated',
            'contact_email' => 'owner@tokoku.test',
            'contact_phone' => '08123456789',
        ]);
    }

    public function test_merchant_can_upload_product_image_and_resolve_it_through_storage(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->post('/admin/products', [
            'title' => 'Uploaded Tee',
            'kode_barang' => 'UP-TEE-1',
            'description_html' => 'Soft cotton tee',
            'price_amount' => 120000,
            'cost_price' => 70000,
            'compare_at_price_amount' => null,
            'weight_grams' => 250,
            'status' => 'draft',
            'product_type' => 'fashion',
            'simple_stock' => 5,
            'simple_sku' => 'UP-TEE-1',
            'product_images' => [
                ['upload' => UploadedFile::fake()->image('front.png', 800, 800), 'alt_text' => 'Front', 'position' => 0],
            ],
        ]);

        $product = Product::query()->where('store_id', $store->id)->firstOrFail();
        $image = ProductImage::query()->where('product_id', $product->id)->firstOrFail();
        $storedPath = $image->getRawOriginal('url');

        $response->assertRedirect("/admin/products/{$product->id}/edit");
        self::assertStringStartsWith("s/{$store->id}/products/{$product->id}/images/", $storedPath);
        Storage::disk('public')->assertExists($storedPath);
        self::assertSame(Storage::disk('public')->url($storedPath), $image->url);
    }

    public function test_product_image_existing_path_must_belong_to_current_store_media(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $product = $this->createProduct($store, 'Scoped Product');
        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');
        $foreignProduct = $this->createProduct($otherStore, 'Foreign Product');
        $foreignPath = "s/{$otherStore->id}/products/{$foreignProduct->id}/images/foreign.png";

        Storage::disk('public')->put($foreignPath, 'foreign-image');

        $this->actingAs($user)->put("/admin/products/{$product->id}", [
            'title' => 'Scoped Product',
            'kode_barang' => 'SCOPED-1',
            'description_html' => null,
            'price_amount' => 120000,
            'cost_price' => 70000,
            'compare_at_price_amount' => null,
            'weight_grams' => 250,
            'status' => 'draft',
            'product_type' => 'general',
            'simple_stock' => 3,
            'simple_sku' => 'SCOPED-1',
            'product_images' => [
                ['existing_url' => $foreignPath, 'alt_text' => 'Foreign', 'position' => 0],
            ],
        ])->assertSessionHasErrors('product_images');

        $this->assertDatabaseMissing('product_images', [
            'product_id' => $product->id,
            'url' => $foreignPath,
        ]);
    }

    public function test_product_image_can_be_removed_and_legacy_external_urls_still_render(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $product = $this->createProduct($store, 'Removal Product');
        $managedPath = "s/{$store->id}/products/{$product->id}/images/removal-image.png";
        Storage::disk('public')->put($managedPath, 'image');

        ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => $managedPath,
            'position' => 0,
            'alt_text' => 'Managed',
        ]);

        $legacy = ProductImage::query()->create([
            'product_id' => $product->id,
            'url' => 'https://cdn.example.test/product-legacy.jpg',
            'position' => 1,
            'alt_text' => 'Legacy',
        ]);

        self::assertSame('https://cdn.example.test/product-legacy.jpg', $legacy->fresh()->url);

        $this->actingAs($user)->put("/admin/products/{$product->id}", [
            'title' => 'Removal Product',
            'kode_barang' => 'REMOVE-1',
            'description_html' => null,
            'price_amount' => 120000,
            'cost_price' => 70000,
            'compare_at_price_amount' => null,
            'weight_grams' => 250,
            'status' => 'draft',
            'product_type' => 'general',
            'simple_stock' => 3,
            'simple_sku' => 'REMOVE-1',
            'product_images' => [],
        ])->assertRedirect("/admin/products/{$product->id}/edit");

        $this->assertDatabaseMissing('product_images', [
            'product_id' => $product->id,
            'url' => $managedPath,
        ]);
        Storage::disk('public')->assertMissing($managedPath);
    }

    public function test_merchant_can_upload_variant_image_and_resolve_it_through_storage(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $product = $this->createProduct($store, 'Variant Product');
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'VARIANT-1',
            'option1_value' => 'Red',
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 4,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user)->put("/admin/products/{$product->id}/variants/{$variant->id}/images", [
            'images' => [
                ['upload' => UploadedFile::fake()->image('variant.png', 800, 800), 'alt_text' => 'Variant front', 'position' => 0],
            ],
            'primary_row' => '0',
        ])->assertRedirect("/admin/products/{$product->id}/edit");

        $image = VariantImage::query()->where('variant_id', $variant->id)->firstOrFail();
        $storedPath = $image->getRawOriginal('url');

        self::assertStringStartsWith("s/{$store->id}/products/{$product->id}/variants/{$variant->id}/images/", $storedPath);
        Storage::disk('public')->assertExists($storedPath);
        self::assertSame(Storage::disk('public')->url($storedPath), $image->url);
    }

    public function test_variant_image_assignment_route_rejects_variant_ids_outside_the_route_product(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $routeProduct = $this->createProduct($store, 'Route Product');
        $otherProduct = $this->createProduct($store, 'Other Product');
        $otherVariant = ProductVariant::query()->create([
            'product_id' => $otherProduct->id,
            'sku' => 'OTHER-VARIANT',
            'option1_value' => 'Red',
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 4,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $this->actingAs($user)
            ->put("/admin/products/{$routeProduct->id}/variants/{$otherVariant->id}/images", [
                'images' => [
                    ['existing_url' => 'https://cdn.example.test/other-variant.jpg', 'alt_text' => 'Other', 'position' => 0],
                ],
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('variant_images', [
            'variant_id' => $otherVariant->id,
            'url' => 'https://cdn.example.test/other-variant.jpg',
        ]);
    }

    public function test_variant_image_existing_path_must_belong_to_current_store_media(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $product = $this->createProduct($store, 'Scoped Variant Product');
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'SCOPED-VARIANT',
            'option1_value' => 'Red',
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 4,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'other');
        $foreignProduct = $this->createProduct($otherStore, 'Foreign Variant Product');
        $foreignPath = "s/{$otherStore->id}/products/{$foreignProduct->id}/variants/999/images/foreign.png";

        Storage::disk('public')->put($foreignPath, 'foreign-variant-image');

        $this->actingAs($user)->put("/admin/products/{$product->id}/variants/{$variant->id}/images", [
            'images' => [
                ['existing_url' => $foreignPath, 'alt_text' => 'Foreign', 'position' => 0],
            ],
            'primary_row' => '0',
        ])->assertSessionHasErrors('images');

        $this->assertDatabaseMissing('variant_images', [
            'variant_id' => $variant->id,
            'url' => $foreignPath,
        ]);
    }

    public function test_variant_image_can_be_removed_and_legacy_external_urls_still_render(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $product = $this->createProduct($store, 'Variant Removal Product');
        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'VARIANT-REMOVE',
            'option1_value' => 'Blue',
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 4,
            'reserved_quantity' => 0,
            'is_default' => false,
        ]);

        $managedPath = "s/{$store->id}/products/{$product->id}/variants/{$variant->id}/images/removal-image.png";
        Storage::disk('public')->put($managedPath, 'variant-image');

        VariantImage::query()->create([
            'variant_id' => $variant->id,
            'url' => $managedPath,
            'position' => 0,
            'alt_text' => 'Managed',
        ]);

        $legacy = VariantImage::query()->create([
            'variant_id' => $variant->id,
            'url' => 'https://cdn.example.test/variant-legacy.jpg',
            'position' => 1,
            'alt_text' => 'Legacy',
        ]);

        self::assertSame('https://cdn.example.test/variant-legacy.jpg', $legacy->fresh()->url);

        $this->actingAs($user)->put("/admin/products/{$product->id}/variants/{$variant->id}/images", [
            'images' => [],
        ])->assertRedirect("/admin/products/{$product->id}/edit");

        $this->assertDatabaseMissing('variant_images', [
            'variant_id' => $variant->id,
            'url' => $managedPath,
        ]);
        Storage::disk('public')->assertMissing($managedPath);
    }

    public function test_media_routes_do_not_require_cloud_specific_configuration_for_local_uploads(): void
    {
        Storage::fake('public');

        config([
            'services.cloudflare.key' => null,
            'services.cloudflare.secret' => null,
        ]);

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->put('/admin/settings/store', [
            'store_name' => 'Tokoku',
            'contact_email' => null,
            'contact_phone' => null,
            'logo_file' => UploadedFile::fake()->image('local-only.png', 200, 200),
        ])->assertRedirect('/admin/settings/store');

        $store->refresh();
        self::assertNotNull($store->getRawOriginal('logo_path'));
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

    private function createProduct(Store $store, string $title): Product
    {
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'draft',
            'title' => $title,
            'slug' => str($title)->slug()->value(),
            'description_html' => null,
            'product_type' => 'general',
            'has_variants' => false,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 120000,
            'cost_price' => 70000,
            'compare_at_price_amount' => null,
            'weight_grams' => 250,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => str($title)->slug()->upper()->value(),
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => null,
            'stock_on_hand' => 3,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        return $product;
    }
}
