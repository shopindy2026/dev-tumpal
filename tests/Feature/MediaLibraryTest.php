<?php

namespace Tests\Feature;

use App\Filament\Pages\Media;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreTheme;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\MediaStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'http://localhost',
            'media.disk' => 'public',
        ]);
    }

    public function test_theme_media_upload_routes_are_throttled(): void
    {
        self::assertContains('throttle:30,1', Route::getRoutes()->getByName('admin.theme.media')?->middleware() ?? []);
        self::assertContains('throttle:30,1', Route::getRoutes()->getByName('admin.media.store')?->middleware() ?? []);
        self::assertContains('throttle:60,1', Route::getRoutes()->getByName('admin.media.destroy')?->middleware() ?? []);
    }

    public function test_merchant_media_page_lists_only_current_store_theme_images(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $otherStore = $this->createStoreForUser(User::factory()->create(), 'other');

        $path = "s/{$store->id}/themes/images/hero.jpg";
        $otherPath = "s/{$otherStore->id}/themes/images/private.jpg";

        Storage::disk('public')->put($path, 'image');
        Storage::disk('public')->put($otherPath, 'other-image');

        $this->actingAs($user)
            ->get('/admin/media')
            ->assertOk()
            ->assertSee(__('Media'))
            ->assertSee('data-theme-media-library', false)
            ->assertSee('media-list-page', false)
            ->assertSee('mx-auto w-full max-w-6xl', false)
            ->assertSee('data-theme-media-upload-form', false)
            ->assertSee('data-theme-media-upload-button', false)
            ->assertSee('data-theme-media-file-input', false)
            ->assertSee('data-theme-media-table', false)
            ->assertSee(__('Upload image'))
            ->assertDontSee(__('Storefront media'))
            ->assertDontSee(__('Upload reusable images for your theme editor and storefront sections.'))
            ->assertSee('hero.jpg')
            ->assertSee('/storage/'.$path, false)
            ->assertDontSee('private.jpg')
            ->assertDontSee('/storage/'.$otherPath, false);
    }

    public function test_media_items_cannot_be_tampered_through_livewire_public_state(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $component = Livewire::actingAs($user)->test(Media::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('mediaItems', [
            [
                'path' => 's/999/themes/images/private.jpg',
                'name' => 'private.jpg',
                'url' => 'javascript:alert(1)',
                'size_bytes' => 1,
                'last_modified' => now()->timestamp,
            ],
        ]);
    }

    public function test_media_table_rechecks_current_store_access_between_livewire_requests(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $path = "s/{$store->id}/themes/images/hero.jpg";

        Storage::disk('public')->put($path, 'image');

        $component = Livewire::actingAs($user)->test(Media::class);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->delete();
        auth()->setUser($user->fresh());

        $this->expectException(NotFoundHttpException::class);

        $method = new ReflectionMethod(Media::class, 'mediaTableRecords');
        $method->setAccessible(true);
        $method->invoke($component->instance(), null, null, null, 1, 15);
    }

    public function test_merchant_can_upload_theme_media_from_media_page(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->post('/admin/media', [
                'image' => UploadedFile::fake()->image('banner.webp', 1600, 1000),
            ])
            ->assertRedirect('/admin/media')
            ->assertSessionHas('status', __('Image uploaded.'));

        $files = Storage::disk('public')->files("s/{$store->id}/themes/images");

        self::assertCount(1, $files);
        self::assertStringEndsWith('.webp', $files[0]);
        Storage::disk('public')->assertExists($files[0]);
    }

    public function test_media_page_rejects_non_image_uploads(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->from('/admin/media')
            ->post('/admin/media', [
                'image' => UploadedFile::fake()->create('payload.txt', 1, 'text/plain'),
            ])
            ->assertRedirect('/admin/media')
            ->assertSessionHasErrors('image');
    }

    public function test_merchant_can_delete_unused_theme_media(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $path = "s/{$store->id}/themes/images/unused.jpg";

        Storage::disk('public')->put($path, 'image');

        $this->actingAs($user)
            ->delete('/admin/media', ['path' => $path])
            ->assertRedirect('/admin/media')
            ->assertSessionHas('status', __('Image deleted.'));

        Storage::disk('public')->assertMissing($path);
    }

    public function test_merchant_can_delete_unused_theme_media_from_media_table(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $path = "s/{$store->id}/themes/images/table-unused.jpg";

        Storage::disk('public')->put($path, 'image');

        $this->actingAs($user);

        Livewire::test(Media::class)
            ->call('deleteMedia', $path);

        Storage::disk('public')->assertMissing($path);
    }

    public function test_media_table_delete_rechecks_current_store_access_between_livewire_requests(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $path = "s/{$store->id}/themes/images/stale-access.jpg";

        Storage::disk('public')->put($path, 'image');

        $component = Livewire::actingAs($user)->test(Media::class);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->delete();
        auth()->setUser($user->fresh());

        $thrown = false;

        try {
            $component->instance()->deleteMedia($path);
        } catch (NotFoundHttpException) {
            $thrown = true;
        }

        self::assertTrue($thrown);
        Storage::disk('public')->assertExists($path);
    }

    public function test_media_delete_blocks_assets_used_by_current_theme(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $path = "s/{$store->id}/themes/images/in-use.jpg";

        Storage::disk('public')->put($path, 'image');

        StoreTheme::query()->create([
            'store_id' => $store->id,
            'preset_key' => 'minimal',
            'draft_settings_json' => [
                'sections' => [
                    [
                        'type' => 'hero',
                        'settings' => ['image_url' => Storage::disk('public')->url($path)],
                    ],
                ],
            ],
            'published_settings_json' => [],
            'global_settings_json' => [],
            'updated_at' => now(),
        ]);

        $this->actingAs($user)
            ->from('/admin/media')
            ->delete('/admin/media', ['path' => $path])
            ->assertRedirect('/admin/media')
            ->assertSessionHasErrors('path');

        Storage::disk('public')->assertExists($path);
    }

    public function test_media_delete_rejects_paths_outside_current_store_scope(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');
        $otherStore = $this->createStoreForUser(User::factory()->create(), 'other');
        $path = "s/{$otherStore->id}/themes/images/private.jpg";

        Storage::disk('public')->put($path, 'other-image');

        $this->actingAs($user)
            ->delete('/admin/media', ['path' => $path])
            ->assertNotFound();

        Storage::disk('public')->assertExists($path);
    }

    public function test_theme_media_path_validation_rejects_traversal_and_malformed_paths(): void
    {
        $store = Store::query()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
            'contact_email' => null,
            'contact_phone' => null,
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        $mediaStorageService = app(MediaStorageService::class);

        self::assertTrue($mediaStorageService->isStoreThemeImagePath($store, "s/{$store->id}/themes/images/hero.jpg"));
        self::assertFalse($mediaStorageService->isStoreThemeImagePath($store, "s/{$store->id}/themes/images/../private.jpg"));
        self::assertFalse($mediaStorageService->isStoreThemeImagePath($store, "s/{$store->id}/themes/images/private/../../hero.jpg"));
        self::assertFalse($mediaStorageService->isStoreThemeImagePath($store, "s/{$store->id}/themes/images//hero.jpg"));
        self::assertFalse($mediaStorageService->isStoreThemeImagePath($store, "s/{$store->id}/themes/images\\hero.jpg"));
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
}
