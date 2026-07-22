<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformRevenueAnalyticsService;
use App\Services\Platform\Analytics\PlatformRetentionAnalyticsService;
use Filament\Widgets\StatsOverviewWidget\Stat;

class RevenueAnalyticsOverviewStats extends BaseAnalyticsStatsWidget
{
    protected static ?int $sort = 20;

    protected ?string $heading = 'Revenue KPIs';

    protected function getDescription(): ?string
    {
        return 'Reporting window: '.$this->analyticsRangeLabel();
    }

    protected function getStats(): array
    {
        $filters = $this->analyticsFilters();
        $revenue = app(PlatformRevenueAnalyticsService::class);
        $retention = app(PlatformRetentionAnalyticsService::class);

        return [
            Stat::make('Current monthly billing run-rate', $this->formatCurrency($revenue->currentMonthlyRunRate($filters)))
                ->description('Derived monthly platform subscription run-rate')
                ->color('warning'),
            Stat::make('Active paying stores', $this->formatInteger($revenue->activePayingStoreCount($filters)))
                ->description('Stores with paid subscription coverage at report end')
                ->color('primary'),
            Stat::make('Overdue invoice events', $this->formatInteger($revenue->overdueInvoiceEventsCount($filters)))
                ->description('Invoices that crossed due date while unpaid')
                ->color('danger'),
            Stat::make('Checkout-blocked stores', $this->formatInteger($revenue->blockedStoresInRangeCount($filters)))
                ->description('Stores with checkout blocked in the billing window')
                ->color('danger'),
            Stat::make('Churned stores in period', $this->formatInteger($retention->churnedStoresCount($filters)))
                ->description('Stores entering checkout-blocked billing state')
                ->color('danger'),
        ];
    }
}
