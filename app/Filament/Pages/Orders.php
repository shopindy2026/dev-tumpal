<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Filament\Widgets\OrderOverviewStats;
use App\Models\Order;
use App\Models\Store;
use App\Services\MerchantOrderOperationsService;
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
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class Orders extends Page implements HasTable
{
    use InteractsWithAdminStore;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-bag';

    protected static ?string $navigationLabel = 'Orders';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'orders';

    protected string $view = 'filament.pages.orders';

    #[Url(as: 'payment', except: 'all')]
    public string $paymentTab = 'all';

    #[Locked]
    public int $storeId;

    public function mount(): void
    {
        $store = $this->resolveAdminStore();

        if (! $store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->storeId = $store->id;
        $this->tableSearch = trim((string) request()->query('search', (string) request()->query('tableSearch', '')));

        app(MerchantOrderOperationsService::class)->syncExpiredAttemptsForStore($store);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.orders.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.orders.subheading');
    }

    public function updatedPaymentTab(): void
    {
        $this->resetPage();
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            OrderOverviewStats::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 12;
    }

    public function getWidgetData(): array
    {
        return [
            'storeId' => $this->storeId,
            'paymentTab' => $this->paymentTab,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->ordersTableQuery())
            ->defaultSort('created_at', 'desc')
            ->searchPlaceholder('Search')
            ->columns([
                TextColumn::make('order_number')
                    ->label('Number')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.trim($search).'%';

                        return $query->where(function (Builder $builder) use ($like): void {
                            $builder
                                ->where('order_number', 'like', $like)
                                ->orWhere('customer_email_snapshot', 'like', $like)
                                ->orWhere('customer_phone_snapshot', 'like', $like)
                                ->orWhereHas('customer', fn (Builder $customerQuery) => $customerQuery->where('name', 'like', $like));
                        });
                    })
                    ->sortable()
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('created_at')
                    ->label('Order date')
                    ->date('M d, Y')
                    ->sortable(),
                TextColumn::make('customer_snapshot')
                    ->label('Customer')
                    ->state(fn (Order $record): string => $record->customer?->name ?? 'Customer unavailable')
                    ->description(fn (Order $record): string => collect([
                        $record->customer_email_snapshot,
                        $record->customer_phone_snapshot,
                    ])->filter()->implode(' • '))
                    ->wrap(),
                TextColumn::make('payment_status')
                    ->label('Payment')
                    ->badge()
                    ->formatStateUsing(fn (string $state, Order $record): string => $record->paymentStatusLabel())
                    ->color(fn (string $state, Order $record): string => $record->paymentStatusColor())
                    ->icon(fn (string $state, Order $record): string => $record->paymentStatusIcon()),
                TextColumn::make('status')
                    ->label('Order')
                    ->badge()
                    ->formatStateUsing(fn (string $state, Order $record): string => $record->orderStatusLabel())
                    ->color(fn (string $state, Order $record): string => $record->orderStatusColor()),
                TextColumn::make('fulfillment_status')
                    ->label('Fulfillment')
                    ->badge()
                    ->formatStateUsing(fn (string $state, Order $record): string => $record->fulfillmentStatusLabel())
                    ->color(fn (string $state, Order $record): string => $record->fulfillmentStatusColor()),
                TextColumn::make('total_amount')
                    ->label('Total price')
                    ->state(fn (Order $record): string => $this->money($record->total_amount))
                    ->alignEnd(),
            ])
            ->filters([
                Filter::make('order_scope')
                    ->label('Order status')
                    ->schema([
                        Select::make('value')
                            ->label('Order status')
                            ->options([
                                'open' => 'Open',
                                'cancelled' => 'Cancelled',
                                'closed' => 'Closed',
                            ])
                            ->native(false)
                            ->placeholder('All order states'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = (string) ($data['value'] ?? '');

                        return in_array($value, ['open', 'cancelled', 'closed'], true)
                            ? $query->where('status', $value)
                            : $query;
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $value = (string) ($data['value'] ?? '');

                        return match ($value) {
                            'open' => __('Order: Open'),
                            'cancelled' => __('Order: Cancelled'),
                            'closed' => __('Order: Closed'),
                            default => null,
                        };
                    }),
                Filter::make('created_at')
                    ->label('Date range')
                    ->schema([
                        DatePicker::make('created_from')
                            ->label('Date from')
                            ->native(false),
                        DatePicker::make('created_until')
                            ->label('Date to')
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
            ->recordUrl(fn (Order $record): string => url("/admin/orders/{$record->id}"))
            ->recordActions([
                ActionGroup::make([
                    Action::make('view')
                        ->label('View')
                        ->icon('heroicon-m-eye')
                        ->url(fn (Order $record): string => url("/admin/orders/{$record->id}")),
                ])
                    ->iconButton()
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->tooltip('Actions'),
            ])
            ->emptyStateHeading(__('No orders yet'))
            ->emptyStateDescription(__('Customer orders will appear here once your store starts selling.'))
            ->paginationPageOptions([15, 25, 50])
            ->striped();
    }

    /**
     * @return Builder<Order>
     */
    private function ordersTableQuery(): Builder
    {
        return Order::query()
            ->where('store_id', $this->storeId)
            ->when(
                $this->paymentTab !== 'all',
                fn (Builder $query): Builder => $query->forMerchantPaymentTab($this->paymentTab),
            )
            ->with('customer');
    }

    /**
     * @return array<string, string>
     */
    private function paymentStatusOptions(): array
    {
        return [
            Order::PAYMENT_STATUS_UNPAID => __('Unpaid'),
            Order::PAYMENT_STATUS_PENDING => __('Awaiting Payment'),
            Order::PAYMENT_STATUS_EXPIRED => __('Payment Expired'),
            Order::PAYMENT_STATUS_PAID => __('Paid'),
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED => __('Partially Refunded'),
            Order::PAYMENT_STATUS_REFUNDED => __('Refunded'),
        ];
    }

    private function money(int|string|null $value): string
    {
        return 'IDR '.number_format((int) $value);
    }

    /**
     * @return array<int, array{key: string, label: string, active: bool, url: string}>
     */
    public function paymentTabs(): array
    {
        return collect([
            'all' => __('All'),
            Order::PAYMENT_STATUS_PENDING => __('Awaiting Payment'),
            Order::PAYMENT_STATUS_UNPAID => __('Unpaid'),
            Order::PAYMENT_STATUS_EXPIRED => __('Expired'),
            Order::PAYMENT_STATUS_PAID => __('Paid'),
            'refunded' => __('Refunded'),
        ])->map(fn (string $label, string $key): array => [
            'key' => $key,
            'label' => $label,
            'active' => $this->paymentTab === $key,
            'url' => $this->paymentTabUrl($key),
        ])->values()->all();
    }

    private function paymentTabUrl(string $tab): string
    {
        $query = request()->query();

        if ($tab === 'all') {
            unset($query['payment']);
        } else {
            $query['payment'] = $tab;
        }

        return url('/admin/orders').(filled($query) ? '?'.Arr::query($query) : '');
    }
}
