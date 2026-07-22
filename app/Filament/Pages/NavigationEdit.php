<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreMenu;
use App\Models\StorePage;
use App\Services\EnsureStoreNavigationDefaultsService;
use App\Services\MerchantAccessService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class NavigationEdit extends Page
{
    use InteractsWithAdminStore;

    protected static ?string $slug = 'navigation/{menu}';

    protected string $view = 'filament.pages.navigation-edit';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modulePermission = MerchantAccessService::MODULE_NAVIGATION;

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?StoreMenu $menuRecord = null;

    #[Locked]
    public string $menuKey = '';

    public function mount(string $menu): void
    {
        if (! in_array($menu, ['main', 'footer'], true)) {
            abort(404);
        }

        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        app(EnsureStoreNavigationDefaultsService::class)->ensureForStore($this->store);

        $this->menuRecord = StoreMenu::query()
            ->where('store_id', $this->store->id)
            ->where('key', $menu)
            ->with('items')
            ->firstOrFail();

        $this->menuKey = $menu;

        if (session()->has('status')) {
            Notification::make()
                ->success()
                ->title((string) session('status'))
                ->send();
        }
    }

    public function getTitle(): string
    {
        if ($this->menuKey === 'footer') {
            return __('merchant.pages.navigation.edit_footer_title');
        }

        return __('merchant.pages.navigation.edit_main_title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.navigation.edit_subheading');
    }

    /**
     * @return array{store: Store|null, menu: StoreMenu|null, menuKey: string, availableCollections: array<int, array{id: int, name: string}>, availableProducts: array<int, array{id: int, title: string}>, availablePages: array<int, array{id: int, title: string, type: string}>}
     */
    protected function getViewData(): array
    {
        $menuRecord = $this->currentMenuOrFail();
        $store = $this->currentStoreOrFail();

        $collections = StoreCollection::query()
            ->where('store_id', $store->id)
            ->whereIn('status', ['draft', 'active'])
            ->orderBy('name')
            ->get()
            ->map(static fn (StoreCollection $collection): array => [
                'id' => (int) $collection->id,
                'name' => (string) $collection->name,
            ])
            ->values()
            ->all();

        $products = Product::query()
            ->where('store_id', $store->id)
            ->whereIn('status', ['draft', 'active'])
            ->orderBy('title')
            ->get()
            ->map(static fn (Product $product): array => [
                'id' => (int) $product->id,
                'title' => (string) $product->title,
            ])
            ->values()
            ->all();

        $pages = StorePage::query()
            ->where('store_id', $store->id)
            ->where('is_enabled', true)
            ->orderByRaw("CASE `type` WHEN 'shipping' THEN 0 WHEN 'returns' THEN 1 WHEN 'privacy' THEN 2 WHEN 'terms' THEN 3 WHEN 'contact' THEN 4 ELSE 5 END")
            ->get()
            ->map(static fn (StorePage $page): array => [
                'id' => (int) $page->id,
                'title' => (string) $page->title,
                'type' => (string) $page->type,
            ])
            ->values()
            ->all();

        return [
            'store' => $store,
            'menu' => $menuRecord,
            'menuKey' => $this->menuKey,
            'availableCollections' => $collections,
            'availableProducts' => $products,
            'availablePages' => $pages,
        ];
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

    private function currentMenuOrFail(): StoreMenu
    {
        $store = $this->currentStoreOrFail();

        abort_unless(in_array($this->menuKey, ['main', 'footer'], true), 404);

        $menuRecord = StoreMenu::query()
            ->where('store_id', $store->id)
            ->where('key', $this->menuKey)
            ->with('items')
            ->firstOrFail();

        abort_unless(
            $this->menuRecord instanceof StoreMenu
                && $this->menuRecord->store_id === $store->id
                && $this->menuRecord->id === $menuRecord->id,
            404,
        );

        $this->menuRecord = $menuRecord;

        return $menuRecord;
    }
}
