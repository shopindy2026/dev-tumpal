<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\StorefrontVisitorTrackingService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response;

class ProductController extends StorefrontController
{
    public function show(Request $request, string $handle): Response
    {
        $store = $this->currentStore();

        $product = Product::query()
            ->with(['images', 'specs', 'variants.images', 'collections'])
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->where('slug', $handle)
            ->firstOrFail();

        $request->attributes->set(StorefrontVisitorTrackingService::REQUEST_EVENT_ATTRIBUTE, [
            'type' => StorefrontVisitorTrackingService::EVENT_PRODUCT_VIEWED,
            'subject_id' => $product->id,
        ]);

        $relatedProducts = Product::query()
            ->with(['images', 'defaultVariant', 'variants'])
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->whereKeyNot($product->id)
            ->when(
                $product->collections->isNotEmpty(),
                fn ($query) => $query->whereHas('collectionItems', fn ($builder) => $builder->whereIn('collection_id', $product->collections->pluck('id')->all())),
                fn ($query) => $query->latest('updated_at'),
            )
            ->take(4)
            ->get();

        $defaultVariant = $product->variants->sortByDesc('is_default')->first();
        $variantBuilder = is_array($product->variant_builder_json) ? $product->variant_builder_json : [];
        $variantGroups = $this->variantGroupsForProduct($product, $variantBuilder);

        return $this->storefrontInertia('ProductShow', [
            'product' => [
                'id' => $product->id,
                'title' => $product->title,
                'slug' => $product->slug,
                'descriptionHtml' => $this->sanitizeStorefrontHtml($product->description_html),
                'productType' => $product->product_type,
                'hasVariants' => (bool) $product->has_variants,
                'priceAmount' => (int) ($defaultVariant?->price_amount ?? $product->price_amount),
                'compareAtPriceAmount' => $defaultVariant?->compare_at_price_amount ?? $product->compare_at_price_amount,
                'defaultVariantId' => $defaultVariant?->id,
                'variantGroups' => $variantGroups,
                'variants' => $product->variants
                    ->map(fn (ProductVariant $variant): array => [
                        'id' => $variant->id,
                        'label' => $variant->label(),
                        'option1Value' => $variant->option1_value,
                        'option2Value' => $variant->option2_value,
                        'option3Value' => $variant->option3_value,
                        'groupValues' => [
                            'warna' => $variant->option1_value,
                            'ukuran' => $variant->option2_value,
                            'lainnya' => $variant->option3_value,
                        ],
                        'priceAmount' => (int) ($variant->price_amount ?? $product->price_amount),
                        'compareAtPriceAmount' => $variant->compare_at_price_amount,
                        'availableQuantity' => max(0, (int) $variant->stock_on_hand - (int) $variant->reserved_quantity),
                        'images' => $this->variantImagesForStorefront($product, $variant),
                    ])
                    ->values()
                    ->all(),
                'gallery' => $product->images
                    ->map(static fn ($image): array => [
                        'url' => $image->url,
                        'altText' => $image->alt_text,
                    ])
                    ->values()
                    ->all(),
                'specs' => $product->specs
                    ->map(static fn ($spec): array => [
                        'key' => $spec->key,
                        'label' => Str::headline(str_replace('_', ' ', $spec->key)),
                        'value' => $spec->value,
                    ])
                    ->values()
                    ->all(),
                'relatedProducts' => $relatedProducts
                    ->map(fn (Product $relatedProduct): array => $this->productSummaryPayload($relatedProduct))
                    ->values()
                    ->all(),
            ],
        ]);
    }

