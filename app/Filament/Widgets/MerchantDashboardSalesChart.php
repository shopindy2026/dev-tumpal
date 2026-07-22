<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantDashboard;
use App\Services\Merchant\Analytics\MerchantAnalyticsPeriod;
use App\Services\MerchantDashboardQueryService;
use App\Support\StoreTimezone;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

class MerchantDashboardSalesChart extends ChartWidget
{
    use InteractsWithMerchantDashboard;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '300px';

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.merchant-dashboard-sales-chart';

    public ?string $customStartDate = null;

    public ?string $customEndDate = null;

    public function mount(): void
    {
        $this->filter = MerchantAnalyticsPeriod::PRESET_LAST_30_DAYS;

        parent::mount();
    }

    public function getHeading(): ?string
    {
        return __('merchant.dashboard.sales.heading');
    }

    public function getDescription(): ?string
    {
        $store = $this->dashboardStore();
        $period = $this->selectedPeriod();

        return __('merchant.dashboard.sales.description', [
            'period' => $period->label(),
            'timezone' => StoreTimezone::abbreviation($period->timezone),
        ]);
    }

    protected function getData(): array
    {
        return app(MerchantDashboardQueryService::class)->salesTrend(
            $this->dashboardStore(),
            $this->selectedPeriod(),
        );
    }

    /** @return array<string, string> */
    public function periodOptions(): array
    {
        return [
            MerchantAnalyticsPeriod::PRESET_LAST_7_DAYS => __('merchant.analytics.presets.last_7_days'),
            MerchantAnalyticsPeriod::PRESET_LAST_30_DAYS => __('merchant.analytics.presets.last_30_days'),
            MerchantAnalyticsPeriod::PRESET_CUSTOM => __('merchant.analytics.presets.custom'),
        ];
    }

    public function updatedFilter(?string $value): void
    {
        if (! array_key_exists((string) $value, $this->periodOptions())) {
            $this->filter = MerchantAnalyticsPeriod::PRESET_LAST_30_DAYS;
        }

        if ($this->filter === MerchantAnalyticsPeriod::PRESET_CUSTOM
            && ($this->customStartDate === null || $this->customEndDate === null)) {
            $today = CarbonImmutable::now($this->dashboardStore()->reportingTimezone())->startOfDay();
            $this->customStartDate = $today->subDays(29)->toDateString();
            $this->customEndDate = $today->toDateString();
        }

        $this->cachedData = null;
    }

    public function updatedCustomStartDate(): void
    {
        $this->cachedData = null;
    }

    public function updatedCustomEndDate(): void
    {
        $this->cachedData = null;
    }

    public function maximumCustomDate(): string
    {
        return CarbonImmutable::now($this->dashboardStore()->reportingTimezone())->toDateString();
    }

    protected function getOptions(): array
    {
        return [
            'responsive' => true,
            'maintainAspectRatio' => false,
            'plugins' => [
                'legend' => [
                    'display' => true,
                    'position' => 'bottom',
                    'labels' => [
                        'usePointStyle' => true,
                        'boxWidth' => 8,
                    ],
                ],
            ],
            'scales' => [
                'x' => [
                    'grid' => ['display' => false],
                ],
                'y' => [
                    'beginAtZero' => true,
                    'grid' => ['color' => 'rgba(148, 163, 184, 0.15)'],
                ],
            ],
            'elements' => [
                'line' => [
                    'borderWidth' => 2,
                    'tension' => 0.28,
                ],
                'point' => [
                    'radius' => 1.5,
                    'hoverRadius' => 4,
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    private function selectedPeriod(): MerchantAnalyticsPeriod
    {
        return app(MerchantDashboardQueryService::class)->period($this->dashboardStore(), [
            'preset' => $this->filter,
            'start_date' => $this->customStartDate,
            'end_date' => $this->customEndDate,
            'comparison' => MerchantAnalyticsPeriod::COMPARE_PREVIOUS,
        ]);
    }
}
