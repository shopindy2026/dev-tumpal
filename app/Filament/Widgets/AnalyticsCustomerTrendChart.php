<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use App\Support\StoreTimezone;
use Filament\Widgets\ChartWidget;

class AnalyticsCustomerTrendChart extends ChartWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 30;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '320px';

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Pelanggan baru dan kembali';

    public function getHeading(): ?string
    {
        return __('merchant.analytics.charts.customer_heading');
    }

    public function getDescription(): ?string
    {
        return __('merchant.analytics.charts.customer_description', [
            'period' => $this->analyticsPeriod()->label(),
            'timezone' => StoreTimezone::abbreviation($this->analyticsPeriod()->timezone),
        ]);
    }

    protected function getData(): array
    {
        return app(MerchantAnalyticsQueryService::class)->customerTrend(
            $this->analyticsStoreId(),
            $this->analyticsPeriod(),
        );
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
