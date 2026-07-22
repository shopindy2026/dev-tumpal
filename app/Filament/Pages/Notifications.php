<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\InteractsWithAdminStore;
use App\Models\Store;
use App\Services\EmailIdentityService;
use App\Services\EnsureStoreNotificationDefaultsService;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Livewire\Attributes\Locked;

class Notifications extends Page
{
    use InteractsWithAdminStore;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $navigationLabel = 'Notifications';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'settings/notifications';

    protected string $view = 'filament.pages.notifications';

    #[Locked]
    public ?Store $store = null;

    public function mount(EnsureStoreNotificationDefaultsService $ensureStoreNotificationDefaultsService): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $ensureStoreNotificationDefaultsService->ensureForStore($this->store);
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.notifications.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.notifications.subheading');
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
        ];
    }

    protected function getViewData(): array
    {
        $store = $this->currentStoreOrFail();

        return [
            'store' => $store,
            'settings' => $store->notificationSettings,
            'emailPreview' => app(EmailIdentityService::class)->storeCustomerPreview($store->loadMissing('notificationSettings')),
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $this->store = $this->currentMountedStoreOrFail($this->store);

        return $this->store;
    }
}
