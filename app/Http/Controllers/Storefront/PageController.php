<?php

namespace App\Http\Controllers\Storefront;

use App\Models\StorePage;
use Inertia\Response;

class PageController extends StorefrontController
{
    public function show(string $slug): Response
    {
        $store = $this->currentStore();
        $normalizedSlug = trim(strtolower($slug));

        $page = StorePage::query()
            ->where('store_id', $store->id)
            ->where('is_enabled', true)
            ->where('type', $normalizedSlug)
            ->first();

        if ($page !== null) {
            return $this->storefrontInertia('PageShow', [
                'storePage' => [
                    'slug' => $normalizedSlug,
                    'title' => $page->title,
                    'contentHtml' => $this->sanitizeStorefrontHtml($page->content_html),
                    'fallbackCopy' => null,
                ],
            ]);
        }

        if ($normalizedSlug === 'about') {
            $theme = $this->themeService->ensureForStore($store);
            $sections = is_array($theme->published_settings_json) ? ($theme->published_settings_json['sections'] ?? []) : [];
            $storySection = collect($sections)->first(static fn (mixed $section): bool => is_array($section) && ($section['type'] ?? null) === 'story_block');
            $storySettings = is_array($storySection['settings'] ?? null) ? $storySection['settings'] : [];

            return $this->storefrontInertia('PageShow', [
                'storePage' => [
                    'slug' => 'about',
                    'title' => 'About '.$store->name,
                    'contentHtml' => null,
                    'fallbackCopy' => trim((string) ($storySettings['text'] ?? '')) !== ''
                        ? trim((string) ($storySettings['text'] ?? ''))
                        : $store->name.' is building a clean storefront experience with products, policy pages, and customer support details that will keep improving over time.',
                ],
            ]);
        }

        abort(404);
    }
}
