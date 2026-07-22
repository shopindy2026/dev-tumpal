<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Customer;
use App\Models\Store;
use App\Services\CustomerCrmMetricsService;
use App\Services\CustomerSegmentService;
use App\Services\MerchantAccessService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Filament\Panel;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Locked;

class CustomerDetail extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'customers/{customer}';

    protected static ?string $modulePermission = MerchantAccessService::MODULE_CUSTOMERS;

    protected string $view = 'filament.pages.customer-detail';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?Customer $customerRecord = null;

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
            ->whereNumber('customer')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $customer): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->customerRecord = Customer::query()
            ->where('store_id', $this->store->id)
            ->whereKey($customer)
            ->firstOrFail();

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Customer profile';
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function getMaxContentWidth(): Width
    {
        return Width::SevenExtraLarge;
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getViewData(): array
    {
        $customer = $this->resolveCurrentStoreCustomer();

        $metrics = app(CustomerCrmMetricsService::class)->metricsForCustomer($customer);
        $segments = app(CustomerSegmentService::class);

        return [
            'customer' => $customer,
            'metrics' => $metrics,
            'segments' => $segments->segmentsForMetrics($metrics),
            'segmentService' => $segments,
            'emailStatus' => $segments->emailStatusFor($customer),
            'recentOrders' => app(CustomerCrmMetricsService::class)->recentPaidOrdersForCustomer($customer),
        ];
    }

    private function resolveCurrentStoreCustomer(): Customer
    {
        $store = $this->currentStoreOrFail();
        $customerId = $this->customerRecord?->getKey();

        abort_unless($customerId !== null, 404);

        $customer = Customer::query()
            ->where('store_id', $store->id)
            ->whereKey($customerId)
            ->firstOrFail();

        $this->customerRecord = $customer;

        return $customer;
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
