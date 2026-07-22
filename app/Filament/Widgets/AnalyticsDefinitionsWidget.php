<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Support\StoreTimezone;
use Filament\Widgets\Widget;

class AnalyticsDefinitionsWidget extends Widget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 90;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.analytics-definitions-widget';

    protected function getViewData(): array
    {
        return [
            'period' => $this->analyticsPeriod()->label(),
            'timezone' => StoreTimezone::abbreviation($this->analyticsPeriod()->timezone),
            'definitions' => trans('merchant.analytics.definitions.items'),
        ];
    }
}
