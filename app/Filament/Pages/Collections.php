<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Services\MerchantAccessService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

class Collections extends Page implements HasTable
{
    use InteractsWithAdminStore;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rectangle-group';

    protected static ?string $navigationLabel = 'Collections';

    protected static string|\UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'collections';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_COLLECTIONS;

    protected string $view = 'filament.pages.collections';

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
        if ($status !== '') {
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
        return __('merchant.pages.collections.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.collections.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make('createCollection')
                ->label('Create collection')
                ->icon('heroicon-m-plus')
                ->url(url('/admin/collections/create')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->collectionsTableQuery())
            ->defaultSort('updated_at', 'desc')
            ->searchPlaceholder('Search')
            ->columns([
                ImageColumn::make('image_url')
                    ->label('')
                    ->imageSize(48)
                    ->square()
                    ->grow(false),
                TextColumn::make('name')
                    ->label('Collection')
                    ->searchable()
                    ->sortable()
                    ->weight(FontWeight::SemiBold)
                    ->description(fn (StoreCollection $record): ?string => $record->description),
                TextColumn::make('products_count')
                    ->label('Products')
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(ucfirst($state)))
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
                TextColumn::make('updated_at')
                    ->label('Updated')
                    ->since()
                    ->sinceTooltip()
                    ->sortable(),
            ])
            ->filters([
                Filter::make('status')
                    ->label('Status')
                    ->schema([
                        Select::make('value')
                            ->label('Status')
                            ->options([
                                'draft' => 'Draft',
                                'active' => 'Active',
                            ])
                            ->native(false)
                            ->placeholder('All statuses'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = (string) ($data['value'] ?? '');

                        return in_array($value, ['draft', 'active'], true)
                            ? $query->where('status', $value)
                            : $query;
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $value = (string) ($data['value'] ?? '');

                        return match ($value) {
                            'draft' => __('Status: Draft'),
                            'active' => __('Status: Active'),
                            default => null,
                        };
                    }),
            ], layout: FiltersLayout::Dropdown)
            ->filtersFormColumns(2)
            ->recordUrl(fn (StoreCollection $record): string => url("/admin/collections/{$record->id}/edit"))
            ->recordActions([
                Action::make('edit')
                    ->label('Edit')
                    ->icon('heroicon-m-pencil-square')
                    ->url(fn (StoreCollection $record): string => url("/admin/collections/{$record->id}/edit")),
            ])
            ->emptyStateHeading(__('No collections yet'))
            ->emptyStateDescription(__('Create a collection to group products for your storefront.'))
            ->emptyStateActions([
                Action::make('empty-create')
                    ->label(__('Create collection'))
                    ->icon('heroicon-m-plus')
                    ->url(url('/admin/collections/create')),
            ])
            ->paginationPageOptions([15, 25, 50])
            ->striped();
    }

    /**
     * @return Builder<StoreCollection>
     */
    private function collectionsTableQuery(): Builder
    {
        $store = $this->currentStoreOrFail();

        return StoreCollection::query()
            ->where('store_id', $store->id)
            ->withCount('products');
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
}
