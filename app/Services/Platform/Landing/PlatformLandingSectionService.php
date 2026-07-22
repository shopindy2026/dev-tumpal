<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformSitePage;
use App\Models\PlatformSiteSection;
use App\Models\User;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PlatformLandingSectionService
{
    public function __construct(
        private readonly PlatformLandingRegistryService $registry,
        private readonly PlatformAuditService $auditService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function addSection(PlatformSitePage $page, string $sectionType, User $actor): array
    {
        $this->guardAllowed($page, $sectionType);
        $this->guardRepeatability($page, $sectionType);

        $section = $page->sections()->create([
            'section_type' => $sectionType,
            'section_key' => $page->page_key.'-'.$sectionType.'-'.((int) $page->sections()->count() + 1),
            'sort_order' => (int) $page->sections()->max('sort_order') + 1,
            'is_enabled' => true,
            'draft_settings_json' => $this->defaultSettingsFor($sectionType),
            'published_settings_json' => [],
        ]);

        $page->forceFill([
            'draft_updated_at' => now(),
            'draft_updated_by' => $actor->id,
            'has_unpublished_changes' => true,
        ])->save();

        $this->auditService->logCmsMutation($actor, 'cms.section.updated', 'PlatformSiteSection', (string) $section->id, [
            'page_key' => $page->page_key,
            'event' => 'added',
            'section_type' => $sectionType,
        ]);

        return ['changed' => true, 'section' => $section];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateDraftContent(PlatformSiteSection $section, array $payload, User $actor): array
    {
        $definition = $this->registry->sectionDefinition($section->section_type);
        $rules = [];

        foreach ($definition['fields'] as $field) {
            $rules[$field['key']] = $field['required']
                ? ['required']
                : ['nullable'];

            if ($field['type'] === 'url') {
                $rules[$field['key']][] = 'url';
            } elseif ($field['type'] === 'tags') {
                $rules[$field['key']][] = 'array';
            } else {
                $rules[$field['key']][] = 'string';
            }
        }

        $normalized = $this->normalizeSettingsPayload($definition['fields'], $payload);
        $validated = Validator::make($normalized, $rules)->validate();

        if (($section->draft_settings_json ?? []) === $validated) {
            return ['changed' => false, 'section' => $section];
        }

        $section->forceFill(['draft_settings_json' => $validated])->save();
        $section->page->forceFill([
            'draft_updated_at' => now(),
            'draft_updated_by' => $actor->id,
            'has_unpublished_changes' => true,
        ])->save();

        $this->auditService->logCmsMutation($actor, 'cms.page.updated', 'PlatformSitePage', (string) $section->page_id, [
            'page_key' => $section->page->page_key,
            'event' => 'section_draft_updated',
            'section_id' => $section->id,
            'section_type' => $section->section_type,
        ]);

        return ['changed' => true, 'section' => $section->fresh()];
    }

    /**
     * @param  list<int>  $orderedIds
     */
    public function reorderSections(PlatformSitePage $page, array $orderedIds, User $actor): bool
    {
        $existingIds = $page->sections()->orderBy('sort_order')->pluck('id')->all();

        if ($existingIds === $orderedIds) {
            return false;
        }

        DB::transaction(function () use ($page, $orderedIds): void {
            foreach (array_values($orderedIds) as $index => $sectionId) {
                PlatformSiteSection::query()
                    ->where('page_id', $page->id)
                    ->whereKey($sectionId)
                    ->update(['sort_order' => $index + 1]);
            }
        });

        $page->forceFill(['has_unpublished_changes' => true])->save();

        $this->auditService->logCmsMutation($actor, 'cms.section.reordered', 'PlatformSitePage', (string) $page->id, [
            'page_key' => $page->page_key,
            'ordered_ids' => $orderedIds,
        ]);

        return true;
    }

    public function moveSection(PlatformSiteSection $section, string $direction, User $actor): bool
    {
        $siblings = $section->page->sections()->orderBy('sort_order')->get()->values();
        $ordered = $siblings->pluck('id')->all();
        $currentIndex = array_search($section->id, $ordered, true);

        if ($currentIndex === false) {
            return false;
        }

        $swapIndex = $direction === 'up' ? $currentIndex - 1 : $currentIndex + 1;

        if (! isset($ordered[$swapIndex])) {
            return false;
        }

        [$ordered[$currentIndex], $ordered[$swapIndex]] = [$ordered[$swapIndex], $ordered[$currentIndex]];

        return $this->reorderSections($section->page, $ordered, $actor);
    }

    public function toggleSection(PlatformSiteSection $section, User $actor): bool
    {
        $section->forceFill(['is_enabled' => ! $section->is_enabled])->save();
        $section->page->forceFill(['has_unpublished_changes' => true])->save();

        $this->auditService->logCmsMutation($actor, 'cms.section.updated', 'PlatformSiteSection', (string) $section->id, [
            'page_key' => $section->page->page_key,
            'event' => $section->is_enabled ? 'enabled' : 'disabled',
        ]);

        return true;
    }

    public function removeSection(PlatformSiteSection $section, User $actor): bool
    {
        $page = $section->page;
        $required = $this->registry->requiredSectionsForPageType($page->page_type);

        if (in_array($section->section_type, $required, true)
            && $page->sections()->where('section_type', $section->section_type)->count() <= 1) {
            throw ValidationException::withMessages([
                'selectedSection' => 'Required sections cannot be removed from this page type.',
            ]);
        }

        $sectionId = $section->id;
        $sectionType = $section->section_type;
        $section->delete();

        $this->reorderSections($page->fresh('sections'), $page->fresh('sections')->sections->pluck('id')->all(), $actor);

        $this->auditService->logCmsMutation($actor, 'cms.section.updated', 'PlatformSiteSection', (string) $sectionId, [
            'page_key' => $page->page_key,
            'event' => 'removed',
            'section_type' => $sectionType,
        ]);

        return true;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeSettingsPayload(array $fields, array $payload): array
    {
        $normalized = [];

        foreach ($fields as $field) {
            $key = (string) $field['key'];
            $value = $payload[$key] ?? null;

            if ($field['type'] === 'tags') {
                if (is_string($value)) {
                    $value = preg_split('/[\r\n,]+/', $value) ?: [];
                }

                $normalized[$key] = array_values(array_filter(array_map('trim', Arr::wrap($value))));
                continue;
            }

            $normalized[$key] = filled($value) ? trim((string) $value) : null;
        }

        return $normalized;
    }

    private function guardAllowed(PlatformSitePage $page, string $sectionType): void
    {
        if (! in_array($sectionType, $this->registry->allowedSectionTypesForPageType($page->page_type), true)) {
            throw ValidationException::withMessages([
                'newSectionType' => 'This section type is not allowed for the selected page.',
            ]);
        }
    }

    private function guardRepeatability(PlatformSitePage $page, string $sectionType): void
    {
        $definition = $this->registry->sectionDefinition($sectionType);

        if (($definition['repeatable'] ?? false) === true) {
            return;
        }

        if ($page->sections()->where('section_type', $sectionType)->exists()) {
            throw ValidationException::withMessages([
                'newSectionType' => 'This section type can only appear once on the selected page.',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function defaultSettingsFor(string $sectionType): array
    {
        return collect($this->registry->sectionDefinition($sectionType)['fields'])
            ->mapWithKeys(fn (array $field): array => [
                $field['key'] => $field['type'] === 'tags' ? [] : null,
            ])
            ->all();
    }
}
