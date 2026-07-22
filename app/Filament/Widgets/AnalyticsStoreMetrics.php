<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Filament\Widgets\Widget;

class AnalyticsStoreMetrics extends Widget
{
    use InteractsWithMerchantAnalytics;

    public const SCOPE_SUMMARY = 'summary';

    public const SCOPE_SALES_VALUE = 'sales_value';

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.analytics-store-metrics';

    public string $scope = self::SCOPE_SUMMARY;

    /** @var array{current:array<string,int|float|null>,previous:?array<string,int|float|null>} */
    public array $analyticsSummary = [];

    protected function getViewData(): array
    {
        $summary = $this->analyticsSummary !== []
            ? $this->analyticsSummary
            : app(MerchantAnalyticsQueryService::class)->storeSummary($this->analyticsStoreId(), $this->analyticsPeriod());

        return [
            'heading' => __('merchant.analytics.store_sections.'.$this->scope.'.heading'),
            'description' => __('merchant.analytics.store_sections.'.$this->scope.'.description'),
            'metrics' => $this->metrics($summary['current'], $summary['previous']),
            'scope' => $this->scope,
        ];
    }

    /**
     * @param  array<string, int|float|null>  $current
     * @param  array<string, int|float|null>|null  $previous
     * @return list<array{label:string,value:string,comparison:?string,color:string}>
     */
    private function metrics(array $current, ?array $previous): array
    {
        $definitions = $this->scope === self::SCOPE_SALES_VALUE
            ? [
                ['net_sales', 'money', false],
                ['order_value', 'money', false],
                ['gross_profit', 'money', false],
            ]
            : [
                ['successful_payments', 'integer', false],
                ['net_sales', 'money', false],
                ['gross_profit', 'money', false],
                ['total_expenses', 'money', true],
                ['visitors', 'integer', false],
                ['purchase_rate', 'percent', false],
            ];

        return array_map(function (array $definition) use ($current, $previous): array {
            [$key, $format, $lowerIsBetter] = $definition;
            $value = $current[$key] ?? null;
            $previousValue = $previous[$key] ?? null;
            $comparison = $this->compactComparison($value, $previousValue, $previous !== null, $lowerIsBetter);

            return [
                'label' => __('merchant.analytics.metrics.'.$key),
                'value' => $this->formatMetric($value, $format),
                'comparison' => $value === null
                    ? __('merchant.analytics.comparison.unavailable_short')
                    : $comparison['text'],
                'color' => $value === null ? 'gray' : $comparison['color'],
            ];
        }, $definitions);
    }

    private function formatMetric(int|float|null $value, string $format): string
    {
        if ($value === null) {
            return '—';
        }

        return match ($format) {
            'money' => $this->formatCurrency((int) $value),
            'percent' => number_format((float) $value, 1, ',', '.').'%',
            default => $this->formatInteger((int) $value),
        };
    }

    /**
     * @return array{text:?string,color:string}
     */
    private function compactComparison(
        int|float|null $current,
        int|float|null $previous,
        bool $comparisonEnabled,
        bool $lowerIsBetter,
    ): array {
        if (! $comparisonEnabled || $current === null || $previous === null) {
            return ['text' => null, 'color' => 'gray'];
        }

        if ((float) $previous === 0.0) {
            return (float) $current === 0.0
                ? ['text' => '0%', 'color' => 'gray']
                : ['text' => __('merchant.analytics.comparison.new_activity_short'), 'color' => 'gray'];
        }

        $change = (((float) $current - (float) $previous) / abs((float) $previous)) * 100;
        $increased = $change > 0;
        $favorable = $lowerIsBetter ? ! $increased : $increased;

        return [
            'text' => __('merchant.analytics.comparison.compact_value', [
                'value' => number_format(abs($change), 1, ',', '.'),
                'direction' => $increased
                    ? __('merchant.analytics.comparison.up')
                    : __('merchant.analytics.comparison.down'),
            ]),
            'color' => $change === 0.0 ? 'gray' : ($favorable ? 'success' : 'danger'),
        ];
    }
}
