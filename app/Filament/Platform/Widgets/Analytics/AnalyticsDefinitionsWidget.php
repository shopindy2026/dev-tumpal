<?php

namespace App\Filament\Platform\Widgets\Analytics;

class AnalyticsDefinitionsWidget extends BaseAnalyticsInfoWidget
{
    protected static ?int $sort = 90;

    protected string $view = 'filament.platform.widgets.analytics.analytics-definitions-widget';

    public string $context = 'overview';

    protected function getViewData(): array
    {
        return [
            'note' => $this->definitions($this->context),
            'rangeLabel' => $this->analyticsRangeLabel(),
        ];
    }
}
