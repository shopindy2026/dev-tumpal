<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use App\Support\StoreTimezone;
use Filament\Widgets\ChartWidget;

class AnalyticsSalesTrendChart extends ChartWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 20;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '320px';

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Tren penjualan';

    public function getHeading(): ?string
    {
        return __('merchant.analytics.charts.sales_heading');
    }

    public function getDescription(): ?string
    {
        return __('merchant.analytics.charts.sales_description', [
            'period' => $this->analyticsPeriod()->label(),
            'timezone' => StoreTimezone::abbreviation($this->analyticsPeriod()->timezone),
        ]);
    }

    protected function getData(): array
    {
        return app(MerchantAnalyticsQueryService::class)->salesTrend(
            $this->analyticsStoreId(),
            $this->analyticsPeriod(),
        );
    }

    protected function getType(): string
    {
        return 'line';
    }
}
