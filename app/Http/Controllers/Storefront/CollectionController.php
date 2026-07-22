<?php

namespace App\Http\Controllers\Storefront;

use App\Models\Product;
use App\Models\StoreCollection;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Response;

class CollectionController extends StorefrontController
{
    public function index(Request $request): Response
    {
        $store = $this->currentStore();

        return $this->renderCollectionPage(
            request: $request,
            heading: 'Shop all products',
            description: 'Browse the full catalog with clean filters, quick add, and a mobile-first browsing flow.',
            collection: null,
            catalogCollections: StoreCollection::query()
                ->where('store_id', $store->id)
                ->where('status', 'active')
                ->latest('updated_at')
                ->take(6)
                ->get(),
        );
    }

    public function show(Request $request, string $handle): Response
    {
        $store = $this->currentStore();
        $collection = StoreCollection::query()
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->where('slug', $handle)
            ->firstOrFail();

        return $this->renderCollectionPage(
            request: $request,
            heading: $collection->name,
            description: $collection->description,
            collection: $collection,
            catalogCollections: StoreCollection::query()
                ->where('store_id', $store->id)
                ->where('status', 'active')
                ->latest('updated_at')
                ->take(6)
                ->get(),
        );
    }

    private function renderCollectionPage(
        Request $request,
        string $heading,
        ?string $description,
        ?StoreCollection $collection,
        Collection $catalogCollections,
    ): Response {
        $store = $this->currentStore();
        $selectedTypes = $this->normalizedQueryValues($request, 'types');
        $selectedOptionValues = $this->normalizedQueryValues($request, 'options');
        $selectedStock = $this->normalizedQueryValues(
            $request,
            'stock',
            static fn (string $value): bool => in_array($value, ['in_stock', 'out_of_stock'], true),
        );
        $sort = in_array((string) $request->input('sort'), ['featured', 'newest', 'price_low_high', 'price_high_low'], true)
            ? (string) $request->input('sort')
            : ($collection === null ? 'newest' : 'featured');

        $facetProducts = $this->baseProductQuery($collection)
            ->with('variants')
            ->get();

        $availableOptionValues = $facetProducts
            ->flatMap(static fn (Product $product): array => $product->variants
                ->flatMap(static fn ($variant): array => array_values(array_filter([
                    $variant->option1_value,
                    $variant->option2_value,
                ])))
                ->all())
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $availableTypes = $facetProducts
            ->pluck('product_type')
            ->filter()
            ->unique()
            ->map(static fn (string $value): array => [
                'value' => $value,
                'label' => match ($value) {
                    'fashion' => 'Fashion',
                    'skincare' => 'Skincare',
                    default => 'Other',
                },
            ])
            ->values();

        $products = $this->filteredProductQuery($collection, $selectedTypes, $selectedOptionValues, $selectedStock, $sort)
            ->paginate(12)
            ->appends($this->normalizedFilterQuery($selectedTypes, $selectedOptionValues, $selectedStock, $sort));

        $quickAddProducts = collect($products->items())
            ->map(fn (Product $product): array => $this->quickAddPayload($product))
            ->values()
            ->all();

        return $this->storefrontInertia('CollectionShow', [
            'collectionPage' => [
                'heading' => $heading,
                'description' => $description,
                'currentCollection' => $collection === null ? null : $this->collectionPayload($collection),
                'catalogCollections' => $catalogCollections
                    ->map(fn (StoreCollection $catalogCollection): array => $this->collectionPayload($catalogCollection))
                    ->values()
                    ->all(),
                'products' => $this->productPaginationPayload($products),
                'quickAddProducts' => $quickAddProducts,
                'filters' => [
                    'availableTypes' => $availableTypes->all(),
                    'availableOptionValues' => $availableOptionValues->all(),
                    'selectedTypes' => $selectedTypes,
                    'selectedOptionValues' => $selectedOptionValues,
                    'selectedStock' => $selectedStock,
                    'selectedSort' => $sort,
                    'sortOptions' => [
                        'featured' => $collection === null ? 'Featured' : 'Collection order',
                        'newest' => 'Newest',
                        'price_low_high' => 'Price: Low to high',
                        'price_high_low' => 'Price: High to low',
                    ],
                ],
            ],
        ]);
    }

    /**
     * @param  callable(string): bool|null  $allowed
     * @return array<int, string>
     */
    private function normalizedQueryValues(Request $request, string $key, ?callable $allowed = null): array
    {
        $values = collect((array) $request->query($key, []))
            ->map(static fn (mixed $value): string => trim((string) $value))
            ->filter()
            ->unique()
            ->values();

        if ($allowed !== null) {
            $values = $values->filter($allowed)->values();
        }

        return $values->all();
    }

