<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\PayoutRequest;
use App\Models\Store;
use App\Services\EnsureStorePaymentCoreDefaultsService;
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

class PayoutRequests extends Page implements HasTable
{
    use InteractsWithAdminStore;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-up-right';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Payouts';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'finance/payouts';

    protected string $view = 'filament.pages.payout-requests';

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

        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($this->store, true);
        $this->storeId = $this->store->id;
        $this->tableSearch = trim((string) request()->query('search', (string) request()->query('tableSearch', '')));

        $status = trim((string) request()->query('status', ''));

        $this->tableFilters = array_filter([
            'status' => $status !== '' ? ['value' => $status] : null,
        ]);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.finance.payouts.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.finance.payouts.subheading');
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make('requestPayout')
                ->label(__('merchant.finance.payouts.request'))
                ->icon('heroicon-m-plus')
                ->url(url('/admin/finance/payouts/request')),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->payoutsTableQuery())
            ->defaultSort('requested_at', 'desc')
            ->searchPlaceholder(__('merchant.finance.payouts.search_placeholder'))
            ->columns([
                TextColumn::make('requested_at')
                    ->label(__('merchant.finance.payouts.request_date'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('payout_number')
                    ->label(__('merchant.finance.payouts.payout_number'))
                    ->searchable()
                    ->sortable()
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('amount')
                    ->label(__('merchant.finance.payouts.amount'))
                    ->state(fn (PayoutRequest $record): string => $this->money($record->amount)),
                TextColumn::make('destination_summary')
                    ->label(__('merchant.finance.payouts.destination'))
                    ->state(fn (PayoutRequest $record): string => $record->destinationSummary())
                    ->description(fn (PayoutRequest $record): string => $record->bank_account_name)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        $like = '%'.trim($search).'%';

                        return $query->where(function (Builder $builder) use ($like): void {
                            $builder
                                ->where('payout_number', 'like', $like)
                                ->orWhere('provider_payout_id', 'like', $like)
                                ->orWhere('bank_code', 'like', $like)
                                ->orWhere('bank_account_name', 'like', $like);
                        });
                    }),
                TextColumn::make('status')
                    ->label(__('merchant.finance.payouts.status'))
                    ->badge()
                    ->state(fn (PayoutRequest $record): string => $record->statusLabel())
                    ->color(fn (PayoutRequest $record): string => $record->statusColor()),
                TextColumn::make('updated_at')
                    ->label(__('merchant.finance.payouts.last_update'))
                    ->since()
                    ->sinceTooltip()
                    ->sortable(),
            ])
            ->filters([
                Filter::make('status')
                    ->label(__('merchant.finance.payouts.status'))
                    ->schema([
                        Select::make('value')
                            ->label(__('merchant.finance.payouts.status'))
                            ->options([
                                PayoutRequest::STATUS_REQUESTED => __('merchant.finance.status.requested'),
                                PayoutRequest::STATUS_APPROVED => __('merchant.finance.status.approved'),
                                PayoutRequest::STATUS_PROCESSING => __('merchant.finance.status.processing'),
                                PayoutRequest::STATUS_COMPLETED => __('merchant.finance.status.paid'),
                                PayoutRequest::STATUS_FAILED => __('merchant.finance.status.failed'),
                                PayoutRequest::STATUS_REJECTED => __('merchant.finance.status.rejected'),
                                PayoutRequest::STATUS_CANCELED => __('merchant.finance.status.canceled'),
                            ])
                            ->native(false)
                            ->placeholder(__('merchant.finance.payouts.all_statuses')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = (string) ($data['value'] ?? '');

                        return in_array($value, [
                            PayoutRequest::STATUS_REQUESTED,
                            PayoutRequest::STATUS_APPROVED,
                            PayoutRequest::STATUS_PROCESSING,
                            PayoutRequest::STATUS_COMPLETED,
                            PayoutRequest::STATUS_FAILED,
                            PayoutRequest::STATUS_REJECTED,
                            PayoutRequest::STATUS_CANCELED,
                        ], true)
                            ? $query->where('status', $value)
                            : $query;
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $value = (string) ($data['value'] ?? '');

                        return match ($value) {
                            PayoutRequest::STATUS_REQUESTED => __('merchant.finance.payouts.status_indicator', ['status' => __('merchant.finance.status.requested')]),
                            PayoutRequest::STATUS_APPROVED => __('merchant.finance.payouts.status_indicator', ['status' => __('merchant.finance.status.approved')]),
                            PayoutRequest::STATUS_PROCESSING => __('merchant.finance.payouts.status_indicator', ['status' => __('merchant.finance.status.processing')]),
                            PayoutRequest::STATUS_COMPLETED => __('merchant.finance.payouts.status_indicator', ['status' => __('merchant.finance.status.paid')]),
                            PayoutRequest::STATUS_FAILED => __('merchant.finance.payouts.status_indicator', ['status' => __('merchant.finance.status.failed')]),
                            PayoutRequest::STATUS_REJECTED => __('merchant.finance.payouts.status_indicator', ['status' => __('merchant.finance.status.rejected')]),
                            PayoutRequest::STATUS_CANCELED => __('merchant.finance.payouts.status_indicator', ['status' => __('merchant.finance.status.canceled')]),
                            default => null,
                        };
                    }),
            ], layout: FiltersLayout::Dropdown)
            ->filtersFormColumns(2)
            ->recordUrl(fn (PayoutRequest $record): string => url('/admin/finance/payouts/'.$record->id))
            ->recordActions([
                ActionGroup::make([
                    Action::make('view')
                        ->label(__('merchant.finance.payouts.view_detail'))
                        ->icon('heroicon-m-eye')
                        ->url(fn (PayoutRequest $record): string => url('/admin/finance/payouts/'.$record->id)),
                ])
                    ->iconButton()
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->tooltip(__('merchant.finance.payouts.actions')),
            ])
            ->emptyStateHeading(__('merchant.finance.payouts.empty_heading'))
            ->emptyStateDescription(__('merchant.finance.payouts.empty_description'))
            ->emptyStateActions([
                Action::make('empty-request-payout')
                    ->label(__('merchant.finance.payouts.request'))
                    ->icon('heroicon-m-plus')
                    ->url(url('/admin/finance/payouts/request')),
            ])
            ->paginationPageOptions([10, 25, 50])
            ->striped();
    }

    /**
     * @return Builder<PayoutRequest>
     */
    private function payoutsTableQuery(): Builder
    {
        $store = $this->currentStoreOrFail();

        return PayoutRequest::query()
            ->where('store_id', $store->id)
            ->latest('requested_at');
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

    private function money(int $value): string
    {
        return 'IDR '.number_format($value);
    }
}
