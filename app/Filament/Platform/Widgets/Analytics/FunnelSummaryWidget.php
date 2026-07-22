<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformGrowthAnalyticsService;

class FunnelSummaryWidget extends BaseAnalyticsChartWidget
{
    protected static ?int $sort = 39;

    protected int | string | array $columnSpan = 'full';

    protected ?string $heading = 'Activation funnel';

    protected string $color = 'warning';

    public function getDescription(): ?string
    {
        return 'Stores created, published, first-product, and first-order counts • Reporting window: '.$this->analyticsRangeLabel();
    }

    protected function getData(): array
    {
        return app(PlatformGrowthAnalyticsService::class)->funnelSummary($this->analyticsFilters());
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
