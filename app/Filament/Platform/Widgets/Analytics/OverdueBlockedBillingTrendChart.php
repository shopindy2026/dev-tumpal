<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformRevenueAnalyticsService;

class OverdueBlockedBillingTrendChart extends BaseAnalyticsChartWidget
{
    protected static ?int $sort = 42;

    protected ?string $heading = 'Overdue / blocked billing trend';

    protected string $color = 'danger';

    public function getDescription(): ?string
    {
        return 'Overdue invoice events and checkout-blocked transitions • Reporting window: '.$this->analyticsRangeLabel().' • Grain: '.$this->analyticsGrain();
    }

    protected function getData(): array
    {
        return app(PlatformRevenueAnalyticsService::class)->overdueBlockedTrend($this->analyticsFilters());
    }

    protected function getType(): string
    {
        return 'line';
    }
}
