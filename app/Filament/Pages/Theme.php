<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Models\StoreTheme;
use App\Services\MerchantAccessService;
use App\Services\StoreThemeService;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class Theme extends Page
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-swatch';

    protected static ?string $navigationLabel = 'Themes';

    protected static string|\UnitEnum|null $navigationGroup = 'Storefront';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'themes';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_THEME;

    protected string $view = 'filament.pages.themes';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?StoreTheme $themeRecord = null;

    /**
     * @var array<string, array{name: string, description: string, use_case: string, preview_accent: string, is_published: bool, thumbnail_path: ?string, thumbnail_url: ?string}>
     */
    public array $presetCatalog = [];

    public ?string $previewUrl = null;

    public function mount(StoreThemeService $storeThemeService): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->themeRecord = $storeThemeService->ensureForStore($this->store);
        $this->presetCatalog = $storeThemeService->presetCatalog(alwaysIncludePresetKey: $this->themeRecord->preset_key);
        $this->previewUrl = $this->resolvePreviewUrl($this->store);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.themes.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.themes.subheading');
    }

    /**
     * @return array{store: Store|null, theme: StoreTheme|null, presetCatalog: array<string, array{name: string, description: string, use_case: string, preview_accent: string, is_published: bool, thumbnail_path: ?string, thumbnail_url: ?string}>, activeTheme: ?array{key: string, name: string, description: string, use_case: string, preview_accent: string, is_published: bool, thumbnail_path: ?string, thumbnail_url: ?string}, previewUrl: ?string}
     */
    protected function getViewData(): array
    {
        $themeRecord = $this->resolveCurrentStoreTheme(app(StoreThemeService::class));
        $store = $this->currentStoreOrFail();
        $this->presetCatalog = app(StoreThemeService::class)->presetCatalog(alwaysIncludePresetKey: $themeRecord->preset_key);
        $this->previewUrl = $this->resolvePreviewUrl($store);
        $activeTheme = null;

        if ($themeRecord->selected_at !== null) {
            $activeTheme = [
                'key' => $themeRecord->preset_key,
                ...($this->presetCatalog[$themeRecord->preset_key] ?? $this->presetCatalog['minimal']),
            ];
        }

        return [
            'store' => $this->store,
            'theme' => $themeRecord,
            'presetCatalog' => $this->presetCatalog,
            'activeTheme' => $activeTheme,
            'previewUrl' => $this->previewUrl,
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

    private function resolveCurrentStoreTheme(StoreThemeService $storeThemeService): StoreTheme
    {
        $store = $this->currentStoreOrFail();
        $themeRecord = $storeThemeService->ensureForStore($store);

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
