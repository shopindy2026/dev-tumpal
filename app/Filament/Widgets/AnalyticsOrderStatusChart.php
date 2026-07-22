<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Filament\Widgets\ChartWidget;

class AnalyticsOrderStatusChart extends ChartWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 21;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '320px';

    protected int|string|array $columnSpan = [
        'md' => 2,
        'xl' => 2,
    ];

    protected ?string $heading = 'Status pembayaran pesanan';

    public function getHeading(): ?string
    {
        return __('merchant.analytics.charts.order_status_heading');
    }

    public function getDescription(): ?string
    {
        return __('merchant.analytics.charts.order_status_description');
    }

    protected function getData(): array
    {
        return app(MerchantAnalyticsQueryService::class)->orderPaymentStatus(
            $this->analyticsStoreId(),
            $this->analyticsPeriod(),
        );
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
