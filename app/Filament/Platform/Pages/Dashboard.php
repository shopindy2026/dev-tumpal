<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\PlatformCoreOpsService;
use Filament\Pages\Page;

class Dashboard extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $navigationLabel = 'Platform';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = '';

    protected string $view = 'filament.platform.pages.dashboard';

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Platform';
    }

    public function getSubheading(): ?string
    {
        return 'Review stores and core platform operations.';
    }

    protected function getViewData(): array
    {
        return app(PlatformCoreOpsService::class)->dashboard();
    }
}
