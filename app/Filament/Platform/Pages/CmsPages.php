<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\Platform\Landing\PlatformLandingPageService;
use App\Services\Platform\Landing\PlatformLandingRegistryService;
use Filament\Pages\Page;

class CmsPages extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?string $navigationLabel = 'Landing pages';

    protected static string | \UnitEnum | null $navigationGroup = 'CMS';

    protected static ?int $navigationSort = 21;

    protected static ?string $slug = 'cms/pages';

    protected string $view = 'filament.platform.pages.cms.pages';

    /**
     * @var array{search:string,page_type:string,status:string}
     */
    public array $filters = [
        'search' => '',
        'page_type' => '',
        'status' => '',
    ];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->filters = [
            'search' => trim((string) request()->query('search', '')),
            'page_type' => (string) request()->query('page_type', ''),
            'status' => (string) request()->query('status', ''),
        ];
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Landing pages';
    }

    public function getSubheading(): ?string
    {
        return 'Manage structured content for public marketing pages.';
    }

    protected function getViewData(): array
    {
        return [
            'filters' => $this->filters,
            'pages' => app(PlatformLandingPageService::class)->paginate($this->filters),
            'pageTypes' => app(PlatformLandingRegistryService::class)->pageTypeOptions(),
        ];
    }
}
