<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Filament\Widgets\MerchantDashboardAnnouncements;
use App\Filament\Widgets\MerchantDashboardLowStock;
use App\Filament\Widgets\MerchantDashboardProcessingOrders;
use App\Filament\Widgets\MerchantDashboardSalesChart;
use App\Filament\Widgets\MerchantDashboardStats;
use App\Filament\Widgets\MerchantDashboardTopProducts;
use App\Models\Store;
use App\Services\MerchantAccessService;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Schema;
use Livewire\Attributes\Locked;

class Dashboard extends BaseDashboard
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-home';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static string|\UnitEnum|null $navigationGroup = 'Store';

    protected static ?int $navigationSort = 0;

    protected static ?string $modulePermission = MerchantAccessService::MODULE_DASHBOARD;

    #[Locked]
    public ?Store $store = null;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);
        }
    }

    public function getTitle(): string
    {
        return __('merchant.navigation.items.dashboard');
    }

    /**
     * @return list<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('visitStore')
                ->label(__('merchant.dashboard.actions.visit_store'))
                ->icon('heroicon-m-arrow-top-right-on-square')
                ->url(fn (): ?string => $this->storefrontUrl())
                ->openUrlInNewTab()
                ->visible(fn (): bool => $this->storefrontUrl() !== null),
        ];
    }

    /**
     * @return array<never>
     */
    public function getWidgets(): array
    {
        return [];
    }

    /** @return array{storeId:int} */
    public function getWidgetData(): array
    {
        return [
            'storeId' => $this->currentMountedStoreOrFail($this->store)->id,
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->extraAttributes(['class' => 'merchant-dashboard'])
            ->components([
                Grid::make(1)
                    ->schema(fn (): array => $this->getWidgetsSchemaComponents([
                        MerchantDashboardStats::class,
                    ])),
                Grid::make([
                    'default' => 1,
                    'xl' => 3,
                ])->schema([
                    Group::make(fn (): array => $this->getWidgetsSchemaComponents([
                        MerchantDashboardSalesChart::class,
                        MerchantDashboardProcessingOrders::class,
                    ]))->columnSpan([
                        'default' => 1,
                        'xl' => 2,
                    ]),
                    Group::make(fn (): array => $this->getWidgetsSchemaComponents([
                        MerchantDashboardAnnouncements::class,
                    ]))->columnSpan([
                        'default' => 1,
                        'xl' => 1,
                    ]),
                ]),
                Grid::make([
                    'default' => 1,
                    'md' => 2,
                ])->schema(fn (): array => $this->getWidgetsSchemaComponents([
                    MerchantDashboardTopProducts::class,
                    MerchantDashboardLowStock::class,
                ])),
            ]);
    }

    private function storefrontUrl(): ?string
    {
        return once(function (): ?string {
            $store = $this->currentMountedStoreOrFail($this->store);
            $hostname = $store->domains()
                ->where('is_primary', true)
                ->where('status', 'active')
                ->value('hostname');

            if (! is_string($hostname)
                || preg_match('/^(?=.{1,253}$)(?:(?!-)[A-Za-z0-9-]{1,63}(?<!-)\.)+[A-Za-z0-9-]{2,63}$/', $hostname) !== 1) {
                return null;
            }

            return 'https://'.$hostname;
        });
    }
}
