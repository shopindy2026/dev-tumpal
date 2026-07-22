<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Store;
use App\Services\MerchantReturnsService;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;

class OrderRefundCreate extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'orders/{order}/refunds/create';

    protected string $view = 'filament.pages.order-refund-create';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?Order $orderRecord = null;

    #[Locked]
    public ?OrderReturn $linkedReturn = null;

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

        if (filled(request()->query('return_id'))) {
            $this->linkedReturn = OrderReturn::query()
                ->where('store_id', $this->store->id)
                ->where('order_id', $this->orderRecord->id)
                ->whereKey((int) request()->query('return_id'))
                ->first();
        }

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.returns.refund_title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.returns.refund_subheading');
    }

    protected function getViewData(): array
    {
        $order = $this->resolveCurrentStoreOrder();
        $linkedReturn = $this->resolveCurrentStoreLinkedReturn($order);
        $refundContext = app(MerchantReturnsService::class)->refundContext($order, null, $linkedReturn);

        return [
            'store' => $this->store,
            'order' => $order,
            'transaction' => $refundContext['transaction'] ?? null,
            'linkedReturn' => $linkedReturn,
            'refundContext' => $refundContext,
            'defaultMode' => request()->query('mode') === 'manual' ? 'manual' : (($refundContext['automatic_supported'] ?? false) ? 'automatic' : 'manual'),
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

    private function resolveCurrentStoreLinkedReturn(Order $order): ?OrderReturn
    {
        $linkedReturnId = $this->linkedReturn?->getKey();

        if ($linkedReturnId === null) {
            return null;
        }

        $linkedReturn = OrderReturn::query()
            ->where('store_id', $order->store_id)
            ->where('order_id', $order->id)
            ->whereKey($linkedReturnId)
            ->firstOrFail();

        $this->linkedReturn = $linkedReturn;

        return $linkedReturn;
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