    /**
     * @param  array<string, mixed>  $variantBuilder
     * @return array<int, array<string, mixed>>
     */
    private function variantGroupsForProduct(Product $product, array $variantBuilder): array
    {
        $activeGroups = array_values(array_filter(
            (array) ($variantBuilder['active_groups'] ?? []),
            static fn (mixed $group): bool => in_array($group, ['warna', 'ukuran', 'lainnya'], true),
        ));

        if ($activeGroups === []) {
            $activeGroups = array_values(array_filter([
                filled($product->option1_name) ? 'warna' : null,
                filled($product->option2_name) ? 'ukuran' : null,
                $product->variants->pluck('option3_value')->filter()->isNotEmpty() ? 'lainnya' : null,
            ]));
        }

        $labels = [
            'warna' => 'Warna',
            'ukuran' => 'Ukuran',
            'lainnya' => collect((array) ($variantBuilder['lainnya'] ?? []))
                ->filter(fn (mixed $row): bool => is_array($row))
                ->map(fn (array $row): ?string => filled($row['group_name'] ?? null) ? (string) $row['group_name'] : null)
                ->filter()
                ->first() ?? 'Lainnya',
        ];

        return collect($activeGroups)
            ->map(function (string $group) use ($product, $variantBuilder, $labels): array {
                $values = collect((array) ($variantBuilder[$group] ?? []))
                    ->filter(fn (mixed $row): bool => is_array($row))
                    ->map(function (array $row) use ($product, $group): ?array {
                        $value = filled($row['value'] ?? null) ? trim((string) $row['value']) : null;

                        if ($value === null) {
                            return null;
                        }

                        $images = $product->variantBuilderImages(group: $group, value: $value)
                            ->map(static fn ($image): array => [
                                'url' => $image->url,
                                'altText' => $image->alt_text,
                            ])
                            ->values()
                            ->all();

                        return [
                            'value' => $value,
                            'image_url' => $images[0]['url'] ?? null,
                            'image_alt_text' => $row['image_alt_text'] ?? $value,
                            'images' => $images,
                        ];
                    })
                    ->filter()
                    ->values();

                if ($values->isEmpty()) {
                    $column = match ($group) {
                        'warna' => 'option1_value',
                        'ukuran' => 'option2_value',
                        default => 'option3_value',
                    };

                    $values = $product->variants
                        ->pluck($column)
                        ->filter()
                        ->unique()
                        ->values()
                        ->map(fn (string $value): array => [
                            'value' => $value,
                            'image_url' => null,
                            'image_alt_text' => $value,
                        ]);
                }

                return [
                    'key' => $group,
                    'label' => $labels[$group],
                    'values' => $values->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{url: string, altText: ?string}>
     */
    private function variantImagesForStorefront(Product $product, ProductVariant $variant): array
    {
        if ($variant->images->isNotEmpty()) {
            return $variant->images
                ->map(static fn ($image): array => [
                    'url' => $image->url,
                    'altText' => $image->alt_text,
                ])
                ->values()
                ->all();
        }

        $variantBuilderImages = $product->variantBuilderImagesForValues(
            option1Value: $variant->option1_value,
            option2Value: $variant->option2_value,
            option3Value: $variant->option3_value,
        );

        if ($variantBuilderImages->isNotEmpty()) {
            return $variantBuilderImages
                ->map(static fn ($image): array => [
                    'url' => $image->url,
                    'altText' => $image->alt_text,
                ])
                ->all();
        }

        return $product->images
            ->map(static fn ($image): array => [
                'url' => $image->url,
                'altText' => $image->alt_text,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function productSummaryPayload(Product $product): array
    {
        $defaultVariant = $product->defaultVariant ?: $product->variants->sortByDesc('is_default')->first();

        return [
            'id' => $product->id,
            'title' => $product->title,
            'slug' => $product->slug,
            'productType' => $product->product_type,
            'hasVariants' => (bool) $product->has_variants,
            'priceAmount' => (int) ($defaultVariant?->price_amount ?? $product->price_amount),
            'compareAtPriceAmount' => $defaultVariant?->compare_at_price_amount ?? $product->compare_at_price_amount,
            'imageUrl' => $product->resolvedThumbnailUrl(),
            'url' => '/products/'.$product->slug,
        ];
    }
}
