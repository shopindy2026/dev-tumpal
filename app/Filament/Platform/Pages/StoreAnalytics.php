<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Widgets\Analytics\AnalyticsDefinitionsWidget;
use App\Filament\Platform\Widgets\Analytics\FirstOrderTrendChart;
use App\Filament\Platform\Widgets\Analytics\FunnelSummaryWidget;
use App\Filament\Platform\Widgets\Analytics\PublishTrendChart;
use App\Filament\Platform\Widgets\Analytics\RecentStoresTable;
use App\Filament\Platform\Widgets\Analytics\StoreAnalyticsOverviewStats;
use App\Filament\Platform\Widgets\Analytics\StoreCreationTrendChart;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;

class StoreAnalytics extends BasePlatformAnalyticsDashboard
{
    protected static string $routePath = 'analytics/stores';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'Store analytics';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Store analytics';

    public function getSubheading(): ?string
    {
        return 'Review store creation, activation, publish, and first-order trends.';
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
            StoreAnalyticsOverviewStats::class,
            StoreCreationTrendChart::class,
            PublishTrendChart::class,
            FirstOrderTrendChart::class,
            FunnelSummaryWidget::class,
            RecentStoresTable::class,
            AnalyticsDefinitionsWidget::make(['context' => 'stores']),
        ];
    }
}
