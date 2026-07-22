<?php

namespace App\Filament\Pages;

use App\Filament\Exports\CustomerExporter;
use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Filament\Widgets\CustomerOverviewStats;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Store;
use App\Services\CustomerCrmMetricsService;
use App\Services\CustomerSegmentService;
use App\Services\MerchantAccessService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\Exports\Enums\ExportFormat;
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
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;

class Customers extends Page implements HasTable
{
    use InteractsWithAdminStore;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Customers';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'customers';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_CUSTOMERS;

    protected string $view = 'filament.pages.customers';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public int $storeId;

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $metricsCache = [];

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->storeId = $this->store->id;
        $this->tableSearch = trim((string) request()->query('search', (string) request()->query('tableSearch', '')));

        $segment = trim((string) request()->query('segment', ''));
        $emailStatus = trim((string) request()->query('email_status', ''));
        $lastOrderFrom = trim((string) request()->query('last_order_from', ''));
        $lastOrderUntil = trim((string) request()->query('last_order_until', ''));

        $this->tableFilters = array_filter([
            'segment' => $segment !== '' ? ['value' => $segment] : null,
            'email_status' => $emailStatus !== '' ? ['value' => $emailStatus] : null,
            'last_order_at' => ($lastOrderFrom !== '' || $lastOrderUntil !== '') ? [
                'last_order_from' => $lastOrderFrom !== '' ? $lastOrderFrom : null,
                'last_order_until' => $lastOrderUntil !== '' ? $lastOrderUntil : null,
            ] : null,
        ]);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.customers.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.customers.subheading');
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            CustomerOverviewStats::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 12;
    }

    public function getWidgetData(): array
    {
        $store = $this->currentStoreOrFail();

        return [
            'storeId' => $store->id,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->customersTableQuery())
            ->defaultSort('updated_at', 'desc')
            ->searchPlaceholder('Search')
            ->headerActions([
                $this->customerExportAction(ExportAction::make('exportCustomers')
                    ->label('Export CSV')),
            ])
            ->columns([
                TextColumn::make('name')
                    ->label('Customer')
                    ->state(fn (Customer $record): string => $record->name ?: 'Customer #'.$record->id)
                    ->description(fn (Customer $record): string => collect([
                        $record->email,
                        $record->phone_raw,
                    ])->filter()->implode(' • '))
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.trim($search).'%';

                        return $query->where(function (Builder $builder) use ($like): void {
                            $builder
                                ->where('name', 'like', $like)
                                ->orWhere('email', 'like', $like)
                                ->orWhere('phone_raw', 'like', $like)
                                ->orWhere('phone_normalized', 'like', $like);
                        });
                    })
                    ->weight(FontWeight::SemiBold)
                    ->wrap(),
                TextColumn::make('segments')
                    ->label('Segments')
                    ->state(fn (Customer $record): string => implode(', ', $this->segmentsFor($record)))
                    ->wrap(),
                TextColumn::make('email_status')
                    ->label('Email')
                    ->badge()
                    ->state(fn (Customer $record): string => $this->emailStatusFor($record)['label'])
                    ->color(fn (Customer $record): string => $this->emailStatusFor($record)['color']),
                TextColumn::make('paid_orders_count')
                    ->label('Paid orders')
                    ->state(fn (Customer $record): string => number_format((int) $this->metricsFor($record)['paid_orders_count']))
                    ->alignEnd(),
                TextColumn::make('total_spent')
                    ->label('Total spent')
                    ->state(fn (Customer $record): string => $this->money((int) $this->metricsFor($record)['total_spent']))
                    ->alignEnd(),
                TextColumn::make('last_order_at')
                    ->label('Last order')
                    ->state(fn (Customer $record): string => $this->dateLabel($this->metricsFor($record)['last_order_at']))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(
                        Order::query()
                            ->select('created_at')
                            ->whereColumn('orders.customer_id', 'customers.id')
                            ->whereColumn('orders.store_id', 'customers.store_id')
                            ->whereIn('orders.payment_status', $this->metrics()->paidPaymentStatuses())
                            ->latest('created_at')
                            ->limit(1),
                        $direction,
                    )),
            ])
            ->filters([
                Filter::make('segment')
                    ->label('Segment')
                    ->schema([
                        Select::make('value')
                            ->label('Segment')
                            ->options([
                                'new' => 'New customer',
                                'first_time' => 'First-time buyer',
                                'repeat' => 'Repeat buyer',
                                'vip' => 'VIP',
                                'inactive_30' => 'Inactive 30+ days',
                                'inactive_60' => 'Inactive 60+ days',
                            ])
                            ->native(false)
                            ->placeholder('All segments'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $this->applySegmentFilter($query, (string) ($data['value'] ?? ''));
                    })
                    ->indicateUsing(fn (array $data): ?string => match ((string) ($data['value'] ?? '')) {
                        'new' => __('Segment: New customer'),
                        'first_time' => __('Segment: First-time buyer'),
                        'repeat' => __('Segment: Repeat buyer'),
                        'vip' => __('Segment: VIP'),
                        'inactive_30' => __('Segment: Inactive 30+ days'),
                        'inactive_60' => __('Segment: Inactive 60+ days'),
                        default => null,
                    }),
                Filter::make('email_status')
                    ->label('Email status')
                    ->schema([
                        Select::make('value')
                            ->label('Email status')
                            ->options([
                                'eligible' => 'Email eligible',
                                'opted_out' => 'Opted out',
                                'unavailable' => 'Email unavailable',
                            ])
                            ->native(false)
                            ->placeholder('All email statuses'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $this->applyEmailStatusFilter($query, (string) ($data['value'] ?? ''));
                    })
                    ->indicateUsing(fn (array $data): ?string => match ((string) ($data['value'] ?? '')) {
                        'eligible' => __('Email: Eligible'),
                        'opted_out' => __('Email: Opted out'),
                        'unavailable' => __('Email: Unavailable'),
                        default => null,
                    }),
                Filter::make('last_order_at')
                    ->label('Last order range')
                    ->schema([
                        DatePicker::make('last_order_from')
                            ->label('Last order from')
                            ->native(false),
                        DatePicker::make('last_order_until')
                            ->label('Last order to')
                            ->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $this->applyLastOrderFilter(
                            $query,
                            $data['last_order_from'] ?? null,
                            $data['last_order_until'] ?? null,
                        );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['last_order_from'] ?? null) {
                            $indicators[] = Indicator::make(__('Last order from :date', ['date' => Carbon::parse($data['last_order_from'])->toFormattedDateString()]))
                                ->removeField('last_order_from');
                        }

                        if ($data['last_order_until'] ?? null) {
                            $indicators[] = Indicator::make(__('Last order until :date', ['date' => Carbon::parse($data['last_order_until'])->toFormattedDateString()]))
                                ->removeField('last_order_until');
                        }

                        return $indicators;
                    }),
            ], layout: FiltersLayout::Dropdown)
            ->filtersFormColumns(3)
            ->recordUrl(fn (Customer $record): string => url("/admin/customers/{$record->id}"))
            ->recordActions([
                ActionGroup::make([
                    Action::make('view')
                        ->label('View')
                        ->icon('heroicon-m-eye')
                        ->url(fn (Customer $record): string => url("/admin/customers/{$record->id}")),
                ])
                    ->iconButton()
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->tooltip('Actions'),
            ])
            ->toolbarActions([
                $this->customerExportAction(ExportBulkAction::make('exportSelectedCustomers')
                    ->label('Export selected CSV')),
            ])
            ->emptyStateHeading(__('No customers yet'))
            ->emptyStateDescription(__('Customers will appear after checkout or customer account activity.'))
            ->paginationPageOptions([15, 25, 50])
            ->striped();
    }

    /**
     * @return Builder<Customer>
     */
    private function customersTableQuery(): Builder
    {
        $store = $this->currentStoreOrFail();

        return Customer::query()
            ->where('store_id', $store->id);
    }

    private function customerExportAction(ExportAction|ExportBulkAction $action): ExportAction|ExportBulkAction
    {
        return $action
            ->exporter(CustomerExporter::class)
            ->formats([ExportFormat::Csv])
            ->fileName(fn (): string => $this->customerExportFileName())
            ->columnMappingColumns(3)
            ->chunkSize(250)
            ->maxRows(100_000)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('store_id', $this->currentStoreOrFail()->id));
    }

    private function customerExportFileName(): string
    {
        return 'customers-'.$this->currentStoreOrFail()->handle.'-'.now()->format('Ymd-His');
    }

    /**
     * @return array<string, mixed>
     */
    private function metricsFor(Customer $customer): array
    {
        return $this->metricsCache[$customer->id] ??= $this->metrics()->metricsForCustomer($customer);
    }

    /**
     * @return list<string>
     */
    private function segmentsFor(Customer $customer): array
    {
        return $this->segments()->segmentsForMetrics($this->metricsFor($customer));
    }

    /**
     * @return array{label: string, color: string, description: string}
     */
    private function emailStatusFor(Customer $customer): array
    {
        return $this->segments()->emailStatusFor($customer);
    }

    private function applySegmentFilter(Builder $query, string $segment): Builder
    {
        return match ($segment) {
            'new' => $query->whereNotIn('id', $this->paidCustomerIdsQuery()->groupBy('customer_id')),
            'first_time' => $query->whereIn('id', $this->paidCustomerIdsQuery()->groupBy('customer_id')->havingRaw('COUNT(*) = 1')),
            'repeat' => $query->whereIn('id', $this->paidCustomerIdsQuery()->groupBy('customer_id')->havingRaw('COUNT(*) >= 2')),
            'vip' => $query->whereIn('id', $this->paidCustomerIdsQuery()->groupBy('customer_id')->havingRaw(
                'COUNT(*) >= ? OR COALESCE(SUM(total_amount), 0) >= ?',
                [
                    CustomerCrmMetricsService::VIP_PAID_ORDER_THRESHOLD,
                    CustomerCrmMetricsService::VIP_TOTAL_SPENT_THRESHOLD,
                ],
            )),
            'inactive_30' => $query->whereIn('id', $this->paidCustomerIdsQuery()->groupBy('customer_id')->havingRaw('MAX(created_at) <= ?', [
                now()->subDays(30),
            ])),
            'inactive_60' => $query->whereIn('id', $this->paidCustomerIdsQuery()->groupBy('customer_id')->havingRaw('MAX(created_at) <= ?', [
                now()->subDays(60),
            ])),
            default => $query,
        };
    }

    private function applyEmailStatusFilter(Builder $query, string $status): Builder
    {
        return match ($status) {
            'eligible' => $query
                ->where('email_opt_in', true)
                ->whereNotNull('email')
                ->where('email', '!=', ''),
            'opted_out' => $query->where('email_opt_in', false),
            'unavailable' => $query->where(fn (Builder $builder): Builder => $builder
                ->whereNull('email')
                ->orWhere('email', '')),
            default => $query,
        };
    }

    private function applyLastOrderFilter(Builder $query, mixed $from, mixed $until): Builder
    {
        if (! filled($from) && ! filled($until)) {
            return $query;
        }

        $subquery = $this->paidCustomerIdsQuery()->groupBy('customer_id');

        if (filled($from)) {
            $subquery->havingRaw('MAX(created_at) >= ?', [Carbon::parse((string) $from)->startOfDay()]);
        }

        if (filled($until)) {
            $subquery->havingRaw('MAX(created_at) <= ?', [Carbon::parse((string) $until)->endOfDay()]);
        }

        return $query->whereIn('id', $subquery);
    }

    /**
     * @return Builder<Order>
     */
    private function paidCustomerIdsQuery(): Builder
    {
        $store = $this->currentStoreOrFail();

        return Order::query()
            ->select('customer_id')
            ->where('store_id', $store->id)
            ->whereIn('payment_status', $this->metrics()->paidPaymentStatuses());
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

    private function metrics(): CustomerCrmMetricsService
    {
        return app(CustomerCrmMetricsService::class);
    }

    private function segments(): CustomerSegmentService
    {
        return app(CustomerSegmentService::class);
    }

    private function money(int $value): string
    {
        return 'IDR '.number_format($value);
    }

    private function dateLabel(mixed $date): string
    {
        return $date instanceof Carbon
            ? $date->format('M d, Y')
            : 'No paid orders';
    }
}