    /**
     * @param  array<int, string>  $selectedTypes
     * @param  array<int, string>  $selectedOptionValues
     * @param  array<int, string>  $selectedStock
     * @return array<string, array<int, string>|string>
     */
    private function normalizedFilterQuery(
        array $selectedTypes,
        array $selectedOptionValues,
        array $selectedStock,
        string $sort,
    ): array {
        $query = [
            'sort' => $sort,
        ];

        if ($selectedTypes !== []) {
            $query['types'] = $selectedTypes;
        }

        if ($selectedOptionValues !== []) {
            $query['options'] = $selectedOptionValues;
        }

        if ($selectedStock !== []) {
            $query['stock'] = $selectedStock;
        }

        return $query;
    }

    private function baseProductQuery(?StoreCollection $collection): Builder
    {
        $query = Product::query()
            ->where('store_id', $this->currentStore()->id)
            ->where('status', 'active');

        if ($collection !== null) {
            $query->whereHas('collectionItems', static fn (Builder $builder) => $builder->where('collection_id', $collection->id));
        }

        return $query;
    }

    /**
     * @param  array<int, string>  $selectedTypes
     * @param  array<int, string>  $selectedOptionValues
     * @param  array<int, string>  $selectedStock
     */
    private function filteredProductQuery(
        ?StoreCollection $collection,
        array $selectedTypes,
        array $selectedOptionValues,
        array $selectedStock,
        string $sort,
    ): Builder {
        $effectivePriceSql = 'COALESCE((SELECT MIN(COALESCE(product_variants.price_amount, products.price_amount)) FROM product_variants WHERE product_variants.product_id = products.id), products.price_amount)';

        $query = $this->baseProductQuery($collection)
            ->with(['images', 'defaultVariant', 'variants'])
            ->when(
                $selectedTypes !== [],
                static fn (Builder $builder) => $builder->whereIn('product_type', $selectedTypes),
            )
            ->when(
                $selectedOptionValues !== [],
                static fn (Builder $builder) => $builder->whereHas('variants', static function (Builder $variantQuery) use ($selectedOptionValues): void {
                    $variantQuery->whereIn('option1_value', $selectedOptionValues)
                        ->orWhereIn('option2_value', $selectedOptionValues);
                }),
            );

        if ($selectedStock === ['in_stock']) {
            $query->whereHas('variants', static fn (Builder $builder) => $builder->whereRaw('stock_on_hand > reserved_quantity'));
        }

        if ($selectedStock === ['out_of_stock']) {
            $query->whereDoesntHave('variants', static fn (Builder $builder) => $builder->whereRaw('stock_on_hand > reserved_quantity'));
        }

        return match ($sort) {
            'featured' => $collection !== null
                ? $query->orderByRaw('(SELECT position FROM collection_products WHERE collection_products.collection_id = ? AND collection_products.product_id = products.id LIMIT 1) ASC', [$collection->id])
                : $query->latest('updated_at'),
            'price_low_high' => $query->orderByRaw($effectivePriceSql.' asc')->latest('updated_at'),
            'price_high_low' => $query->orderByRaw($effectivePriceSql.' desc')->latest('updated_at'),
            default => $query->latest('updated_at'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function quickAddPayload(Product $product): array
    {
        $defaultVariant = $product->defaultVariant ?: $product->variants->sortByDesc('is_default')->first();
        $resolvedImage = $product->images->first();

        return [
            'id' => $product->id,
            'title' => $product->title,
            'slug' => $product->slug,
            'has_variants' => (bool) $product->has_variants,
            'default_variant_id' => $defaultVariant?->id,
            'price_amount' => (int) ($defaultVariant?->price_amount ?? $product->price_amount),
            'image_url' => $resolvedImage?->url,
            'variants' => $product->variants
                ->map(static fn ($variant): array => [
                    'id' => $variant->id,
                    'label' => $variant->label(),
                    'price_amount' => (int) ($variant->price_amount ?? $product->price_amount),
                    'is_in_stock' => ((int) $variant->stock_on_hand - (int) $variant->reserved_quantity) > 0,
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function collectionPayload(StoreCollection $collection): array
    {
        return [
            'id' => $collection->id,
            'name' => $collection->name,
            'slug' => $collection->slug,
            'description' => $collection->description,
            'imageUrl' => $collection->image_url,
            'url' => '/collections/'.$collection->slug,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function productPaginationPayload(LengthAwarePaginator $products): array
    {
        return [
            'data' => collect($products->items())
                ->map(fn (Product $product): array => $this->productPayload($product))
                ->values()
                ->all(),
            'pagination' => [
                'currentPage' => $products->currentPage(),
                'firstItem' => $products->firstItem(),
                'lastItem' => $products->lastItem(),
                'total' => $products->total(),
                'perPage' => $products->perPage(),
                'hasMorePages' => $products->hasMorePages(),
                'previousPageUrl' => $products->previousPageUrl(),
                'nextPageUrl' => $products->nextPageUrl(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(Product $product): array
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
            'imageUrl' => $product->images->first()?->url,
            'url' => '/products/'.$product->slug,
        ];
    }
}
