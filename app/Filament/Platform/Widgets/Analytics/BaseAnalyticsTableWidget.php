<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Filament\Platform\Widgets\Analytics\Concerns\InteractsWithPlatformAnalyticsFilters;
use Filament\Widgets\TableWidget;

abstract class BaseAnalyticsTableWidget extends TableWidget
{
    use InteractsWithPlatformAnalyticsFilters;

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';
}
