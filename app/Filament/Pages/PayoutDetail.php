<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\PayoutRequest;
use App\Models\Store;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;

class PayoutDetail extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'finance/payouts/{payout}';

    protected string $view = 'filament.pages.payout-detail';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?PayoutRequest $payoutRequest = null;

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
            ->whereNumber('payout')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $payout): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($this->store, true);
        $this->payoutRequest = PayoutRequest::query()
            ->where('store_id', $this->store->id)
            ->whereKey($payout)
            ->firstOrFail();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.finance.payout_detail.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.finance.payout_detail.subheading');
    }

    protected function getViewData(): array
    {
        $payoutRequest = $this->resolveCurrentStorePayoutRequest();

        return [
            'store' => $this->store,
            'payout' => $payoutRequest,
        ];
    }

    private function resolveCurrentStorePayoutRequest(): PayoutRequest
    {
        $store = $this->currentStoreOrFail();

        abort_unless($this->payoutRequest instanceof PayoutRequest, 404);

        $payoutRequest = PayoutRequest::query()
            ->where('store_id', $store->id)
            ->whereKey($this->payoutRequest->id)
            ->firstOrFail();

        $this->payoutRequest = $payoutRequest;

        return $payoutRequest;
    }

    private function currentStoreOrFail(): Store
    {
        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
            && $this->store instanceof Store
            && $store->id === $this->store->id,
            404,
        );

        $this->store = $store;

        return $store;
    }
}
