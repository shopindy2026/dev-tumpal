<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\Platform\Landing\PlatformLandingLibraryService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

abstract class AbstractCmsLibraryManagerPage extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \UnitEnum | null $navigationGroup = 'CMS';

    protected string $view = 'filament.platform.pages.cms.library-manager';

    /** @var array{search:string} */
    public array $filters = ['search' => ''];

    /** @var array<string, mixed> */
    public array $editorForm = [];

    public ?int $selectedItemId = null;

    abstract protected function libraryType(): string;

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->filters['search'] = trim((string) request()->query('search', ''));
        app(PlatformLandingLibraryService::class)->ensureDefaults();
        $this->editorForm = $this->selectedItem()?->toArray() ?? app(PlatformLandingLibraryService::class)->blank($this->libraryType());
        $this->dispatchSessionNotifications();
    }

    public function createNew(): void
    {
        $this->selectedItemId = null;
        $this->editorForm = app(PlatformLandingLibraryService::class)->blank($this->libraryType());
        $this->resetValidation();
    }

    public function selectItem(int $itemId): void
    {
        $this->selectedItemId = $itemId;
        $this->editorForm = $this->selectedItem()?->toArray() ?? app(PlatformLandingLibraryService::class)->blank($this->libraryType());
        $this->resetValidation();
    }

    public function saveItem(): void
    {
        $result = app(PlatformLandingLibraryService::class)->save(
            $this->libraryType(),
            $this->editorForm,
            $this->requirePlatformAdmin(),
        );

        $this->selectedItemId = (int) $result['item']->getKey();
        $this->editorForm = $result['item']->toArray();

        if ($result['changed']) {
            Notification::make()->success()->title('Library item saved.')->send();
        }
    }

    public function moveItem(int $itemId, string $direction): void
    {
        app(PlatformLandingLibraryService::class)->move($this->libraryType(), $itemId, $direction, $this->requirePlatformAdmin());
    }

    protected function getViewData(): array
    {
        return [
            'libraryType' => $this->libraryType(),
            'filters' => $this->filters,
            'items' => app(PlatformLandingLibraryService::class)->paginate($this->libraryType(), $this->filters),
            'selectedItem' => $this->selectedItem(),
        ];
    }

    private function selectedItem(): ?object
    {
        if ($this->selectedItemId === null) {
            return null;
        }

        return app(PlatformLandingLibraryService::class)
            ->paginate($this->libraryType(), [])
            ->getCollection()
            ->firstWhere('id', $this->selectedItemId);
    }
}
