<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Services\Platform\Analytics\PlatformRetentionAnalyticsService;

class RetentionSummaryWidget extends BaseAnalyticsInfoWidget
{
    protected static ?int $sort = 51;

    protected string $view = 'filament.platform.widgets.analytics.retention-summary-widget';

    protected int | string | array $columnSpan = 'full';

    protected function getViewData(): array
    {
        return [
            'summary' => app(PlatformRetentionAnalyticsService::class)->retentionSummary($this->analyticsFilters()),
            'rangeLabel' => $this->analyticsRangeLabel(),
        ];
    }
}
