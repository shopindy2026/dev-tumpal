<?php

namespace Tests\Feature;

use App\Filament\Platform\Pages\ThemePresets;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreTheme;
use App\Models\StoreUser;
use App\Models\ThemePresetAsset;
use App\Models\User;
use App\Services\StoreThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ThemePresetManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_theme_presets_page_is_platform_admin_only_and_central_only(): void
    {
        $merchant = User::factory()->create();
        $platformAdmin = User::factory()->platformAdmin()->create();
        $this->createStoreForUser($merchant, 'tenant-a');

        $this->get($this->centralUrl('/platform/theme-presets'))
            ->assertRedirect('/platform/login');

        $this->actingAs($merchant)
            ->get($this->centralUrl('/platform/theme-presets'))
            ->assertForbidden();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/theme-presets'))
            ->assertOk()
            ->assertSee('Theme presets')
            ->assertSee('Upload thumbnail')
            ->assertSee('Publish state')
            ->assertSee('Velvet Vogue');

        $this->actingAs($platformAdmin)
            ->get('http://tenant-a.localhost/platform/theme-presets')
            ->assertNotFound();
    }

    public function test_platform_admin_can_upload_replace_and_delete_a_preset_thumbnail(): void
    {
        Storage::fake('public');
        config(['media.disk' => 'public']);

        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(ThemePresets::class)
            ->set('thumbnailUploads.velvet_vogue', UploadedFile::fake()->image('velvet.png', 1200, 900)->size(512))
            ->call('saveThumbnail', 'velvet_vogue')
            ->assertHasNoErrors();

        $asset = ThemePresetAsset::query()->where('preset_key', 'velvet_vogue')->firstOrFail();

        $this->assertIsString($asset->thumbnail_path);
        $this->assertStringStartsWith('platform/landing/theme-preset-thumbnail-velvet-vogue/', $asset->thumbnail_path);
        $this->assertSame($platformAdmin->id, $asset->updated_by_user_id);
        Storage::disk('public')->assertExists($asset->thumbnail_path);

        $oldPath = $asset->thumbnail_path;

        Livewire::actingAs($platformAdmin)
            ->test(ThemePresets::class)
            ->set('thumbnailUploads.velvet_vogue', UploadedFile::fake()->image('velvet-new.webp', 1200, 900)->size(256))
            ->call('saveThumbnail', 'velvet_vogue')
            ->assertHasNoErrors();

        $asset->refresh();

        $this->assertNotSame($oldPath, $asset->thumbnail_path);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($asset->thumbnail_path);

        $latestPath = $asset->thumbnail_path;

        Livewire::actingAs($platformAdmin)
            ->test(ThemePresets::class)
            ->call('deleteThumbnail', 'velvet_vogue')
            ->assertHasNoErrors();

        $asset->refresh();

        $this->assertNull($asset->thumbnail_path);
        Storage::disk('public')->assertMissing($latestPath);
    }

    public function test_replacing_or_deleting_thumbnail_does_not_delete_non_thumbnail_platform_assets(): void
    {
        Storage::fake('public');
        config(['media.disk' => 'public']);

        $protectedPath = 'platform/landing/brand-logo/protected.png';
        Storage::disk('public')->put($protectedPath, 'protected image');

        $platformAdmin = User::factory()->platformAdmin()->create();
        ThemePresetAsset::query()->create([
            'preset_key' => 'minimal',
            'thumbnail_path' => $protectedPath,
            'is_published' => true,
            'updated_by_user_id' => $platformAdmin->id,
        ]);

        Livewire::actingAs($platformAdmin)
            ->test(ThemePresets::class)
            ->set('thumbnailUploads.minimal', UploadedFile::fake()->image('minimal-new.png', 1200, 900)->size(256))
            ->call('saveThumbnail', 'minimal')
            ->assertHasNoErrors();

        Storage::disk('public')->assertExists($protectedPath);

        ThemePresetAsset::query()
            ->where('preset_key', 'minimal')
            ->update(['thumbnail_path' => $protectedPath]);

        Livewire::actingAs($platformAdmin)
            ->test(ThemePresets::class)
            ->call('deleteThumbnail', 'minimal')
            ->assertHasNoErrors();

        Storage::disk('public')->assertExists($protectedPath);
    }

    public function test_invalid_thumbnail_upload_is_rejected(): void
    {
        Storage::fake('public');
        config(['media.disk' => 'public']);

        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(ThemePresets::class)
            ->set('thumbnailUploads.minimal', UploadedFile::fake()->create('thumbnail.pdf', 64, 'application/pdf'))
            ->call('saveThumbnail', 'minimal')
            ->assertHasErrors(['thumbnailUploads.minimal']);

        $this->assertDatabaseMissing('theme_preset_assets', [
            'preset_key' => 'minimal',
        ]);
    }

    public function test_unpublished_preset_is_hidden_from_new_merchant_activation_but_can_be_republished(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        ThemePresetAsset::query()->create([
            'preset_key' => 'velvet_vogue',
            'thumbnail_path' => null,
            'is_published' => false,
            'updated_by_user_id' => $platformAdmin->id,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/themes')
            ->assertOk()
            ->assertDontSee('Velvet Vogue');

        $this->actingAs($merchant)
            ->from('/admin/themes')
            ->post('/admin/theme/apply-preset', [
                'preset_key' => 'velvet_vogue',
                'redirect_to' => '/admin/themes',
            ])
            ->assertRedirect('/admin/themes')
            ->assertSessionHasErrors('preset_key');

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();

        $this->assertSame('minimal', $theme->preset_key);

        Livewire::actingAs($platformAdmin)
            ->test(ThemePresets::class)
            ->call('publishPreset', 'velvet_vogue')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('theme_preset_assets', [
            'preset_key' => 'velvet_vogue',
            'is_published' => true,
            'updated_by_user_id' => $platformAdmin->id,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/themes')
            ->assertOk()
            ->assertSee('Velvet Vogue');
    }

    public function test_platform_admin_cannot_unpublish_the_last_published_preset(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        foreach (app(StoreThemeService::class)->presetKeys() as $presetKey) {
            ThemePresetAsset::query()->create([
                'preset_key' => $presetKey,
                'thumbnail_path' => null,
                'is_published' => $presetKey === 'minimal',
                'updated_by_user_id' => $platformAdmin->id,
            ]);
        }

        Livewire::actingAs($platformAdmin)
            ->test(ThemePresets::class)
            ->call('unpublishPreset', 'minimal')
            ->assertHasErrors(['publish_state']);

        $this->assertDatabaseHas('theme_preset_assets', [
            'preset_key' => 'minimal',
            'is_published' => true,
        ]);
    }

    public function test_existing_merchant_active_unpublished_preset_remains_visible_and_editable(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $storeThemeService = app(StoreThemeService::class);
        $theme = $storeThemeService->ensureForStore($store);

        $theme->update([
            'preset_key' => 'velvet_vogue',
            'draft_settings_json' => $storeThemeService->themeSettingsFromSections(
                $storeThemeService->presetSections('velvet_vogue'),
                'velvet_vogue',
            ),
            'published_settings_json' => $storeThemeService->themeSettingsFromSections(
                $storeThemeService->presetSections('velvet_vogue'),
                'velvet_vogue',
            ),
        ]);

        ThemePresetAsset::query()->create([
            'preset_key' => 'velvet_vogue',
            'thumbnail_path' => null,
            'is_published' => false,
            'updated_by_user_id' => $platformAdmin->id,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/themes')
            ->assertOk()
            ->assertSee('Velvet Vogue')
            ->assertSee('Unpublished');

        $this->actingAs($merchant)
            ->get('/admin/themes/customize')
            ->assertOk()
            ->assertSee('Velvet Vogue');
    }

    public function test_new_store_default_theme_uses_published_fallback_when_preferred_preset_is_unpublished(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        ThemePresetAsset::query()->create([
            'preset_key' => 'minimal',
            'thumbnail_path' => null,
            'is_published' => false,
            'updated_by_user_id' => $platformAdmin->id,
        ]);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'fallback-store');
        $theme = app(StoreThemeService::class)->ensureForStore($store);

        $this->assertNotSame('minimal', $theme->preset_key);
        $this->assertTrue(app(StoreThemeService::class)->presetIsPublished($theme->preset_key));
    }

    public function test_uploaded_thumbnail_is_rendered_on_merchant_theme_cards(): void
    {
        Storage::fake('public');
        config(['media.disk' => 'public']);

        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');
        $thumbnailPath = 'platform/landing/theme-preset-thumbnail-minimal/minimal.png';

        Storage::disk('public')->put($thumbnailPath, 'fake image');

        ThemePresetAsset::query()->create([
            'preset_key' => 'minimal',
            'thumbnail_path' => $thumbnailPath,
            'is_published' => true,
            'updated_by_user_id' => User::factory()->platformAdmin()->create()->id,
        ]);

        $this->actingAs($merchant)
            ->post('/admin/theme/apply-preset', [
                'preset_key' => 'minimal',
                'redirect_to' => '/admin/themes',
            ])
            ->assertRedirect('/admin/themes');

        $this->actingAs($merchant)
            ->get('/admin/themes')
            ->assertOk()
            ->assertSee('/storage/'.$thumbnailPath, false)
            ->assertSee('data-theme-active-thumbnail', false)
            ->assertSee('data-theme-thumbnail', false);
    }

    public function test_theme_thumbnail_renderer_ignores_non_managed_paths(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        ThemePresetAsset::query()->create([
            'preset_key' => 'minimal',
            'thumbnail_path' => '//evil.example/thumb.png',
            'is_published' => true,
            'updated_by_user_id' => User::factory()->platformAdmin()->create()->id,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/themes')
            ->assertOk()
            ->assertDontSee('//evil.example/thumb.png', false)
            ->assertDontSee('data-theme-active-thumbnail', false)
            ->assertDontSee('data-theme-thumbnail', false);
    }

    private function createStoreForUser(User $user, string $handle): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
            'contact_email' => $handle.'@store.test',
            'contact_phone' => '08123456789',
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

    private function centralUrl(string $path): string
    {
        return 'http://127.0.0.1:8000'.$path;
    }
}
