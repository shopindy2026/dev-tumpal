<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\MerchantBillingService;
use App\Services\SystemSettingsService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class BillingPrepay extends Page
{
    use InteractsWithAdminStore;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'billing/prepay';

    protected string $view = 'filament.pages.billing-prepay';

    #[Locked]
    public ?Store $store = null;

    #[Locked]
    public int $selectedMonths = 0;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $allowedMonths = app(SystemSettingsService::class)->allowedPrepayMonths();
        $defaultMonths = in_array(6, $allowedMonths, true)
            ? 6
            : ((int) ($allowedMonths[0] ?? 0));
        $selectedMonths = (int) request()->query('months', $defaultMonths);
        $this->selectedMonths = in_array($selectedMonths, $allowedMonths, true)
            ? $selectedMonths
            : $defaultMonths;
        $this->dispatchSessionNotifications();
    }

    public function selectMonths(int $months): void
    {
        $this->currentStoreOrFail();

        abort_unless(
            in_array($months, app(SystemSettingsService::class)->allowedPrepayMonths(), true),
            422,
        );

        $this->selectedMonths = $months;
    }

    public function getTitle(): string
    {
        return 'Prepay subscription';
    }

    public function getSubheading(): ?string
    {
        return 'Bayar lebih awal dan hemat untuk langganan Anda.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToBilling')
                ->label('Kembali ke billing')
                ->icon('heroicon-m-arrow-left')
                ->color('gray')
                ->url(url('/admin/billing')),
        ];
    }

    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();

        return [
            'store' => $store,
            'selectedMonths' => $this->selectedMonths,
            'context' => app(MerchantBillingService::class)->prepayContext($store, $this->selectedMonths),
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }
}
