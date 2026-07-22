<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Filament\Widgets\DeliveryOverviewStats;
use App\Models\Order;
use App\Models\ShippingPickupRequest;
use App\Models\Store;
use App\Services\EnterprisePickupService;
use App\Services\MerchantDeliveryOperationsService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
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
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class Deliveries extends Page implements HasTable
{
    use InteractsWithAdminStore;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationLabel = 'Delivery';

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'deliveries';

    protected string $view = 'filament.pages.deliveries';

    #[Url(as: 'quick_view', except: 'all')]
    public string $quickView = MerchantDeliveryOperationsService::QUICK_VIEW_ALL;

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

        app(MerchantDeliveryOperationsService::class)->syncExpiredAttemptsForStore($this->store);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.delivery.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.delivery.subheading');
    }

    public function updatedQuickView(): void
    {
        $this->resetPage();
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            DeliveryOverviewStats::class,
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
            'quickView' => $this->quickView,
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->deliveriesTableQuery())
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
                                ->orWhereHas('customer', fn (Builder $customerQuery) => $customerQuery->where('name', 'like', $like))
                                ->orWhereHas('shippingAddress', fn (Builder $addressQuery) => $addressQuery->where('recipient_name', 'like', $like));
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
                    ->state(fn (Order $record): string => $record->shippingAddress?->recipient_name ?? $record->customer?->name ?? 'Customer unavailable')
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
                TextColumn::make('fulfillment_status')
                    ->label('Fulfillment')
                    ->badge()
                    ->formatStateUsing(fn (string $state, Order $record): string => $record->fulfillmentStatusLabel())
                    ->color(fn (string $state, Order $record): string => $record->fulfillmentStatusColor()),
                TextColumn::make('courier_tracking')
                    ->label('Courier / Tracking')
                    ->state(fn (Order $record): string => $record->shipment?->courier_name ?: 'Courier not added')
                    ->description(fn (Order $record): string => $record->shipment?->tracking_number ?: 'Tracking not added')
                    ->wrap(),
                TextColumn::make('shipping_service')
                    ->label('Shipping service')
                    ->state(fn (Order $record): string => $record->shippingLine?->displayServiceSummary() ?: 'Shipping service unavailable')
                    ->wrap(),
                TextColumn::make('delivery_mode')
                    ->label('Workflow')
                    ->state(fn (Order $record): string => $record->shippingLine?->provider_code === 'rajaongkir_delivery' ? 'Managed' : 'Manual')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Managed' ? 'info' : 'gray'),
                TextColumn::make('shipment.booking_status')
                    ->label('Booking')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => str($state ?: 'not_booked')->replace('_', ' ')->title()->toString())
                    ->color(fn (?string $state): string => match ($state) {
                        'booked' => 'success', 'failed', 'unknown' => 'danger', 'booking' => 'warning', default => 'gray',
                    }),
                TextColumn::make('shipment.awb_number')
                    ->label('AWB')
                    ->placeholder('Pending')
                    ->copyable(),
                TextColumn::make('shipment.pickup_status')
                    ->label('Pickup')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => str($state ?: 'not_requested')->replace('_', ' ')->title()->toString())
                    ->color(fn (?string $state): string => match ($state) {
                        'scheduled' => 'success', 'failed', 'unknown' => 'danger', 'requesting', 'waiting_for_booking' => 'warning', default => 'gray',
                    }),
                TextColumn::make('label_status')
                    ->label('Label')
                    ->state(fn (Order $record): string => (string) ($record->shipment?->labelDocuments?->first()?->status ?: 'pending'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => str($state)->replace('_', ' ')->title()->toString())
                    ->color(fn (string $state): string => match ($state) {
                        'generated' => 'success', 'failed' => 'danger', 'generating' => 'warning', default => 'gray',
                    }),
                TextColumn::make('shipment.delivery_status')
                    ->label('Delivery')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => str($state ?: 'pending')->replace('_', ' ')->title()->toString())
                    ->color(fn (?string $state): string => match ($state) {
                        'delivered' => 'success', 'delivery_failed', 'returned' => 'danger', 'in_transit', 'out_for_delivery' => 'info', default => 'gray',
                    }),
                TextColumn::make('shipment.last_provider_sync_at')
                    ->label('Provider update')
                    ->since()
                    ->placeholder('Not synced')
                    ->description(fn (Order $record): ?string => filled($record->shipment?->last_provider_error) ? 'Action needed — open delivery' : null)
                    ->color(fn (Order $record): string => filled($record->shipment?->last_provider_error) ? 'danger' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('fulfillment_status')
                    ->label('Fulfillment status')
                    ->schema([
                        Select::make('value')
                            ->label('Fulfillment status')
                            ->options([
                                'unfulfilled' => 'Unfulfilled',
                                'packed' => 'Packed',
                                'shipped' => 'Shipped',
                            ])
                            ->native(false)
                            ->placeholder('All fulfillment states'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = (string) ($data['value'] ?? '');

                        return in_array($value, ['unfulfilled', 'packed', 'shipped'], true)
                            ? $query->where('fulfillment_status', $value)
                            : $query;
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $value = (string) ($data['value'] ?? '');

                        return match ($value) {
                            'unfulfilled' => __('Fulfillment: Unfulfilled'),
                            'packed' => __('Fulfillment: Packed'),
                            'shipped' => __('Fulfillment: Shipped'),
                            default => null,
                        };
                    }),
                Filter::make('created_at')
                    ->label('Date range')
                    ->schema([
                        DatePicker::make('date_from')
                            ->label('Date from')
                            ->native(false),
                        DatePicker::make('date_to')
                            ->label('Date to')
                            ->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                filled($data['date_from'] ?? null),
                                fn (Builder $builder): Builder => $builder->whereDate('created_at', '>=', (string) $data['date_from']),
                            )
                            ->when(
                                filled($data['date_to'] ?? null),
                                fn (Builder $builder): Builder => $builder->whereDate('created_at', '<=', (string) $data['date_to']),
                            );
                    })
                    ->indicateUsing(function (array $data): array {
                        $indicators = [];

                        if ($data['date_from'] ?? null) {
                            $indicators[] = Indicator::make(__('From :date', ['date' => Carbon::parse($data['date_from'])->toFormattedDateString()]))
                                ->removeField('date_from');
                        }

                        if ($data['date_to'] ?? null) {
                            $indicators[] = Indicator::make(__('Until :date', ['date' => Carbon::parse($data['date_to'])->toFormattedDateString()]))
                                ->removeField('date_to');
                        }

                        return $indicators;
                    }),
            ], layout: FiltersLayout::Dropdown)
            ->filtersFormColumns(3)
            ->recordUrl(fn (Order $record): string => url("/admin/deliveries/{$record->id}"))
            ->recordActions([
                ActionGroup::make([
                    Action::make('view_delivery')
                        ->label('View delivery')
                        ->icon('heroicon-m-eye')
                        ->url(fn (Order $record): string => url("/admin/deliveries/{$record->id}")),
                ])
                    ->iconButton()
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->tooltip('Actions'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('generate_awbs_and_pickup')
                        ->label('Generate AWBs & request pickup')
                        ->icon('heroicon-m-truck')
                        ->modalHeading('Review AWB generation & pickup')
                        ->modalDescription('Only eligible managed-delivery orders will be submitted. Excluded orders remain unchanged.')
                        ->modalContent(function (EloquentCollection $records) {
                            return view('filament.pages.delivery-pickup-preview', [
                                'preview' => app(MerchantDeliveryOperationsService::class)
                                    ->enterprisePickupPreview($this->currentStoreOrFail(), $records),
                            ]);
                        })
                        ->modalSubmitActionLabel('Queue eligible orders')
                        ->schema([
                            DatePicker::make('pickup_date')->required()->minDate(today())->default(today()->addDay()),
                            TimePicker::make('pickup_time')->required()->seconds(false)->default('10:00'),
                            Select::make('pickup_vehicle')->required()->options(['Motor' => 'Motor', 'Mobil' => 'Mobil', 'Truk' => 'Truk'])->default('Mobil')->native(false),
                        ])
                        ->action(function (EloquentCollection $records, array $data): void {
                            $store = $this->currentStoreOrFail();
                            $preview = app(MerchantDeliveryOperationsService::class)->enterprisePickupPreview($store, $records);

                            if ($preview['included']->isEmpty()) {
                                Notification::make()
                                    ->title('No eligible orders were queued')
                                    ->body('Open the excluded orders to resolve the listed requirements.')
                                    ->danger()
                                    ->send();

                                return;
                            }

                            try {
                                $pickup = app(EnterprisePickupService::class)->createRequest(
                                    $store,
                                    $preview['included']->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
                                    $data,
                                    auth()->id(),
                                );
                            } catch (ValidationException $exception) {
                                Notification::make()
                                    ->title('Pickup was not queued')
                                    ->body((string) (Arr::first(Arr::flatten($exception->errors())) ?? 'The selected orders changed. Review them and try again.'))
                                    ->danger()
                                    ->send();

                                return;
                            }

                            Notification::make()
                                ->title('AWB generation and pickup queued')
                                ->body(sprintf(
                                    'Pickup #%d includes %d order(s). %d order(s) were excluded and left unchanged.',
                                    $pickup->id,
                                    $preview['included']->count(),
                                    $preview['excluded']->count(),
                                ))
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion()
                        ->successNotification(null),
                ]),
            ])
            ->emptyStateHeading(__('No deliveries yet'))
            ->emptyStateDescription(__('Orders that are ready for shipping will appear here.'))
            ->paginationPageOptions([15, 25, 50])
            ->striped();
    }

    /**
     * @return Builder<Order>
     */
    private function deliveriesTableQuery(): Builder
    {
        $store = $this->currentStoreOrFail();

        return app(MerchantDeliveryOperationsService::class)->deliveriesQuery($store, [
            'quick_view' => $this->quickView,
        ]);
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

    /**
     * @return array<int, array{key: string, label: string, active: bool, url: string}>
     */
    public function quickViewTabs(): array
    {
        $labels = app(MerchantDeliveryOperationsService::class)->quickViewLabels();

        return collect([
            MerchantDeliveryOperationsService::QUICK_VIEW_ALL,
            MerchantDeliveryOperationsService::QUICK_VIEW_READY_TO_PACK,
            MerchantDeliveryOperationsService::QUICK_VIEW_PACKED,
            MerchantDeliveryOperationsService::QUICK_VIEW_NEEDS_TRACKING,
            MerchantDeliveryOperationsService::QUICK_VIEW_SHIPPED,
            MerchantDeliveryOperationsService::QUICK_VIEW_READY_TO_BOOK,
            MerchantDeliveryOperationsService::QUICK_VIEW_BOOKING_ISSUE,
            MerchantDeliveryOperationsService::QUICK_VIEW_PICKUP_ISSUE,
            MerchantDeliveryOperationsService::QUICK_VIEW_LABEL_READY,
            MerchantDeliveryOperationsService::QUICK_VIEW_IN_TRANSIT,
            MerchantDeliveryOperationsService::QUICK_VIEW_DELIVERED,
        ])->map(fn (string $quickView): array => [
            'key' => $quickView,
            'label' => $labels[$quickView] ?? ucfirst(str_replace('_', ' ', $quickView)),
            'active' => $this->quickView === $quickView,
            'url' => url('/admin/deliveries?'.http_build_query(array_filter([
                'quick_view' => $quickView !== MerchantDeliveryOperationsService::QUICK_VIEW_ALL ? $quickView : null,
                'search' => filled($this->tableSearch) ? $this->tableSearch : null,
            ]))),
        ])->all();
    }

    public function latestPickupBatch(): ?ShippingPickupRequest
    {
        return ShippingPickupRequest::query()
            ->with(['items.shipment.order', 'items.shipment.labelDocuments'])
            ->where('store_id', $this->currentStoreOrFail()->id)
            ->latest('id')
            ->first();
    }
}
