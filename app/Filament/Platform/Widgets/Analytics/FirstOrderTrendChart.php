<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformGrowthAnalyticsService;

class FirstOrderTrendChart extends BaseAnalyticsChartWidget
{
    protected static ?int $sort = 32;

    protected ?string $heading = 'First-order trend';

    protected string $color = 'success';

    public function getDescription(): ?string
    {
        return 'Stores reaching their first paid order • Reporting window: '.$this->analyticsRangeLabel().' • Grain: '.$this->analyticsGrain();
    }

    protected function getData(): array
    {
        return app(PlatformGrowthAnalyticsService::class)->firstOrderTrend($this->analyticsFilters());
    }

    protected function getType(): string
    {
        return 'line';
    }
}
