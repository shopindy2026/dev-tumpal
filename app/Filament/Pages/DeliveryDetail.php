<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Order;
use App\Models\Store;
use App\Services\MerchantDeliveryOperationsService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;

class DeliveryDetail extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'deliveries/{order}';

    protected string $view = 'filament.pages.delivery-detail';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?Order $orderRecord = null;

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
            ->whereNumber('order')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $order): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->orderRecord = Order::query()
            ->where('store_id', $this->store->id)
            ->whereKey($order)
            ->firstOrFail();

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Delivery for Order '.($this->orderRecord?->order_number ?? '');
    }

    public function getSubheading(): ?string
    {
        return $this->orderRecord instanceof Order
            ? 'Review shipment details and complete delivery actions for this order.'
            : null;
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToDelivery')
                ->label('Back to Delivery')
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->outlined()
                ->url(url('/admin/deliveries')),
        ];
    }

    protected function getViewData(): array
    {
        $order = $this->resolveCurrentStoreOrder();
        $detail = app(MerchantDeliveryOperationsService::class)->detail($order);

        return [
            'store' => $this->store,
            ...$detail,
        ];
    }

    private function resolveCurrentStoreOrder(): Order
    {
        $store = $this->currentStoreOrFail();
        $orderId = $this->orderRecord?->getKey();

        abort_unless($orderId !== null, 404);

        $order = Order::query()
            ->where('store_id', $store->id)
            ->whereKey($orderId)
            ->firstOrFail();

        $this->orderRecord = $order;

        return $order;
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
