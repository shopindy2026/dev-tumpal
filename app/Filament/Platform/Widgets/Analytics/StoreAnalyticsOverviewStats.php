<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformGrowthAnalyticsService;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StoreAnalyticsOverviewStats extends BaseAnalyticsStatsWidget
{
    protected static ?int $sort = 20;

    protected ?string $heading = 'Store funnel KPIs';

    protected function getDescription(): ?string
    {
        return 'Reporting window: '.$this->analyticsRangeLabel();
    }

    protected function getStats(): array
    {
        $filters = $this->analyticsFilters();
        $growth = app(PlatformGrowthAnalyticsService::class);

        return [
            Stat::make('Stores created', $this->formatInteger($growth->storesCreatedCount($filters)))
                ->description('Store records created in range')
                ->color('gray'),
            Stat::make('Published stores', $this->formatInteger($growth->publishedStoresCount($filters)))
                ->description('Currently published stores created in range')
                ->color('info'),
            Stat::make('First-product stores', $this->formatInteger($growth->firstProductStoresCount($filters)))
                ->description('Stores whose first product was created in range')
                ->color('primary'),
            Stat::make('First-order stores', $this->formatInteger($growth->firstOrderStoresCount($filters)))
                ->description('Stores whose first paid order was reached in range')
                ->color('success'),
        ];
    }
}
