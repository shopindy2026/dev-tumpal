<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Store;
use App\Services\MerchantAccessService;
use App\Services\MerchantInventoryService;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Locked;

class Inventory extends Page
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $navigationLabel = 'Inventory';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'inventory';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_PRODUCTS;

    protected string $view = 'filament.pages.inventory';

    #[Locked]
    public int $storeId;

    #[Locked]
    public ?int $selectedProductId = null;

    /**
     * @var array{search: string, event: string, actor: string, product: string}
     */
    public array $filters = [
        'search' => '',
        'event' => '',
        'actor' => '',
        'product' => '',
    ];

    public function mount(): void
    {
        $store = $this->resolveAdminStore();

        if (! $store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->storeId = $store->id;
        $requestedProductId = (int) request()->query('product', 0);
        if ($requestedProductId > 0) {
            $this->selectedProductId = Product::query()
                ->where('store_id', $store->id)
                ->findOrFail($requestedProductId)
                ->id;
        }

        $this->filters = [
            'search' => trim((string) request()->query('search', '')),
            'event' => trim((string) request()->query('event', '')),
            'actor' => trim((string) request()->query('actor', '')),
            'product' => $this->selectedProductId !== null ? (string) $this->selectedProductId : '',
        ];
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.inventory.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.inventory.subheading');
    }

    /**
     * @return array{
     *     currentStockRows: LengthAwarePaginator<int, ProductVariant>,
     *     movementRows: LengthAwarePaginator<int, StockMovement>,
     *     actors: array<int, string>,
     *     filters: array{search: string, event: string, actor: string, product: string},
     *     selectedProduct: ?Product
     * }
     */
    protected function getViewData(): array
    {
        $store = Store::query()->findOrFail($this->storeId);
        $inventoryService = app(MerchantInventoryService::class);
        $selectedProduct = $this->selectedProductId !== null
            ? Product::query()->where('store_id', $store->id)->find($this->selectedProductId)
            : null;

        return [
            'currentStockRows' => $inventoryService->currentStockRows($store, $this->filters),
            'movementRows' => $inventoryService->movementHistory($store, $this->filters),
            'actors' => $this->inventoryActors($store),
            'filters' => $this->filters,
            'selectedProduct' => $selectedProduct,
        ];
    }

    /**
     * @return array<int, string>
     */
    private function inventoryActors(Store $store): array
    {
        return $store->storeUsers()
            ->with('user:id,name')
            ->get()
            ->pluck('user.name', 'user_id')
            ->filter(fn (?string $name, int|string $userId): bool => (int) $userId > 0)
            ->map(fn (?string $name): string => $name ?: __('Unknown user'))
            ->sort()
            ->all();
    }
}
