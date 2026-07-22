<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\OrderReturn;
use App\Models\Store;
use App\Services\MerchantAccessService;
use App\Services\MerchantReturnsService;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;

class ReturnDetail extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'returns/{returnRecord}';

    protected string $view = 'filament.pages.return-detail';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?OrderReturn $returnModel = null;

    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        $middleware = static::getRouteMiddleware($panel);

        if ($configuration) {
            $middleware = [
                ...$middleware,
                "page-configuration:{$configuration->getKey()}",
            ];
        }

        Route::get(static::getRoutePath($panel), static::class)
            ->middleware($middleware)
            ->withoutMiddleware(static::getWithoutRouteMiddleware($panel))
            ->whereNumber('returnRecord')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $returnRecord): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->returnModel = OrderReturn::query()
            ->where('store_id', $this->store->id)
            ->whereKey($returnRecord)
            ->firstOrFail();

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        $returnRecord = $this->resolveCurrentStoreReturn();

        return __('merchant.pages.returns.detail_title', ['number' => $returnRecord->return_number]);
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.returns.detail_subheading');
    }

    protected function getViewData(): array
    {
        $returnRecord = $this->resolveCurrentStoreReturn();
        $detail = app(MerchantReturnsService::class)->returnDetail($returnRecord);

        $membership = $this->resolveAdminMembership();

        return [
            'store' => $this->store,
            'canViewOrders' => app(MerchantAccessService::class)->canAccessModule($membership, MerchantAccessService::MODULE_ORDERS),
            ...$detail,
        ];
    }

    private function resolveCurrentStoreReturn(): OrderReturn
    {
        $store = $this->currentStoreOrFail();
        $returnId = $this->returnModel?->getKey();

        abort_unless($returnId !== null, 404);

        $returnRecord = OrderReturn::query()
            ->where('store_id', $store->id)
            ->whereKey($returnId)
            ->firstOrFail();

        $this->returnModel = $returnRecord;

        return $returnRecord;
    }

    private function currentStoreOrFail(): Store
    {
        $store = $this->resolveAdminStore();
        $mountedStoreId = $this->store?->getKey();

        abort_unless(
            $store instanceof Store && $mountedStoreId !== null && $store->id === $mountedStoreId,
            404,
        );

        $this->store = $store;

        return $store;
    }
}
