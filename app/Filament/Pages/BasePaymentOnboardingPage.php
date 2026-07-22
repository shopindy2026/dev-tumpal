<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantPaymentOnboardingReadService;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

abstract class BasePaymentOnboardingPage extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public ?Store $store = null;

    /**
     * @var array<string, mixed>
     */
    protected array $state = [];

    public function mount(
        EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        MerchantPaymentOnboardingReadService $merchantPaymentOnboardingReadService,
    ): void {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $paymentCoreDefaultsService->ensureForStore($this->store, true);
        $this->state = $merchantPaymentOnboardingReadService->forStore($this->store);
        $this->dispatchSessionNotifications();
    }

    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();

        return array_merge($this->state, [
            'store' => $store,
            'currentStepKey' => $this->currentStepKey(),
        ]);
    }

    protected function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }

    abstract protected function currentStepKey(): string;
}
