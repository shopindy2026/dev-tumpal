<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\WalletLedgerEntry;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantFinanceService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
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

class FinanceLedger extends Page implements HasTable
{
    use InteractsWithAdminStore;
    use InteractsWithTable;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Overview';

    protected static string|\UnitEnum|null $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'finance/ledger';

    protected string $view = 'filament.pages.finance-ledger';

    #[Locked]
    public ?Store $store = null;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($this->store, true);
        $this->tableSearch = trim((string) request()->query('keyword', (string) request()->query('search', (string) request()->query('tableSearch', ''))));

        $type = trim((string) request()->query('type', ''));
        $status = trim((string) request()->query('status', ''));
        $dateFrom = trim((string) request()->query('date_from', ''));
        $dateTo = trim((string) request()->query('date_to', ''));

        $this->tableFilters = array_filter([
            'type' => $type !== '' ? ['value' => $type] : null,
            'status' => $status !== '' ? ['value' => $status] : null,
            'created_at' => ($dateFrom !== '' || $dateTo !== '') ? [
                'date_from' => $dateFrom !== '' ? $dateFrom : null,
                'date_to' => $dateTo !== '' ? $dateTo : null,
            ] : null,
        ]);

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.finance_ledger.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.finance_ledger.subheading');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query($this->ledgerTableQuery())
            ->searchPlaceholder(__('Search'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Date/time'))
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('type')
                    ->label(__('Type'))
                    ->state(fn (WalletLedgerEntry $record): string => (string) ($this->presentedEntry($record)['typeLabel'] ?? __('Unknown'))),
                TextColumn::make('reference_summary')
                    ->label(__('Reference'))
                    ->state(fn (WalletLedgerEntry $record): string => (string) ($this->presentedEntry($record)['reference'] ?? __('Not available')))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $this->financeService()->applyLedgerKeywordSearch($query, $search)),
                TextColumn::make('gross_amount')
                    ->label(__('Amount paid'))
                    ->state(fn (WalletLedgerEntry $record): string => $this->moneyValue($this->presentedEntry($record)['grossAmount'] ?? null)),
                TextColumn::make('commission_percent')
                    ->label(__('Applied commission'))
                    ->state(function (WalletLedgerEntry $record): string {
                        $reference = $record->reference;

                        if (! $reference instanceof Transaction || $reference->commission_percent === null) {
                            return '—';
                        }

                        return number_format((float) $reference->commission_percent, 2, '.', '').'%';
                    }),
                TextColumn::make('platform_fee_amount')
                    ->label(__('Shopindy fee'))
                    ->state(fn (WalletLedgerEntry $record): string => $this->moneyValue($this->presentedEntry($record)['platformFeeAmount'] ?? null)),
                TextColumn::make('merchant_amount')
                    ->label(__('Your amount'))
                    ->state(function (WalletLedgerEntry $record): string {
                        $entry = $this->presentedEntry($record);
                        $amount = $entry['merchantEntitlementAmount'] ?? $entry['movementAmount'] ?? null;

                        return $this->moneyValue($amount);
                    }),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (WalletLedgerEntry $record): string => (string) data_get($this->presentedEntry($record), 'status.label', 'Unknown'))
                    ->color(fn (WalletLedgerEntry $record): string => (string) data_get($this->presentedEntry($record), 'status.color', 'gray')),
                TextColumn::make('notes')
                    ->label(__('Notes'))
                    ->wrap()
                    ->state(fn (WalletLedgerEntry $record): string => (string) ($this->presentedEntry($record)['notes'] ?? '')),
            ])
            ->filters([
                Filter::make('type')
                    ->label(__('Type'))
                    ->schema([
                        Select::make('value')
                            ->label(__('Type'))
                            ->options($this->filterOptionsWithoutEmpty($this->financeService()->typeFilterOptions()))
                            ->native(false)
                            ->placeholder(__('merchant.finance.ledger.filter_all_activity')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $this->financeService()->applyLedgerTypeFilter($query, (string) ($data['value'] ?? ''));
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $value = (string) ($data['value'] ?? '');

                        return match ($value) {
                            'payments' => __('Type: Payments'),
                            'releases' => __('Type: Releases'),
                            'refunds' => __('Type: Refunds'),
                            'payouts' => __('Type: Payouts'),
                            'holds' => __('Type: Holds'),
                            'adjustments' => __('Type: Adjustments'),
                            default => null,
                        };
                    }),
                Filter::make('status')
                    ->label(__('Status'))
                    ->schema([
                        Select::make('value')
                            ->label(__('Status'))
                            ->options($this->filterOptionsWithoutEmpty($this->financeService()->statusFilterOptions()))
                            ->native(false)
                            ->placeholder(__('All statuses')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $this->financeService()->applyLedgerStatusFilter($query, (string) ($data['value'] ?? ''));
                    })
                    ->indicateUsing(function (array $data): ?string {
                        $value = (string) ($data['value'] ?? '');

                        return match ($value) {
                            'pending' => __('Status: Pending'),
                            'completed' => __('Status: Completed'),
                            'failed' => __('Status: Failed'),
                            'on_hold' => __('Status: On hold'),
                            'manual_review' => __('Status: Manual review'),
                            default => null,
                        };
                    }),
                Filter::make('created_at')
                    ->label(__('Date range'))
                    ->schema([
                        DatePicker::make('date_from')
                            ->label(__('Date from'))
                            ->native(false),
                        DatePicker::make('date_to')
                            ->label(__('Date to'))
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
            ->emptyStateHeading(__('No finance activity yet'))
            ->emptyStateDescription(__('Payment, payout, refund, and balance movements will appear here.'))
            ->paginationPageOptions([15, 25, 50])
            ->striped();
    }

    /**
     * @return Builder<WalletLedgerEntry>
     */
    private function ledgerTableQuery(): Builder
    {
        return $this->financeService()->ledgerTableQuery($this->currentStoreOrFail());
    }

    /**
     * @return array<string, mixed>
     */
    private function presentedEntry(WalletLedgerEntry $entry): array
    {
        return $this->financeService()->presentEntry($entry);
    }

    private function financeService(): MerchantFinanceService
    {
        return app(MerchantFinanceService::class);
    }

    private function currentStoreOrFail(): Store
    {
        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
            && $this->store instanceof Store
            && $store->id === $this->store->id,
            404,
        );

        $this->store = $store;

        return $store;
    }

    /**
     * @param  array<string, string>  $options
     * @return array<string, string>
     */
    private function filterOptionsWithoutEmpty(array $options): array
    {
        return array_filter($options, fn (string $key): bool => $key !== '', ARRAY_FILTER_USE_KEY);
    }

    private function moneyValue(mixed $value): string
    {
        if ($value === null) {
            return '—';
        }

        return 'IDR '.number_format((int) $value);
    }
}
