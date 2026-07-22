<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Collection;

class AnalyticsCustomerGeography extends ChartWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '340px';

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.analytics-customer-geography';

    protected ?Collection $cachedRows = null;

    public string $geographyLevel = 'province';

    public function getHeading(): ?string
    {
        return __('merchant.analytics.geography.heading');
    }

    public function getDescription(): ?string
    {
        return __('merchant.analytics.geography.description');
    }

    public function updatedGeographyLevel(): void
    {
        $this->geographyLevel = $this->normalizedLevel();
        $this->cachedData = null;
        $this->cachedRows = null;
        $this->updateChartData();
    }

    /**
     * @return Collection<int, array{rank:int,location:string,total_customers:int,successful_payments:int,net_sales:int,customer_percentage:float,is_unknown:bool}>
     */
    public function getGeographyRows(): Collection
    {
        return $this->cachedRows ??= app(MerchantAnalyticsQueryService::class)->customerGeographyRows(
            $this->analyticsStoreId(),
            $this->analyticsPeriod(),
            $this->normalizedLevel(),
        );
    }

    /** @return list<array{label:string,value:string}> */
    public function getSummaryStats(): array
    {
        $rows = $this->getGeographyRows();
        $topLocation = $rows->first();

        return [
            [
                'label' => __('merchant.analytics.geography.stats.top_location'),
                'value' => $topLocation['location'] ?? '—',
            ],
            [
                'label' => __('merchant.analytics.geography.stats.regions'),
                'value' => $this->formatInteger($rows->where('is_unknown', false)->count()),
            ],
            [
                'label' => __('merchant.analytics.geography.stats.paying_customers'),
                'value' => $this->formatInteger((int) $rows->sum('total_customers')),
            ],
            [
                'label' => __('merchant.analytics.geography.stats.unknown_customers'),
                'value' => $this->formatInteger((int) $rows->where('is_unknown', true)->sum('total_customers')),
            ],
        ];
    }

    protected function getData(): array
    {
        $rows = $this->getGeographyRows()->take(10);

        return [
            'labels' => $rows->pluck('location')->all(),
            'datasets' => [[
                'label' => __('merchant.analytics.geography.columns.total_customers'),
                'data' => $rows->pluck('total_customers')->all(),
                'backgroundColor' => '#6366f1',
                'borderColor' => '#4f46e5',
                'borderWidth' => 1,
                'borderRadius' => 5,
            ]],
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                indexAxis: 'y',
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: { callbacks: { label: (item) => new Intl.NumberFormat('id-ID').format(item.raw) } }
                },
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 } },
                    y: { grid: { display: false } }
                }
            }
        JS);
    }

    private function normalizedLevel(): string
    {
        return in_array($this->geographyLevel, ['province', 'city'], true)
            ? $this->geographyLevel
            : 'province';
    }
}
