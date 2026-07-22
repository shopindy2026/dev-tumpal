<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Models\PlatformSitePage;
use App\Models\PlatformSiteSection;
use App\Services\Platform\Landing\PlatformLandingPageService;
use App\Services\Platform\Landing\PlatformLandingPublishService;
use App\Services\Platform\Landing\PlatformLandingRegistryService;
use App\Services\Platform\Landing\PlatformLandingSectionService;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;

class CmsPageEditor extends Page
{
    use InteractsWithPlatformAdmin;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'cms/pages/{page}';

    protected string $view = 'filament.platform.pages.cms.page-editor';

    public ?PlatformSitePage $pageRecord = null;

    public ?int $selectedSectionId = null;

    public string $newSectionType = '';

    /** @var array<string, mixed> */
    public array $pageForm = [];

    /** @var array<string, mixed> */
    public array $selectedSectionForm = [];

    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        $middleware = static::getRouteMiddleware($panel);

        if ($configuration) {
            $middleware[] = 'page-configuration:'.$configuration->getKey();
        }

        Route::get(static::getRoutePath($panel), static::class)
            ->middleware($middleware)
            ->withoutMiddleware(static::getWithoutRouteMiddleware($panel))
            ->whereNumber('page')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $page): void
    {
        $this->requirePlatformAdmin();
        $this->pageRecord = app(PlatformLandingPageService::class)->findPage((int) $page);
        $this->reloadState();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Edit page '.$this->pageRecord?->name;
    }

    public function getSubheading(): ?string
    {
        return 'Manage page settings, SEO, sections, and publish state.';
    }

    public function selectSection(int $sectionId): void
    {
        $this->selectedSectionId = $sectionId;
        $this->loadSelectedSectionForm();
    }

    public function savePageSettings(): void
    {
        try {
            app(PlatformLandingPageService::class)->updateDraftMetadata(
                $this->pageRecord,
                $this->pageForm,
                $this->requirePlatformAdmin(),
            );
        } catch (ValidationException $exception) {
            $this->resetValidation();
            foreach ($exception->validator->errors()->messages() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError('pageForm.'.$key, $message);
                }
            }

            return;
        }

        $this->pageRecord = $this->pageRecord->fresh('sections');
        $this->reloadState(false);

        Notification::make()->success()->title('Draft page settings saved.')->send();
    }

    public function addSection(): void
    {
        if ($this->newSectionType === '') {
            return;
        }

        try {
            $result = app(PlatformLandingSectionService::class)->addSection(
                $this->pageRecord,
                $this->newSectionType,
                $this->requirePlatformAdmin(),
            );
        } catch (ValidationException $exception) {
            $this->resetValidation();
            foreach ($exception->validator->errors()->messages() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError($key, $message);
                }
            }

            return;
        }

        $this->pageRecord = $this->pageRecord->fresh('sections');
        $this->selectedSectionId = $result['section']->id;
        $this->newSectionType = '';
        $this->reloadState(false);

        Notification::make()->success()->title('Section added to draft.')->send();
    }

    public function saveSelectedSection(): void
    {
        $section = $this->selectedSection();

        if (! $section instanceof PlatformSiteSection) {
            return;
        }

        try {
            app(PlatformLandingSectionService::class)->updateDraftContent(
                $section,
                $this->selectedSectionForm,
                $this->requirePlatformAdmin(),
            );
        } catch (ValidationException $exception) {
            $this->resetValidation();
            foreach ($exception->validator->errors()->messages() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError('selectedSectionForm.'.$key, $message);
                }
            }

            return;
        }

        $this->pageRecord = $this->pageRecord->fresh('sections');
        $this->loadSelectedSectionForm();

        Notification::make()->success()->title('Section draft saved.')->send();
    }

    public function moveSection(int $sectionId, string $direction): void
    {
        $section = $this->pageRecord?->sections->firstWhere('id', $sectionId);
        abort_unless($section instanceof PlatformSiteSection, 404);

        if (app(PlatformLandingSectionService::class)->moveSection($section, $direction, $this->requirePlatformAdmin())) {
            $this->pageRecord = $this->pageRecord->fresh('sections');
            $this->loadSelectedSectionForm();
        }
    }

    public function toggleSection(int $sectionId): void
    {
        $section = $this->pageRecord?->sections->firstWhere('id', $sectionId);
        abort_unless($section instanceof PlatformSiteSection, 404);

        app(PlatformLandingSectionService::class)->toggleSection($section, $this->requirePlatformAdmin());
        $this->pageRecord = $this->pageRecord->fresh('sections');
        $this->loadSelectedSectionForm();
    }

    public function removeSection(int $sectionId): void
    {
        $section = $this->pageRecord?->sections->firstWhere('id', $sectionId);
        abort_unless($section instanceof PlatformSiteSection, 404);

        app(PlatformLandingSectionService::class)->removeSection($section, $this->requirePlatformAdmin());
        $this->pageRecord = $this->pageRecord->fresh('sections');
        $this->selectedSectionId = $this->pageRecord->sections->first()?->id;
        $this->loadSelectedSectionForm();
    }

    public function saveDraft(): void
    {
        $this->savePageSettings();

        if ($this->selectedSectionId !== null) {
            $this->saveSelectedSection();
        }
    }

    public function publishPage(): void
    {
        try {
            app(PlatformLandingPublishService::class)->publishPage(
                $this->pageRecord,
                $this->requirePlatformAdmin(),
            );
        } catch (ValidationException $exception) {
            $this->resetValidation();
            foreach ($exception->validator->errors()->messages() as $key => $messages) {
                foreach ($messages as $message) {
                    $this->addError($key, $message);
                }
            }

            return;
        }

        $this->pageRecord = $this->pageRecord->fresh('sections');
        $this->reloadState(false);

        Notification::make()->success()->title('Published payload updated.')->send();
    }

    protected function getViewData(): array
    {
        $registry = app(PlatformLandingRegistryService::class);
        $selectedSection = $this->selectedSection();

        return [
            'pageRecord' => $this->pageRecord,
            'pageTypeOptions' => $registry->pageTypeOptions(),
            'allowedSectionOptions' => $registry->allowedSectionOptionsForPageType($this->pageRecord->page_type),
            'selectedSection' => $selectedSection,
            'selectedSectionDefinition' => $selectedSection ? $registry->sectionDefinition($selectedSection->section_type) : null,
        ];
    }

    private function reloadState(bool $resetValidation = true): void
    {
        $this->pageForm = [
            'name' => $this->pageRecord->name,
            'page_type' => $this->pageRecord->page_type,
            'slug' => $this->pageRecord->slug,
            'status' => $this->pageRecord->published_at ? ($this->pageRecord->has_unpublished_changes ? 'Draft changes' : 'Published') : 'Draft',
            'is_enabled' => $this->pageRecord->is_enabled,
            'locale_visibility_json' => $this->pageRecord->locale_visibility_json ?? ['id' => true, 'en' => true],
            'seo_title_id' => $this->pageRecord->seo_title_id,
            'seo_title_en' => $this->pageRecord->seo_title_en,
            'seo_description_id' => $this->pageRecord->seo_description_id,
            'seo_description_en' => $this->pageRecord->seo_description_en,
            'og_title_id' => $this->pageRecord->og_title_id,
            'og_title_en' => $this->pageRecord->og_title_en,
            'og_description_id' => $this->pageRecord->og_description_id,
            'og_description_en' => $this->pageRecord->og_description_en,
            'og_image' => $this->pageRecord->og_image,
            'is_noindex' => $this->pageRecord->is_noindex,
        ];

        $this->selectedSectionId ??= $this->pageRecord->sections->first()?->id;
        $this->loadSelectedSectionForm();

        if ($resetValidation) {
            $this->resetValidation();
        }
    }

    private function loadSelectedSectionForm(): void
    {
        $section = $this->selectedSection();
        $this->selectedSectionForm = $section?->draft_settings_json ?? [];
    }

    private function selectedSection(): ?PlatformSiteSection
    {
        return $this->pageRecord?->sections->firstWhere('id', $this->selectedSectionId);
    }
}
