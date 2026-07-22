<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreTheme;
use App\Services\MerchantAccessService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Response;

class HomeController extends StorefrontController
{
    public function __invoke(): Response
    {
        $store = $this->currentStore();
        $theme = $this->themeService->ensureForStore($store);
        $publishedSettings = is_array($theme->published_settings_json) ? $theme->published_settings_json : [];

        return $this->homeResponse($store, $theme, $publishedSettings);
    }

    public function preview(Request $request, Store $store, AdminStoreResolver $adminStoreResolver, MerchantAccessService $merchantAccessService): Response
    {
        $membership = $adminStoreResolver->resolveMembership($request->user());

        abort_unless(
            $membership?->store_id === $store->id
            && $merchantAccessService->canAccessModule($membership, MerchantAccessService::MODULE_THEME),
            404,
        );

        $this->currentStore->set($store);

        $theme = $this->themeService->ensureForStore($store);
        $draftSettings = is_array($theme->draft_settings_json) ? $theme->draft_settings_json : [];

        return $this->homeResponse($store, $theme, $draftSettings, true);
    }

    /**
     * @param  array<string, mixed>  $themeSettings
     */
    private function homeResponse(Store $store, StoreTheme $theme, array $themeSettings, bool $isPreview = false): Response
    {
        $sections = collect(Arr::get($themeSettings, 'sections', []))
            ->map(fn (mixed $section): ?array => $this->resolveSection($store, $section))
            ->filter()
            ->values()
            ->all();

        return $this->storefrontInertiaForStore($store, $theme, 'Home', [
            'homepageSections' => $sections,
        ], $isPreview);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveSection(Store $store, mixed $section): ?array
    {
        if (! is_array($section)) {
            return null;
        }

        $type = (string) ($section['type'] ?? '');
        $settings = is_array($section['settings'] ?? null) ? $section['settings'] : [];

        if (! ($settings['enabled'] ?? true)) {
            return null;
        }

        $resolved = match ($type) {
            'announcement_bar' => $this->announcementBarSection($settings),
            'hero' => $this->heroSection($settings),
            'collections_grid' => $this->collectionsGridSection($store, $settings),
            'featured_products' => $this->featuredProductsSection($store, $settings),
            'benefits_icons' => $this->benefitsSection($settings),
            'promo_banner' => $this->promoBannerSection($settings),
            'testimonials' => $this->testimonialsSection($settings),
            'story_block' => $this->storySection($settings),
            'faq' => $this->faqSection($settings),
            'gallery_ugc' => $this->gallerySection($settings),
            'footer_cta' => $this->footerCtaSection($settings),
            default => null,
        };

        if ($resolved === null) {
            return null;
        }

        $id = trim((string) ($section['id'] ?? ''));

        if ($id !== '') {
            $resolved['id'] = $id;
        }

        return $resolved;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function announcementBarSection(array $settings): ?array
    {
        $text = trim((string) ($settings['text'] ?? ''));

        if ($text === '') {
            return null;
        }

        return [
            'type' => 'announcement_bar',
            'settings' => [
                'text' => $text,
                'link_label' => trim((string) ($settings['link_label'] ?? '')),
                'link_url' => trim((string) ($settings['link_url'] ?? '')),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function heroSection(array $settings): ?array
    {
        $heading = trim((string) ($settings['heading'] ?? ''));
        $subheading = trim((string) ($settings['subheading'] ?? ''));

        if ($heading === '' && $subheading === '') {
            return null;
        }

        return [
            'type' => 'hero',
            'settings' => [
                'eyebrow' => trim((string) ($settings['eyebrow'] ?? '')),
                'heading' => $heading,
                'subheading' => $subheading,
                'primary_cta_label' => trim((string) ($settings['primary_cta_label'] ?? '')),
                'primary_cta_url' => trim((string) ($settings['primary_cta_url'] ?? '')),
                'secondary_cta_label' => trim((string) ($settings['secondary_cta_label'] ?? '')),
                'secondary_cta_url' => trim((string) ($settings['secondary_cta_url'] ?? '')),
                'image_url' => trim((string) ($settings['image_url'] ?? '')),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function collectionsGridSection(Store $store, array $settings): ?array
    {
        $collectionIds = collect($settings['collection_ids'] ?? [])->map(static fn (mixed $id): int => (int) $id)->filter()->values()->all();
        $maxItems = max(1, min(8, (int) ($settings['max_items'] ?? 4)));

        $collections = StoreCollection::query()
            ->withCount(['products' => static fn ($query) => $query->where('products.status', 'active')])
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->when(
                $collectionIds !== [],
                fn ($query) => $query->whereIn('id', $collectionIds),
                fn ($query) => $query->latest('updated_at'),
            )
            ->get();

        if ($collectionIds !== []) {
            $collections = $collections->sortBy(static fn (StoreCollection $collection): int => array_search($collection->id, $collectionIds, true) ?: 0)->values();
        }

        $collections = $collections->take($maxItems)->values();

        if ($collections->isEmpty()) {
            $demoCollections = $this->demoCollectionItems($settings, $maxItems);

            if ($demoCollections === []) {
                return null;
            }

            return [
                'type' => 'collections_grid',
                'settings' => [
                    'heading' => trim((string) ($settings['heading'] ?? 'Featured collections')),
                ],
                'collections' => $demoCollections,
            ];
        }

        return [
            'type' => 'collections_grid',
            'settings' => [
                'heading' => trim((string) ($settings['heading'] ?? 'Featured collections')),
            ],
            'collections' => $collections
                ->map(static fn (StoreCollection $collection): array => [
                    'id' => $collection->id,
                    'name' => $collection->name,
                    'slug' => $collection->slug,
                    'description' => $collection->description,
                    'imageUrl' => $collection->image_url,
                    'productsCount' => $collection->products_count,
                    'url' => '/collections/'.$collection->slug,
                ])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function featuredProductsSection(Store $store, array $settings): ?array
    {
        $productIds = collect($settings['product_ids'] ?? [])->map(static fn (mixed $id): int => (int) $id)->filter()->values()->all();
        $sourceCollectionId = isset($settings['source_collection_id']) && $settings['source_collection_id'] !== '' ? (int) $settings['source_collection_id'] : null;
        $maxItems = max(1, min(8, (int) ($settings['max_items'] ?? 4)));

        $query = Product::query()
            ->with(['images', 'defaultVariant', 'variants'])
            ->where('store_id', $store->id)
            ->where('status', 'active');

        if ($productIds !== []) {
            $products = $query->whereIn('id', $productIds)->get();
            $products = $products
                ->sortBy(static fn (Product $product): int => array_search($product->id, $productIds, true) ?: 0)
                ->values();
        } elseif ($sourceCollectionId !== null && $sourceCollectionId > 0) {
            $products = $query
                ->whereHas('collectionItems', static fn ($builder) => $builder->where('collection_id', $sourceCollectionId))
                ->get();
        } else {
            $products = $query->latest('updated_at')->take($maxItems)->get();
        }

        $products = $products->take($maxItems)->values();

        if ($products->isEmpty()) {
            $demoProducts = $this->demoProductItems($settings, $maxItems);

            if ($demoProducts === []) {
                return null;
            }

            return [
                'type' => 'featured_products',
                'settings' => [
                    'eyebrow' => trim((string) ($settings['eyebrow'] ?? '')),
                    'heading' => trim((string) ($settings['heading'] ?? 'Featured products')),
                    'cta_label' => trim((string) ($settings['cta_label'] ?? '')),
                    'cta_url' => trim((string) ($settings['cta_url'] ?? '')),
                ],
                'products' => $demoProducts,
            ];
        }

        return [
            'type' => 'featured_products',
            'settings' => [
                'eyebrow' => trim((string) ($settings['eyebrow'] ?? '')),
                'heading' => trim((string) ($settings['heading'] ?? 'Featured products')),
                'cta_label' => trim((string) ($settings['cta_label'] ?? '')),
                'cta_url' => trim((string) ($settings['cta_url'] ?? '')),
            ],
            'products' => $products
                ->map(static fn (Product $product): array => [
                    'id' => $product->id,
                    'title' => $product->title,
                    'slug' => $product->slug,
                    'productType' => $product->product_type,
                    'priceAmount' => $product->defaultVariant?->price_amount ?? $product->price_amount,
                    'compareAtPriceAmount' => $product->defaultVariant?->compare_at_price_amount ?? $product->compare_at_price_amount,
                    'imageUrl' => $product->images->first()?->url,
                    'url' => '/products/'.$product->slug,
                    'hasVariants' => $product->has_variants,
                ])
                ->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function benefitsSection(array $settings): ?array
    {
        $items = collect($settings['items'] ?? [])
            ->filter(static fn (mixed $item): bool => is_array($item) && trim((string) ($item['text'] ?? '')) !== '')
            ->map(static fn (array $item): array => [
                'icon' => trim((string) ($item['icon'] ?? '')),
                'text' => trim((string) ($item['text'] ?? '')),
                'subtext' => trim((string) ($item['subtext'] ?? '')),
            ])
            ->values();

        if ($items->isEmpty()) {
            return null;
        }

        return [
            'type' => 'benefits_icons',
            'settings' => [
                'heading' => trim((string) ($settings['heading'] ?? 'Why shoppers trust you')),
            ],
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function promoBannerSection(array $settings): ?array
    {
        $title = trim((string) ($settings['title'] ?? ''));
        $text = trim((string) ($settings['text'] ?? ''));

        if ($title === '' && $text === '') {
            return null;
        }

        return [
            'type' => 'promo_banner',
            'settings' => [
                'eyebrow' => trim((string) ($settings['eyebrow'] ?? '')),
                'title' => $title,
                'text' => $text,
                'cta_label' => trim((string) ($settings['cta_label'] ?? '')),
                'cta_url' => trim((string) ($settings['cta_url'] ?? '')),
                'image_url' => trim((string) ($settings['image_url'] ?? '')),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function testimonialsSection(array $settings): ?array
    {
        $items = collect($settings['items'] ?? [])
            ->filter(static fn (mixed $item): bool => is_array($item) && trim((string) ($item['quote'] ?? '')) !== '')
            ->map(static fn (array $item): array => [
                'quote' => trim((string) ($item['quote'] ?? '')),
                'author' => trim((string) ($item['author'] ?? '')),
            ])
            ->values();

        if ($items->isEmpty()) {
            return null;
        }

        return [
            'type' => 'testimonials',
            'settings' => [
                'heading' => trim((string) ($settings['heading'] ?? 'Loved by customers')),
            ],
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function storySection(array $settings): ?array
    {
        $heading = trim((string) ($settings['heading'] ?? ''));
        $text = trim((string) ($settings['text'] ?? ''));

        if ($heading === '' && $text === '') {
            return null;
        }

        return [
            'type' => 'story_block',
            'settings' => [
                'eyebrow' => trim((string) ($settings['eyebrow'] ?? '')),
                'heading' => $heading,
                'text' => $text,
                'cta_label' => trim((string) ($settings['cta_label'] ?? '')),
                'cta_url' => trim((string) ($settings['cta_url'] ?? '')),
                'image_url' => trim((string) ($settings['image_url'] ?? '')),
                'anchor_id' => 'story',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function faqSection(array $settings): ?array
    {
        $items = collect($settings['items'] ?? [])
            ->filter(static fn (mixed $item): bool => is_array($item) && trim((string) ($item['question'] ?? '')) !== '')
            ->map(static fn (array $item): array => [
                'question' => trim((string) ($item['question'] ?? '')),
                'answer' => trim((string) ($item['answer'] ?? '')),
            ])
            ->values();

        if ($items->isEmpty()) {
            return null;
        }

        return [
            'type' => 'faq',
            'settings' => [
                'heading' => trim((string) ($settings['heading'] ?? 'Frequently asked questions')),
                'anchor_id' => 'faq',
            ],
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function gallerySection(array $settings): ?array
    {
        $items = collect($settings['items'] ?? [])
            ->filter(static fn (mixed $item): bool => is_array($item) && trim((string) ($item['image_url'] ?? '')) !== '')
            ->map(static fn (array $item): array => [
                'image_url' => trim((string) ($item['image_url'] ?? '')),
                'caption' => trim((string) ($item['caption'] ?? '')),
            ])
            ->values();

        if ($items->isEmpty()) {
            return null;
        }

        return [
            'type' => 'gallery_ugc',
            'settings' => [
                'eyebrow' => trim((string) ($settings['eyebrow'] ?? '')),
                'heading' => trim((string) ($settings['heading'] ?? 'Community gallery')),
            ],
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>|null
     */
    private function footerCtaSection(array $settings): ?array
    {
        $heading = trim((string) ($settings['heading'] ?? ''));
        $text = trim((string) ($settings['text'] ?? ''));
        $ctaLabel = trim((string) ($settings['cta_label'] ?? ''));
        $ctaUrl = trim((string) ($settings['cta_url'] ?? ''));

        if ($heading === '' && $text === '' && $ctaLabel === '') {
            return null;
        }

        return [
            'type' => 'footer_cta',
            'settings' => [
                'heading' => $heading,
                'text' => $text,
                'cta_label' => $ctaLabel,
                'cta_url' => $ctaUrl,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<int, array<string, mixed>>
     */
    private function demoCollectionItems(array $settings, int $maxItems): array
    {
        return collect($settings['items'] ?? [])
            ->filter(static fn (mixed $item): bool => is_array($item) && trim((string) ($item['name'] ?? '')) !== '')
            ->take($maxItems)
            ->map(static fn (array $item): array => [
                'name' => trim((string) ($item['name'] ?? '')),
                'description' => trim((string) ($item['description'] ?? '')),
                'imageUrl' => trim((string) ($item['image_url'] ?? '')),
                'url' => trim((string) ($item['url'] ?? '')) ?: '/collections',
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<int, array<string, mixed>>
     */
    private function demoProductItems(array $settings, int $maxItems): array
    {
        return collect($settings['items'] ?? [])
            ->filter(static fn (mixed $item): bool => is_array($item) && trim((string) ($item['title'] ?? '')) !== '')
            ->take($maxItems)
            ->map(static fn (array $item): array => [
                'title' => trim((string) ($item['title'] ?? '')),
                'priceAmount' => is_numeric($item['price_amount'] ?? null) ? (int) $item['price_amount'] : null,
                'imageUrl' => trim((string) ($item['image_url'] ?? '')),
                'url' => trim((string) ($item['url'] ?? '')) ?: '/collections',
            ])
            ->values()
            ->all();
    }
}
