<?php

namespace App\Filament\Platform\Widgets\Analytics\Concerns;

use App\Services\Platform\Analytics\PlatformAnalyticsDefinitionsService;
use App\Services\Platform\Analytics\PlatformAnalyticsFilterService;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

trait InteractsWithPlatformAnalyticsFilters
{
    use InteractsWithPageFilters;

    /**
     * @return array<string, mixed>
     */
    protected function analyticsFilters(): array
    {
        return app(PlatformAnalyticsFilterService::class)->normalize($this->pageFilters);
    }

    protected function analyticsRangeLabel(): string
    {
        return app(PlatformAnalyticsFilterService::class)->label($this->pageFilters);
    }

    protected function analyticsGrain(): string
    {
        return app(PlatformAnalyticsFilterService::class)->grain($this->pageFilters);
    }

    protected function definitions(string $context): array
    {
        return app(PlatformAnalyticsDefinitionsService::class)->note($context);
    }

    protected function formatCurrency(int $amount): string
    {
        return 'IDR '.number_format($amount, 0, ',', '.');
    }

    protected function formatInteger(int $value): string
    {
        return number_format($value);
    }

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()?->isPlatformAdmin();
    }
}
