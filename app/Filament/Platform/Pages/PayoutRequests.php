<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\PlatformCoreOpsService;
use App\Services\SyncXenditPayoutChannelsService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class PayoutRequests extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    protected static ?string $navigationLabel = 'Payout Requests';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'payout-requests';

    protected string $view = 'filament.platform.pages.payout-requests';

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Payout requests';
    }

    public function getSubheading(): ?string
    {
        return 'Review and process merchant payout requests.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncPayoutChannels')
                ->label('Sync bank channels')
                ->icon('heroicon-m-arrow-path')
                ->color('gray')
                ->action(function (): void {
                    try {
                        $syncedCount = app(SyncXenditPayoutChannelsService::class)->sync('IDR');

                        Notification::make()
                            ->success()
                            ->title("Synced {$syncedCount} bank channels.")
                            ->send();
                    } catch (\Throwable $throwable) {
                        report($throwable);

                        Notification::make()
                            ->danger()
                            ->title('Bank channels could not be synced. Check the logs and try again.')
                            ->send();
                    }
                }),
        ];
    }

    protected function getViewData(): array
    {
        return [
            'payouts' => app(PlatformCoreOpsService::class)->platformPayouts(),
        ];
    }
}
