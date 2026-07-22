<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\MerchantBillingLifecycleService;
use App\Services\MerchantBillingService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Locked;

class Billing extends Page
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Billing';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'billing';

    protected string $view = 'filament.pages.billing';

    #[Locked]
    public ?Store $store = null;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.billing.title');
    }

    public function getSubheading(): ?string
    {
        return 'Kelola langganan, tagihan, dan pembayaran toko Anda.';
    }

    public function getMaxContentWidth(): Width
    {
        return Width::SevenExtraLarge;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToSettings')
                ->label('Back to Settings')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(Settings::getUrl()),
            Action::make('refreshStatus')
                ->label('Refresh status')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->icon('heroicon-o-arrow-path')
                ->action(function (): void {
                    $this->refreshBillingStatus();
                }),
            Action::make('help')
                ->label('Bantuan')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->icon('heroicon-o-lifebuoy')
                ->url('mailto:merchant-support@shopindy.test'),
        ];
    }

    public function refreshBillingStatus(): void
    {
        app(MerchantBillingLifecycleService::class)->syncForStore($this->currentStoreOrFail());

        Notification::make()
            ->success()
            ->title(__('Status billing diperbarui.'))
            ->send();
    }

    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();

        return [
            'store' => $store,
            'summary' => app(MerchantBillingService::class)->summary($store),
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }
}
