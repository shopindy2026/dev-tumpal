<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

class AnalyticsSalesValueChart extends ChartWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '310px';

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.analytics-metrics-chart';

    /** @var array{current:array<string,int|float|null>,previous:?array<string,int|float|null>} */
    public array $analyticsSummary = [];

    public function getHeading(): ?string
    {
        return __('merchant.analytics.store_sections.sales_value.heading');
    }

    public function getDescription(): ?string
    {
        return __('merchant.analytics.store_sections.sales_value.description');
    }

    /** @return list<array{label:string,value:string,comparison:?string,color:string}> */
    public function getMetricStats(): array
    {
        $summary = $this->analyticsSummary !== []
            ? $this->analyticsSummary
            : app(MerchantAnalyticsQueryService::class)->storeSummary($this->analyticsStoreId(), $this->analyticsPeriod());

        return collect(['net_sales', 'order_value', 'gross_profit'])->map(function (string $key) use ($summary): array {
            $current = $summary['current'][$key] ?? null;
            $previous = $summary['previous'][$key] ?? null;

            return $this->metricStat($key, $current, $previous, $summary['previous'] !== null, true);
        })->all();
    }

    protected function getData(): array
    {
        return app(MerchantAnalyticsQueryService::class)->salesValueTrend($this->analyticsStoreId(), $this->analyticsPeriod());
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): RawJs
    {
        $encodedUnavailable = json_encode(
            __('merchant.analytics.comparison.unavailable_short'),
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
        $unavailable = "'".substr($encodedUnavailable, 1, -1)."'";

        return RawJs::make(str_replace('__UNAVAILABLE__', $unavailable, <<<'JS'
            {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8 } },
                    tooltip: { callbacks: {
                        title: (items) => items.length ? (items[0].chart.data.fullLabels?.[items[0].dataIndex] ?? items[0].label) : '',
                        label: (item) => `${item.dataset.label}: ${item.raw === null ? __UNAVAILABLE__ : new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(item.raw)}`
                    } }
                },
                scales: {
                    y: { beginAtZero: true, ticks: { callback: (value) => new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 }).format(value) } },
                    x: { grid: { display: false } }
                },
                elements: { line: { tension: 0.25, borderWidth: 2, spanGaps: false }, point: { radius: 2, hoverRadius: 4 } }
            }
        JS));
    }

    private function metricStat(string $key, int|float|null $current, int|float|null $previous, bool $compare, bool $money): array
    {
        $comparison = $this->compactComparison($current, $previous, $compare);

        return [
            'label' => __('merchant.analytics.metrics.'.$key),
            'value' => $current === null ? '—' : ($money ? $this->formatCurrency((int) $current) : $this->formatInteger((int) $current)),
            'comparison' => $current === null ? __('merchant.analytics.comparison.unavailable_short') : $comparison['text'],
            'color' => $current === null ? 'gray' : $comparison['color'],
        ];
    }

    /** @return array{text:?string,color:string} */
    private function compactComparison(int|float|null $current, int|float|null $previous, bool $enabled): array
    {
        if (! $enabled || $current === null || $previous === null) {
            return ['text' => null, 'color' => 'gray'];
        }
        if ((float) $previous === 0.0) {
            return (float) $current === 0.0 ? ['text' => '0%', 'color' => 'gray'] : ['text' => __('merchant.analytics.comparison.new_activity_short'), 'color' => 'gray'];
        }
        $change = (((float) $current - (float) $previous) / abs((float) $previous)) * 100;

        return [
            'text' => __('merchant.analytics.comparison.compact_value', ['value' => number_format(abs($change), 1, ',', '.'), 'direction' => $change >= 0 ? __('merchant.analytics.comparison.up') : __('merchant.analytics.comparison.down')]),
            'color' => $change === 0.0 ? 'gray' : ($change > 0 ? 'success' : 'danger'),
        ];
    }
}
