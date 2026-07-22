<?php

namespace App\Filament\Widgets\Concerns;

use App\Models\Store;
use App\Services\Merchant\Analytics\MerchantAnalyticsPeriod;
use App\Services\MerchantAccessService;
use App\Support\AdminStoreResolver;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

trait InteractsWithMerchantAnalytics
{
    use InteractsWithPageFilters;

    private ?MerchantAnalyticsPeriod $resolvedAnalyticsPeriod = null;

    private ?Store $resolvedAnalyticsStore = null;

    protected function analyticsPeriod(): MerchantAnalyticsPeriod
    {
        return $this->resolvedAnalyticsPeriod ??= MerchantAnalyticsPeriod::fromFilters(
            $this->pageFilters,
            timezone: $this->analyticsStore()->reportingTimezone(),
        );
    }

    protected function analyticsStoreId(): int
    {
        return $this->analyticsStore()->id;
    }

    protected function analyticsStore(): Store
    {
        if ($this->resolvedAnalyticsStore instanceof Store) {
            return $this->resolvedAnalyticsStore;
        }

        abort_unless(
            app(MerchantAccessService::class)->currentUserCanAccessModule(MerchantAccessService::MODULE_FINANCE),
            404,
        );

        $store = app(AdminStoreResolver::class)->resolve(auth()->user());
        abort_unless($store instanceof Store, 404);

        return $this->resolvedAnalyticsStore = $store;
    }

    protected function formatCurrency(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    protected function formatInteger(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    protected function comparisonDescription(int|float|null $current, int|float|null $previous): string
    {
        if ($previous === null) {
            return __('merchant.analytics.comparison.unavailable');
        }

        if ((float) $previous === 0.0) {
            return (float) $current === 0.0
                ? __('merchant.analytics.comparison.no_change')
                : __('merchant.analytics.comparison.new_activity');
        }

        $change = (((float) $current - (float) $previous) / abs((float) $previous)) * 100;

        return __('merchant.analytics.comparison.value', [
            'value' => number_format(abs($change), 1, ',', '.'),
            'direction' => $change >= 0
                ? __('merchant.analytics.comparison.up')
                : __('merchant.analytics.comparison.down'),
        ]);
    }

    protected function comparisonColor(int|float|null $current, int|float|null $previous, bool $lowerIsBetter = false): string
    {
        if ($previous === null || (float) $current === (float) $previous) {
            return 'gray';
        }

        $increased = (float) $current > (float) $previous;
        $improved = $lowerIsBetter ? ! $increased : $increased;

        return $improved ? 'success' : 'danger';
    }

    public static function canView(): bool
    {
        return auth()->check()
            && app(MerchantAccessService::class)->currentUserCanAccessModule(MerchantAccessService::MODULE_FINANCE);
    }
}
