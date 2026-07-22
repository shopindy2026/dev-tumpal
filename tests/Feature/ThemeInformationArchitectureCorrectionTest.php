<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreTheme;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\StoreThemeService;
use App\Support\StorefrontThemeResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThemeInformationArchitectureCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_themes_library_page_does_not_show_an_active_theme_before_merchant_selects_one(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->get('/admin/themes');

        $response
            ->assertOk()
            ->assertSee(__('merchant.pages.themes.title'))
            ->assertSee(__('merchant.pages.themes.subheading'))
            ->assertSee(__('Active theme'))
            ->assertSee(__('Theme presets'))
            ->assertSee('data-theme-library-page', false)
            ->assertSee('data-theme-active-section', false)
            ->assertSee('data-theme-preset-grid', false)
            ->assertSee('data-theme-preset-card', false)
            ->assertDontSee('data-theme-presets-section', false)
            ->assertSee('fi-section', false)
            ->assertDontSee('theme-showroom', false)
            ->assertDontSee('theme-card', false)
            ->assertDontSee('theme-browser-frame', false)
            ->assertDontSee('theme-homepage-mock', false)
            ->assertDontSee(__('Theme showroom'))
            ->assertDontSee(__('Design your storefront.'))
            ->assertDontSee(__('Theme library'))
            ->assertDontSee(__('Choose the storefront mood.'))
            ->assertDontSee('Available themes grid')
            ->assertDontSee('Theme activation note')
            ->assertDontSee('Help / next steps')
            ->assertSee(__('No active theme yet'))
            ->assertSee('Minimal')
            ->assertSee('Fashion')
            ->assertSee('Skincare')
            ->assertSee('Beauty Skincare')
            ->assertSee('Velvet Vogue')
            ->assertSee('Single Product')
            ->assertDontSee(__('Customize theme'));

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();

        self::assertSame('minimal', $theme->preset_key);
        self::assertNull($theme->selected_at);
    }

    public function test_theme_customize_page_renders_as_a_separate_editor_surface(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->get('/admin/themes/customize')
            ->assertOk()
            ->assertSee('data-theme-editor-fullscreen', false)
            ->assertSee('data-theme-editor-pane', false)
            ->assertSee('data-theme-preview-pane', false)
            ->assertSee(__('Homepage sections editor'))
            ->assertSee(__('Global theme settings'))
            ->assertSee(__('Desktop preview'))
            ->assertSee(__('Mobile preview'))
            ->assertSee(__('Save draft'))
            ->assertSee(__('Publish changes'))
            ->assertDontSee(__('Live draft preview'))
            ->assertDontSee(__('Real storefront draft preview'))
            ->assertDontSee(__('merchant.pages.themes.editor_subheading'))
            ->assertDontSee(__('Active theme header'))
            ->assertDontSee(__('Draft preset'))
            ->assertDontSee('Draft and published status')
            ->assertDontSee('Preview and publish actions');
    }

    public function test_old_theme_route_redirects_to_themes_library(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->get('/admin/theme')
            ->assertRedirect('/admin/themes');
    }

    public function test_admin_theme_external_preview_links_use_noopener(): void
    {
        $themesSource = file_get_contents(resource_path('views/filament/pages/themes.blade.php'));
        $activeHeaderSource = file_get_contents(resource_path('views/filament/pages/theme-customize/active-theme-header.blade.php'));

        self::assertIsString($themesSource);
        self::assertIsString($activeHeaderSource);
        self::assertSame(2, substr_count($themesSource, 'target="_blank"'));
        self::assertSame(2, substr_count($themesSource, 'rel="noopener noreferrer"'));
        self::assertStringContainsString('target="_blank" rel="noopener noreferrer"', $activeHeaderSource);
    }

    public function test_theme_activation_updates_draft_and_live_storefront_theme(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        app(StoreThemeService::class)->ensureForStore($store);
        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();

        self::assertSame('minimal', $theme->preset_key);
        self::assertSame('minimal', $theme->published_settings_json['preset_key'] ?? null);

        $this->actingAs($user)
            ->post('/admin/theme/apply-preset', [
                'preset_key' => 'skincare',
                'redirect_to' => '/admin/themes',
            ])
            ->assertRedirect('/admin/themes')
            ->assertSessionHas('status', __('Theme activated.'));

        $theme->refresh();

        self::assertSame('skincare', $theme->preset_key);
        self::assertNotNull($theme->selected_at);
        self::assertSame('skincare', $theme->draft_settings_json['preset_key'] ?? null);
        self::assertSame('skincare', $theme->published_settings_json['preset_key'] ?? null);
        self::assertSame(
            'skincare',
            app(StorefrontThemeResolver::class)->themeKeyForTheme($theme),
        );
    }

    public function test_beauty_skincare_preset_can_be_activated_and_resolved_immediately(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        app(StoreThemeService::class)->ensureForStore($store);
        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();

        $this->actingAs($user)
            ->post('/admin/theme/apply-preset', [
                'preset_key' => 'beauty_skincare',
                'redirect_to' => '/admin/themes',
            ])
            ->assertRedirect('/admin/themes');

        $theme->refresh();

        self::assertSame('beauty_skincare', $theme->preset_key);
        self::assertSame('beauty_skincare', $theme->draft_settings_json['preset_key'] ?? null);
        self::assertSame('beauty_skincare', $theme->published_settings_json['preset_key'] ?? null);

        self::assertSame(
            'beauty-skincare',
            app(StorefrontThemeResolver::class)->themeKeyForTheme($theme),
        );
    }

    public function test_velvet_vogue_preset_can_be_activated_and_resolved_immediately(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        app(StoreThemeService::class)->ensureForStore($store);
        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();

        $this->actingAs($user)
            ->post('/admin/theme/apply-preset', [
                'preset_key' => 'velvet_vogue',
                'redirect_to' => '/admin/themes',
            ])
            ->assertRedirect('/admin/themes');

        $theme->refresh();

        self::assertSame('velvet_vogue', $theme->preset_key);
        self::assertSame('velvet_vogue', $theme->draft_settings_json['preset_key'] ?? null);
        self::assertSame('velvet_vogue', $theme->published_settings_json['preset_key'] ?? null);

        self::assertSame(
            'velvet-vogue',
            app(StorefrontThemeResolver::class)->themeKeyForTheme($theme),
        );
    }

    public function test_velvet_vogue_imported_demo_data_is_stored_in_backend_sections(): void
    {
        $sections = collect(app(StoreThemeService::class)->presetSections('velvet_vogue'))->keyBy('type');

        self::assertSame('theme_asset://velvet-vogue/hero-1.jpg', $sections['hero']['settings']['image_url']);
        self::assertSame('Autumn Winter 2026', $sections['hero']['settings']['eyebrow']);

        self::assertSame('Knitwear', $sections['collections_grid']['settings']['items'][0]['name']);
        self::assertSame('CASHMERE & WOOL', $sections['collections_grid']['settings']['items'][0]['description']);
        self::assertSame('theme_asset://velvet-vogue/collection-1.jpg', $sections['collections_grid']['settings']['items'][0]['image_url']);

        self::assertSame('New Arrivals', $sections['featured_products']['settings']['eyebrow']);
        self::assertSame('Shop All', $sections['featured_products']['settings']['cta_label']);
        self::assertSame('Structured Wool Blazer', $sections['featured_products']['settings']['items'][0]['title']);
        self::assertSame(480000, $sections['featured_products']['settings']['items'][0]['price_amount']);
        self::assertSame('theme_asset://velvet-vogue/product-1.jpg', $sections['featured_products']['settings']['items'][0]['image_url']);

        self::assertSame('Limited Edition', $sections['promo_banner']['settings']['eyebrow']);
        self::assertSame('theme_asset://velvet-vogue/promo-banner.jpg', $sections['promo_banner']['settings']['image_url']);
        self::assertSame('Our Philosophy', $sections['story_block']['settings']['eyebrow']);
        self::assertSame('theme_asset://velvet-vogue/brand-story.jpg', $sections['story_block']['settings']['image_url']);
        self::assertCount(6, $sections['gallery_ugc']['settings']['items']);
        self::assertSame('theme_asset://velvet-vogue/product-6.jpg', $sections['gallery_ugc']['settings']['items'][5]['image_url']);
    }

    public function test_existing_velvet_vogue_empty_demo_fields_are_healed_to_imported_defaults(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $theme = app(StoreThemeService::class)->ensureForStore($store);

        $legacySections = app(StoreThemeService::class)->presetSections('velvet_vogue');
        foreach ($legacySections as &$section) {
            if (in_array(($section['type'] ?? null), ['hero', 'promo_banner', 'story_block'], true)) {
                unset($section['settings']['eyebrow']);
                $section['settings']['image_url'] = '';
            }

            if (in_array(($section['type'] ?? null), ['collections_grid', 'featured_products', 'gallery_ugc'], true)) {
                $section['settings']['items'] = [];
            }

            if (($section['type'] ?? null) === 'featured_products') {
                unset($section['settings']['eyebrow'], $section['settings']['cta_label'], $section['settings']['cta_url']);
            }
        }
        unset($section);

        $legacySettings = app(StoreThemeService::class)->themeSettingsFromSections($legacySections, 'velvet_vogue');
        $theme->update([
            'preset_key' => 'velvet_vogue',
            'draft_settings_json' => $legacySettings,
            'published_settings_json' => $legacySettings,
        ]);

        $theme = app(StoreThemeService::class)->ensureForStore($store);
        $sections = collect($theme->draft_settings_json['sections'])->keyBy('type');

        self::assertSame('theme_asset://velvet-vogue/hero-1.jpg', $sections['hero']['settings']['image_url']);
        self::assertSame('Autumn Winter 2026', $sections['hero']['settings']['eyebrow']);
        self::assertSame('Knitwear', $sections['collections_grid']['settings']['items'][0]['name']);
        self::assertSame('Structured Wool Blazer', $sections['featured_products']['settings']['items'][0]['title']);
        self::assertSame('Shop All', $sections['featured_products']['settings']['cta_label']);
        self::assertCount(6, $sections['gallery_ugc']['settings']['items']);
        self::assertSame($theme->draft_settings_json, $theme->published_settings_json);
    }

    public function test_velvet_vogue_storefront_resolves_backend_demo_collections_and_products_without_catalog_data(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $store->update(['status' => 'published']);
        app(StoreThemeService::class)->ensureForStore($store);

        $this->actingAs($user)
            ->post('/admin/theme/apply-preset', [
                'preset_key' => 'velvet_vogue',
                'redirect_to' => '/admin/themes',
            ])
            ->assertRedirect('/admin/themes');

        $this->get('http://tokoku.localhost/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('homepageSections.2.type', 'collections_grid')
                ->where('homepageSections.2.collections.0.name', 'Knitwear')
                ->where('homepageSections.2.collections.0.imageUrl', 'theme_asset://velvet-vogue/collection-1.jpg')
                ->where('homepageSections.3.type', 'featured_products')
                ->where('homepageSections.3.settings.eyebrow', 'New Arrivals')
                ->where('homepageSections.3.products.0.title', 'Structured Wool Blazer')
                ->where('homepageSections.3.products.0.imageUrl', 'theme_asset://velvet-vogue/product-1.jpg')
                ->where('homepageSections.4.items.0.subtext', 'Responsibly crafted materials')
                ->etc());
    }

    public function test_theme_activation_uses_selected_theme_brand_colors_when_current_colors_are_defaults(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        app(StoreThemeService::class)->ensureForStore($store);

        $this->actingAs($user)
            ->post('/admin/theme/apply-preset', [
                'preset_key' => 'velvet_vogue',
                'redirect_to' => '/admin/themes',
            ])
            ->assertRedirect('/admin/themes');

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();

        self::assertSame('#1C1917', $theme->global_settings_json['primary_color']);
        self::assertSame('#D6D3D1', $theme->global_settings_json['accent_color']);
        self::assertSame('#F5F5F4', $theme->global_settings_json['background_color']);
    }

    public function test_theme_activation_preserves_custom_brand_colors(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $theme = app(StoreThemeService::class)->ensureForStore($store);

        $theme->update([
            'global_settings_json' => array_merge($theme->global_settings_json ?? [], [
                'primary_color' => '#123456',
                'accent_color' => '#654321',
                'background_color' => '#ABCDEF',
            ]),
        ]);

        $this->actingAs($user)
            ->post('/admin/theme/apply-preset', [
                'preset_key' => 'velvet_vogue',
                'redirect_to' => '/admin/themes',
            ])
            ->assertRedirect('/admin/themes');

        $theme->refresh();

        self::assertSame('#123456', $theme->global_settings_json['primary_color']);
        self::assertSame('#654321', $theme->global_settings_json['accent_color']);
        self::assertSame('#ABCDEF', $theme->global_settings_json['background_color']);
    }

    public function test_existing_theme_with_legacy_default_colors_is_healed_to_active_theme_palette(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $theme = app(StoreThemeService::class)->ensureForStore($store);

        $theme->update([
            'preset_key' => 'velvet_vogue',
            'draft_settings_json' => app(StoreThemeService::class)->themeSettingsFromSections(
                app(StoreThemeService::class)->presetSections('velvet_vogue'),
                'velvet_vogue',
            ),
            'published_settings_json' => app(StoreThemeService::class)->themeSettingsFromSections(
                app(StoreThemeService::class)->presetSections('velvet_vogue'),
                'velvet_vogue',
            ),
            'global_settings_json' => array_merge($theme->global_settings_json ?? [], [
                'primary_color' => '#F59E0B',
                'accent_color' => '#1F2937',
                'background_color' => '#F8FAFC',
            ]),
        ]);

        $theme = app(StoreThemeService::class)->ensureForStore($store);

        self::assertSame('#1C1917', $theme->global_settings_json['primary_color']);
        self::assertSame('#D6D3D1', $theme->global_settings_json['accent_color']);
        self::assertSame('#F5F5F4', $theme->global_settings_json['background_color']);
    }

    public function test_existing_velvet_vogue_legacy_benefits_are_healed_to_editor_visible_defaults(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $theme = app(StoreThemeService::class)->ensureForStore($store);

        $legacySections = app(StoreThemeService::class)->presetSections('velvet_vogue');
        foreach ($legacySections as &$section) {
            if (($section['type'] ?? null) !== 'benefits_icons') {
                continue;
            }

            $section['settings']['items'] = [
                ['icon' => 'truck', 'text' => 'Free Shipping'],
                ['icon' => 'refresh', 'text' => 'Easy Returns'],
                ['icon' => 'lock', 'text' => 'Secure Checkout'],
                ['icon' => 'sparkles', 'text' => 'Premium Quality'],
            ];
        }
        unset($section);

        $legacySettings = app(StoreThemeService::class)->themeSettingsFromSections($legacySections, 'velvet_vogue');
        $theme->update([
            'preset_key' => 'velvet_vogue',
            'draft_settings_json' => $legacySettings,
            'published_settings_json' => $legacySettings,
        ]);

        $theme = app(StoreThemeService::class)->ensureForStore($store);
        $benefitsSection = collect($theme->draft_settings_json['sections'])->firstWhere('type', 'benefits_icons');

        self::assertSame('ETHICALLY SOURCED', $benefitsSection['settings']['items'][0]['text']);
        self::assertSame('Responsibly crafted materials', $benefitsSection['settings']['items'][0]['subtext']);
        self::assertSame('GLOBAL SHIPPING', $benefitsSection['settings']['items'][2]['text']);
        self::assertSame('Complimentary over $300', $benefitsSection['settings']['items'][2]['subtext']);
        self::assertSame($theme->draft_settings_json, $theme->published_settings_json);
    }

    public function test_onboarding_theme_shortcut_points_to_themes_library(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->get('/admin/onboarding')
            ->assertOk()
            ->assertSee(__('Choose theme preset'))
            ->assertSee(__('Browse themes'))
            ->assertSee('/admin/themes', false);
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
}
