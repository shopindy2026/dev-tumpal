<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Filament\Widgets\AnalyticsCustomerGeography;
use App\Filament\Widgets\AnalyticsCustomerTrendChart;
use App\Filament\Widgets\AnalyticsOrderVolumeChart;
use App\Filament\Widgets\AnalyticsOverviewStats;
use App\Filament\Widgets\AnalyticsProductPerformanceTable;
use App\Filament\Widgets\AnalyticsSalesTrendChart;
use App\Filament\Widgets\AnalyticsSalesValueChart;
use App\Filament\Widgets\AnalyticsStoreMetrics;
use App\Filament\Widgets\AnalyticsTopProductsTable;
use App\Filament\Widgets\AnalyticsTrafficChart;
use App\Models\Store;
use App\Services\Merchant\Analytics\MerchantAnalyticsPeriod;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use App\Services\MerchantAccessService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class Analytics extends Page
{
    use HasFiltersForm;
    use InteractsWithAdminStore;

    private const TAB_STORE = 'store';

    private const TAB_CUSTOMERS = 'customers';

    private const TAB_SALES = 'sales';

    private const TAB_PRODUCTS = 'products';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'Analytics';

    protected static string|\UnitEnum|null $navigationGroup = 'Store';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'analytics';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_FINANCE;

    #[Locked]
    public ?int $storeId = null;

    #[Url(as: 'analytics-tab', except: self::TAB_STORE)]
    public string $activeAnalyticsTab = self::TAB_STORE;

    public function mount(): void
    {
        if (! in_array($this->activeAnalyticsTab, $this->analyticsTabs(), true)) {
            $this->activeAnalyticsTab = self::TAB_STORE;
        }

        $store = $this->resolveAdminStore();

        if (! $store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->storeId = $store->id;

        if (! is_array($this->filters) || $this->filters === []) {
            $this->filters = MerchantAnalyticsPeriod::defaultFilterInput();
            $this->getFiltersForm()->fill($this->filters);
        }

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.analytics.page.title');
    }

    public function getMaxContentWidth(): Width
    {
        return Width::Full;
    }

    public function getColumns(): int|array
    {
        return [
            'md' => 2,
            'xl' => 4,
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Flex::make([
                Select::make('preset')
                    ->label(__('merchant.analytics.filters.period'))
                    ->hiddenLabel()
                    ->options(MerchantAnalyticsPeriod::presetOptions())
                    ->default(MerchantAnalyticsPeriod::defaultFilterInput()['preset'])
                    ->native(false)
                    ->required()
                    ->live()
                    ->grow(false)
                    ->extraAttributes(['class' => 'w-full md:w-48'])
                    ->extraInputAttributes(['aria-label' => __('merchant.analytics.filters.period')]),
                DatePicker::make('start_date')
                    ->label(__('merchant.analytics.filters.start_date'))
                    ->hiddenLabel()
                    ->native(false)
                    ->displayFormat('d M Y')
                    ->maxDate(fn () => now($this->currentStoreOrFail()->reportingTimezone())->startOfDay())
                    ->minDate(fn () => now($this->currentStoreOrFail()->reportingTimezone())->subDays(365)->startOfDay())
                    ->required(fn (Get $get): bool => $get('preset') === MerchantAnalyticsPeriod::PRESET_CUSTOM)
                    ->grow(false)
                    ->extraAttributes(['class' => 'w-full md:w-40'])
                    ->extraInputAttributes(['aria-label' => __('merchant.analytics.filters.start_date')])
                    ->visible(fn (Get $get): bool => $get('preset') === MerchantAnalyticsPeriod::PRESET_CUSTOM),
                DatePicker::make('end_date')
                    ->label(__('merchant.analytics.filters.end_date'))
                    ->hiddenLabel()
                    ->native(false)
                    ->displayFormat('d M Y')
                    ->maxDate(fn () => now($this->currentStoreOrFail()->reportingTimezone())->startOfDay())
                    ->minDate(fn (Get $get) => $get('start_date'))
                    ->required(fn (Get $get): bool => $get('preset') === MerchantAnalyticsPeriod::PRESET_CUSTOM)
                    ->grow(false)
                    ->extraAttributes(['class' => 'w-full md:w-40'])
                    ->extraInputAttributes(['aria-label' => __('merchant.analytics.filters.end_date')])
                    ->visible(fn (Get $get): bool => $get('preset') === MerchantAnalyticsPeriod::PRESET_CUSTOM),
                Select::make('comparison')
                    ->label(__('merchant.analytics.filters.comparison'))
                    ->hiddenLabel()
                    ->options(MerchantAnalyticsPeriod::comparisonOptions())
                    ->default(MerchantAnalyticsPeriod::defaultFilterInput()['comparison'])
                    ->native(false)
                    ->required()
                    ->live()
                    ->grow(false)
                    ->extraAttributes(['class' => 'w-full md:w-52'])
                    ->extraInputAttributes(['aria-label' => __('merchant.analytics.filters.comparison')]),
            ])
                ->from('md')
                ->alignEnd()
                ->dense()
                ->extraAttributes(['class' => 'flex-wrap'])
                ->columnSpanFull(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('filtersForm'),
            Tabs::make(__('merchant.analytics.tabs.label'))
                ->tabs([
                    self::TAB_STORE => Tab::make(__('merchant.analytics.tabs.store'))
                        ->icon('heroicon-o-building-storefront')
                        ->schema([
                            Grid::make($this->getColumns())
                                ->schema(fn (): array => $this->activeAnalyticsTab === self::TAB_STORE
                                    ? $this->getWidgetsSchemaComponents([
                                        AnalyticsStoreMetrics::make([
                                            'scope' => AnalyticsStoreMetrics::SCOPE_SUMMARY,
                                            'analyticsSummary' => $this->storeAnalyticsSummary(),
                                        ]),
                                        AnalyticsOrderVolumeChart::make(['analyticsSummary' => $this->storeAnalyticsSummary()]),
                                        AnalyticsSalesValueChart::make(['analyticsSummary' => $this->storeAnalyticsSummary()]),
                                        AnalyticsTrafficChart::class,
                                    ])
                                    : []),
                        ]),
                    self::TAB_CUSTOMERS => Tab::make(__('merchant.analytics.tabs.customers'))
                        ->icon('heroicon-o-users')
                        ->schema([
                            Grid::make($this->getColumns())
                                ->schema(fn (): array => $this->activeAnalyticsTab === self::TAB_CUSTOMERS
                                    ? $this->getWidgetsSchemaComponents([
                                        AnalyticsOverviewStats::make(['scope' => AnalyticsOverviewStats::SCOPE_CUSTOMERS]),
                                        AnalyticsCustomerTrendChart::class,
                                        AnalyticsCustomerGeography::class,
                                    ])
                                    : []),
                        ]),
                    self::TAB_SALES => Tab::make(__('merchant.analytics.tabs.sales'))
                        ->icon('heroicon-o-banknotes')
                        ->schema([
                            Grid::make($this->getColumns())
                                ->schema(fn (): array => $this->activeAnalyticsTab === self::TAB_SALES
                                    ? $this->getWidgetsSchemaComponents([
                                        AnalyticsOverviewStats::make(['scope' => AnalyticsOverviewStats::SCOPE_SALES]),
                                        AnalyticsSalesTrendChart::class,
                                    ])
                                    : []),
                        ]),
                    self::TAB_PRODUCTS => Tab::make(__('merchant.analytics.tabs.products'))
                        ->icon('heroicon-o-cube')
                        ->schema([
                            Grid::make($this->getColumns())
                                ->schema(fn (): array => $this->activeAnalyticsTab === self::TAB_PRODUCTS
                                    ? $this->getWidgetsSchemaComponents([
                                        AnalyticsProductPerformanceTable::class,
                                        AnalyticsTopProductsTable::class,
                                    ])
                                    : []),
                        ]),
                ])
                ->livewireProperty('activeAnalyticsTab')
                ->contained(false)
                ->columnSpanFull(),
        ]);
    }

    public function updatedActiveAnalyticsTab(): void
    {
        if (! in_array($this->activeAnalyticsTab, $this->analyticsTabs(), true)) {
            $this->activeAnalyticsTab = self::TAB_STORE;
        }
    }

    /** @return list<string> */
    private function analyticsTabs(): array
    {
        return [self::TAB_STORE, self::TAB_CUSTOMERS, self::TAB_SALES, self::TAB_PRODUCTS];
    }

    /** @return array{current:array<string,int|float|null>,previous:?array<string,int|float|null>} */
    private function storeAnalyticsSummary(): array
    {
        return once(fn (): array => app(MerchantAnalyticsQueryService::class)->storeSummary(
            $this->currentStoreOrFail()->id,
            MerchantAnalyticsPeriod::fromFilters($this->filters, timezone: $this->currentStoreOrFail()->reportingTimezone()),
        ));
    }

    private function currentStoreOrFail(): Store
    {
        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
                && $this->storeId !== null
                && $store->id === $this->storeId,
            404,
        );

        return $store;
    }
}
