<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantDashboard;
use App\Services\MerchantDashboardQueryService;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MerchantDashboardStats extends StatsOverviewWidget
{
    use InteractsWithMerchantDashboard;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected int|string|array $columnSpan = 'full';

    protected function getStats(): array
    {
        $summary = app(MerchantDashboardQueryService::class)->summary($this->dashboardStore());
        $current = $summary['current'];
        $previous = $summary['previous'];

        return [
            $this->metric(
                __('merchant.dashboard.metrics.net_sales'),
                $this->formatDashboardCurrency((int) $current['net_sales']),
                $current['net_sales'],
                $previous['net_sales'] ?? null,
                Heroicon::OutlinedPresentationChartLine,
            ),
            $this->metric(
                __('merchant.dashboard.metrics.orders'),
                number_format((int) $current['total_orders'], 0, ',', '.'),
                $current['total_orders'],
                $previous['total_orders'] ?? null,
                Heroicon::OutlinedShoppingBag,
            ),
            $this->metric(
                __('merchant.dashboard.metrics.visitors'),
                $current['visitors'] === null ? '—' : number_format((int) $current['visitors'], 0, ',', '.'),
                $current['visitors'],
                $previous['visitors'] ?? null,
                Heroicon::OutlinedUsers,
            ),
            $this->metric(
                __('merchant.dashboard.metrics.conversion'),
                $current['purchase_rate'] === null ? '—' : number_format((float) $current['purchase_rate'], 1, ',', '.').'%',
                $current['purchase_rate'],
                $previous['purchase_rate'] ?? null,
                Heroicon::OutlinedCursorArrowRays,
            ),
            Stat::make(
                __('merchant.dashboard.metrics.available_balance'),
                $this->formatDashboardCurrency($summary['available_balance']),
            )
                ->description(__('merchant.dashboard.metrics.available_balance_description'))
                ->descriptionColor('gray')
                ->icon(Heroicon::OutlinedWallet)
                ->color('primary'),
        ];
    }

    public function getColumns(): int|array|null
    {
        return [
            'default' => 2,
            '@md' => 5,
            '!@md' => 5,
        ];
    }

    private function metric(
        string $label,
        string $formattedValue,
        int|float|null $current,
        int|float|null $previous,
        Heroicon $icon,
    ): Stat {
        if ($current === null) {
            return Stat::make($label, $formattedValue)
                ->description(__('merchant.analytics.comparison.unavailable_short'))
                ->descriptionColor('gray')
                ->icon($icon)
                ->color('primary');
        }

        if ($previous === null || (float) $previous === 0.0) {
            return Stat::make($label, $formattedValue)
                ->description((float) $current === 0.0 ? '0%' : __('merchant.analytics.comparison.new_activity_short'))
                ->descriptionColor('gray')
                ->icon($icon)
                ->color('primary');
        }

        $change = (((float) $current - (float) $previous) / abs((float) $previous)) * 100;

        return Stat::make($label, $formattedValue)
            ->description(number_format(abs($change), 1, ',', '.').'%')
            ->descriptionIcon($change >= 0 ? Heroicon::ArrowTrendingUp : Heroicon::ArrowTrendingDown)
            ->descriptionColor($change >= 0 ? 'success' : 'danger')
            ->icon($icon)
            ->color('primary');
    }
}
