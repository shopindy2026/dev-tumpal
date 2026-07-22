<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Models\StoreMenu;
use App\Services\EnsureStoreNavigationDefaultsService;
use App\Services\MerchantAccessService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;

class Navigation extends Page
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bars-3-bottom-left';

    protected static ?string $navigationLabel = 'Navigation';

    protected static string|\UnitEnum|null $navigationGroup = 'Storefront';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'navigation';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_NAVIGATION;

    protected string $view = 'filament.pages.navigation';

    #[Locked]
    public int $storeId;

    public function mount(EnsureStoreNavigationDefaultsService $navigationDefaultsService): void
    {
        $store = $this->resolveAdminStore();

        if (! $store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $navigationDefaultsService->ensureForStore($store);

        $this->storeId = $store->id;
    }

    public function getTitle(): string
    {
        return __('merchant.pages.navigation.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.navigation.subheading');
    }

    /**
     * @return array{menus: Collection<int, StoreMenu>}
     */
    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();

        return [
            'menus' => StoreMenu::query()
                ->where('store_id', $store->id)
                ->withCount('items')
                ->orderByRaw("CASE `key` WHEN 'main' THEN 0 WHEN 'footer' THEN 1 ELSE 2 END")
                ->get(),
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
                && isset($this->storeId)
                && $store->id === $this->storeId,
            404,
        );

        $this->storeId = $store->id;

        return $store;
    }
}
