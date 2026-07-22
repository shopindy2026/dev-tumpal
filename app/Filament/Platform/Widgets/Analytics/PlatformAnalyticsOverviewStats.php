<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformGrowthAnalyticsService;
use App\Services\Platform\Analytics\PlatformRevenueAnalyticsService;
use App\Services\Platform\Analytics\PlatformRetentionAnalyticsService;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PlatformAnalyticsOverviewStats extends BaseAnalyticsStatsWidget
{
    protected static ?int $sort = 20;

    protected ?string $heading = 'Platform KPIs';

    protected function getDescription(): ?string
    {
        return 'Reporting window: '.$this->analyticsRangeLabel();
    }

    protected function getStats(): array
    {
        $filters = $this->analyticsFilters();
        $growth = app(PlatformGrowthAnalyticsService::class);
        $revenue = app(PlatformRevenueAnalyticsService::class);
        $retention = app(PlatformRetentionAnalyticsService::class);

        return [
            Stat::make('Stores created', $this->formatInteger($growth->storesCreatedCount($filters)))
                ->description('Stores created in the selected range')
                ->color('gray'),
            Stat::make('Published stores', $this->formatInteger($growth->publishedStoresCount($filters)))
                ->description('Currently published stores created in range')
                ->color('info'),
            Stat::make('First-order stores', $this->formatInteger($growth->firstOrderStoresCount($filters)))
                ->description('Stores whose first paid order fell in range')
                ->color('success'),
            Stat::make('Active paying stores', $this->formatInteger($revenue->activePayingStoreCount($filters)))
                ->description('Paid subscription coverage at report end')
                ->color('primary'),
            Stat::make('Current monthly billing run-rate', $this->formatCurrency($revenue->currentMonthlyRunRate($filters)))
                ->description('Derived platform subscription run-rate')
                ->color('warning'),
            Stat::make('Churned stores in period', $this->formatInteger($retention->churnedStoresCount($filters)))
                ->description('Stores entering checkout-blocked billing state')
                ->color('danger'),
        ];
    }
}
