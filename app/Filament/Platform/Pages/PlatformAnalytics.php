<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Widgets\Analytics\ActiveSubscriberTrendChart;
use App\Filament\Platform\Widgets\Analytics\AnalyticsDefinitionsWidget;
use App\Filament\Platform\Widgets\Analytics\FunnelSummaryWidget;
use App\Filament\Platform\Widgets\Analytics\ChurnTrendChart;
use App\Filament\Platform\Widgets\Analytics\FirstOrderTrendChart;
use App\Filament\Platform\Widgets\Analytics\OverdueBlockedBillingTrendChart;
use App\Filament\Platform\Widgets\Analytics\PlatformAnalyticsOverviewStats;
use App\Filament\Platform\Widgets\Analytics\PublishTrendChart;
use App\Filament\Platform\Widgets\Analytics\RecentBillingTable;
use App\Filament\Platform\Widgets\Analytics\RecentStoresTable;
use App\Filament\Platform\Widgets\Analytics\RetentionSummaryWidget;
use App\Filament\Platform\Widgets\Analytics\RevenueTrendChart;
use App\Filament\Platform\Widgets\Analytics\StoreCreationTrendChart;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;

class PlatformAnalytics extends BasePlatformAnalyticsDashboard
{
    protected static string $routePath = 'analytics';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationLabel = 'Platform analytics';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Platform analytics';

    public function getSubheading(): ?string
    {
        return 'Review platform growth, revenue, activation, retention, and recent trends.';
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return [
            PlatformAnalyticsOverviewStats::class,
            StoreCreationTrendChart::class,
            PublishTrendChart::class,
            FirstOrderTrendChart::class,
            FunnelSummaryWidget::class,
            RevenueTrendChart::class,
            ActiveSubscriberTrendChart::class,
            OverdueBlockedBillingTrendChart::class,
            ChurnTrendChart::class,
            RetentionSummaryWidget::class,
            RecentStoresTable::class,
            RecentBillingTable::class,
            AnalyticsDefinitionsWidget::make(['context' => 'overview']),
        ];
    }
}
