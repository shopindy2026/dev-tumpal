<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Models\PlatformFaqItem;
use App\Services\Platform\Landing\PlatformLandingFaqService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class CmsFaq extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-question-mark-circle';

    protected static ?string $navigationLabel = 'FAQ';

    protected static string|\UnitEnum|null $navigationGroup = 'CMS';

    protected static ?int $navigationSort = 24;

    protected static ?string $slug = 'cms/faq';

    protected string $view = 'filament.platform.pages.cms.faq';

    /** @var array{search:string,category:string} */
    public array $filters = ['search' => '', 'category' => ''];

    /** @var array<string, mixed> */
    public array $editorForm = [];

    public ?int $selectedFaqId = null;

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        app(PlatformLandingFaqService::class)->ensureDefaults();

        $this->filters = [
            'search' => trim((string) request()->query('search', '')),
            'category' => (string) request()->query('category', ''),
        ];
        $this->editorForm = app(PlatformLandingFaqService::class)->blank();

        $selectedFaqId = request()->integer('selected_faq');

        if ($selectedFaqId > 0) {
            $this->loadFaqForEditing(PlatformFaqItem::query()->findOrFail($selectedFaqId));
        }

        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'FAQ';
    }

    public function getSubheading(): ?string
    {
        return 'Manage structured public FAQ content for the platform marketing site.';
    }

    public function createNew(): void
    {
        $this->selectedFaqId = null;
        $this->editorForm = app(PlatformLandingFaqService::class)->blank();
        $this->resetValidation();
    }

    public function selectFaq(int $faqId): void
    {
        $this->loadFaqForEditing(PlatformFaqItem::query()->findOrFail($faqId));
        $this->resetValidation();
    }

    public function saveFaq(): void
    {
        $result = app(PlatformLandingFaqService::class)->save($this->editorForm, $this->requirePlatformAdmin());
        $this->selectedFaqId = $result['item']->id;
        $this->editorForm = $result['item']->toArray();

        if ($result['changed']) {
            Notification::make()->success()->title('FAQ item saved.')->send();
        }
    }

    public function moveFaq(int $faqId, string $direction): void
    {
        app(PlatformLandingFaqService::class)->move(PlatformFaqItem::query()->findOrFail($faqId), $direction, $this->requirePlatformAdmin());
    }

    public function deleteFaq(int $faqId): void
    {
        app(PlatformLandingFaqService::class)->delete(PlatformFaqItem::query()->findOrFail($faqId), $this->requirePlatformAdmin());

        if ($this->selectedFaqId === $faqId) {
            $this->createNew();
        }

        Notification::make()->success()->title('FAQ item deleted.')->send();
    }

    protected function getViewData(): array
    {
        return [
            'filters' => $this->filters,
            'items' => app(PlatformLandingFaqService::class)->paginate($this->filters),
            'selectedFaq' => $this->selectedFaqId ? PlatformFaqItem::query()->find($this->selectedFaqId) : null,
        ];
    }

    private function loadFaqForEditing(PlatformFaqItem $item): void
    {
        $this->selectedFaqId = $item->id;
        $this->editorForm = $item->toArray();
    }
}
