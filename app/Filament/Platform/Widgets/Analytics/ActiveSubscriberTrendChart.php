<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformRevenueAnalyticsService;

class ActiveSubscriberTrendChart extends BaseAnalyticsChartWidget
{
    protected static ?int $sort = 41;

    protected ?string $heading = 'Active subscriber trend';

    protected string $color = 'primary';

    public function getDescription(): ?string
    {
        return 'Stores with paid subscription coverage at each period end • Reporting window: '.$this->analyticsRangeLabel().' • Grain: '.$this->analyticsGrain();
    }

    protected function getData(): array
    {
        return app(PlatformRevenueAnalyticsService::class)->activePayingTrend($this->analyticsFilters());
    }

    protected function getType(): string
    {
        return 'line';
    }
}
