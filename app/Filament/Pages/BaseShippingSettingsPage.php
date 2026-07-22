<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Models\StoreShippingSetting;
use App\Services\StoreShippingReadinessService;
use App\Services\StoreShippingSettingsService;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

abstract class BaseShippingSettingsPage extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public ?StoreShippingSetting $shippingSettings = null;

    /**
     * @var array<string, mixed>
     */
    protected array $shippingEvaluation = [];

    public function mount(
        StoreShippingSettingsService $settingsService,
        StoreShippingReadinessService $readinessService,
    ): void {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->shippingSettings = $settingsService->ensureForStore($this->store);
        $this->shippingEvaluation = $readinessService->evaluate($this->store);
        $this->dispatchSessionNotifications();
    }

    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();
        $shippingSettings = $this->currentShippingSettingsOrFail();

        return [
            'store' => $store,
            'shippingSettings' => $shippingSettings,
            'shippingEvaluation' => $this->shippingEvaluation,
        ];
    }

    protected function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }

    protected function currentShippingSettingsOrFail(): StoreShippingSetting
    {
        $store = $this->currentStoreOrFail();

        if (! $this->shippingSettings instanceof StoreShippingSetting) {
            abort(404);
        }

        $settings = StoreShippingSetting::query()
            ->where('store_id', $store->id)
            ->whereKey($this->shippingSettings->id)
            ->firstOrFail();

        $this->shippingSettings = $settings;

        return $settings;
    }
}
