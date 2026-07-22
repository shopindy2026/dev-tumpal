<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Filament\Platform\Widgets\Analytics\Concerns\InteractsWithPlatformAnalyticsFilters;
use Filament\Widgets\Widget;

abstract class BaseAnalyticsInfoWidget extends Widget
{
    use InteractsWithPlatformAnalyticsFilters;

    protected static bool $isLazy = false;

    protected int | string | array $columnSpan = 'full';
}
