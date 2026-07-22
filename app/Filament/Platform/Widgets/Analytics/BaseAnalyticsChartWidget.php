<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Filament\Platform\Widgets\Analytics\Concerns\InteractsWithPlatformAnalyticsFilters;
use Filament\Widgets\ChartWidget;

abstract class BaseAnalyticsChartWidget extends ChartWidget
{
    use InteractsWithPlatformAnalyticsFilters;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int | string | array $columnSpan = [
        'md' => 2,
        'xl' => 2,
    ];
}
