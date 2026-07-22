<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformGrowthAnalyticsService;

class PublishTrendChart extends BaseAnalyticsChartWidget
{
    protected static ?int $sort = 31;

    protected ?string $heading = 'Publish trend';

    protected string $color = 'info';

    public function getDescription(): ?string
    {
        return 'Currently published stores grouped by store creation period • Reporting window: '.$this->analyticsRangeLabel().' • Grain: '.$this->analyticsGrain();
    }

    protected function getData(): array
    {
        return app(PlatformGrowthAnalyticsService::class)->publishedStoreTrend($this->analyticsFilters());
    }

    protected function getType(): string
    {
        return 'line';
    }
}
