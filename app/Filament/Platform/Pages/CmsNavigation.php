<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\Platform\Landing\PlatformLandingNavigationService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class CmsNavigation extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-bars-3-bottom-left';

    protected static ?string $navigationLabel = 'Navigation';

    protected static string | \UnitEnum | null $navigationGroup = 'CMS';

    protected static ?int $navigationSort = 22;

    protected static ?string $slug = 'cms/navigation';

    protected string $view = 'filament.platform.pages.cms.navigation';

    /** @var array<string, mixed> */
    public array $formData = [];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->formData = app(PlatformLandingNavigationService::class)->editorData();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Navigation';
    }

    public function getSubheading(): ?string
    {
        return 'Manage header navigation, grouped menu structure, and footer links.';
    }

    public function saveNavigation(): void
    {
        $result = app(PlatformLandingNavigationService::class)->save($this->formData, $this->requirePlatformAdmin());
        $this->formData = $result['data'];

        if ($result['changed']) {
            Notification::make()->success()->title('Navigation saved.')->send();
        }
    }
}
