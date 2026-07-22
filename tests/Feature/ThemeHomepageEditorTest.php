<?php

namespace Tests\Feature;

use App\Filament\Pages\Theme;
use App\Filament\Pages\ThemeCustomize;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreDomain;
use App\Models\StoreMenu;
use App\Models\StoreTheme;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\StoreThemeService;
use App\Support\CurrentMerchantMembershipResolver;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ThemeHomepageEditorTest extends TestCase
{
    use RefreshDatabase;

    public function test_theme_editor_section_type_labels_are_localized_for_merchants(): void
    {
        $labels = app(StoreThemeService::class)->sectionTypeOptions();

        self::assertSame('Bar pengumuman', $labels['announcement_bar']);
        self::assertSame('Banner utama', $labels['hero']);
        self::assertSame('Grid koleksi', $labels['collections_grid']);
        self::assertSame('Produk unggulan', $labels['featured_products']);
        self::assertSame('Keunggulan / ikon', $labels['benefits_icons']);
        self::assertSame('Banner promo', $labels['promo_banner']);
        self::assertSame('Testimoni', $labels['testimonials']);
        self::assertSame('Cerita brand', $labels['story_block']);
        self::assertSame('FAQ', $labels['faq']);
        self::assertSame('Galeri / UGC', $labels['gallery_ugc']);
        self::assertSame('CTA footer', $labels['footer_cta']);
    }

    public function test_theme_customize_page_renders_and_bootstraps_store_theme_defaults(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->get('/admin/themes/customize');

        $response
            ->assertOk()
            ->assertSee('data-theme-editor-fullscreen', false)
            ->assertSee('data-theme-editor-pane', false)
            ->assertSee('data-theme-preview-pane', false)
            ->assertSee('fixed inset-0', false)
            ->assertSee(__('Homepage sections editor'))
            ->assertSee(__('Global theme settings'))
            ->assertSee(__('Sections'))
            ->assertSee(__('Edit mode'))
            ->assertSee(__('Browse mode'))
            ->assertSee(__('Desktop preview'))
            ->assertSee(__('Mobile preview'))
            ->assertSee(__('Undo'))
            ->assertSee(__('Redo'))
            ->assertSee(__('Kembali ke Tema'))
            ->assertSee('data-theme-history-actions', false)
            ->assertSee('x-on:click="undoThemeChange()"', false)
            ->assertSee('x-on:click="redoThemeChange()"', false)
            ->assertSee('historyPast', false)
            ->assertSee('historyFuture', false)
            ->assertSee('rememberHistory', false)
            ->assertSee('data-theme-preview-device-button="desktop"', false)
            ->assertSee('data-theme-preview-device-button="mobile"', false)
            ->assertSee('data-theme-preview-device-icon="desktop"', false)
            ->assertSee('data-theme-preview-device-icon="mobile"', false)
            ->assertSee(__('Save draft'))
            ->assertSee(__('Publish'))
            ->assertSee('data-theme-editor-toolbar', false)
            ->assertSee('data-theme-editor-actions', false)
            ->assertSee('data-theme-save-state', false)
            ->assertSee('h-full min-h-0 min-w-0 overflow-hidden transition-colors', false)
            ->assertSee('data-theme-preview-iframe', false)
            ->assertSee('data-theme-preview-frame', false)
            ->assertSee('loading="eager"', false)
            ->assertSee('shopindy:theme-preview:update', false)
            ->assertSee('x-on:input.debounce.250ms="queuePreviewUpdate()"', false)
            ->assertSee('resolvePreviewFrame()', false)
            ->assertSee('x-on:input.debounce.250ms.stop="queuePreviewUpdate()"', false)
            ->assertSee('canMoveSection(section)', false)
            ->assertSee('this.sections.splice(fromIndex, 1)[0]', false)
            ->assertSee('previewCanvasClass()', false)
            ->assertSee("previewMode = 'mobile'", false)
            ->assertSee('shopindy:theme-preview:select-section', false)
            ->assertSee('selectSectionById', false)
            ->assertSee("editorTab === 'section'", false)
            ->assertSee('currentImageValue', false)
            ->assertSee('$watch(\'activeSection\'', false)
            ->assertSee('$watch(\'sections\'', false)
            ->assertSee('/admin/theme/preview/'.$store->id, false)
            ->assertSee('x-on:click="openAddSectionModal()"', false)
            ->assertSee('data-theme-section-card', false)
            ->assertSee('x-on:click="openSectionInline(index)"', false)
            ->assertDontSee('x-on:click.stop="openSectionInline(index)"', false)
            ->assertSee('selectedSectionId === sectionIdentity(section, index)', false)
            ->assertSee('previewSelectionVersion', false)
            ->assertSee('selectionVersion: this.previewSelectionVersion', false)
            ->assertSee('x-bind:draggable="canMoveSection(section) && ! isSubmitting"', false)
            ->assertSee('startSectionDrag(index, $event)', false)
            ->assertSee('dropSection(index, $event)', false)
            ->assertDontSee(__('Duplicate'))
            ->assertDontSee('duplicateSection(index)', false)
            ->assertDontSee('data-theme-section-duplicate-action', false)
            ->assertDontSee('data-theme-section-visibility-toggle', false)
            ->assertDontSee('x-on:click.stop="toggleSectionEnabled(index)"', false)
            ->assertSee('draggedSectionIndex', false)
            ->assertDontSee('data-theme-section-drag-handle', false)
            ->assertDontSee('heroicon-m-bars-3', false)
            ->assertDontSee(__('Drag section'))
            ->assertDontSee(__('Move up'))
            ->assertDontSee(__('Move down'))
            ->assertDontSee('x-on:click.stop="moveUp(index)"', false)
            ->assertDontSee('x-on:click.stop="moveDown(index)"', false)
            ->assertSee('x-on:click="submitDraft()"', false)
            ->assertSee('x-on:click="requestPublish()"', false)
            ->assertSee('uploadSectionImage', false)
            ->assertSee('uploadThemeImage', false)
            ->assertSee('data-theme-image-upload', false)
            ->assertSee('data-theme-image-preview', false)
            ->assertSee('data-theme-image-helper', false)
            ->assertSee('data-theme-global-logo-upload', false)
            ->assertDontSee('id="logo_url" name="logo_url" type="text"', false)
            ->assertSee(__('Upload image'))
            ->assertSee(__('Replace image'))
            ->assertSee(__('Recommended: 1600 x 1000 px. JPG, PNG, or WEBP up to 5 MB.'))
            ->assertSee(__('Recommended: 600 x 200 px. JPG, PNG, or WEBP up to 5 MB.'))
            ->assertSee(__('Tampilkan'))
            ->assertSee(__('Kembali ke bagian'))
            ->assertSee(__('Sembunyikan bagian'))
            ->assertSee(__('Hapus bagian'))
            ->assertSee('data-theme-context-section-back-action', false)
            ->assertSee('data-theme-context-section-visibility-toggle', false)
            ->assertSee('data-theme-context-section-remove-action', false)
            ->assertSee('toggleActiveSectionEnabled()', false)
            ->assertSee('requestActiveSectionRemove()', false)
            ->assertSee('isActiveSectionEnabled()', false)
            ->assertDontSee(__('Show section in storefront'))
            ->assertDontSee(__('This section is visible in storefront preview and customers.'))
            ->assertDontSee(__('This section is hidden from the storefront preview and customers.'))
            ->assertDontSee(__('Remove this section from the homepage draft.'))
            ->assertSee(__('No collections available yet. Create collections first, then come back to connect them here.'))
            ->assertSee(__('No products available yet. Add products first, then come back to feature them here.'))
            ->assertSee(__('No items in this section yet. Add one item to start filling this section.'))
            ->assertSee(__('Helper text'))
            ->assertSee('x-model="item.subtext"', false)
            ->assertSee("return { icon: '', text: '', subtext: '' };", false)
            ->assertSee(__('Unsaved changes'))
            ->assertSee(__('All changes saved'))
            ->assertSee('hasUnsavedChanges', false)
            ->assertSee('beforeunload', false)
            ->assertSee('uploadMedia', false)
            ->assertDontSee(__('Preview storefront'))
            ->assertDontSee(__('Live draft preview'))
            ->assertDontSee(__('Real storefront draft preview'))
            ->assertDontSee(__('Secure draft preview'))
            ->assertDontSee(__('merchant.pages.themes.editor_subheading'))
            ->assertDontSee(__('Active theme header'))
            ->assertDontSee(__('Draft preset'))
            ->assertDontSee(__('This iframe renders the real storefront homepage from your saved draft. Save draft to refresh the preview.'))
            ->assertDontSee('data-theme-preview-canvas', false)
            ->assertDontSee('theme-section-editor', false)
            ->assertDontSee('openSectionEditor', false)
            ->assertDontSee('saveSection', false)
            ->assertDontSee('Draft and published status')
            ->assertDontSee('Preview and publish actions');

        $content = $response->getContent();

        self::assertStringContainsString('fi-toggle', $content);
        self::assertStringNotContainsString('relative inline-flex h-6 w-11', $content);
        self::assertGreaterThan(
            strpos($content, "['benefits_icons', 'testimonials', 'faq', 'gallery_ugc'].includes(activeSection.type)"),
            strpos($content, 'data-theme-section-danger-zone'),
        );

        $this->assertDatabaseHas('store_themes', [
            'store_id' => $store->id,
            'preset_key' => 'minimal',
        ]);
    }

    public function test_theme_media_upload_stores_current_store_image_and_returns_preview_url(): void
    {
        config(['media.disk' => 'public']);
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->postJson('/admin/theme/media', [
            'image' => UploadedFile::fake()->image('hero.jpg', 1200, 800),
        ]);

        $response
            ->assertOk()
            ->assertJsonStructure([
                'path',
                'url',
            ]);

        $path = (string) $response->json('path');

        self::assertStringStartsWith("s/{$store->id}/themes/images/", $path);
        Storage::disk('public')->assertExists($path);
        self::assertSame(Storage::disk('public')->url($path), $response->json('url'));
    }

    public function test_theme_media_upload_rejects_non_images(): void
    {
        config(['media.disk' => 'public']);
        Storage::fake('public');

        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->postJson('/admin/theme/media', [
                'image' => UploadedFile::fake()->create('payload.txt', 1, 'text/plain'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('image');
    }

    public function test_storefront_preview_blocks_unavailable_page_navigation_inside_iframe(): void
    {
        $source = file_get_contents(resource_path('js/storefront/app/StorefrontApp.tsx'));

        self::assertIsString($source);
        self::assertStringContainsString('blockPreviewNavigation', $source);
        self::assertStringContainsString('data-theme-preview-navigation-notice', $source);
        self::assertStringContainsString('Pratinjau halaman lain belum tersedia.', $source);
    }

    public function test_theme_preview_waits_for_iframe_ready_message_before_live_updates(): void
    {
        $editorSource = file_get_contents(base_path('resources/views/filament/pages/theme-customize.blade.php'));
        $storefrontSource = file_get_contents(resource_path('js/storefront/app/StorefrontApp.tsx'));

        self::assertIsString($editorSource);
        self::assertIsString($storefrontSource);
        self::assertStringContainsString('shopindy:theme-preview:ready', $editorSource);
        self::assertStringContainsString('event.data?.type === PREVIEW_READY_MESSAGE', $editorSource);
        self::assertStringContainsString('this.sendPreviewUpdate()', $editorSource);
        self::assertStringContainsString('const PREVIEW_READY_MESSAGE', $storefrontSource);
        self::assertStringContainsString('window.parent?.postMessage', $storefrontSource);
    }

    public function test_vite_dev_server_allows_private_network_admin_origins_for_theme_preview(): void
    {
        $viteConfig = file_get_contents(base_path('vite.config.js'));

        self::assertIsString($viteConfig);
        self::assertStringContainsString('devServerOrigin', $viteConfig);
        self::assertStringContainsString('firstPrivateIpv4Address', $viteConfig);
        self::assertStringContainsString('cors:', $viteConfig);
        self::assertStringContainsString('192\\.168\\.', $viteConfig);
        self::assertStringContainsString('10\\.', $viteConfig);
        self::assertStringContainsString('172\\.', $viteConfig);
    }

    public function test_theme_library_rechecks_current_store_access_between_livewire_requests(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        $component = Livewire::test(Theme::class);

        StoreUser::query()
            ->where('user_id', $user->id)
            ->delete();

        $this->expectException(NotFoundHttpException::class);

        $method = new ReflectionMethod(Theme::class, 'getViewData');
        $method->setAccessible(true);
        $method->invoke($component->instance());
    }

    public function test_theme_customize_rechecks_current_store_access_before_exposing_draft_settings(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $theme = app(StoreThemeService::class)->ensureForStore($store);
        $theme->update([
            'draft_settings_json' => [
                'sections' => [
                    [
                        'id' => 'private_draft',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'Private draft headline',
                            'primary_cta_label' => 'Shop',
                            'primary_cta_url' => '/collections',
                        ],
                    ],
                ],
            ],
        ]);

        $this->actingAs($user);

        $component = Livewire::test(ThemeCustomize::class);

        StoreUser::query()
            ->where('user_id', $user->id)
            ->delete();

        $this->expectException(NotFoundHttpException::class);

        $component->instance()->initialSections();
    }

    public function test_storefront_home_themes_guard_theme_controlled_urls(): void
    {
        foreach (['minimal', 'beauty-skincare', 'velvet-vogue'] as $themeKey) {
            $source = file_get_contents(resource_path("js/storefront/themes/{$themeKey}/pages/Home.tsx"));

            self::assertIsString($source);
            self::assertStringContainsString('safeStorefrontHref', $source);
            self::assertStringContainsString('safeStorefrontImageUrl', $source);
        }
    }

    public function test_save_draft_persists_global_visual_style_settings(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $response = $this->actingAs($user)->post('/admin/theme/save-draft', $this->themePayload(
            $store,
            [
                [
                    'id' => 'section_hero',
                    'type' => 'hero',
                    'settings' => [
                        'heading' => 'Styled preview',
                        'subheading' => 'Global style settings should persist.',
                        'primary_cta_label' => 'Shop now',
                        'primary_cta_url' => '/collections',
                        'secondary_cta_label' => '',
                        'secondary_cta_url' => '',
                        'image_url' => '',
                        'enabled' => true,
                    ],
                ],
            ],
            [
                'background_color' => '#FAFAF5',
                'font_preset' => 'editorial',
                'button_style' => 'pill',
                'page_width' => 'wide',
            ],
        ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHas('status', __('Draft saved'));

        app(StoreThemeService::class)->ensureForStore($store);

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();

        self::assertSame('#FAFAF5', $theme->global_settings_json['background_color']);
        self::assertSame('editorial', $theme->global_settings_json['font_preset']);
        self::assertSame('pill', $theme->global_settings_json['button_style']);
        self::assertSame('wide', $theme->global_settings_json['page_width']);
    }

    public function test_signed_theme_preview_renders_real_storefront_homepage_from_draft_settings(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        app(StoreThemeService::class)->ensureForStore($store);

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();
        $theme->update([
            'draft_settings_json' => [
                'sections' => [
                    [
                        'id' => 'draft_hero',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'Draft iframe heading',
                            'subheading' => 'This should appear only in secure preview.',
                            'primary_cta_label' => 'Shop draft',
                            'primary_cta_url' => '/collections',
                            'secondary_cta_label' => '',
                            'secondary_cta_url' => '',
                            'image_url' => '',
                            'enabled' => true,
                        ],
                    ],
                ],
            ],
            'published_settings_json' => [
                'sections' => [
                    [
                        'id' => 'published_hero',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'Published heading',
                            'subheading' => 'This should stay public only.',
                            'primary_cta_label' => 'Shop live',
                            'primary_cta_url' => '/collections',
                            'secondary_cta_label' => '',
                            'secondary_cta_url' => '',
                            'image_url' => '',
                            'enabled' => true,
                        ],
                    ],
                ],
            ],
        ]);

        $this->actingAs($user)
            ->get($this->signedPreviewUrl($store))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'Home')
                ->where('theme.isPreview', true)
                ->where('homepageSections.0.id', 'draft_hero')
                ->where('homepageSections.0.settings.heading', 'Draft iframe heading')
                ->whereNot('homepageSections.0.settings.heading', 'Published heading'));
    }

    public function test_public_storefront_still_uses_published_theme_after_draft_preview_exists(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $store->update(['status' => 'published']);

        app(StoreThemeService::class)->ensureForStore($store);

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();
        $theme->update([
            'draft_settings_json' => [
                'sections' => [
                    [
                        'id' => 'draft_hero',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'Draft iframe heading',
                            'subheading' => '',
                            'primary_cta_label' => 'Shop draft',
                            'primary_cta_url' => '/collections',
                            'secondary_cta_label' => '',
                            'secondary_cta_url' => '',
                            'image_url' => '',
                            'enabled' => true,
                        ],
                    ],
                ],
            ],
            'published_settings_json' => [
                'sections' => [
                    [
                        'id' => 'published_hero',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'Published heading',
                            'subheading' => '',
                            'primary_cta_label' => 'Shop live',
                            'primary_cta_url' => '/collections',
                            'secondary_cta_label' => '',
                            'secondary_cta_url' => '',
                            'image_url' => '',
                            'enabled' => true,
                        ],
                    ],
                ],
            ],
        ]);

        $this->get('http://tokoku.localhost/')
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('theme.isPreview', false)
                ->where('homepageSections.0.settings.heading', 'Published heading')
                ->whereNot('homepageSections.0.settings.heading', 'Draft iframe heading'));
    }

    public function test_theme_preview_rejects_cross_store_access_even_with_valid_signature(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $store = $this->createStoreForUser($owner, 'tokoku');
        $this->createStoreForUser($attacker, 'attacker');

        $this->actingAs($attacker)
            ->get($this->signedPreviewUrl($store))
            ->assertNotFound();
    }

    public function test_theme_preview_uses_current_admin_store_membership_when_user_has_multiple_stores(): void
    {
        $user = User::factory()->create();
        $selectedStore = $this->createStoreForUser($user, 'tokoku');
        $otherStore = $this->createStoreForUser($user, 'otherstore');

        $this
            ->withSession([CurrentMerchantMembershipResolver::SESSION_KEY => $selectedStore->id])
            ->actingAs($user)
            ->get($this->signedPreviewUrl($otherStore))
            ->assertNotFound();
    }

    public function test_theme_preview_rejects_expired_and_tampered_signatures(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $otherStore = $this->createStoreForUser(User::factory()->create(), 'other');

        Carbon::setTestNow(now());
        $expiredUrl = URL::temporarySignedRoute(
            'admin.theme.preview',
            now()->subMinute(),
            ['store' => $store],
            false,
        );

        $this->actingAs($user)
            ->get($expiredUrl)
            ->assertForbidden();

        $validUrl = $this->signedPreviewUrl($store);
        $tamperedUrl = str_replace('/theme/preview/'.$store->id, '/theme/preview/'.$otherStore->id, $validUrl);

        $this->actingAs($user)
            ->get($tamperedUrl)
            ->assertForbidden();

        Carbon::setTestNow();
    }

    public function test_apply_preset_replaces_draft_sections_only(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();
        $originalPublished = $theme->published_settings_json;

        $response = $this->actingAs($user)->post('/admin/theme/apply-preset', [
            'preset_key' => 'skincare',
            'redirect_to' => '/admin/themes/customize',
        ]);

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHas('status', __('Theme activated in draft. Customize and publish when ready.'));

        $theme->refresh();

        self::assertSame('skincare', $theme->preset_key);
        self::assertSame('skincare', $theme->draft_settings_json['preset_key'] ?? null);
        self::assertSame($originalPublished['preset_key'] ?? null, $theme->published_settings_json['preset_key'] ?? null);
        self::assertSame('announcement_bar', $theme->draft_settings_json['sections'][0]['type']);
        self::assertSame($originalPublished, $theme->published_settings_json);
    }

    public function test_save_draft_persists_sections_and_global_settings(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $collection = $this->createCollection($store, 'Summer Picks', 'active');
        $product = $this->createProduct($store, 'Lip Serum', 'active');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();
        $originalPublished = $theme->published_settings_json;

        $response = $this->actingAs($user)->post('/admin/theme/save-draft', $this->themePayload(
            $store,
            [
                [
                    'id' => 'section_hero',
                    'type' => 'hero',
                    'settings' => [
                        'heading' => 'Fresh hero headline',
                        'subheading' => 'A calmer, clearer homepage draft.',
                        'primary_cta_label' => 'Shop now',
                        'primary_cta_url' => '/collections',
                        'secondary_cta_label' => 'Read more',
                        'secondary_cta_url' => '/pages/about',
                        'image_url' => 'https://cdn.local/theme/hero.jpg',
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'section_collections',
                    'type' => 'collections_grid',
                    'settings' => [
                        'heading' => 'Shop collections',
                        'collection_ids' => [$collection->id],
                        'max_items' => 4,
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'section_featured',
                    'type' => 'featured_products',
                    'settings' => [
                        'heading' => 'Featured products',
                        'product_ids' => [$product->id],
                        'source_collection_id' => null,
                        'max_items' => 3,
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'section_benefits',
                    'type' => 'benefits_icons',
                    'settings' => [
                        'heading' => 'Store benefits',
                        'items' => [
                            ['icon' => 'truck', 'text' => 'Fast shipping', 'subtext' => 'Prepared within two business days'],
                        ],
                        'enabled' => true,
                    ],
                ],
            ],
            [
                'logo_url' => 'https://cdn.local/theme/logo.png',
                'instagram_url' => 'https://instagram.com/tokoku',
                'whatsapp_number' => '628123456789',
            ],
        ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHas('status', __('Draft saved'));

        $theme->refresh();

        self::assertSame('Fresh hero headline', $theme->draft_settings_json['sections'][0]['settings']['heading']);
        self::assertSame([$collection->id], $theme->draft_settings_json['sections'][1]['settings']['collection_ids']);
        self::assertSame([$product->id], $theme->draft_settings_json['sections'][2]['settings']['product_ids']);
        self::assertSame('Prepared within two business days', $theme->draft_settings_json['sections'][3]['settings']['items'][0]['subtext']);
        self::assertSame('https://cdn.local/theme/logo.png', $theme->global_settings_json['logo_url']);
        self::assertSame('https://instagram.com/tokoku', $theme->global_settings_json['social_links']['instagram']);
        self::assertSame('628123456789', $theme->global_settings_json['whatsapp_number']);
        self::assertSame($originalPublished, $theme->published_settings_json);
    }

    public function test_publish_copies_current_draft_to_published_theme(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $product = $this->createProduct($store, 'Daily Cleanser', 'active');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $response = $this->actingAs($user)->post('/admin/theme/publish', $this->themePayload(
            $store,
            [
                [
                    'id' => 'section_story',
                    'type' => 'story_block',
                    'settings' => [
                        'heading' => 'Our story',
                        'text' => 'Publishing should copy the current draft to the live theme.',
                        'image_url' => 'https://cdn.local/theme/story.jpg',
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'section_featured',
                    'type' => 'featured_products',
                    'settings' => [
                        'heading' => 'Top seller',
                        'product_ids' => [$product->id],
                        'source_collection_id' => null,
                        'max_items' => 1,
                        'enabled' => true,
                    ],
                ],
            ],
        ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHas('status', __('Theme published and store is now published.'));

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();
        $store->refresh();

        self::assertSame($theme->draft_settings_json, $theme->published_settings_json);
        self::assertSame('minimal', $theme->published_settings_json['preset_key'] ?? null);
        self::assertSame('Our story', $theme->published_settings_json['sections'][0]['settings']['heading']);
        self::assertSame('published', $store->status);
    }

    public function test_draft_save_supports_section_remove_and_reorder(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $this->actingAs($user)->post('/admin/theme/save-draft', $this->themePayload(
            $store,
            [
                [
                    'id' => 'section_hero',
                    'type' => 'hero',
                    'settings' => [
                        'heading' => 'Hero',
                        'subheading' => '',
                        'primary_cta_label' => 'Shop',
                        'primary_cta_url' => '/collections',
                        'secondary_cta_label' => '',
                        'secondary_cta_url' => '',
                        'image_url' => '',
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'section_faq',
                    'type' => 'faq',
                    'settings' => [
                        'heading' => 'FAQ',
                        'items' => [
                            ['question' => 'One?', 'answer' => 'Yes.'],
                        ],
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'section_footer',
                    'type' => 'footer_cta',
                    'settings' => [
                        'heading' => 'Footer',
                        'text' => 'Footer text',
                        'cta_label' => 'Contact us',
                        'cta_url' => '/contact',
                        'enabled' => true,
                    ],
                ],
            ],
        ))->assertRedirect('/admin/themes/customize');

        $response = $this->actingAs($user)->post('/admin/theme/save-draft', $this->themePayload(
            $store,
            [
                [
                    'id' => 'section_faq',
                    'type' => 'faq',
                    'settings' => [
                        'heading' => 'FAQ',
                        'items' => [
                            ['question' => 'One?', 'answer' => 'Yes.'],
                        ],
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'section_footer',
                    'type' => 'footer_cta',
                    'settings' => [
                        'heading' => 'Footer',
                        'text' => 'Footer text',
                        'cta_label' => 'Contact us',
                        'cta_url' => '/contact',
                        'enabled' => true,
                    ],
                ],
            ],
        ));

        $response->assertRedirect('/admin/themes/customize');

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();
        $types = array_map(
            static fn (array $section): string => (string) $section['type'],
            $theme->draft_settings_json['sections'],
        );

        self::assertSame(['faq', 'footer_cta'], $types);
    }

    public function test_foreign_collection_and_product_targets_are_rejected(): void
    {
        $owner = User::factory()->create();
        $ownerStore = $this->createStoreForUser($owner, 'tokoku');

        $otherUser = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherUser, 'otherstore');

        $foreignCollection = $this->createCollection($otherStore, 'Foreign Collection', 'active');
        $foreignProduct = $this->createProduct($otherStore, 'Foreign Product', 'active');

        $this->actingAs($owner)->get('/admin/themes/customize')->assertOk();

        $response = $this->actingAs($owner)
            ->from('/admin/themes/customize')
            ->post('/admin/theme/save-draft', $this->themePayload(
                $ownerStore,
                [
                    [
                        'id' => 'section_collections',
                        'type' => 'collections_grid',
                        'settings' => [
                            'heading' => 'Collections',
                            'collection_ids' => [$foreignCollection->id],
                            'max_items' => 4,
                            'enabled' => true,
                        ],
                    ],
                    [
                        'id' => 'section_featured',
                        'type' => 'featured_products',
                        'settings' => [
                            'heading' => 'Featured',
                            'product_ids' => [$foreignProduct->id],
                            'source_collection_id' => null,
                            'max_items' => 3,
                            'enabled' => true,
                        ],
                    ],
                ],
            ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHasErrors('sections');
    }

    public function test_theme_links_reject_unsafe_url_schemes(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $response = $this->actingAs($user)
            ->from('/admin/themes/customize')
            ->post('/admin/theme/save-draft', $this->themePayload(
                $store,
                [
                    [
                        'id' => 'section_hero',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'Unsafe hero',
                            'subheading' => '',
                            'primary_cta_label' => 'Run script',
                            'primary_cta_url' => 'javascript://alert(1)',
                            'secondary_cta_label' => 'External',
                            'secondary_cta_url' => '//evil.example',
                            'image_url' => 'javascript://alert(1)',
                            'enabled' => true,
                        ],
                    ],
                    [
                        'id' => 'section_gallery',
                        'type' => 'gallery_ugc',
                        'settings' => [
                            'heading' => 'Unsafe gallery',
                            'items' => [
                                [
                                    'image_url' => 'data:text/html,<script>alert(1)</script>',
                                    'caption' => 'Unsafe image payload',
                                ],
                            ],
                            'enabled' => true,
                        ],
                    ],
                ],
            ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHasErrors([
                'sections.0.settings.primary_cta_url',
                'sections.0.settings.secondary_cta_url',
                'sections.0.settings.image_url',
                'sections.1.settings.items.0.image_url',
            ]);
    }

    public function test_theme_links_allow_safe_relative_anchor_and_https_urls(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $response = $this->actingAs($user)
            ->post('/admin/theme/save-draft', $this->themePayload(
                $store,
                [
                    [
                        'id' => 'section_hero',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'Safe hero',
                            'subheading' => '',
                            'primary_cta_label' => 'Shop',
                            'primary_cta_url' => '/collections',
                            'secondary_cta_label' => 'Story',
                            'secondary_cta_url' => '#story',
                            'image_url' => 'https://cdn.local/theme/hero.jpg',
                            'enabled' => true,
                        ],
                    ],
                ],
            ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHas('status', __('Draft saved'));

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();

        self::assertSame('#story', $theme->draft_settings_json['sections'][0]['settings']['secondary_cta_url']);
    }

    public function test_theme_image_fields_allow_known_imported_theme_asset_references(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $response = $this->actingAs($user)->post('/admin/theme/save-draft', $this->themePayload(
            $store,
            [
                [
                    'id' => 'section_hero',
                    'type' => 'hero',
                    'settings' => [
                        'eyebrow' => 'Autumn Winter 2026',
                        'heading' => 'Theme asset hero',
                        'subheading' => '',
                        'primary_cta_label' => 'Shop',
                        'primary_cta_url' => '/collections',
                        'secondary_cta_label' => '',
                        'secondary_cta_url' => '',
                        'image_url' => 'theme_asset://velvet-vogue/hero-1.jpg',
                        'enabled' => true,
                    ],
                ],
                [
                    'id' => 'section_gallery',
                    'type' => 'gallery_ugc',
                    'settings' => [
                        'eyebrow' => 'Follow Along',
                        'heading' => '@maison',
                        'items' => [
                            [
                                'image_url' => 'theme_asset://velvet-vogue/product-1.jpg',
                                'caption' => 'Imported theme product image',
                            ],
                        ],
                        'enabled' => true,
                    ],
                ],
            ],
            ['preset_key' => 'velvet_vogue'],
        ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHas('status', __('Draft saved'));

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();

        self::assertSame('theme_asset://velvet-vogue/hero-1.jpg', $theme->draft_settings_json['sections'][0]['settings']['image_url']);
        self::assertSame('theme_asset://velvet-vogue/product-1.jpg', $theme->draft_settings_json['sections'][1]['settings']['items'][0]['image_url']);
    }

    public function test_theme_image_fields_allow_current_store_managed_storage_urls(): void
    {
        config(['media.disk' => 'public']);
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $heroPath = "s/{$store->id}/themes/images/hero.webp";
        $logoPath = "s/{$store->id}/branding/logo/logo.webp";

        Storage::disk('public')->put($heroPath, 'hero');
        Storage::disk('public')->put($logoPath, 'logo');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $response = $this->actingAs($user)->post('/admin/theme/save-draft', $this->themePayload(
            $store,
            [
                [
                    'id' => 'section_hero',
                    'type' => 'hero',
                    'settings' => [
                        'heading' => 'Managed image hero',
                        'subheading' => '',
                        'primary_cta_label' => 'Shop',
                        'primary_cta_url' => '/collections',
                        'secondary_cta_label' => '',
                        'secondary_cta_url' => '',
                        'image_url' => Storage::disk('public')->url($heroPath),
                        'enabled' => true,
                    ],
                ],
            ],
            [
                'logo_url' => Storage::disk('public')->url($logoPath),
            ],
        ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHas('status', __('Draft saved'));

        $theme = StoreTheme::query()->where('store_id', $store->id)->firstOrFail();

        self::assertSame(Storage::disk('public')->url($heroPath), $theme->draft_settings_json['sections'][0]['settings']['image_url']);
        self::assertSame(Storage::disk('public')->url($logoPath), $theme->global_settings_json['logo_url']);
    }

    public function test_theme_image_fields_reject_other_store_managed_storage_urls(): void
    {
        config(['media.disk' => 'public']);
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $otherStore = $this->createStoreForUser(User::factory()->create(), 'otherstore');
        $otherHeroPath = "s/{$otherStore->id}/themes/images/private.webp";
        $otherLogoPath = "s/{$otherStore->id}/branding/logo/logo.webp";

        Storage::disk('public')->put($otherHeroPath, 'hero');
        Storage::disk('public')->put($otherLogoPath, 'logo');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $response = $this->actingAs($user)
            ->from('/admin/themes/customize')
            ->post('/admin/theme/save-draft', $this->themePayload(
                $store,
                [
                    [
                        'id' => 'section_hero',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'Foreign image hero',
                            'subheading' => '',
                            'primary_cta_label' => 'Shop',
                            'primary_cta_url' => '/collections',
                            'secondary_cta_label' => '',
                            'secondary_cta_url' => '',
                            'image_url' => Storage::disk('public')->url($otherHeroPath),
                            'enabled' => true,
                        ],
                    ],
                ],
                [
                    'logo_url' => Storage::disk('public')->url($otherLogoPath),
                ],
            ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHasErrors([
                'logo_url',
                'sections.0.settings.image_url',
            ]);
    }

    public function test_theme_image_fields_reject_current_store_managed_svg_paths(): void
    {
        config(['media.disk' => 'public']);
        Storage::fake('public');

        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $heroPath = "s/{$store->id}/themes/images/hero.svg";
        $logoPath = "s/{$store->id}/branding/logo/logo.svg";

        Storage::disk('public')->put($heroPath, '<svg></svg>');
        Storage::disk('public')->put($logoPath, '<svg></svg>');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $response = $this->actingAs($user)
            ->from('/admin/themes/customize')
            ->post('/admin/theme/save-draft', $this->themePayload(
                $store,
                [
                    [
                        'id' => 'section_hero',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'SVG hero',
                            'subheading' => '',
                            'primary_cta_label' => 'Shop',
                            'primary_cta_url' => '/collections',
                            'secondary_cta_label' => '',
                            'secondary_cta_url' => '',
                            'image_url' => Storage::disk('public')->url($heroPath),
                            'enabled' => true,
                        ],
                    ],
                ],
                [
                    'logo_url' => Storage::disk('public')->url($logoPath),
                ],
            ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHasErrors([
                'logo_url',
                'sections.0.settings.image_url',
            ]);
    }

    public function test_theme_image_fields_reject_current_store_managed_paths_with_directory_traversal(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)->get('/admin/themes/customize')->assertOk();

        $response = $this->actingAs($user)
            ->from('/admin/themes/customize')
            ->post('/admin/theme/save-draft', $this->themePayload(
                $store,
                [
                    [
                        'id' => 'section_hero',
                        'type' => 'hero',
                        'settings' => [
                            'heading' => 'Unsafe managed path',
                            'subheading' => '',
                            'primary_cta_label' => 'Shop',
                            'primary_cta_url' => '/collections',
                            'secondary_cta_label' => '',
                            'secondary_cta_url' => '',
                            'image_url' => "s/{$store->id}/themes/images/../private.jpg",
                            'enabled' => true,
                        ],
                    ],
                ],
                [
                    'logo_url' => "s/{$store->id}/branding/logo/../private.jpg",
                ],
            ));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHasErrors([
                'logo_url',
                'sections.0.settings.image_url',
            ]);
    }

    private function themePayload(Store $store, array $sections, array $overrides = []): array
    {
        $menus = StoreMenu::query()
            ->where('store_id', $store->id)
            ->get()
            ->keyBy('key');

        return array_merge([
            'preset_key' => 'minimal',
            'sections_json' => json_encode($sections),
            'logo_url' => 'https://cdn.local/theme/logo.png',
            'primary_color' => '#F59E0B',
            'accent_color' => '#1F2937',
            'background_color' => '#F8FAFC',
            'font_preset' => 'modern',
            'button_style' => 'pill',
            'page_width' => 'standard',
            'main_menu_id' => $menus['main']->id,
            'footer_menu_id' => $menus['footer']->id,
            'instagram_url' => '',
            'facebook_url' => '',
            'tiktok_url' => '',
            'youtube_url' => '',
            'whatsapp_number' => '',
        ], $overrides);
    }

    private function signedPreviewUrl(Store $store): string
    {
        return URL::temporarySignedRoute(
            'admin.theme.preview',
            now()->addMinutes(15),
            ['store' => $store],
            false,
        );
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
