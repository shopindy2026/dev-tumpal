<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreMenu;
use App\Models\StoreTheme;
use App\Services\MerchantAccessService;
use App\Services\StorePublishService;
use App\Services\StoreThemeService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Livewire\Attributes\Locked;

class ThemeCustomize extends Page
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-paint-brush';

    protected static ?string $navigationLabel = 'Customize';

    protected static string|\UnitEnum|null $navigationGroup = 'Storefront';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'themes/customize';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_THEME;

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.theme-customize';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?StoreTheme $themeRecord = null;

    /**
     * @var array<string, mixed>
     */
    public array $storePublishState = [];

    /**
     * @var array<string, array{name: string, description: string, use_case: string, preview_accent: string, is_published: bool, thumbnail_path: ?string, thumbnail_url: ?string}>
     */
    public array $presetCatalog = [];

    /**
     * @var array<string, string>
     */
    public array $sectionTypeOptions = [];

    /**
     * @var array<string, array{id: string, type: string, settings: array<string, mixed>}>
     */
    public array $sectionTemplates = [];

    /**
     * @var array<int, array{id: int, key: string, name: string}>
     */
    public array $availableMenus = [];

    /**
     * @var array<int, array{id: int, name: string}>
     */
    public array $availableCollections = [];

    /**
     * @var array<int, array{id: int, title: string}>
     */
    public array $availableProducts = [];

    public ?string $previewUrl = null;

    public ?string $draftPreviewUrl = null;

    public function mount(StoreThemeService $storeThemeService, StorePublishService $storePublishService): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->themeRecord = $storeThemeService->ensureForStore($this->store);
        $this->storePublishState = $storePublishService->evaluate($this->store);
        $this->presetCatalog = $storeThemeService->presetCatalog(alwaysIncludePresetKey: $this->themeRecord->preset_key);
        $this->sectionTypeOptions = $storeThemeService->sectionTypeOptions();
        $this->sectionTemplates = collect($this->sectionTypeOptions)
            ->mapWithKeys(fn (string $label, string $type): array => [$type => $storeThemeService->sectionTemplate($type)])
            ->all();
        $this->availableMenus = StoreMenu::query()
            ->where('store_id', $this->store->id)
            ->orderByRaw("CASE `key` WHEN 'main' THEN 0 WHEN 'footer' THEN 1 ELSE 2 END")
            ->get()
            ->map(static fn (StoreMenu $menu): array => [
                'id' => (int) $menu->id,
                'key' => (string) $menu->key,
                'name' => $menu->key === 'footer' ? __('Footer menu') : __('Main menu'),
            ])
            ->values()
            ->all();
        $this->availableCollections = StoreCollection::query()
            ->where('store_id', $this->store->id)
            ->whereIn('status', ['draft', 'active'])
            ->orderBy('name')
            ->get()
            ->map(static fn (StoreCollection $collection): array => [
                'id' => (int) $collection->id,
                'name' => (string) $collection->name,
            ])
            ->values()
            ->all();
        $this->availableProducts = Product::query()
            ->where('store_id', $this->store->id)
            ->whereIn('status', ['draft', 'active'])
            ->orderBy('title')
            ->get()
            ->map(static fn (Product $product): array => [
                'id' => (int) $product->id,
                'title' => (string) $product->title,
            ])
            ->values()
            ->all();
        $this->previewUrl = $this->resolvePreviewUrl($this->store);
        $this->draftPreviewUrl = $this->resolveDraftPreviewUrl($this->store);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.themes.editor_title');
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    /**
     * @return array<int, Action>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    public function validationErrors(): array
    {
        $errors = session('errors');

        if (! $errors) {
            return [];
        }

        return collect($errors->getBag('default')->all())
            ->filter(static fn (mixed $error): bool => is_string($error) && $error !== '')
            ->values()
            ->all();
    }

    /**
     * @return array{id: string, type: string, settings: array<string, mixed>}[]
     */
    public function initialSections(): array
    {
        $themeRecord = $this->resolveCurrentStoreTheme();
        $oldSectionsJson = old('sections_json');
        $initialSections = [];

        if (is_string($oldSectionsJson) && $oldSectionsJson !== '') {
            $decodedSections = json_decode($oldSectionsJson, true);

            if (is_array($decodedSections)) {
                $initialSections = $decodedSections;
            }
        }

        if ($initialSections === []) {
            $draftSettings = is_array($themeRecord->draft_settings_json) ? $themeRecord->draft_settings_json : [];
            $initialSections = is_array($draftSettings['sections'] ?? null)
                ? $draftSettings['sections']
                : [];
        }

        return collect($initialSections)
            ->filter(static fn (mixed $section): bool => is_array($section))
            ->values()
            ->all();
    }

    public function initialPresetKey(): string
    {
        return (string) old('preset_key', $this->resolveCurrentStoreTheme()->preset_key);
    }

    /**
     * @return array{logo_url: string, primary_color: string, accent_color: string, background_color: string, font_preset: string, button_style: string, page_width: string, main_menu_id: mixed, footer_menu_id: mixed, instagram_url: string, facebook_url: string, tiktok_url: string, youtube_url: string, whatsapp_number: string}
     */
    public function globalSettings(): array
    {
        $themeRecord = $this->resolveCurrentStoreTheme();
        $themeGlobalSettings = is_array($themeRecord->global_settings_json) ? $themeRecord->global_settings_json : [];

        return [
            'logo_url' => old('logo_url', (string) ($themeGlobalSettings['logo_url'] ?? '')),
            'primary_color' => old('primary_color', (string) ($themeGlobalSettings['primary_color'] ?? '#F59E0B')),
            'accent_color' => old('accent_color', (string) ($themeGlobalSettings['accent_color'] ?? '#1F2937')),
            'background_color' => old('background_color', (string) ($themeGlobalSettings['background_color'] ?? '#F8FAFC')),
            'font_preset' => old('font_preset', (string) ($themeGlobalSettings['font_preset'] ?? 'modern')),
            'button_style' => old('button_style', (string) ($themeGlobalSettings['button_style'] ?? 'pill')),
            'page_width' => old('page_width', (string) ($themeGlobalSettings['page_width'] ?? 'standard')),
            'main_menu_id' => old('main_menu_id', $themeGlobalSettings['main_menu_id'] ?? null),
            'footer_menu_id' => old('footer_menu_id', $themeGlobalSettings['footer_menu_id'] ?? null),
            'instagram_url' => old('instagram_url', (string) data_get($themeGlobalSettings, 'social_links.instagram', '')),
            'facebook_url' => old('facebook_url', (string) data_get($themeGlobalSettings, 'social_links.facebook', '')),
            'tiktok_url' => old('tiktok_url', (string) data_get($themeGlobalSettings, 'social_links.tiktok', '')),
            'youtube_url' => old('youtube_url', (string) data_get($themeGlobalSettings, 'social_links.youtube', '')),
            'whatsapp_number' => old('whatsapp_number', (string) ($themeGlobalSettings['whatsapp_number'] ?? '')),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function themeAssetUrls(): array
    {
        return collect(app(StoreThemeService::class)->themeAssetPaths())
            ->mapWithKeys(static fn (string $path, string $reference): array => [$reference => Vite::asset($path)])
            ->all();
    }

    /**
     * @return array{name: string, description: string, use_case: string, preview_accent: string, is_published?: bool, thumbnail_path?: ?string, thumbnail_url?: ?string}
     */
    public function activeThemeMeta(): array
    {
        $this->resolveCurrentStoreTheme();

        return $this->presetCatalog[$this->initialPresetKey()] ?? $this->presetCatalog['minimal'] ?? [
            'name' => 'Minimal',
            'description' => __('Simple flexible layout for general catalogs and merchants starting with a broad assortment.'),
            'use_case' => __('General storefront'),
            'preview_accent' => 'from-slate-200 via-stone-50 to-white',
        ];
    }

    private function resolvePreviewUrl(Store $store): ?string
    {
        $hostname = (string) ($store->domains()
            ->where('is_primary', true)
            ->value('hostname') ?? '');

        if ($hostname === '') {
            return null;
        }

        $scheme = str_starts_with((string) config('app.url'), 'https://') ? 'https://' : 'http://';

        return $scheme.$hostname;
    }

    private function resolveDraftPreviewUrl(Store $store): string
    {
        return URL::temporarySignedRoute(
            'admin.theme.preview',
            now()->addMinutes(15),
            ['store' => $store],
            false,
        );
    }

    private function resolveCurrentStoreTheme(): StoreTheme
    {
        $store = $this->currentStoreOrFail();
        $themeRecord = app(StoreThemeService::class)->ensureForStore($store);

        abort_unless(
            $this->themeRecord instanceof StoreTheme
                && $this->themeRecord->store_id === $store->id
                && $this->themeRecord->id === $themeRecord->id,
            404,
        );

        $this->themeRecord = $themeRecord;

        return $themeRecord;
    }

    private function currentStoreOrFail(): Store
    {
        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
                && $this->store instanceof Store
                && $store->id === $this->store->id,
            404,
        );

        $this->store = $store;

        return $store;
    }
}
