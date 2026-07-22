<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreMenu;
use App\Models\StoreTheme;
use App\Models\ThemePresetAsset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class StoreThemeService
{
    /**
     * @var array<string, string>
     */
    private const PRESET_OPTIONS = [
        'fashion' => 'Fashion',
        'skincare' => 'Skincare',
        'beauty_skincare' => 'Beauty Skincare',
        'velvet_vogue' => 'Velvet Vogue',
        'minimal' => 'Minimal',
        'single_product' => 'Single Product',
    ];

    /**
     * @var array<string, string>
     */
    private const SECTION_TYPE_OPTIONS = [
        'announcement_bar' => 'Announcement bar',
        'hero' => 'Hero',
        'collections_grid' => 'Collections grid',
        'featured_products' => 'Featured products',
        'benefits_icons' => 'Benefits / icons',
        'promo_banner' => 'Promo banner',
        'testimonials' => 'Testimonials',
        'story_block' => 'Story block',
        'faq' => 'FAQ',
        'gallery_ugc' => 'Gallery / UGC',
        'footer_cta' => 'Footer CTA',
    ];

    /**
     * @var array<string, array{primary_color: string, accent_color: string, background_color: string}>
     */
    private const PRESET_GLOBAL_STYLE_DEFAULTS = [
        'fashion' => [
            'primary_color' => '#9A3412',
            'accent_color' => '#FED7AA',
            'background_color' => '#FFF7ED',
        ],
        'skincare' => [
            'primary_color' => '#047857',
            'accent_color' => '#A7F3D0',
            'background_color' => '#ECFDF5',
        ],
        'beauty_skincare' => [
            'primary_color' => '#9F1239',
            'accent_color' => '#FECACA',
            'background_color' => '#FFF1F2',
        ],
        'velvet_vogue' => [
            'primary_color' => '#1C1917',
            'accent_color' => '#D6D3D1',
            'background_color' => '#F5F5F4',
        ],
        'minimal' => [
            'primary_color' => '#334155',
            'accent_color' => '#CBD5E1',
            'background_color' => '#F8FAFC',
        ],
        'single_product' => [
            'primary_color' => '#B45309',
            'accent_color' => '#FCD34D',
            'background_color' => '#FFFBEB',
        ],
    ];

    /**
     * @var array{primary_color: string, accent_color: string, background_color: string}
     */
    private const LEGACY_GLOBAL_STYLE_DEFAULTS = [
        'primary_color' => '#F59E0B',
        'accent_color' => '#1F2937',
        'background_color' => '#F8FAFC',
    ];

    /**
     * @var list<string>
     */
    private const VELVET_VOGUE_LEGACY_BENEFIT_TEXTS = [
        'Free Shipping',
        'Easy Returns',
        'Secure Checkout',
        'Premium Quality',
    ];

    /**
     * @var array<int, array{icon: string, text: string, subtext: string}>
     */
    private const VELVET_VOGUE_BENEFIT_ITEMS = [
        ['icon' => 'leaf', 'text' => 'ETHICALLY SOURCED', 'subtext' => 'Responsibly crafted materials'],
        ['icon' => 'refresh', 'text' => 'LIFETIME REPAIR', 'subtext' => 'We stand behind our craft'],
        ['icon' => 'truck', 'text' => 'GLOBAL SHIPPING', 'subtext' => 'Complimentary over $300'],
        ['icon' => 'shield', 'text' => 'SECURE CHECKOUT', 'subtext' => '256-bit SSL encryption'],
    ];

    /**
     * @var array<string, string>
     */
    private const VELVET_VOGUE_ASSET_PATHS = [
        'theme_asset://velvet-vogue/hero-1.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/hero-1.jpg',
        'theme_asset://velvet-vogue/collection-1.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/collection-1.jpg',
        'theme_asset://velvet-vogue/collection-2.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/collection-2.jpg',
        'theme_asset://velvet-vogue/collection-3.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/collection-3.jpg',
        'theme_asset://velvet-vogue/promo-banner.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/promo-banner.jpg',
        'theme_asset://velvet-vogue/brand-story.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/brand-story.jpg',
        'theme_asset://velvet-vogue/product-1.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/product-1.jpg',
        'theme_asset://velvet-vogue/product-2.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/product-2.jpg',
        'theme_asset://velvet-vogue/product-3.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/product-3.jpg',
        'theme_asset://velvet-vogue/product-4.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/product-4.jpg',
        'theme_asset://velvet-vogue/product-5.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/product-5.jpg',
        'theme_asset://velvet-vogue/product-6.jpg' => 'resources/js/storefront/themes/velvet-vogue/assets/product-6.jpg',
    ];

    /**
     * @var array<int, array{name: string, description: string, image_url: string, url: string}>
     */
    private const VELVET_VOGUE_COLLECTION_ITEMS = [
        ['name' => 'Knitwear', 'description' => 'CASHMERE & WOOL', 'image_url' => 'theme_asset://velvet-vogue/collection-1.jpg', 'url' => '/collections'],
        ['name' => 'Outerwear', 'description' => 'TAILORED COATS', 'image_url' => 'theme_asset://velvet-vogue/collection-2.jpg', 'url' => '/collections'],
        ['name' => 'Accessories', 'description' => 'LEATHER GOODS', 'image_url' => 'theme_asset://velvet-vogue/collection-3.jpg', 'url' => '/collections'],
    ];

    /**
     * @var array<int, array{title: string, price_amount: int, image_url: string, url: string}>
     */
    private const VELVET_VOGUE_PRODUCT_ITEMS = [
        ['title' => 'Structured Wool Blazer', 'price_amount' => 480000, 'image_url' => 'theme_asset://velvet-vogue/product-1.jpg', 'url' => '/collections'],
        ['title' => 'Cashmere Turtleneck', 'price_amount' => 320000, 'image_url' => 'theme_asset://velvet-vogue/product-2.jpg', 'url' => '/collections'],
        ['title' => 'Tailored Wool Trousers', 'price_amount' => 290000, 'image_url' => 'theme_asset://velvet-vogue/product-3.jpg', 'url' => '/collections'],
        ['title' => 'Camel Wool Overcoat', 'price_amount' => 680000, 'image_url' => 'theme_asset://velvet-vogue/product-4.jpg', 'url' => '/collections'],
    ];

    /**
     * @var array<int, array{image_url: string, caption: string}>
     */
    private const VELVET_VOGUE_GALLERY_ITEMS = [
        ['image_url' => 'theme_asset://velvet-vogue/product-1.jpg', 'caption' => 'Structured wool blazer'],
        ['image_url' => 'theme_asset://velvet-vogue/product-2.jpg', 'caption' => 'Cashmere turtleneck'],
        ['image_url' => 'theme_asset://velvet-vogue/product-3.jpg', 'caption' => 'Tailored wool trousers'],
        ['image_url' => 'theme_asset://velvet-vogue/product-4.jpg', 'caption' => 'Camel wool overcoat'],
        ['image_url' => 'theme_asset://velvet-vogue/product-5.jpg', 'caption' => 'Leather accessories'],
        ['image_url' => 'theme_asset://velvet-vogue/product-6.jpg', 'caption' => 'Editorial detail'],
    ];

    public function __construct(
        private readonly EnsureStoreNavigationDefaultsService $navigationDefaultsService,
        private readonly MediaStorageService $mediaStorageService,
    ) {}

    /**
     * @return array<string, string>
     */
    public function presetOptions(): array
    {
        return collect($this->presetCatalog())
            ->map(static fn (array $preset): string => (string) $preset['name'])
            ->all();
    }

    /**
     * @return list<string>
     */
    public function presetKeys(): array
    {
        return array_keys(self::PRESET_OPTIONS);
    }

    public function presetIsSelectable(string $presetKey, ?string $currentPresetKey = null): bool
    {
        if (! array_key_exists($presetKey, self::PRESET_OPTIONS)) {
            return false;
        }

        if ($currentPresetKey !== null && $presetKey === $currentPresetKey) {
            return true;
        }

        return $this->presetIsPublished($presetKey);
    }

    public function presetIsPublished(string $presetKey): bool
    {
        if (! array_key_exists($presetKey, self::PRESET_OPTIONS)) {
            return false;
        }

        $asset = ThemePresetAsset::query()
            ->where('preset_key', $presetKey)
            ->first();

        return $asset?->is_published ?? true;
    }

    /**
     * @return array<string, array{name: string, description: string, use_case: string, preview_accent: string, is_published: bool, thumbnail_path: ?string, thumbnail_url: ?string}>
     */
    public function presetCatalog(bool $includeUnpublished = false, ?string $alwaysIncludePresetKey = null): array
    {
        $catalog = $this->basePresetCatalog();
        $assets = ThemePresetAsset::query()
            ->whereIn('preset_key', array_keys($catalog))
            ->get()
            ->keyBy('preset_key');

        foreach ($catalog as $presetKey => $preset) {
            /** @var ThemePresetAsset|null $asset */
            $asset = $assets->get($presetKey);
            $isPublished = $asset?->is_published ?? true;

            if (! $includeUnpublished && ! $isPublished && $presetKey !== $alwaysIncludePresetKey) {
                unset($catalog[$presetKey]);

                continue;
            }

            $thumbnailPath = $this->themePresetThumbnailPath($asset?->thumbnail_path);

            $catalog[$presetKey] = [
                ...$preset,
                'is_published' => $isPublished,
                'thumbnail_path' => $thumbnailPath,
                'thumbnail_url' => $this->mediaStorageService->resolveUrl($thumbnailPath),
            ];
        }

        return $catalog;
    }

    private function themePresetThumbnailPath(?string $path): ?string
    {
        $path = is_string($path) ? trim($path) : '';

        if ($path === '' || $this->mediaStorageService->isExternalUrl($path)) {
            return null;
        }

        return str_starts_with($path, 'platform/landing/theme-preset-thumbnail-')
            && preg_match('/\\.(jpe?g|png|webp)$/i', $path) === 1
                ? $path
                : null;
    }

    /**
     * @return array<string, array{name: string, description: string, use_case: string, preview_accent: string}>
     */
    private function basePresetCatalog(): array
    {
        return [
            'fashion' => [
                'name' => 'Fashion',
                'description' => __('Editorial product storytelling for apparel, accessories, and seasonal collections.'),
                'use_case' => __('Style-led catalog'),
                'preview_accent' => 'from-rose-200 via-amber-100 to-white',
            ],
            'skincare' => [
                'name' => 'Skincare',
                'description' => __('Clean routine-focused merchandising for beauty, wellness, and self-care brands.'),
                'use_case' => __('Routine-first storefront'),
                'preview_accent' => 'from-emerald-100 via-teal-50 to-white',
            ],
            'beauty_skincare' => [
                'name' => 'Beauty Skincare',
                'description' => __('Premium editorial skincare storefront for ingredient-led routines, bundles, and ritual storytelling.'),
                'use_case' => __('Premium beauty ritual'),
                'preview_accent' => 'from-rose-100 via-stone-100 to-white',
            ],
            'velvet_vogue' => [
                'name' => 'Velvet Vogue',
                'description' => __('Lovable-imported premium fashion storefront with editorial collection storytelling and refined product browsing.'),
                'use_case' => __('Luxury fashion editorial'),
                'preview_accent' => 'from-stone-300 via-neutral-100 to-white',
            ],
            'minimal' => [
                'name' => 'Minimal',
                'description' => __('Simple flexible layout for general catalogs and merchants starting with a broad assortment.'),
                'use_case' => __('General storefront'),
                'preview_accent' => 'from-slate-200 via-stone-50 to-white',
            ],
            'single_product' => [
                'name' => 'Single Product',
                'description' => __('Focused landing-style presentation for one flagship product or a tight launch offer.'),
                'use_case' => __('Single-product focus'),
                'preview_accent' => 'from-amber-200 via-orange-100 to-white',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function sectionTypeOptions(): array
    {
        return collect(self::SECTION_TYPE_OPTIONS)
            ->map(static fn (string $label): string => __($label))
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function themeAssetPaths(): array
    {
        return self::VELVET_VOGUE_ASSET_PATHS;
    }

    public function isThemeAssetReference(string $value): bool
    {
        return array_key_exists($value, self::VELVET_VOGUE_ASSET_PATHS);
    }

    public function sectionLabel(string $type): string
    {
        return isset(self::SECTION_TYPE_OPTIONS[$type])
            ? __(self::SECTION_TYPE_OPTIONS[$type])
            : Str::headline(str_replace('_', ' ', $type));
    }

    public function ensureForStore(Store $store): StoreTheme
    {
        $this->navigationDefaultsService->ensureForStore($store);

        $theme = StoreTheme::query()
            ->where('store_id', $store->id)
            ->first();

        $defaultPresetKey = $this->defaultPresetKeyForStore($store);
        $defaultSettings = $this->themeSettingsFromSections(
            $this->presetSections($defaultPresetKey),
            $defaultPresetKey,
        );
        $defaultGlobalSettings = $this->defaultGlobalSettings($store, $defaultPresetKey);

        if ($theme === null) {
            return StoreTheme::query()->create([
                'store_id' => $store->id,
                'preset_key' => $defaultPresetKey,
                'draft_settings_json' => $defaultSettings,
                'published_settings_json' => $defaultSettings,
                'global_settings_json' => $defaultGlobalSettings,
                'updated_at' => Carbon::now(),
            ]);
        }

        $isDirty = false;

        if (! array_key_exists($theme->preset_key, self::PRESET_OPTIONS)) {
            $theme->preset_key = $defaultPresetKey;
            $isDirty = true;
        }

        $draftSettings = is_array($theme->draft_settings_json) ? $theme->draft_settings_json : [];
        if (! isset($draftSettings['sections']) || ! is_array($draftSettings['sections'])) {
            $draftSettings = $this->themeSettingsFromSections(
                $this->presetSections($theme->preset_key),
                $theme->preset_key,
            );
            $theme->draft_settings_json = $draftSettings;
            $isDirty = true;
        }

        $draftPresetKey = $this->extractPresetKeyFromSettings($draftSettings);
        if ($draftPresetKey === null) {
            $theme->draft_settings_json = $draftSettings = $this->themeSettingsFromSections(
                $draftSettings['sections'],
                $theme->preset_key,
            );
            $isDirty = true;
        }

        $healedDraftSettings = $this->healThemeSettingsForPreset($draftSettings, $theme->preset_key);
        if ($healedDraftSettings !== $draftSettings) {
            $theme->draft_settings_json = $draftSettings = $healedDraftSettings;
            $isDirty = true;
        }

        $publishedSettings = is_array($theme->published_settings_json) ? $theme->published_settings_json : [];
        if (! isset($publishedSettings['sections']) || ! is_array($publishedSettings['sections'])) {
            $theme->published_settings_json = $draftSettings;
            $isDirty = true;
        }

        $publishedSettings = is_array($theme->published_settings_json) ? $theme->published_settings_json : [];
        $publishedPresetKey = $this->extractPresetKeyFromSettings($publishedSettings);
        if ($publishedPresetKey === null) {
            $theme->published_settings_json = $this->themeSettingsFromSections(
                $publishedSettings['sections'] ?? $draftSettings['sections'] ?? [],
                $theme->preset_key,
            );
            $isDirty = true;
        }

        $publishedSettings = is_array($theme->published_settings_json) ? $theme->published_settings_json : [];
        $healedPublishedSettings = $this->healThemeSettingsForPreset($publishedSettings, $theme->preset_key);
        if ($healedPublishedSettings !== $publishedSettings) {
            $theme->published_settings_json = $healedPublishedSettings;
            $isDirty = true;
        }

        $globalSettings = is_array($theme->global_settings_json) ? $theme->global_settings_json : [];
        $mergedGlobalSettings = $this->globalSettingsForPresetSwitch(
            $store,
            $globalSettings,
            $theme->preset_key,
            $theme->preset_key,
        );

        if ($mergedGlobalSettings !== $globalSettings) {
            $theme->global_settings_json = $mergedGlobalSettings;
            $isDirty = true;
        }

        if ($isDirty) {
            $theme->updated_at = Carbon::now();
            $theme->save();
            $theme->refresh();
        }

        return $theme;
    }

    public function defaultPresetKeyForStore(Store $store): string
    {
        if ($store->storefront_mode === 'single_product') {
            return $this->publishedFallbackPresetKey('single_product');
        }

        if ($store->category_primary === 'fashion') {
            return $this->publishedFallbackPresetKey('fashion');
        }

        if ($store->category_primary === 'skincare') {
            return $this->publishedFallbackPresetKey('skincare');
        }

        return $this->publishedFallbackPresetKey('minimal');
    }

    private function publishedFallbackPresetKey(string $preferredPresetKey): string
    {
        if ($this->presetIsPublished($preferredPresetKey)) {
            return $preferredPresetKey;
        }

        foreach (['minimal', 'fashion', 'skincare', 'beauty_skincare', 'velvet_vogue', 'single_product'] as $fallbackPresetKey) {
            if ($fallbackPresetKey !== $preferredPresetKey && $this->presetIsPublished($fallbackPresetKey)) {
                return $fallbackPresetKey;
            }
        }

        return $preferredPresetKey;
    }

    /**
     * @return array{preset_key: string, sections: array<int, array{id: string, type: string, settings: array<string, mixed>}>}
     */
    public function themeSettingsFromSections(array $sections, ?string $presetKey = null): array
    {
        return [
            'preset_key' => $this->normalizePresetKey($presetKey),
            'sections' => array_values($sections),
        ];
    }

    public function publishedPresetKey(StoreTheme $theme): string
    {
        $publishedSettings = is_array($theme->published_settings_json) ? $theme->published_settings_json : [];

        return $this->normalizePresetKey(
            $this->extractPresetKeyFromSettings($publishedSettings) ?? $theme->preset_key
        );
    }

    public function normalizePresetKey(?string $presetKey): string
    {
        return array_key_exists((string) $presetKey, self::PRESET_OPTIONS)
            ? (string) $presetKey
            : 'minimal';
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public function extractPresetKeyFromSettings(array $settings): ?string
    {
        $presetKey = $settings['preset_key'] ?? null;

        return is_string($presetKey) && array_key_exists($presetKey, self::PRESET_OPTIONS)
            ? $presetKey
            : null;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{preset_key: string, sections: array<int, array{id?: string, type?: string, settings?: array<string, mixed>}>}
     */
    private function healThemeSettingsForPreset(array $settings, string $presetKey): array
    {
        $normalizedPresetKey = $this->normalizePresetKey($this->extractPresetKeyFromSettings($settings) ?? $presetKey);
        $sections = is_array($settings['sections'] ?? null) ? $settings['sections'] : [];

        if ($normalizedPresetKey !== 'velvet_vogue') {
            return $this->themeSettingsFromSections($sections, $normalizedPresetKey);
        }

        return $this->themeSettingsFromSections(
            $this->healVelvetVogueSections($sections),
            $normalizedPresetKey,
        );
    }

    /**
     * @param  array<int, mixed>  $sections
     * @return array<int, mixed>
     */
    private function healVelvetVogueSections(array $sections): array
    {
        $defaultsByType = collect($this->presetSections('velvet_vogue'))->keyBy('type');

        return array_map(function (mixed $section) use ($defaultsByType): mixed {
            if (! is_array($section)) {
                return $section;
            }

            $type = (string) ($section['type'] ?? '');
            $settings = is_array($section['settings'] ?? null) ? $section['settings'] : [];
            $defaultSection = $defaultsByType->get($type);
            $defaultSettings = is_array($defaultSection['settings'] ?? null) ? $defaultSection['settings'] : [];

            if ($defaultSettings === []) {
                return $section;
            }

            $section['settings'] = $this->healVelvetVogueSectionSettings($type, $settings, $defaultSettings);

            return $section;
        }, $sections);
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $defaultSettings
     * @return array<string, mixed>
     */
    private function healVelvetVogueSectionSettings(string $type, array $settings, array $defaultSettings): array
    {
        $healed = $settings;

        foreach (['eyebrow', 'image_url', 'cta_label', 'cta_url'] as $field) {
            if (array_key_exists($field, $defaultSettings) && $this->blankThemeValue($healed[$field] ?? null)) {
                $healed[$field] = $defaultSettings[$field];
            }
        }

        if (in_array($type, ['collections_grid', 'featured_products', 'gallery_ugc'], true) && $this->blankThemeItems($healed['items'] ?? null)) {
            $healed['items'] = $defaultSettings['items'] ?? [];
        }

        if ($type === 'benefits_icons') {
            $items = $healed['items'] ?? [];

            if ($this->blankThemeItems($items) || $this->isLegacyVelvetVogueBenefits($items)) {
                $healed['items'] = self::VELVET_VOGUE_BENEFIT_ITEMS;
            }
        }

        return $healed;
    }

    private function blankThemeValue(mixed $value): bool
    {
        return ! is_string($value) || trim($value) === '';
    }

    private function blankThemeItems(mixed $items): bool
    {
        return ! is_array($items) || $items === [];
    }

    private function isLegacyVelvetVogueBenefits(mixed $items): bool
    {
        if (! is_array($items) || count($items) !== count(self::VELVET_VOGUE_LEGACY_BENEFIT_TEXTS)) {
            return false;
        }

        foreach (self::VELVET_VOGUE_LEGACY_BENEFIT_TEXTS as $index => $legacyText) {
            $item = $items[$index] ?? null;

            if (! is_array($item) || ($item['text'] ?? null) !== $legacyText) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{id: string, type: string, settings: array<string, mixed>}
     */
    public function sectionTemplate(string $type): array
    {
        return match ($type) {
            'announcement_bar' => $this->makeSection('announcement_bar', [
                'text' => '',
                'link_label' => '',
                'link_url' => '',
                'enabled' => true,
            ]),
            'hero' => $this->makeSection('hero', [
                'eyebrow' => '',
                'heading' => '',
                'subheading' => '',
                'primary_cta_label' => '',
                'primary_cta_url' => '',
                'secondary_cta_label' => '',
                'secondary_cta_url' => '',
                'image_url' => '',
                'enabled' => true,
            ]),
            'collections_grid' => $this->makeSection('collections_grid', [
                'heading' => '',
                'collection_ids' => [],
                'items' => [
                    ['name' => '', 'description' => '', 'image_url' => '', 'url' => ''],
                ],
                'max_items' => 4,
                'enabled' => true,
            ]),
            'featured_products' => $this->makeSection('featured_products', [
                'eyebrow' => '',
                'heading' => '',
                'cta_label' => '',
                'cta_url' => '',
                'product_ids' => [],
                'source_collection_id' => null,
                'items' => [
                    ['title' => '', 'price_amount' => '', 'image_url' => '', 'url' => ''],
                ],
                'max_items' => 4,
                'enabled' => true,
            ]),
            'benefits_icons' => $this->makeSection('benefits_icons', [
                'heading' => '',
                'items' => [
                    ['icon' => '', 'text' => '', 'subtext' => ''],
                ],
                'enabled' => true,
            ]),
            'promo_banner' => $this->makeSection('promo_banner', [
                'eyebrow' => '',
                'title' => '',
                'text' => '',
                'cta_label' => '',
                'cta_url' => '',
                'image_url' => '',
                'enabled' => true,
            ]),
            'testimonials' => $this->makeSection('testimonials', [
                'heading' => '',
                'items' => [
                    ['quote' => '', 'author' => ''],
                ],
                'enabled' => true,
            ]),
            'story_block' => $this->makeSection('story_block', [
                'eyebrow' => '',
                'heading' => '',
                'text' => '',
                'cta_label' => '',
                'cta_url' => '',
                'image_url' => '',
                'enabled' => true,
            ]),
            'faq' => $this->makeSection('faq', [
                'heading' => '',
                'items' => [
                    ['question' => '', 'answer' => ''],
                ],
                'enabled' => true,
            ]),
            'gallery_ugc' => $this->makeSection('gallery_ugc', [
                'eyebrow' => '',
                'heading' => '',
                'items' => [
                    ['image_url' => '', 'caption' => ''],
                ],
                'enabled' => true,
            ]),
            'footer_cta' => $this->makeSection('footer_cta', [
                'heading' => '',
                'text' => '',
                'cta_label' => '',
                'cta_url' => '',
                'enabled' => true,
            ]),
            default => $this->makeSection('hero', [
                'eyebrow' => '',
                'heading' => '',
                'subheading' => '',
                'primary_cta_label' => '',
                'primary_cta_url' => '',
                'secondary_cta_label' => '',
                'secondary_cta_url' => '',
                'image_url' => '',
                'enabled' => true,
            ]),
        };
    }

    /**
     * @return array<int, array{id: string, type: string, settings: array<string, mixed>}>
     */
    public function presetSections(string $presetKey): array
    {
        return match ($presetKey) {
            'fashion' => [
                $this->makeSection('announcement_bar', [
                    'text' => 'New arrivals are live. Free shipping for orders over IDR 300,000.',
                    'link_label' => 'Shop now',
                    'link_url' => '/collections/new-arrivals',
                    'enabled' => true,
                ]),
                $this->makeSection('hero', [
                    'heading' => 'Build a polished fashion storefront.',
                    'subheading' => 'Highlight your latest collection with confident visuals and clear calls to action.',
                    'primary_cta_label' => 'Shop collection',
                    'primary_cta_url' => '/collections',
                    'secondary_cta_label' => 'View lookbook',
                    'secondary_cta_url' => '/collections/lookbook',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('collections_grid', [
                    'heading' => 'Shop by collection',
                    'collection_ids' => [],
                    'max_items' => 4,
                    'enabled' => true,
                ]),
                $this->makeSection('benefits_icons', [
                    'heading' => 'Why customers come back',
                    'items' => [
                        ['icon' => 'sparkles', 'text' => 'Curated drops'],
                        ['icon' => 'truck', 'text' => 'Fast dispatch'],
                        ['icon' => 'shield-check', 'text' => 'Trusted quality'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('featured_products', [
                    'heading' => 'Featured products',
                    'product_ids' => [],
                    'source_collection_id' => null,
                    'max_items' => 4,
                    'enabled' => true,
                ]),
                $this->makeSection('story_block', [
                    'heading' => 'Made for everyday confidence',
                    'text' => 'Tell shoppers what makes your collection different and why the details matter.',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('testimonials', [
                    'heading' => 'Loved by your customers',
                    'items' => [
                        ['quote' => 'The fit and fabric feel premium from the first wear.', 'author' => 'Nadia'],
                        ['quote' => 'Everything arrived beautifully packed and ready to gift.', 'author' => 'Rina'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('footer_cta', [
                    'heading' => 'Ready to discover the full drop?',
                    'text' => 'Guide shoppers toward your most important collection or best-selling category.',
                    'cta_label' => 'Browse collections',
                    'cta_url' => '/collections',
                    'enabled' => true,
                ]),
            ],
            'skincare' => [
                $this->makeSection('announcement_bar', [
                    'text' => 'Bundle your routine and save on your second item.',
                    'link_label' => 'See bundles',
                    'link_url' => '/collections',
                    'enabled' => true,
                ]),
                $this->makeSection('hero', [
                    'heading' => 'Design a calm, high-trust skincare homepage.',
                    'subheading' => 'Lead with benefits, ingredients, and routines that make buying simpler.',
                    'primary_cta_label' => 'Shop skincare',
                    'primary_cta_url' => '/collections',
                    'secondary_cta_label' => 'Read ingredients',
                    'secondary_cta_url' => '/pages/ingredients',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('benefits_icons', [
                    'heading' => 'Routine essentials',
                    'items' => [
                        ['icon' => 'sparkles', 'text' => 'Gentle formulas'],
                        ['icon' => 'beaker', 'text' => 'Ingredient-forward'],
                        ['icon' => 'heart', 'text' => 'Daily ritual ready'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('featured_products', [
                    'heading' => 'Build your routine',
                    'product_ids' => [],
                    'source_collection_id' => null,
                    'max_items' => 4,
                    'enabled' => true,
                ]),
                $this->makeSection('promo_banner', [
                    'title' => 'Hydration week',
                    'text' => 'Feature a limited promotion, launch, or hero bundle with supporting copy.',
                    'cta_label' => 'Shop featured set',
                    'cta_url' => '/products',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('faq', [
                    'heading' => 'Questions before checkout?',
                    'items' => [
                        ['question' => 'How long should I use this routine?', 'answer' => 'Share simple guidance for first-time customers.'],
                        ['question' => 'Can these products be layered?', 'answer' => 'Use FAQ to reduce hesitation before purchase.'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('testimonials', [
                    'heading' => 'Real customer notes',
                    'items' => [
                        ['quote' => 'My routine feels simpler and more consistent.', 'author' => 'Alya'],
                        ['quote' => 'The texture and finish made me reorder immediately.', 'author' => 'Sarah'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('footer_cta', [
                    'heading' => 'Need help choosing?',
                    'text' => 'Invite shoppers to message you before they buy.',
                    'cta_label' => 'Chat on WhatsApp',
                    'cta_url' => '/contact',
                    'enabled' => true,
                ]),
            ],
            'beauty_skincare' => [
                $this->makeSection('announcement_bar', [
                    'text' => 'Free routine consultation for every skincare order this week.',
                    'link_label' => 'Build your ritual',
                    'link_url' => '/collections',
                    'enabled' => true,
                ]),
                $this->makeSection('hero', [
                    'heading' => 'Quiet skin, considered ritual.',
                    'subheading' => 'A premium beauty storefront for gentle actives, daily hydration, and skincare routines that feel easy to trust.',
                    'primary_cta_label' => 'Shop the ritual',
                    'primary_cta_url' => '/collections',
                    'secondary_cta_label' => 'Read the story',
                    'secondary_cta_url' => '#story',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('collections_grid', [
                    'heading' => 'Routines by concern',
                    'collection_ids' => [],
                    'max_items' => 3,
                    'enabled' => true,
                ]),
                $this->makeSection('featured_products', [
                    'heading' => 'New arrivals for skin barrier days',
                    'product_ids' => [],
                    'source_collection_id' => null,
                    'max_items' => 4,
                    'enabled' => true,
                ]),
                $this->makeSection('benefits_icons', [
                    'heading' => 'What makes the ritual feel considered',
                    'items' => [
                        ['icon' => '01', 'text' => 'Ingredient-forward formulas'],
                        ['icon' => '02', 'text' => 'Gentle daily-use routines'],
                        ['icon' => '03', 'text' => 'Secure checkout'],
                        ['icon' => '04', 'text' => 'Fast local dispatch'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('promo_banner', [
                    'title' => 'The hydration edit',
                    'text' => 'Feature your seasonal bundle, best-selling serum, or barrier-repair set with a high-trust editorial banner.',
                    'cta_label' => 'Shop the edit',
                    'cta_url' => '/collections',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('testimonials', [
                    'heading' => 'Ritual notes from customers',
                    'items' => [
                        ['quote' => 'My routine finally feels calm, simple, and consistent.', 'author' => 'Alya'],
                        ['quote' => 'The texture feels premium without making the steps complicated.', 'author' => 'Maya'],
                        ['quote' => 'Clear ingredient copy made it easy to choose the right set.', 'author' => 'Nadira'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('story_block', [
                    'heading' => 'Formulas for daily patience, not noisy promises.',
                    'text' => 'Use this section to explain your ingredient philosophy, sourcing, testing approach, and why your routine belongs on the customer\'s shelf.',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('gallery_ugc', [
                    'heading' => '@yourbrand ritual shelf',
                    'items' => [
                        ['image_url' => '', 'caption' => 'Morning cleanse'],
                        ['image_url' => '', 'caption' => 'Serum layer'],
                        ['image_url' => '', 'caption' => 'Evening reset'],
                        ['image_url' => '', 'caption' => 'Travel ritual'],
                        ['image_url' => '', 'caption' => 'Shelf edit'],
                        ['image_url' => '', 'caption' => 'Gift set'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('footer_cta', [
                    'heading' => 'Start with the ritual your skin can keep.',
                    'text' => 'Invite shoppers into a confident next step without making skincare feel clinical or overwhelming.',
                    'cta_label' => 'Browse skincare',
                    'cta_url' => '/collections',
                    'enabled' => true,
                ]),
            ],
            'velvet_vogue' => [
                $this->makeSection('announcement_bar', [
                    'text' => 'Complimentary global shipping on orders over IDR 300,000',
                    'link_label' => '',
                    'link_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('hero', [
                    'eyebrow' => 'Autumn Winter 2026',
                    'heading' => 'The Autumn Monolith.',
                    'subheading' => 'Architectural silhouettes meet tactile luxury. A collection built for the modern wardrobe.',
                    'primary_cta_label' => 'Shop Collection',
                    'primary_cta_url' => '/collections',
                    'secondary_cta_label' => 'Explore Lookbook',
                    'secondary_cta_url' => '/collections',
                    'image_url' => 'theme_asset://velvet-vogue/hero-1.jpg',
                    'enabled' => true,
                ]),
                $this->makeSection('collections_grid', [
                    'heading' => 'Featured Collections',
                    'collection_ids' => [],
                    'items' => self::VELVET_VOGUE_COLLECTION_ITEMS,
                    'max_items' => 3,
                    'enabled' => true,
                ]),
                $this->makeSection('featured_products', [
                    'eyebrow' => 'New Arrivals',
                    'heading' => 'Just Landed',
                    'cta_label' => 'Shop All',
                    'cta_url' => '/collections',
                    'product_ids' => [],
                    'source_collection_id' => null,
                    'items' => self::VELVET_VOGUE_PRODUCT_ITEMS,
                    'max_items' => 4,
                    'enabled' => true,
                ]),
                $this->makeSection('benefits_icons', [
                    'heading' => 'Premium service',
                    'items' => self::VELVET_VOGUE_BENEFIT_ITEMS,
                    'enabled' => true,
                ]),
                $this->makeSection('promo_banner', [
                    'eyebrow' => 'Limited Edition',
                    'title' => 'The Cashmere Edit',
                    'text' => 'Discover ultra-soft layers in neutral palettes, designed for the season ahead.',
                    'cta_label' => 'Shop the Edit',
                    'cta_url' => '/collections',
                    'image_url' => 'theme_asset://velvet-vogue/promo-banner.jpg',
                    'enabled' => true,
                ]),
                $this->makeSection('testimonials', [
                    'heading' => 'In Their Words',
                    'items' => [
                        ['quote' => 'Impeccable quality and thoughtful design. These are pieces I reach for again and again.', 'author' => 'A. Chen'],
                        ['quote' => 'The fit is extraordinary. Everything feels considered, from fabric to finish.', 'author' => 'M. Laurent'],
                        ['quote' => 'Minimal but never boring. The kind of wardrobe foundation that elevates everything.', 'author' => 'S. Kim'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('story_block', [
                    'eyebrow' => 'Our Philosophy',
                    'heading' => 'Tailored for the Present',
                    'text' => 'Every piece is designed with intention, balancing timeless craft with contemporary proportion. We believe in fewer, better things.',
                    'cta_label' => 'Read Our Story',
                    'cta_url' => '/pages/about',
                    'image_url' => 'theme_asset://velvet-vogue/brand-story.jpg',
                    'enabled' => true,
                ]),
                $this->makeSection('gallery_ugc', [
                    'eyebrow' => 'Follow Along',
                    'heading' => '@maison',
                    'items' => self::VELVET_VOGUE_GALLERY_ITEMS,
                    'enabled' => true,
                ]),
                $this->makeSection('footer_cta', [
                    'heading' => 'Join the List',
                    'text' => 'Receive early access to new collections and private events.',
                    'cta_label' => 'Subscribe',
                    'cta_url' => '/',
                    'enabled' => true,
                ]),
            ],
            'single_product' => [
                $this->makeSection('announcement_bar', [
                    'text' => 'A focused landing page for your main product.',
                    'link_label' => '',
                    'link_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('hero', [
                    'heading' => 'One product. One clear offer.',
                    'subheading' => 'Use this layout to tell a simple story, build trust, and push shoppers toward your hero product.',
                    'primary_cta_label' => 'Shop now',
                    'primary_cta_url' => '/products',
                    'secondary_cta_label' => 'Learn more',
                    'secondary_cta_url' => '#story',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('benefits_icons', [
                    'heading' => 'Why it works',
                    'items' => [
                        ['icon' => 'bolt', 'text' => 'Quick to understand'],
                        ['icon' => 'shield-check', 'text' => 'Clear trust signals'],
                        ['icon' => 'star', 'text' => 'Built around one hero offer'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('story_block', [
                    'heading' => 'Tell the story behind the product',
                    'text' => 'Use this section to explain the value proposition without forcing shoppers to browse a full catalog.',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('testimonials', [
                    'heading' => 'What customers say',
                    'items' => [
                        ['quote' => 'Simple, direct, and easy to trust.', 'author' => 'Dina'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('faq', [
                    'heading' => 'Need more details?',
                    'items' => [
                        ['question' => 'What makes this different?', 'answer' => 'Use FAQ to answer the objections you hear most often.'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('footer_cta', [
                    'heading' => 'Ready to take the next step?',
                    'text' => 'Keep the final action focused on your main offer.',
                    'cta_label' => 'Buy now',
                    'cta_url' => '/products',
                    'enabled' => true,
                ]),
            ],
            default => [
                $this->makeSection('announcement_bar', [
                    'text' => 'Welcome to our store. New products and offers are updated regularly.',
                    'link_label' => 'Browse catalog',
                    'link_url' => '/collections',
                    'enabled' => true,
                ]),
                $this->makeSection('hero', [
                    'heading' => 'Create a clean homepage that fits your brand.',
                    'subheading' => 'Start simple, then add the sections that matter most for your store.',
                    'primary_cta_label' => 'Shop now',
                    'primary_cta_url' => '/collections',
                    'secondary_cta_label' => 'Learn more',
                    'secondary_cta_url' => '/pages/about',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('featured_products', [
                    'heading' => 'Featured products',
                    'product_ids' => [],
                    'source_collection_id' => null,
                    'max_items' => 4,
                    'enabled' => true,
                ]),
                $this->makeSection('benefits_icons', [
                    'heading' => 'Why customers shop here',
                    'items' => [
                        ['icon' => 'sparkles', 'text' => 'Curated products'],
                        ['icon' => 'truck', 'text' => 'Reliable delivery'],
                        ['icon' => 'shield-check', 'text' => 'Secure checkout'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('story_block', [
                    'heading' => 'Tell your brand story',
                    'text' => 'Introduce your store, values, or your best product category with a short story block.',
                    'image_url' => '',
                    'enabled' => true,
                ]),
                $this->makeSection('faq', [
                    'heading' => 'Common questions',
                    'items' => [
                        ['question' => 'What should customers know first?', 'answer' => 'Use this area to reduce friction before checkout.'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('testimonials', [
                    'heading' => 'What customers say',
                    'items' => [
                        ['quote' => 'The store was easy to browse and checkout felt simple.', 'author' => 'Customer note'],
                        ['quote' => 'The products were presented clearly and felt trustworthy.', 'author' => 'Customer note'],
                    ],
                    'enabled' => true,
                ]),
                $this->makeSection('footer_cta', [
                    'heading' => 'Keep shoppers moving',
                    'text' => 'Use a concise footer CTA to point visitors toward the next action.',
                    'cta_label' => 'Browse store',
                    'cta_url' => '/collections',
                    'enabled' => true,
                ]),
            ],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultGlobalSettings(Store $store, ?string $presetKey = null): array
    {
        $mainMenu = StoreMenu::query()
            ->where('store_id', $store->id)
            ->where('key', 'main')
            ->first();

        $footerMenu = StoreMenu::query()
            ->where('store_id', $store->id)
            ->where('key', 'footer')
            ->first();
        $styleDefaults = $this->globalStyleDefaults($presetKey);

        return [
            'logo_url' => $store->logo_url,
            'primary_color' => $styleDefaults['primary_color'],
            'accent_color' => $styleDefaults['accent_color'],
            'background_color' => $styleDefaults['background_color'],
            'font_preset' => 'modern',
            'button_style' => 'pill',
            'page_width' => 'standard',
            'main_menu_id' => $mainMenu?->id,
            'footer_menu_id' => $footerMenu?->id,
            'social_links' => [
                'instagram' => '',
                'facebook' => '',
                'tiktok' => '',
                'youtube' => '',
            ],
            'whatsapp_number' => $store->contact_phone ?? '',
        ];
    }

    /**
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    public function globalSettingsForPresetSwitch(Store $store, array $existing, ?string $previousPresetKey, string $nextPresetKey): array
    {
        $previousDefaults = $this->defaultGlobalSettings($store, $previousPresetKey);
        $nextDefaults = $this->defaultGlobalSettings($store, $nextPresetKey);
        $merged = $this->mergeGlobalSettings($nextDefaults, $existing);

        foreach (['primary_color', 'accent_color', 'background_color'] as $field) {
            $current = $this->normalizeHexForComparison($existing[$field] ?? null);
            $previousDefault = $this->normalizeHexForComparison($previousDefaults[$field] ?? null);
            $legacyDefault = $this->normalizeHexForComparison(self::LEGACY_GLOBAL_STYLE_DEFAULTS[$field] ?? null);

            if (! array_key_exists($field, $existing) || $current === $previousDefault || $current === $legacyDefault) {
                $merged[$field] = $nextDefaults[$field];
            }
        }

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  array<string, mixed>  $existing
     * @return array<string, mixed>
     */
    private function mergeGlobalSettings(array $defaults, array $existing): array
    {
        return [
            'logo_url' => array_key_exists('logo_url', $existing) ? (string) ($existing['logo_url'] ?? '') : (string) ($defaults['logo_url'] ?? ''),
            'primary_color' => array_key_exists('primary_color', $existing) ? (string) ($existing['primary_color'] ?? '') : (string) ($defaults['primary_color'] ?? ''),
            'accent_color' => array_key_exists('accent_color', $existing) ? (string) ($existing['accent_color'] ?? '') : (string) ($defaults['accent_color'] ?? ''),
            'background_color' => array_key_exists('background_color', $existing) ? (string) ($existing['background_color'] ?? '') : (string) ($defaults['background_color'] ?? ''),
            'font_preset' => in_array((string) ($existing['font_preset'] ?? ''), ['modern', 'elegant', 'editorial', 'minimal'], true)
                ? (string) $existing['font_preset']
                : (string) ($defaults['font_preset'] ?? 'modern'),
            'button_style' => in_array((string) ($existing['button_style'] ?? ''), ['pill', 'rounded', 'sharp'], true)
                ? (string) $existing['button_style']
                : (string) ($defaults['button_style'] ?? 'pill'),
            'page_width' => in_array((string) ($existing['page_width'] ?? ''), ['compact', 'standard', 'wide'], true)
                ? (string) $existing['page_width']
                : (string) ($defaults['page_width'] ?? 'standard'),
            'main_menu_id' => array_key_exists('main_menu_id', $existing) ? $existing['main_menu_id'] : $defaults['main_menu_id'],
            'footer_menu_id' => array_key_exists('footer_menu_id', $existing) ? $existing['footer_menu_id'] : $defaults['footer_menu_id'],
            'social_links' => [
                'instagram' => (string) data_get($existing, 'social_links.instagram', data_get($defaults, 'social_links.instagram', '')),
                'facebook' => (string) data_get($existing, 'social_links.facebook', data_get($defaults, 'social_links.facebook', '')),
                'tiktok' => (string) data_get($existing, 'social_links.tiktok', data_get($defaults, 'social_links.tiktok', '')),
                'youtube' => (string) data_get($existing, 'social_links.youtube', data_get($defaults, 'social_links.youtube', '')),
            ],
            'whatsapp_number' => (string) ($existing['whatsapp_number'] ?? $defaults['whatsapp_number'] ?? ''),
        ];
    }

    /**
     * @return array{primary_color: string, accent_color: string, background_color: string}
     */
    private function globalStyleDefaults(?string $presetKey): array
    {
        $normalizedPresetKey = $this->normalizePresetKey($presetKey);

        return self::PRESET_GLOBAL_STYLE_DEFAULTS[$normalizedPresetKey] ?? self::PRESET_GLOBAL_STYLE_DEFAULTS['minimal'];
    }

    private function normalizeHexForComparison(mixed $value): string
    {
        return strtoupper(trim((string) $value));
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array{id: string, type: string, settings: array<string, mixed>}
     */
    private function makeSection(string $type, array $settings): array
    {
        return [
            'id' => 'section_'.Str::lower(Str::random(12)),
            'type' => $type,
            'settings' => $settings,
        ];
    }
}
