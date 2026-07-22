<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformRetentionAnalyticsService;

class ChurnTrendChart extends BaseAnalyticsChartWidget
{
    protected static ?int $sort = 50;

    protected ?string $heading = 'Churn trend';

    protected string $color = 'danger';

    public function getDescription(): ?string
    {
        return 'Stores entering checkout-blocked billing state • Reporting window: '.$this->analyticsRangeLabel().' • Grain: '.$this->analyticsGrain();
    }

    protected function getData(): array
    {
        return app(PlatformRetentionAnalyticsService::class)->churnTrend($this->analyticsFilters());
    }

    protected function getType(): string
    {
        return 'line';
    }
}
