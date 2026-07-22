<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

class AnalyticsOrderVolumeChart extends ChartWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '310px';

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.analytics-order-volume-chart';

    /** @var array{current:array<string,int|float|null>,previous:?array<string,int|float|null>} */
    public array $analyticsSummary = [];

    public function getHeading(): ?string
    {
        return __('merchant.analytics.store_sections.orders.heading');
    }

    public function getDescription(): ?string
    {
        return __('merchant.analytics.store_sections.orders.description');
    }

    /**
     * @return list<array{label:string,value:string,comparison:?string,color:string}>
     */
    public function getOrderStats(): array
    {
        $summary = $this->analyticsSummary !== []
            ? $this->analyticsSummary
            : app(MerchantAnalyticsQueryService::class)->storeSummary($this->analyticsStoreId(), $this->analyticsPeriod());

        return collect(['successful_payments', 'total_orders'])
            ->map(function (string $key) use ($summary): array {
                $current = (int) ($summary['current'][$key] ?? 0);
                $previous = $summary['previous'][$key] ?? null;

                return [
                    'label' => __('merchant.analytics.metrics.'.$key),
                    'value' => $this->formatInteger($current),
                    'comparison' => $summary['previous'] === null
                        ? null
                        : $this->comparison($current, is_numeric($previous) ? (int) $previous : null),
                    'color' => $this->comparisonColor($current, is_numeric($previous) ? (int) $previous : null),
                ];
            })
            ->all();
    }

    protected function getData(): array
    {
        return app(MerchantAnalyticsQueryService::class)->orderVolumeTrend(
            $this->analyticsStoreId(),
            $this->analyticsPeriod(),
        );
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                    tooltip: {
                        callbacks: {
                            title: (items) => items.length
                                ? (items[0].chart.data.fullLabels?.[items[0].dataIndex] ?? items[0].label)
                                : ''
                        }
                    }
                },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 } },
                    x: { grid: { display: false } }
                },
                elements: {
                    line: { tension: 0.25, borderWidth: 2 },
                    point: { radius: 2, hoverRadius: 4 }
                }
            }
        JS);
    }

    private function comparison(int $current, ?int $previous): ?string
    {
        if ($previous === null) {
            return null;
        }

        if ($previous === 0) {
            return $current === 0 ? '0%' : __('merchant.analytics.comparison.new_activity_short');
        }

        $change = (($current - $previous) / abs($previous)) * 100;

        return __('merchant.analytics.comparison.compact_value', [
            'value' => number_format(abs($change), 1, ',', '.'),
            'direction' => $change >= 0
                ? __('merchant.analytics.comparison.up')
                : __('merchant.analytics.comparison.down'),
        ]);
    }
}
