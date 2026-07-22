<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use App\Support\StoreTimezone;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AnalyticsOverviewStats extends StatsOverviewWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    public const SCOPE_STORE = 'store';

    public const SCOPE_CUSTOMERS = 'customers';

    public const SCOPE_SALES = 'sales';

    protected static bool $isLazy = false;

    protected static ?int $sort = 10;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected ?string $heading = 'Ringkasan kinerja';

    public string $scope = self::SCOPE_STORE;

    public function getSectionContentComponent(): Component
    {
        /** @var Section $section */
        $section = parent::getSectionContentComponent();

        return $this->hasCenteredSummaryScope()
            ? $section->contained()
            : $section;
    }

    public function getHeading(): ?string
    {
        return __('merchant.analytics.stats.headings.'.$this->scope);
    }

    protected function getDescription(): ?string
    {
        return __('merchant.analytics.stats.description', [
            'period' => $this->analyticsPeriod()->label(),
            'timezone' => StoreTimezone::abbreviation($this->analyticsPeriod()->timezone),
        ]);
    }

    protected function getStats(): array
    {
        $summary = app(MerchantAnalyticsQueryService::class)->summary(
            $this->analyticsStoreId(),
            $this->analyticsPeriod(),
        );
        $current = $summary['current'];
        $previous = $summary['previous'];

        $stats = [
            'net_sales' => $this->stat('net_sales', __('merchant.analytics.metrics.net_sales'), $this->formatCurrency((int) $current['net_sales']), $current, $previous),
            'paid_orders' => $this->stat('paid_orders', __('merchant.analytics.metrics.paid_orders'), $this->formatInteger((int) $current['paid_orders']), $current, $previous),
            'average_order_value' => $this->stat('average_order_value', __('merchant.analytics.metrics.average_order_value'), $this->formatCurrency((int) $current['average_order_value']), $current, $previous),
            'items_sold' => $this->stat('items_sold', __('merchant.analytics.metrics.items_sold'), $this->formatInteger((int) $current['items_sold']), $current, $previous),
            'new_customers' => $this->stat('new_customers', __('merchant.analytics.metrics.new_customers'), $this->formatInteger((int) $current['new_customers']), $current, $previous),
            'returning_customers' => $this->stat('returning_customers', __('merchant.analytics.metrics.returning_customers'), $this->formatInteger((int) $current['returning_customers']), $current, $previous),
            'refunds' => $this->stat('refunds', __('merchant.analytics.metrics.refunds'), $this->formatCurrency((int) $current['refunds']), $current, $previous, true),
            'payment_success_rate' => $this->stat(
                'payment_success_rate',
                __('merchant.analytics.metrics.payment_success_rate'),
                $current['payment_success_rate'] === null ? '—' : number_format((float) $current['payment_success_rate'], 1, ',', '.').'%',
                $current,
                $previous,
            ),
        ];

        return match ($this->scope) {
            self::SCOPE_CUSTOMERS => $this->centeredStats($stats['new_customers'], $stats['returning_customers']),
            self::SCOPE_SALES => $this->centeredStats($stats['net_sales'], $stats['average_order_value']),
            default => [$stats['paid_orders'], $stats['items_sold'], $stats['payment_success_rate'], $stats['refunds']],
        };
    }

    protected function getColumns(): int|array|null
    {
        return $this->hasCenteredSummaryScope()
            ? ['@xl' => 4, '!@lg' => 2]
            : parent::getColumns();
    }

    /**
     * @param  array<string, int|float|null>  $current
     * @param  array<string, int|float|null>|null  $previous
     */
    private function stat(string $key, string $label, string $value, array $current, ?array $previous, bool $lowerIsBetter = false): Stat
    {
        $currentValue = $current[$key] ?? null;
        $previousValue = $previous[$key] ?? null;

        return Stat::make($label, $value)
            ->extraAttributes(['class' => 'text-left'])
            ->description($this->comparisonDescription($currentValue, $previousValue))
            ->descriptionIcon($previousValue === null
                ? null
                : ((float) $currentValue < (float) $previousValue
                    ? 'heroicon-m-arrow-trending-down'
                    : 'heroicon-m-arrow-trending-up'))
            ->color($this->comparisonColor($currentValue, $previousValue, $lowerIsBetter));
    }

    /** @return list<Stat> */
    private function centeredStats(Stat $first, Stat $second): array
    {
        return [
            $first->columnStart(['@xl' => 2]),
            $second->columnStart(['@xl' => 3]),
        ];
    }

    private function hasCenteredSummaryScope(): bool
    {
        return in_array($this->scope, [self::SCOPE_CUSTOMERS, self::SCOPE_SALES], true);
    }
}
