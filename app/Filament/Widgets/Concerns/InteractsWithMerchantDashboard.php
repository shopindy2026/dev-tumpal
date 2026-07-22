<?php

namespace App\Filament\Widgets\Concerns;

use App\Models\Store;
use App\Services\MerchantAccessService;
use App\Support\AdminStoreResolver;
use Livewire\Attributes\Locked;

trait InteractsWithMerchantDashboard
{
    #[Locked]
    public int $storeId;

    private ?Store $resolvedDashboardStore = null;

    protected function dashboardStore(): Store
    {
        if ($this->resolvedDashboardStore instanceof Store) {
            return $this->resolvedDashboardStore;
        }

        abort_unless(
            app(MerchantAccessService::class)->currentUserCanAccessModule(MerchantAccessService::MODULE_DASHBOARD),
            404,
        );

        $store = app(AdminStoreResolver::class)->resolve(auth()->user());

        abort_unless(
            $store instanceof Store
            && isset($this->storeId)
            && $store->id === $this->storeId,
            404,
        );

        return $this->resolvedDashboardStore = $store;
    }

    protected function canAccessDashboardModule(string $module): bool
    {
        return app(MerchantAccessService::class)->currentUserCanAccessModule($module);
    }

    protected function formatDashboardCurrency(int $amount): string
    {
        return 'Rp'.number_format($amount, 0, ',', '.');
    }

    public static function canView(): bool
    {
        return auth()->check()
            && app(MerchantAccessService::class)->currentUserCanAccessModule(MerchantAccessService::MODULE_DASHBOARD);
    }
}
