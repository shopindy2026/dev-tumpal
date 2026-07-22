<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;

class AnalyticsTrafficChart extends ChartWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '310px';

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.analytics-metrics-chart';

    public function getHeading(): ?string
    {
        return __('merchant.analytics.store_sections.traffic.heading');
    }

    public function getDescription(): ?string
    {
        return __('merchant.analytics.store_sections.traffic.description');
    }

    /** @return list<array{label:string,value:string,comparison:?string,color:string}> */
    public function getMetricStats(): array
    {
        $summary = app(MerchantAnalyticsQueryService::class)->trafficSummary($this->analyticsStoreId(), $this->analyticsPeriod());

        return collect(['visitors', 'product_views', 'add_to_cart', 'checkout_started', 'checkout_completed'])
            ->map(function (string $key) use ($summary): array {
                $current = $summary['current'][$key] ?? null;
                $previous = $summary['previous'][$key] ?? null;
                $comparison = $this->compactComparison($current, $previous, $summary['previous'] !== null);

                return [
                    'label' => __('merchant.analytics.metrics.'.$key),
                    'value' => $current === null ? '—' : $this->formatInteger((int) $current),
                    'comparison' => $current === null ? __('merchant.analytics.comparison.unavailable_short') : $comparison['text'],
                    'color' => $current === null ? 'gray' : $comparison['color'],
                ];
            })->all();
    }

    protected function getData(): array
    {
        return app(MerchantAnalyticsQueryService::class)->trafficTrend($this->analyticsStoreId(), $this->analyticsPeriod());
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
                        label: (item) => `${item.dataset.label}: ${item.raw === null ? __UNAVAILABLE__ : new Intl.NumberFormat('id-ID').format(item.raw)}`
                    } }
                },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } }, x: { grid: { display: false } } },
                elements: { line: { tension: 0.25, borderWidth: 2, spanGaps: false }, point: { radius: 2, hoverRadius: 4 } }
            }
        JS));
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
