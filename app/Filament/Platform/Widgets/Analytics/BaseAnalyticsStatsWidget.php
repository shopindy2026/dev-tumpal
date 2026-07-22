<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Filament\Platform\Widgets\Analytics\Concerns\InteractsWithPlatformAnalyticsFilters;
use Filament\Widgets\StatsOverviewWidget;

abstract class BaseAnalyticsStatsWidget extends StatsOverviewWidget
{
    use InteractsWithPlatformAnalyticsFilters;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int | string | array $columnSpan = 'full';
}
