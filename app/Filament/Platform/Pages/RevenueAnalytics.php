<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Widgets\Analytics\ActiveSubscriberTrendChart;
use App\Filament\Platform\Widgets\Analytics\AnalyticsDefinitionsWidget;
use App\Filament\Platform\Widgets\Analytics\ChurnTrendChart;
use App\Filament\Platform\Widgets\Analytics\OverdueBlockedBillingTrendChart;
use App\Filament\Platform\Widgets\Analytics\RecentBillingTable;
use App\Filament\Platform\Widgets\Analytics\RetentionSummaryWidget;
use App\Filament\Platform\Widgets\Analytics\RevenueAnalyticsOverviewStats;
use App\Filament\Platform\Widgets\Analytics\RevenueTrendChart;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;

class RevenueAnalytics extends BasePlatformAnalyticsDashboard
{
    protected static string $routePath = 'analytics/revenue';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationLabel = 'Revenue analytics';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Revenue analytics';

    public function getSubheading(): ?string
    {
        return 'Review subscription revenue, retention, churn, and billing trends.';
    }

    protected function filtersSectionHeading(): string
    {
        return 'Filters';
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return [
            RevenueAnalyticsOverviewStats::class,
            RevenueTrendChart::class,
            ActiveSubscriberTrendChart::class,
            OverdueBlockedBillingTrendChart::class,
            ChurnTrendChart::class,
            RetentionSummaryWidget::class,
            RecentBillingTable::class,
            AnalyticsDefinitionsWidget::make(['context' => 'revenue']),
        ];
    }
}
