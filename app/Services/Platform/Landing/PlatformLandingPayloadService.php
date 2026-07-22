<?php

namespace App\Services\Platform\Landing;

use App\Models\PlatformSitePage;

class PlatformLandingPayloadService
{
    /**
     * @return array<string, mixed>
     */
    public function draftPagePayload(PlatformSitePage $page): array
    {
        $page->loadMissing('sections');

        return [
            'page_key' => $page->page_key,
            'page_type' => $page->page_type,
            'name' => $page->name,
            'slug' => $page->slug,
            'is_enabled' => $page->is_enabled,
            'locale_visibility' => $page->locale_visibility_json ?? ['id' => true, 'en' => true],
            'seo' => [
                'title_id' => $page->seo_title_id,
                'title_en' => $page->seo_title_en,
                'description_id' => $page->seo_description_id,
                'description_en' => $page->seo_description_en,
                'og_title_id' => $page->og_title_id,
                'og_title_en' => $page->og_title_en,
                'og_description_id' => $page->og_description_id,
                'og_description_en' => $page->og_description_en,
                'og_image' => $page->og_image,
                'is_noindex' => $page->is_noindex,
            ],
            'sections' => $page->sections
                ->sortBy('sort_order')
                ->values()
                ->map(fn ($section): array => [
                    'id' => $section->id,
                    'section_type' => $section->section_type,
                    'section_key' => $section->section_key,
                    'sort_order' => $section->sort_order,
                    'is_enabled' => $section->is_enabled,
                    'settings' => $section->draft_settings_json ?? [],
                ])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function publishedPagePayload(PlatformSitePage $page): array
    {
        $draft = $this->draftPagePayload($page);

        $draft['sections'] = $page->sections
            ->sortBy('sort_order')
            ->values()
            ->map(fn ($section): array => [
                'id' => $section->id,
                'section_type' => $section->section_type,
                'section_key' => $section->section_key,
                'sort_order' => $section->sort_order,
                'is_enabled' => $section->is_enabled,
                'settings' => $section->published_settings_json ?? [],
            ])
            ->all();

        return $draft;
    }
}
