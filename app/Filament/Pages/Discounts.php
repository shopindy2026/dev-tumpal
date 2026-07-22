<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Discount;
use App\Models\Store;
use App\Services\MerchantAccessService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

class Discounts extends Page implements HasTable
{
    use InteractsWithAdminStore;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-ticket';

    protected static ?string $navigationLabel = 'Discounts';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'discounts';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_DISCOUNTS;

    protected string $view = 'filament.pages.discounts';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public int $storeId;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->storeId = $this->store->id;
        $this->tableSearch = trim((string) request()->query('search', (string) request()->query('tableSearch', '')));

        $status = trim((string) request()->query('status', ''));
        $type = trim((string) request()->query('type', ''));

        $this->tableFilters = array_filter([
            'status' => $status !== '' ? ['value' => $status] : null,
            'type' => $type !== '' ? ['value' => $type] : null,
        ]);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.discounts.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.discounts.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make('createDiscount')
                ->label(__('Create discount'))
                ->icon('heroicon-m-plus')
                ->url(url('/admin/discounts/create')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->discountsTableQuery())
            ->defaultSort('updated_at', 'desc')
            ->searchPlaceholder(__('Search'))
            ->columns([
                TextColumn::make('code')
                    ->label(__('Code'))
                    ->searchable()
                    ->sortable()
                    ->weight(FontWeight::SemiBold)
                    ->description(__('Items subtotal only')),
                TextColumn::make('type_label')
                    ->label(__('Type'))
                    ->state(fn (Discount $record): string => $record->typeLabel()),
                TextColumn::make('value_label')
                    ->label(__('Value'))
                    ->state(fn (Discount $record): string => $record->valueLabel()),
                TextColumn::make('minimum_subtotal')
                    ->label(__('Minimum subtotal'))
                    ->state(fn (Discount $record): string => $record->minimum_subtotal !== null
                        ? $this->money((int) $record->minimum_subtotal)
                        : __('None')),
                TextColumn::make('usage_summary')
                    ->label(__('Usage'))
                    ->state(fn (Discount $record): string => $record->usageSummaryLabel()),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state, Discount $record): string => $record->displayStatusLabel())
                    ->color(fn (string $state, Discount $record): string => $record->displayStatusColor()),
                TextColumn::make('updated_at')
                    ->label(__('Updated'))
                    ->since()
                    ->sinceTooltip()
                    ->sortable(),
            ])
            ->filters([
                Filter::make('status')
                    ->label(__('Status'))
                    ->schema([
                        Select::make('value')
                            ->label(__('Status'))
                            ->options([
                                'draft' => __('Draft'),
                                'active' => __('Active'),
                                'scheduled' => __('Scheduled'),
                                'inactive' => __('Inactive'),
                                'expired' => __('Expired'),
                            ])
                            ->native(false)
                            ->placeholder(__('All statuses')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = (string) ($data['value'] ?? '');

                        return $this->applyStatusFilter($query, $value);
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $value = (string) ($data['value'] ?? '');

                        return match ($value) {
                            'draft' => __('Status: Draft'),
                            'active' => __('Status: Active'),
                            'scheduled' => __('Status: Scheduled'),
                            'inactive' => __('Status: Inactive'),
                            'expired' => __('Status: Expired'),
                            default => null,
                        };
                    }),
                Filter::make('type')
                    ->label(__('Type'))
                    ->schema([
                        Select::make('value')
                            ->label(__('Type'))
                            ->options([
                                Discount::TYPE_PERCENT => __('Percent'),
                                Discount::TYPE_FIXED => __('Fixed amount'),
                            ])
                            ->native(false)
                            ->placeholder(__('All types')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = (string) ($data['value'] ?? '');

                        return in_array($value, [Discount::TYPE_PERCENT, Discount::TYPE_FIXED], true)
                            ? $query->where('type', $value)
                            : $query;
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $value = (string) ($data['value'] ?? '');

                        return match ($value) {
                            Discount::TYPE_PERCENT => __('Type: Percent'),
                            Discount::TYPE_FIXED => __('Type: Fixed amount'),
                            default => null,
                        };
                    }),
            ], layout: FiltersLayout::Dropdown)
            ->filtersFormColumns(2)
            ->recordUrl(fn (Discount $record): string => url("/admin/discounts/{$record->id}"))
            ->recordActions([
                ActionGroup::make([
                    Action::make('view')
                        ->label(__('View'))
                        ->icon('heroicon-m-eye')
                        ->url(fn (Discount $record): string => url("/admin/discounts/{$record->id}")),
                    Action::make('edit')
                        ->label(__('Edit'))
                        ->icon('heroicon-m-pencil-square')
                        ->url(fn (Discount $record): string => url("/admin/discounts/{$record->id}/edit")),
                ])
                    ->iconButton()
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->tooltip(__('Actions')),
            ])
            ->emptyStateHeading(__('No discounts yet'))
            ->emptyStateDescription(__('Create your first coupon code to offer discounts at checkout.'))
            ->emptyStateActions([
                Action::make('empty-create')
                    ->label(__('Create discount'))
                    ->icon('heroicon-m-plus')
                    ->url(url('/admin/discounts/create')),
            ])
            ->paginationPageOptions([15, 25, 50])
            ->striped();
    }

    /**
     * @return Builder<Discount>
     */
    private function discountsTableQuery(): Builder
    {
        $store = $this->currentStoreOrFail();

        return Discount::query()
            ->where('store_id', $store->id)
            ->withCount('redemptions');
    }

    /**
     * @param  Builder<Discount>  $query
     * @return Builder<Discount>
     */
    private function applyStatusFilter(Builder $query, string $status): Builder
    {
        if (! in_array($status, ['draft', 'active', 'scheduled', 'inactive', 'expired'], true)) {
            return $query;
        }

        $now = now();

        return match ($status) {
            'draft' => $query->where('status', Discount::STATUS_DRAFT),
            'inactive' => $query->where('status', Discount::STATUS_INACTIVE),
            'active' => $query
                ->where('status', Discount::STATUS_ACTIVE)
                ->where(function (Builder $statusQuery) use ($now): void {
                    $statusQuery
                        ->whereNull('starts_at')
                        ->orWhere('starts_at', '<=', $now);

                    $statusQuery->where(function (Builder $windowQuery) use ($now): void {
                        $windowQuery->whereNull('ends_at')->orWhere('ends_at', '>=', $now);
                    });
                }),
            'scheduled' => $query
                ->where('status', Discount::STATUS_ACTIVE)
                ->whereNotNull('starts_at')
                ->where('starts_at', '>', $now),
            'expired' => $query
                ->where('status', Discount::STATUS_ACTIVE)
                ->whereNotNull('ends_at')
                ->where('ends_at', '<', $now),
            default => $query,
        };
    }

    private function money(int $value): string
    {
        return 'IDR '.number_format($value);
    }

    private function currentStoreOrFail(): Store
    {
        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store && isset($this->storeId) && $store->id === $this->storeId,
            404,
        );

        $this->store = $store;

        return $store;
    }
}
