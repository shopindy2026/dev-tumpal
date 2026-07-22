<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Http\Controllers\Admin\ProductController;
use App\Models\Product;
use App\Models\Store;
use App\Services\MerchantAccessService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Locked;

class Products extends Page implements HasTable
{
    use InteractsWithAdminStore;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-square-3-stack-3d';

    protected static ?string $navigationLabel = 'Products';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'products';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_PRODUCTS;

    protected string $view = 'filament.pages.products';

    #[Locked]
    public int $storeId;

    #[Locked]
    public ?Store $store = null;

    public function mount(): void
    {
        $store = $this->resolveAdminStore();

        if (! $store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->storeId = $store->id;
        $this->store = $store;
        $this->tableSearch = trim((string) request()->query('search', (string) request()->query('tableSearch', '')));

        $status = trim((string) request()->query('status', ''));

        if (in_array($status, ['draft', 'archived'], true)) {
            $this->tableFilters = [
                'status' => [
                    'value' => $status,
                ],
            ];
        }

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.products.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.products.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make('createProduct')
                ->label('Add product')
                ->icon('heroicon-m-plus')
                ->url(url('/admin/products/create')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->productsTableQuery())
            ->defaultSort('updated_at', 'desc')
            ->searchPlaceholder('Product title or Kode Barang')
            ->columns([
                ImageColumn::make('primary_image')
                    ->label('')
                    ->state(fn (Product $record): ?string => $record->resolvedThumbnailUrl())
                    ->imageSize(48)
                    ->square()
                    ->grow(false),
                TextColumn::make('title')
                    ->label('Product')
                    ->searchable(['title', 'kode_barang'])
                    ->sortable()
                    ->weight(FontWeight::SemiBold)
                    ->description(fn (Product $record): string => collect([
                        filled($record->kode_barang) ? $record->kode_barang : null,
                        __(ucfirst($record->product_type)),
                    ])->filter()->implode(' • ')),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(ucfirst($state)))
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'archived' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('inventory_summary')
                    ->label('Inventory')
                    ->state(fn (Product $record): string => __(':count in stock', ['count' => $this->totalStockFor($record)]))
                    ->description(fn (Product $record): string => collect([
                        $record->track_inventory ? __('Tracked') : __('Not tracked'),
                        $this->variantCountLabel($record),
                    ])->implode(' • ')),
                TextColumn::make('inventory_link')
                    ->label('')
                    ->state(__('See Inventory'))
                    ->url(static fn (Product $record): string => url('/admin/inventory?product='.$record->id))
                    ->color('primary')
                    ->weight(FontWeight::Medium)
                    ->grow(false),
                TextColumn::make('price_summary')
                    ->label('Price / range')
                    ->state(fn (Product $record): string => $this->priceRangeLabel($record)),
                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->since()
                    ->sinceTooltip()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'draft' => 'Draft',
                        'active' => 'Active',
                        'archived' => 'Archived',
                    ])
                    ->native(false),
                SelectFilter::make('stock')
                    ->options([
                        'in_stock' => 'In stock',
                        'out_of_stock' => 'Out of stock',
                    ])
                    ->native(false)
                    ->query(function (Builder $query, array $data): void {
                        $value = $data['value'] ?? null;

                        if ($value === 'in_stock') {
                            $query->whereHas('variants', function (Builder $builder): void {
                                $builder->where('stock_on_hand', '>', 0);
                            });

                            return;
                        }

                        if ($value === 'out_of_stock') {
                            $query->whereDoesntHave('variants', function (Builder $builder): void {
                                $builder->where('stock_on_hand', '>', 0);
                            });
                        }
                    }),
                SelectFilter::make('product_type')
                    ->label('Product type')
                    ->options([
                        'fashion' => 'Fashion',
                        'skincare' => 'Skincare',
                        'general' => 'Other',
                    ])
                    ->native(false),
            ], layout: FiltersLayout::Dropdown)
            ->filtersFormColumns(2)
            ->recordUrl(fn (Product $record): string => url("/admin/products/{$record->id}/edit"))
            ->recordActions([
                ActionGroup::make([
                    Action::make('duplicate')
                        ->label('Duplicate')
                        ->icon('heroicon-m-document-duplicate')
                        ->action(function (Product $record): void {
                            $store = $this->currentStoreOrFail();
                            $product = Product::query()
                                ->where('store_id', $store->id)
                                ->findOrFail($record->id);
                            $duplicate = app(ProductController::class)->duplicateProduct($product, $store);

                            session()->flash('status', __('Product duplicated'));

                            $this->redirect("/admin/products/{$duplicate->id}/edit", navigate: true);
                        }),
                    Action::make('archive')
                        ->label('Archive')
                        ->icon('heroicon-m-archive-box')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->visible(fn (Product $record): bool => $record->status !== 'archived')
                        ->action(function (Product $record): void {
                            $store = $this->currentStoreOrFail();

                            Product::query()
                                ->where('store_id', $store->id)
                                ->whereKey($record->id)
                                ->firstOrFail()
                                ->update(['status' => 'archived']);
                        })
                        ->successNotificationTitle(__('Product archived')),
                    DeleteAction::make()
                        ->label('Remove')
                        ->successNotificationTitle(__('Product deleted')),
                ])
                    ->label('Actions')
                    ->icon('heroicon-m-ellipsis-horizontal'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('archive')
                        ->label('Archive selected')
                        ->icon('heroicon-m-archive-box')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (EloquentCollection $records): void {
                            $store = $this->currentStoreOrFail();

                            Product::query()
                                ->where('store_id', $store->id)
                                ->whereKey($records->modelKeys())
                                ->update(['status' => 'archived']);
                        })
                        ->deselectRecordsAfterCompletion()
                        ->successNotificationTitle(__('Products archived')),
                    DeleteBulkAction::make()
                        ->label('Delete selected')
                        ->successNotificationTitle(__('Products deleted')),
                ]),
            ])
            ->emptyStateHeading(__('No products yet'))
            ->emptyStateDescription(__('Create your first catalog item to start building your catalog.'))
            ->emptyStateActions([
                Action::make('empty-create')
                    ->label(__('Add product'))
                    ->icon('heroicon-m-plus')
                    ->url(url('/admin/products/create')),
            ])
            ->paginationPageOptions([15, 25, 50])
            ->striped();
    }

    /**
     * @return Builder<Product>
     */
    private function productsTableQuery(): Builder
    {
        $store = $this->currentStoreOrFail();

        return Product::query()
            ->where('store_id', $store->id)
            ->with([
                'images:id,product_id,url,position',
                'variants:id,product_id,price_amount,stock_on_hand,sku,option1_value,option2_value,option3_value',
            ]);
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

        $this->store = $store;

        return $store;
    }

    private function totalStockFor(Product $product): int
    {
        return (int) $product->variants->sum('stock_on_hand');
    }

    private function variantCountLabel(Product $product): string
    {
        $variantCount = $product->variants->count();

        return trans_choice('merchant.pages.products.variant_count', $variantCount, ['count' => $variantCount]);
    }

    private function priceRangeLabel(Product $product): string
    {
        $prices = $product->variants
            ->map(fn ($variant): int => (int) ($variant->price_amount ?? $product->price_amount))
            ->filter(fn (int $price): bool => $price >= 0);

        if ($prices->isEmpty()) {
            return 'IDR 0';
        }

        $minimum = (int) $prices->min();
        $maximum = (int) $prices->max();

        if ($minimum === $maximum) {
            return 'IDR '.number_format($minimum);
        }

        return 'IDR '.number_format($minimum).' - IDR '.number_format($maximum);
    }
}
