<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformRevenueAnalyticsService;

class RevenueTrendChart extends BaseAnalyticsChartWidget
{
    protected static ?int $sort = 40;

    protected ?string $heading = 'Monthly billing run-rate trend';

    protected string $color = 'warning';

    public function getDescription(): ?string
    {
        return 'Derived platform subscription monthly run-rate • Reporting window: '.$this->analyticsRangeLabel().' • Grain: '.$this->analyticsGrain();
    }

    protected function getData(): array
    {
        return app(PlatformRevenueAnalyticsService::class)->runRateTrend($this->analyticsFilters());
    }

    protected function getType(): string
    {
        return 'line';
    }
}
