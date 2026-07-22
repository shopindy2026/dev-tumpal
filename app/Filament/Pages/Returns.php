<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\OrderReturn;
use App\Models\Refund;
use App\Models\Store;
use App\Services\MerchantAccessService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

class Returns extends Page implements HasTable
{
    use InteractsWithAdminStore;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-left';

    protected static ?string $navigationLabel = 'Returns';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'returns';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_RETURNS;

    protected string $view = 'filament.pages.returns';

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
        $dateFrom = trim((string) request()->query('date_from', ''));
        $dateTo = trim((string) request()->query('date_to', ''));

        $this->tableFilters = array_filter([
            'status' => $status !== '' ? ['value' => $status] : null,
            'created_at' => ($dateFrom !== '' || $dateTo !== '') ? [
                'created_from' => $dateFrom !== '' ? $dateFrom : null,
                'created_until' => $dateTo !== '' ? $dateTo : null,
            ] : null,
        ]);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.returns.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.returns.subheading');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->returnsTableQuery())
            ->defaultSort('created_at', 'desc')
            ->searchPlaceholder(__('Search'))
            ->columns([
                TextColumn::make('return_number')
                    ->label(__('Return'))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.trim($search).'%';

                        return $query->where(function (Builder $builder) use ($like): void {
                            $builder
                                ->where('return_number', 'like', $like)
                                ->orWhereHas('order', fn (Builder $orderQuery) => $orderQuery->where('order_number', 'like', $like));
                        });
                    })
                    ->sortable()
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('order.order_number')
                    ->label(__('Order'))
                    ->state(fn (OrderReturn $record): string => $record->order?->order_number ?? __('Order unavailable')),
                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->date('M d, Y')
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state, OrderReturn $record): string => $record->statusLabel())
                    ->color(fn (string $state, OrderReturn $record): string => $record->statusColor()),
                TextColumn::make('items_summary')
                    ->label(__('Items'))
                    ->state(fn (OrderReturn $record): string => $record->items->sum('quantity').' '.__('item(s)')),
                TextColumn::make('refund_summary')
                    ->label(__('Refund status'))
                    ->state(fn (OrderReturn $record): string => $this->latestRefundStatus($record)),
            ])
            ->filters([
                Filter::make('status')
                    ->label(__('Status'))
                    ->schema([
                        Select::make('value')
                            ->label(__('Status'))
                            ->options([
                                OrderReturn::STATUS_OPEN => __('Open'),
                                OrderReturn::STATUS_PROCESSING => __('Processing'),
                                OrderReturn::STATUS_COMPLETED => __('Completed'),
                                OrderReturn::STATUS_CANCELED => __('Canceled'),
                            ])
                            ->native(false)
                            ->placeholder(__('All statuses')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = (string) ($data['value'] ?? '');

                        return in_array($value, [
                            OrderReturn::STATUS_OPEN,
                            OrderReturn::STATUS_PROCESSING,
                            OrderReturn::STATUS_COMPLETED,
                            OrderReturn::STATUS_CANCELED,
                        ], true)
                            ? $query->where('status', $value)
                            : $query;
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $value = (string) ($data['value'] ?? '');

                        return match ($value) {
                            OrderReturn::STATUS_OPEN => __('Status: Open'),
                            OrderReturn::STATUS_PROCESSING => __('Status: Processing'),
                            OrderReturn::STATUS_COMPLETED => __('Status: Completed'),
                            OrderReturn::STATUS_CANCELED => __('Status: Canceled'),
                            default => null,
                        };
                    }),
                Filter::make('created_at')
                    ->label(__('Date range'))
                    ->schema([
                        DatePicker::make('created_from')
                            ->label(__('Date from'))
                            ->native(false),
                        DatePicker::make('created_until')
                            ->label(__('Date to'))
                            ->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                filled($data['created_from'] ?? null),
                                fn (Builder $builder): Builder => $builder->whereDate('created_at', '>=', (string) $data['created_from']),
                            )
                            ->when(
                                filled($data['created_until'] ?? null),
                                fn (Builder $builder): Builder => $builder->whereDate('created_at', '<=', (string) $data['created_until']),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['created_from'] ?? null) {
                            $indicators[] = Indicator::make(__('From :date', ['date' => Carbon::parse($data['created_from'])->toFormattedDateString()]))
                                ->removeField('created_from');
                        }

                        if ($data['created_until'] ?? null) {
                            $indicators[] = Indicator::make(__('Until :date', ['date' => Carbon::parse($data['created_until'])->toFormattedDateString()]))
                                ->removeField('created_until');
                        }

                        return $indicators;
                    }),
            ], layout: FiltersLayout::Dropdown)
            ->filtersFormColumns(3)
            ->recordUrl(fn (OrderReturn $record): string => url("/admin/returns/{$record->id}"))
            ->recordActions([
                ActionGroup::make([
                    Action::make('view')
                        ->label(__('View'))
                        ->icon('heroicon-m-eye')
                        ->url(fn (OrderReturn $record): string => url("/admin/returns/{$record->id}")),
                ])
                    ->iconButton()
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->tooltip(__('Actions')),
            ])
            ->emptyStateHeading(__('No returns yet'))
            ->emptyStateDescription(__('Returned items and refund operations will appear here.'))
            ->paginationPageOptions([15, 25, 50])
            ->striped();
    }

    /**
     * @return Builder<OrderReturn>
     */
    private function returnsTableQuery(): Builder
    {
        $store = $this->currentStoreOrFail();

        return OrderReturn::query()
            ->where('store_id', $store->id)
            ->with([
                'order:id,order_number',
                'items:id,return_id,quantity',
                'refunds:id,return_id,status,requested_amount,approved_amount,succeeded_amount,requested_at',
            ]);
    }

    private function latestRefundStatus(OrderReturn $returnRecord): string
    {
        /** @var Refund|null $latestRefund */
        $latestRefund = $returnRecord->refunds->sortByDesc('requested_at')->first();

        return $latestRefund?->merchantStatusLabel() ?? __('No refund');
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
