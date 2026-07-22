<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformGrowthAnalyticsService;

class StoreCreationTrendChart extends BaseAnalyticsChartWidget
{
    protected static ?int $sort = 30;

    protected ?string $heading = 'Store creation trend';

    protected string $color = 'gray';

    public function getDescription(): ?string
    {
        return 'Store records created in the selected reporting window • Reporting window: '.$this->analyticsRangeLabel().' • Grain: '.$this->analyticsGrain();
    }

    protected function getData(): array
    {
        return app(PlatformGrowthAnalyticsService::class)->storeCreationTrend($this->analyticsFilters());
    }

    protected function getType(): string
    {
        return 'line';
    }
}
