<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\PlatformCoreOpsService;
use Filament\Pages\Page;

class SupportNotes extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'Support Notes';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'support';

    protected string $view = 'filament.platform.pages.support-notes';

    /**
     * @var array{search:string,store:string,tag:string,timeframe:string}
     */
    public array $filters = [
        'search' => '',
        'store' => '',
        'tag' => '',
        'timeframe' => '',
    ];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->filters = [
            'search' => trim((string) request()->query('search', '')),
            'store' => (string) request()->query('store', ''),
            'tag' => (string) request()->query('tag', ''),
            'timeframe' => (string) request()->query('timeframe', ''),
        ];
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Support notes';
    }

    public function getSubheading(): ?string
    {
        return 'Review and add internal store support notes.';
    }

    protected function getViewData(): array
    {
        $service = app(PlatformCoreOpsService::class);

        return [
            'filters' => $this->filters,
            'notes' => $service->paginateSupportNotes($this->filters),
            'storeOptions' => $service->storeOptions(),
        ];
    }
}
