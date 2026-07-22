<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\MediaStorageService;
use App\Services\StockMovementRecorder;
use App\Support\AdminStoreResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    private const DEFAULT_WEIGHT_GRAMS = 500;

    public function __construct(
        private readonly MediaStorageService $mediaStorageService,
        private readonly StockMovementRecorder $stockMovementRecorder,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $stock = (string) $request->query('stock', '');
        $productType = (string) $request->query('product_type', '');

        $query = Product::query()
            ->where('store_id', $store->id)
            ->with([
                'images:id,product_id,url,position,alt_text',
                'variants:id,product_id,price_amount,stock_on_hand',
            ])
            ->orderByDesc('updated_at');

        if ($search !== '') {
            $query->where('title', 'like', '%'.$search.'%');
        }

        if (in_array($status, ['draft', 'active'], true)) {
            $query->where('status', $status);
        }

        if (in_array($stock, ['in_stock', 'out_of_stock'], true)) {
            if ($stock === 'in_stock') {
                $query->whereHas('variants', function (Builder $builder): void {
                    $builder->where('stock_on_hand', '>', 0);
                });
            } else {
                $query->whereDoesntHave('variants', function (Builder $builder): void {
                    $builder->where('stock_on_hand', '>', 0);
                });
            }
        }

        if (in_array($productType, ['fashion', 'skincare', 'general'], true)) {
            $query->where('product_type', $productType);
        }

        return view('admin.products.index', [
            'products' => $query->get(),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'stock' => $stock,
                'product_type' => $productType,
            ],
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        return view('admin.products.form', [
            'store' => $store,
            'product' => null,
            'specValues' => [],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $product = $this->saveProduct($request, $store);

        return redirect()
            ->to("/admin/products/{$product->id}/edit")
            ->with('status', 'Product saved');
    }

    public function bulk(Request $request): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $validated = $request->validate([
            'action' => ['required', 'in:archive,delete'],
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer'],
        ]);

        $productIds = collect($validated['product_ids'])
            ->map(static fn (mixed $productId): int => (int) $productId)
            ->filter(static fn (int $productId): bool => $productId > 0)
            ->unique()
            ->values();

        if ($productIds->isEmpty()) {
            return redirect()
                ->to('/admin/products')
                ->with('status', 'No products selected');
        }

        $products = Product::query()
            ->where('store_id', $store->id)
            ->whereIn('id', $productIds->all())
            ->get();

        abort_unless($products->count() === $productIds->count(), 404);

        DB::transaction(function () use ($products, $validated): void {
            if ($validated['action'] === 'archive') {
                Product::query()
                    ->whereIn('id', $products->pluck('id'))
                    ->update(['status' => 'archived']);

                return;
            }

            foreach ($products as $product) {
                $product->delete();
            }
        });

        return redirect()
            ->to('/admin/products')
            ->with('status', $validated['action'] === 'archive' ? 'Products archived' : 'Products deleted');
    }

    public function edit(Request $request, Product $product): View|RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $this->ensureProductBelongsToStore($product, $store);

        $product->load([
            'images',
            'variants.images',
            'specs',
        ]);

        return view('admin.products.form', [
            'store' => $store,
            'product' => $product,
            'specValues' => $product->specs->pluck('value', 'key')->all(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $this->ensureProductBelongsToStore($product, $store);

        $savedProduct = $this->saveProduct($request, $store, $product);

        return redirect()
            ->to("/admin/products/{$savedProduct->id}/edit")
            ->with('status', 'Product updated');
    }

    public function duplicate(Request $request, Product $product): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $this->ensureProductBelongsToStore($product, $store);

        $duplicate = $this->duplicateProduct($product, $store);

        return redirect()
            ->to("/admin/products/{$duplicate->id}/edit")
            ->with('status', 'Product duplicated');
    }

    public function duplicateProduct(Product $product, Store $store): Product
    {
        $this->ensureProductBelongsToStore($product, $store);

        return DB::transaction(function () use ($product, $store): Product {
            $source = $product->load([
                'images',
                'variants.images',
                'specs',
            ]);

            $copy = $source->replicate();
            $copy->store_id = $store->id;
            $copy->status = 'draft';
            $copy->kode_barang = null;
            $copy->slug = $this->generateUniqueSlug($store->id, $source->title, null);
            $copy->variant_builder_json = $source->variant_builder_json;
            $copy->save();

            $imageRows = $source->images
                ->map(static fn ($image): array => [
                    'url' => $image->url,
                    'alt_text' => $image->alt_text,
                    'position' => $image->position,
                ])
                ->all();

            if ($imageRows !== []) {
                $copy->images()->createMany($imageRows);
            }

            $specRows = $source->specs
                ->map(static fn ($spec): array => [
                    'key' => $spec->key,
                    'value' => $spec->value,
                    'position' => $spec->position,
                ])
                ->all();

            if ($specRows !== []) {
                $copy->specs()->createMany($specRows);
            }

            foreach ($source->variants as $variant) {
                $variantCopy = $copy->variants()->create([
                    'sku' => $variant->sku,
                    'option1_value' => $variant->option1_value,
                    'option2_value' => $variant->option2_value,
                    'option3_value' => $variant->option3_value,
                    'price_amount' => $variant->price_amount,
                    'cost_price' => $variant->cost_price,
                    'compare_at_price_amount' => $variant->compare_at_price_amount,
                    'weight_grams' => $variant->weight_grams,
                    'stock_on_hand' => $variant->stock_on_hand,
                    'reserved_quantity' => 0,
                    'is_default' => $variant->is_default,
                ]);

                $variantImageRows = $variant->images
                    ->map(static fn ($image): array => [
                        'url' => $image->url,
                        'alt_text' => $image->alt_text,
                        'position' => $image->position,
                    ])
                    ->all();

                if ($variantImageRows !== []) {
                    $variantCopy->images()->createMany($variantImageRows);
                }
            }

            return $copy;
        });
    }

    public function archive(Request $request, Product $product): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $this->ensureProductBelongsToStore($product, $store);

        $product->update(['status' => 'archived']);

        return redirect()
            ->to('/admin/products')
            ->with('status', 'Product archived');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $this->ensureProductBelongsToStore($product, $store);

        $product->delete();

        return redirect()
            ->to('/admin/products')
            ->with('status', 'Product deleted');
    }

    private function saveProduct(Request $request, Store $store, ?Product $product = null): Product
    {
        abort_unless($product === null || (int) $product->store_id === (int) $store->id, 404);

        $this->normalizeProductRequestInput($request);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'kode_barang' => ['required', 'string', 'max:80'],
            'description_html' => ['nullable', 'string'],
            'price_amount' => ['required', 'integer', 'min:0'],
            'cost_price' => ['required', 'integer', 'min:0'],
            'compare_at_price_amount' => ['nullable', 'integer', 'min:0'],
            'weight_grams' => ['required', 'integer', 'min:1'],
            'length_mm' => ['nullable', 'integer', 'min:0'],
            'width_mm' => ['nullable', 'integer', 'min:0'],
            'height_mm' => ['nullable', 'integer', 'min:0'],
            'status' => ['required', 'in:draft,active,archived'],
            'product_type' => ['required', 'in:fashion,skincare,general'],
            'has_variants' => ['nullable', 'boolean'],
            'track_inventory' => ['nullable', 'boolean'],
            'simple_stock' => ['nullable', 'integer', 'min:0'],
            'simple_sku' => ['nullable', 'string', 'max:80'],
            'variant_builder' => ['nullable', 'array'],
            'variant_builder.active_groups' => ['nullable', 'array'],
            'variant_builder.active_groups.*' => ['string', 'in:warna,ukuran,lainnya'],
            'variant_builder.warna' => ['nullable', 'array'],
            'variant_builder.warna.*.color_key' => ['nullable', 'string', 'max:40'],
            'variant_builder.warna.*.value' => ['nullable', 'string', 'max:60'],
            'variant_builder.warna.*.existing_url' => ['nullable', 'string', 'max:2048'],
            'variant_builder.warna.*.upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
            'variant_builder.warna.*.images' => ['nullable', 'array'],
            'variant_builder.warna.*.images.*.existing_url' => ['nullable', 'string', 'max:2048'],
            'variant_builder.warna.*.images.*.url' => ['nullable', 'string', 'max:2048'],
            'variant_builder.warna.*.images.*.upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
            'variant_builder.warna.*.images.*.alt_text' => ['nullable', 'string', 'max:200'],
            'variant_builder.warna.*.images.*.position' => ['nullable', 'integer', 'min:0'],
            'variant_builder.ukuran' => ['nullable', 'array'],
            'variant_builder.ukuran.*.value' => ['nullable', 'string', 'max:60'],
            'variant_builder.ukuran.*.existing_url' => ['nullable', 'string', 'max:2048'],
            'variant_builder.ukuran.*.upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
            'variant_builder.ukuran.*.images' => ['nullable', 'array'],
            'variant_builder.ukuran.*.images.*.existing_url' => ['nullable', 'string', 'max:2048'],
            'variant_builder.ukuran.*.images.*.url' => ['nullable', 'string', 'max:2048'],
            'variant_builder.ukuran.*.images.*.upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
            'variant_builder.ukuran.*.images.*.alt_text' => ['nullable', 'string', 'max:200'],
            'variant_builder.ukuran.*.images.*.position' => ['nullable', 'integer', 'min:0'],
            'variant_builder.lainnya' => ['nullable', 'array'],
            'variant_builder.lainnya.*.group_name' => ['nullable', 'string', 'max:60'],
            'variant_builder.lainnya.*.value' => ['nullable', 'string', 'max:60'],
            'variant_builder.lainnya.*.existing_url' => ['nullable', 'string', 'max:2048'],
            'variant_builder.lainnya.*.upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
            'variant_builder.lainnya.*.images' => ['nullable', 'array'],
            'variant_builder.lainnya.*.images.*.existing_url' => ['nullable', 'string', 'max:2048'],
            'variant_builder.lainnya.*.images.*.url' => ['nullable', 'string', 'max:2048'],
            'variant_builder.lainnya.*.images.*.upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
            'variant_builder.lainnya.*.images.*.alt_text' => ['nullable', 'string', 'max:200'],
            'variant_builder.lainnya.*.images.*.position' => ['nullable', 'integer', 'min:0'],
            'option1_name' => ['nullable', 'string', 'max:40'],
            'option2_name' => ['nullable', 'string', 'max:40'],
            'option1_values' => ['nullable', 'string'],
            'option2_values' => ['nullable', 'string'],
            'variant_rows' => ['nullable', 'array'],
            'variant_rows.*.id' => ['nullable', 'integer'],
            'variant_rows.*.option1_value' => ['nullable', 'string', 'max:60'],
            'variant_rows.*.option2_value' => ['nullable', 'string', 'max:60'],
            'variant_rows.*.option3_value' => ['nullable', 'string', 'max:60'],
            'variant_rows.*.sku' => ['nullable', 'string', 'max:80'],
            'variant_rows.*.price_amount' => ['nullable', 'integer', 'min:0'],
            'variant_rows.*.cost_price' => ['nullable', 'integer', 'min:0'],
            'variant_rows.*.compare_at_price_amount' => ['nullable', 'integer', 'min:0'],
            'variant_rows.*.weight_grams' => ['nullable', 'integer', 'min:1'],
            'variant_rows.*.stock_on_hand' => ['nullable', 'integer', 'min:0'],
            'product_images' => ['nullable', 'array'],
            'product_images.*.existing_url' => ['nullable', 'string', 'max:2048'],
            'product_images.*.url' => ['nullable', 'string', 'max:2048'],
            'product_images.*.upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
            'product_images.*.alt_text' => ['nullable', 'string', 'max:200'],
            'product_images.*.position' => ['nullable', 'integer', 'min:0'],
            'specs' => ['nullable', 'array'],
            'custom_specs' => ['nullable', 'array'],
            'custom_specs.*.key' => ['nullable', 'string', 'max:80'],
            'custom_specs.*.value' => ['nullable', 'string'],
            'set_as_homepage_main_product' => ['nullable', 'boolean'],
        ]);

        $hasVariants = $request->boolean('has_variants');
        [$option1Name, $option2Name, $variantBuilder, $variantRows] = $this->buildVariantRows(
            request: $request,
            hasVariants: $hasVariants,
            productType: (string) $validated['product_type'],
        );

        $specRows = $this->sanitizeSpecRows(
            specs: (array) ($validated['specs'] ?? []),
            customSpecs: (array) ($validated['custom_specs'] ?? []),
        );

        $uploadedImagePaths = [];
        $staleImagePaths = [];

        try {
            $savedProduct = DB::transaction(function () use (
                $store,
                $product,
                $validated,
                $hasVariants,
                $option1Name,
                $option2Name,
                $variantBuilder,
                $variantRows,
                $specRows,
                $request,
                &$uploadedImagePaths,
                &$staleImagePaths,
            ): Product {
                $target = $product ?? new Product;
                $target->store_id = $store->id;
                $target->status = (string) $validated['status'];
                $target->title = trim((string) $validated['title']);
                $target->kode_barang = $this->nullableString($validated['kode_barang'] ?? null);
                $target->slug = $this->generateUniqueSlug(
                    storeId: $store->id,
                    title: $target->title,
                    ignoreProductId: $target->exists ? $target->id : null,
                );
                $target->description_html = $this->nullableString($validated['description_html'] ?? null);
                $target->product_type = (string) $validated['product_type'];
                $target->has_variants = $hasVariants;
                $target->track_inventory = $request->boolean('track_inventory', true);
                $target->option1_name = $option1Name;
                $target->option2_name = $option2Name;
                $existingBuilderImagePaths = $this->extractVariantBuilderImagePaths((array) ($target->variant_builder_json ?? []));
                $target->price_amount = (int) $validated['price_amount'];
                $target->cost_price = $this->nullableInt($validated['cost_price'] ?? null);
                $target->compare_at_price_amount = $this->nullableInt($validated['compare_at_price_amount'] ?? null);
                $target->weight_grams = (int) $validated['weight_grams'];
                $target->length_mm = $this->nullableInt($validated['length_mm'] ?? null);
                $target->width_mm = $this->nullableInt($validated['width_mm'] ?? null);
                $target->height_mm = $this->nullableInt($validated['height_mm'] ?? null);
                $target->save();

                $existingImagePaths = $target->images()
                    ->get()
                    ->map(static fn ($image): ?string => $image->stored_url)
                    ->all();

                $productRows = $this->sanitizeImageRows(
                    request: $request,
                    rows: (array) ($validated['product_images'] ?? []),
                    store: $store,
                    product: $target,
                    uploadedImagePaths: $uploadedImagePaths,
                );

                $target->images()->delete();
                if ($productRows !== []) {
                    $target->images()->createMany($productRows);
                }

                $staleImagePaths = $this->mediaStorageService->managedPathsPendingDeletion(
                    existingValues: $existingImagePaths,
                    activeValues: array_column($productRows, 'url'),
                );

                $target->variant_builder_json = $this->persistVariantBuilderImages(
                    request: $request,
                    variantBuilder: $variantBuilder,
                    store: $store,
                    product: $target,
                    uploadedImagePaths: $uploadedImagePaths,
                );
                $target->save();

                $staleImagePaths = array_values(array_unique([
                    ...$staleImagePaths,
                    ...$this->mediaStorageService->managedPathsPendingDeletion(
                        existingValues: $existingBuilderImagePaths,
                        activeValues: $this->extractVariantBuilderImagePaths((array) ($target->variant_builder_json ?? [])),
                    ),
                ]));

                $target->specs()->delete();
                if ($specRows !== []) {
                    $target->specs()->createMany($specRows);
                }

                $this->syncVariants($target, $variantRows, $hasVariants, $request->user()?->id);

                if ($store->storefront_mode === 'single_product') {
                    $setAsMainProduct = $request->boolean('set_as_homepage_main_product');

                    if ($setAsMainProduct) {
                        $store->update(['hero_product_id' => $target->id]);
                    } elseif ($store->hero_product_id === $target->id) {
                        $store->update(['hero_product_id' => null]);
                    }
                }

                return $target->fresh([
                    'images',
                    'variants.images',
                    'specs',
                ]);
            });
        } catch (\Throwable $exception) {
            foreach ($uploadedImagePaths as $path) {
                $this->mediaStorageService->deleteIfManaged($path);
            }

            throw $exception;
        }

        foreach ($staleImagePaths as $path) {
            $this->mediaStorageService->deleteIfManaged($path);
        }

        return $savedProduct;
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?array<string, mixed>, 3: array<int, array<string, mixed>>}
     */
    private function buildVariantRows(Request $request, bool $hasVariants, string $productType): array
    {
        if (! $hasVariants) {
            return [
                null,
                null,
                null,
                [[
                    'id' => null,
                    'option1_value' => null,
                    'option2_value' => null,
                    'option3_value' => null,
                    'sku' => $this->nullableString($request->input('simple_sku')),
                    'price_amount' => null,
                    'cost_price' => null,
                    'compare_at_price_amount' => null,
                    'weight_grams' => self::DEFAULT_WEIGHT_GRAMS,
                    'stock_on_hand' => max(0, (int) $request->input('simple_stock', 0)),
                ]],
            ];
        }

        $submittedRows = $this->sanitizeVariantRows((array) $request->input('variant_rows', []));
        $variantBuilder = $this->sanitizeVariantBuilderPayload((array) $request->input('variant_builder', []));

        if (($variantBuilder['active_groups'] ?? []) === []) {
            [$option1Name, $option2Name, $legacyRows] = $this->buildLegacyVariantRows($request, $productType, $submittedRows);

            $this->ensureVariantRowsAreUnique($legacyRows);

            return [
                $option1Name,
                $option2Name,
                $this->legacyVariantBuilderFromRows($option1Name, $option2Name, $legacyRows),
                $this->normalizeVariantRowsForPersistence($legacyRows, $request),
            ];
        }

        if ($submittedRows === []) {
            $submittedRows = $this->generateVariantRowsFromBuilder($variantBuilder);
        }

        if ($submittedRows === []) {
            throw ValidationException::withMessages([
                'variants' => 'Add at least one variant value before generating variants.',
            ]);
        }

        $this->ensureVariantRowsAreUnique($submittedRows);
        $this->ensureRequiredVariantRowFields($submittedRows);

        [$option1Name, $option2Name] = $this->optionNamesFromVariantBuilder($variantBuilder, $productType);

        return [
            $option1Name,
            $option2Name,
            $variantBuilder,
            $this->normalizeVariantRowsForPersistence($submittedRows, $request),
        ];
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function sanitizeVariantRows(array $rows): array
    {
        $cleaned = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $normalized = [
                'id' => isset($row['id']) && is_numeric($row['id']) ? (int) $row['id'] : null,
                'option1_value' => $this->nullableString($row['option1_value'] ?? null),
                'option2_value' => $this->nullableString($row['option2_value'] ?? null),
                'option3_value' => $this->nullableString($row['option3_value'] ?? null),
                'sku' => $this->nullableString($row['sku'] ?? null),
                'price_amount' => $this->nullableInt($row['price_amount'] ?? null),
                'cost_price' => $this->nullableInt($row['cost_price'] ?? null),
                'compare_at_price_amount' => $this->nullableInt($row['compare_at_price_amount'] ?? null),
                'weight_grams' => $this->nullableInt($row['weight_grams'] ?? null),
                'stock_on_hand' => is_numeric($row['stock_on_hand'] ?? null)
                    ? max(0, (int) $row['stock_on_hand'])
                    : null,
            ];

            $isRowEmpty = $normalized['option1_value'] === null
                && $normalized['option2_value'] === null
                && $normalized['option3_value'] === null
                && $normalized['sku'] === null
                && $normalized['price_amount'] === null
                && $normalized['cost_price'] === null
                && $normalized['compare_at_price_amount'] === null;

            if ($isRowEmpty) {
                continue;
            }

            $cleaned[] = $normalized;
        }

        return $cleaned;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sanitizeVariantBuilderPayload(array $payload): array
    {
        $activeGroups = array_values(array_filter(
            array_map($this->nullableString(...), (array) ($payload['active_groups'] ?? [])),
            static fn (?string $group): bool => in_array($group, ['warna', 'ukuran', 'lainnya'], true),
        ));

        $builder = [
            'active_groups' => array_values(array_unique($activeGroups)),
            'warna' => [],
            'ukuran' => [],
            'lainnya' => [],
        ];

        foreach ((array) ($payload['warna'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $value = $this->nullableString($row['value'] ?? null);
            $colorKey = $this->nullableString($row['color_key'] ?? null);
            $existingUrl = $this->nullableString($row['existing_url'] ?? ($row['image_url'] ?? null));
            $images = $this->sanitizeVariantBuilderImagePayloadRows((array) ($row['images'] ?? []), $existingUrl, $value);

            if ($value === null && $colorKey === null && $images === []) {
                continue;
            }

            $builder['warna'][] = [
                'color_key' => $colorKey,
                'value' => $value,
                'existing_url' => $images[0]['url'] ?? null,
                'image_url' => $images[0]['url'] ?? null,
                'image_alt_text' => $images[0]['alt_text'] ?? $value,
                'images' => $images,
            ];
        }

        foreach ((array) ($payload['ukuran'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $value = $this->nullableString($row['value'] ?? null);
            $existingUrl = $this->nullableString($row['existing_url'] ?? ($row['image_url'] ?? null));
            $images = $this->sanitizeVariantBuilderImagePayloadRows((array) ($row['images'] ?? []), $existingUrl, $value);

            if ($value === null && $images === []) {
                continue;
            }

            $builder['ukuran'][] = [
                'value' => $value,
                'existing_url' => $images[0]['url'] ?? null,
                'image_url' => $images[0]['url'] ?? null,
                'image_alt_text' => $images[0]['alt_text'] ?? $value,
                'images' => $images,
            ];
        }

        foreach ((array) ($payload['lainnya'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $groupName = $this->nullableString($row['group_name'] ?? null);
            $value = $this->nullableString($row['value'] ?? null);
            $existingUrl = $this->nullableString($row['existing_url'] ?? ($row['image_url'] ?? null));
            $images = $this->sanitizeVariantBuilderImagePayloadRows((array) ($row['images'] ?? []), $existingUrl, $value);

            if ($groupName === null && $value === null && $images === []) {
                continue;
            }

            $builder['lainnya'][] = [
                'group_name' => $groupName,
                'value' => $value,
                'existing_url' => $images[0]['url'] ?? null,
                'image_url' => $images[0]['url'] ?? null,
                'image_alt_text' => $images[0]['alt_text'] ?? $value,
                'images' => $images,
            ];
        }

        if ($builder['active_groups'] === []) {
            foreach (['warna', 'ukuran', 'lainnya'] as $group) {
                if ($builder[$group] !== []) {
                    $builder['active_groups'][] = $group;
                }
            }
        }

        return $builder;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return array<int, array{url: string, alt_text: ?string, position: int}>
     */
    private function sanitizeVariantBuilderImagePayloadRows(array $rows, ?string $legacyUrl, ?string $defaultAltText): array
    {
        $cleaned = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $url = $this->nullableString($row['existing_url'] ?? ($row['url'] ?? null));

            if ($url === null) {
                continue;
            }

            $cleaned[] = [
                'url' => $url,
                'alt_text' => $this->nullableString($row['alt_text'] ?? null) ?? $defaultAltText,
                'position' => max(0, (int) ($row['position'] ?? count($cleaned))),
            ];
        }

        if ($cleaned === [] && $legacyUrl !== null) {
            $cleaned[] = [
                'url' => $legacyUrl,
                'alt_text' => $defaultAltText,
                'position' => 0,
            ];
        }

        return $this->normalizeVariantBuilderImageRows($cleaned);
    }

    /**
     * @param  array<string, mixed>  $variantBuilder
     * @param  array<int, array<string, mixed>>  $existingRows
     * @return array<int, array<string, mixed>>
     */
    private function generateVariantRowsFromBuilder(array $variantBuilder, array $existingRows = []): array
    {
        $groups = array_values(array_filter(
            (array) ($variantBuilder['active_groups'] ?? []),
            static fn (mixed $group): bool => in_array($group, ['warna', 'ukuran', 'lainnya'], true),
        ));

        if ($groups === []) {
            return [];
        }

        $existingRowsByKey = [];

        foreach ($existingRows as $row) {
            $existingRowsByKey[$this->variantRowKey(
                $row['option1_value'] ?? null,
                $row['option2_value'] ?? null,
                $row['option3_value'] ?? null,
            )] = $row;
        }

        $dimensions = [];

        foreach ($groups as $group) {
            $values = array_values(array_filter(
                array_map(
                    fn (array $row): ?string => $this->nullableString($row['value'] ?? null),
                    array_filter((array) ($variantBuilder[$group] ?? []), 'is_array'),
                ),
                static fn (?string $value): bool => $value !== null,
            ));

            if ($values === []) {
                return [];
            }

            $dimensions[] = array_values(array_unique($values));
        }

        $combinations = [[]];

        foreach ($dimensions as $dimensionValues) {
            $nextCombinations = [];

            foreach ($combinations as $combination) {
                foreach ($dimensionValues as $value) {
                    $nextCombinations[] = [...$combination, $value];
                }
            }

            $combinations = $nextCombinations;
        }

        $rows = [];

        foreach ($combinations as $combination) {
            $option1Value = $combination[0] ?? null;
            $option2Value = $combination[1] ?? null;
            $option3Value = $combination[2] ?? null;
            $key = $this->variantRowKey($option1Value, $option2Value, $option3Value);

            $rows[] = $existingRowsByKey[$key] ?? [
                'id' => null,
                'option1_value' => $option1Value,
                'option2_value' => $option2Value,
                'option3_value' => $option3Value,
                'sku' => null,
                'price_amount' => null,
                'cost_price' => null,
                'compare_at_price_amount' => null,
                'weight_grams' => self::DEFAULT_WEIGHT_GRAMS,
                'stock_on_hand' => 0,
            ];
        }

        return $rows;
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: array<int, array<string, mixed>>}
     */
    private function buildLegacyVariantRows(Request $request, string $productType, array $submittedRows): array
    {
        $option1Name = $this->nullableString($request->input('option1_name'));
        $option2Name = $this->nullableString($request->input('option2_name'));

        if ($submittedRows === []) {
            $option1Values = $this->parseOptionValues((string) $request->input('option1_values', ''));
            $option2Values = $this->parseOptionValues((string) $request->input('option2_values', ''));
            $submittedRows = $this->generateLegacyVariantRows($option1Values, $option2Values);
        }

        if ($submittedRows === []) {
            throw ValidationException::withMessages([
                'variants' => 'Generate at least one variant to continue.',
            ]);
        }

        if ($option1Name === null) {
            [$defaultOption1Name, $defaultOption2Name] = $this->defaultOptionLabels($productType);
            $option1Name = $defaultOption1Name;
            $option2Name = $option2Name ?? $defaultOption2Name;
        }

        if ($option1Name === null) {
            throw ValidationException::withMessages([
                'variants' => 'Option 1 label is required when variants are enabled.',
            ]);
        }

        return [$option1Name, $option2Name, $submittedRows];
    }

    /**
     * @param  array<int, string>  $option1Values
     * @param  array<int, string>  $option2Values
     * @return array<int, array<string, mixed>>
     */
    private function generateLegacyVariantRows(array $option1Values, array $option2Values): array
    {
        return $this->generateVariantRowsFromBuilder([
            'active_groups' => array_values(array_filter([
                $option1Values !== [] ? 'warna' : null,
                $option2Values !== [] ? 'ukuran' : null,
            ])),
            'warna' => array_map(static fn (string $value): array => ['value' => $value], $option1Values),
            'ukuran' => array_map(static fn (string $value): array => ['value' => $value], $option2Values),
            'lainnya' => [],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function ensureVariantRowsAreUnique(array $rows): void
    {
        $seen = [];

        foreach ($rows as $row) {
            $key = $this->variantRowKey(
                $row['option1_value'] ?? null,
                $row['option2_value'] ?? null,
                $row['option3_value'] ?? null,
            );

            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    'variants' => 'Variant combinations must be unique.',
                ]);
            }

            $seen[$key] = true;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function ensureRequiredVariantRowFields(array $rows): void
    {
        $errors = [];

        foreach ($rows as $index => $row) {
            if ($this->nullableString($row['sku'] ?? null) === null) {
                $errors["variant_rows.$index.sku"] = 'Kode varian is required for every variant.';
            }

            if ($this->nullableInt($row['price_amount'] ?? null) === null) {
                $errors["variant_rows.$index.price_amount"] = 'Price is required for every variant.';
            }

            if ($this->nullableInt($row['cost_price'] ?? null) === null) {
                $errors["variant_rows.$index.cost_price"] = 'Cost price is required for every variant.';
            }

            if (! is_numeric($row['stock_on_hand'] ?? null)) {
                $errors["variant_rows.$index.stock_on_hand"] = 'Stock is required for every variant.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalizeVariantRowsForPersistence(array $rows, Request $request): array
    {
        return array_map(function (array $row): array {
            return [
                'id' => $row['id'] ?? null,
                'option1_value' => $row['option1_value'] ?? null,
                'option2_value' => $row['option2_value'] ?? null,
                'option3_value' => $row['option3_value'] ?? null,
                'sku' => $this->nullableString($row['sku'] ?? null),
                'price_amount' => $this->nullableInt($row['price_amount'] ?? null),
                'cost_price' => $this->nullableInt($row['cost_price'] ?? null),
                'compare_at_price_amount' => $this->nullableInt($row['compare_at_price_amount'] ?? null),
                'weight_grams' => $this->nullableInt($row['weight_grams'] ?? null) ?? self::DEFAULT_WEIGHT_GRAMS,
                'stock_on_hand' => max(0, (int) ($row['stock_on_hand'] ?? 0)),
            ];
        }, $rows);
    }

    /**
     * @param  array<string, mixed>  $variantBuilder
     * @return array{0: ?string, 1: ?string}
     */
    private function optionNamesFromVariantBuilder(array $variantBuilder, string $productType): array
    {
        $groups = array_values((array) ($variantBuilder['active_groups'] ?? []));

        if ($groups === []) {
            return $this->defaultOptionLabels($productType);
        }

        $option1Name = $this->variantGroupLabel($groups[0], $variantBuilder);
        $option2Name = isset($groups[1]) ? $this->variantGroupLabel($groups[1], $variantBuilder) : null;

        return [$option1Name, $option2Name];
    }

    /**
     * @param  array<string, mixed>  $variantBuilder
     */
    private function variantGroupLabel(string $group, array $variantBuilder): string
    {
        return match ($group) {
            'warna' => 'Warna',
            'ukuran' => 'Ukuran',
            'lainnya' => $this->nullableString($variantBuilder['lainnya'][0]['group_name'] ?? null) ?? 'Lainnya',
            default => 'Variant',
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>|null
     */
    private function legacyVariantBuilderFromRows(?string $option1Name, ?string $option2Name, array $rows): ?array
    {
        $builder = [
            'active_groups' => [],
            'warna' => [],
            'ukuran' => [],
            'lainnya' => [],
        ];

        foreach ([[1, $option1Name], [2, $option2Name]] as [$position, $label]) {
            $label = $this->nullableString($label);

            if ($label === null) {
                continue;
            }

            $group = $this->inferVariantGroupFromLabel($label, (int) $position);
            $values = collect($rows)
                ->pluck($position === 1 ? 'option1_value' : 'option2_value')
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($values === []) {
                continue;
            }

            $builder['active_groups'][] = $group;

            foreach ($values as $value) {
                $builder[$group][] = $group === 'lainnya'
                    ? ['group_name' => $label, 'value' => $value, 'image_url' => null, 'image_alt_text' => $value]
                    : ['value' => $value, 'image_url' => null, 'image_alt_text' => $value];
            }
        }

        $builder['active_groups'] = array_values(array_unique($builder['active_groups']));

        return $builder['active_groups'] === [] ? null : $builder;
    }

    private function inferVariantGroupFromLabel(string $label, int $position): string
    {
        $normalized = Str::of($label)->lower()->replace(['/', '-', '_'], ' ')->squish()->value();

        if (str_contains($normalized, 'color') || str_contains($normalized, 'warna')) {
            return 'warna';
        }

        if (str_contains($normalized, 'size') || str_contains($normalized, 'ukuran') || str_contains($normalized, 'volume')) {
            return 'ukuran';
        }

        return $position === 1 ? 'warna' : ($position === 2 ? 'ukuran' : 'lainnya');
    }

    private function variantRowKey(?string $option1Value, ?string $option2Value, ?string $option3Value = null): string
    {
        return implode('||', [
            mb_strtolower(trim((string) $option1Value)),
            mb_strtolower(trim((string) $option2Value)),
            mb_strtolower(trim((string) $option3Value)),
        ]);
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @param  list<string>  $uploadedImagePaths
     * @return array<int, array{url: string, alt_text: ?string, position: int}>
     */
    private function sanitizeImageRows(Request $request, array $rows, Store $store, Product $product, array &$uploadedImagePaths): array
    {
        $cleaned = [];

        foreach ($rows as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            $url = $this->nullableString($row['existing_url'] ?? ($row['url'] ?? null));

            if ($request->hasFile("product_images.$key.upload")) {
                $url = $this->mediaStorageService->storeProductImage(
                    store: $store,
                    product: $product,
                    file: $request->file("product_images.$key.upload"),
                );
                $uploadedImagePaths[] = $url;
            }

            if ($url === null) {
                continue;
            }

            $this->ensureProductMediaReferenceAllowed($url, $store, 'product_images');

            $cleaned[] = [
                'url' => $url,
                'alt_text' => $this->nullableString($row['alt_text'] ?? null),
                'position' => max(0, (int) ($row['position'] ?? count($cleaned))),
            ];
        }

        usort(
            $cleaned,
            static fn (array $left, array $right): int => $left['position'] <=> $right['position'],
        );

        $uniqueRows = [];
        $seenUrls = [];

        foreach ($cleaned as $row) {
            if (isset($seenUrls[$row['url']])) {
                continue;
            }

            $seenUrls[$row['url']] = true;
            $uniqueRows[] = $row;
        }

        $cleaned = $uniqueRows;

        foreach ($cleaned as $index => &$row) {
            $row['position'] = $index;
        }

        return $cleaned;
    }

    /**
     * @param  array<int, array{url: string, alt_text: ?string, position: int}>  $rows
     * @return array<int, array{url: string, alt_text: ?string, position: int}>
     */
    private function normalizeVariantBuilderImageRows(array $rows): array
    {
        usort(
            $rows,
            static fn (array $left, array $right): int => $left['position'] <=> $right['position'],
        );

        $uniqueRows = [];
        $seenUrls = [];

        foreach ($rows as $row) {
            if (isset($seenUrls[$row['url']])) {
                continue;
            }

            $seenUrls[$row['url']] = true;
            $uniqueRows[] = $row;
        }

        foreach ($uniqueRows as $index => &$row) {
            $row['position'] = $index;
        }

        return $uniqueRows;
    }

    /**
     * @param  array<string, mixed>|null  $variantBuilder
     * @param  list<string>  $uploadedImagePaths
     * @return array<string, mixed>|null
     */
    private function persistVariantBuilderImages(Request $request, ?array $variantBuilder, Store $store, Product $product, array &$uploadedImagePaths): ?array
    {
        if (! is_array($variantBuilder) || ($variantBuilder['active_groups'] ?? []) === []) {
            return null;
        }

        foreach (['warna', 'ukuran', 'lainnya'] as $group) {
            $rows = [];

            foreach ((array) ($variantBuilder[$group] ?? []) as $index => $row) {
                if (! is_array($row)) {
                    continue;
                }

                $imageRows = [];

                foreach ((array) ($row['images'] ?? []) as $imageIndex => $imageRow) {
                    if (! is_array($imageRow)) {
                        continue;
                    }

                    $imageUrl = $this->nullableString($imageRow['existing_url'] ?? ($imageRow['url'] ?? null));

                    if ($request->hasFile("variant_builder.$group.$index.images.$imageIndex.upload")) {
                        $imageUrl = $this->mediaStorageService->storeProductImage(
                            store: $store,
                            product: $product,
                            file: $request->file("variant_builder.$group.$index.images.$imageIndex.upload"),
                        );
                        $uploadedImagePaths[] = $imageUrl;
                    }

                    if ($imageUrl === null) {
                        continue;
                    }

                    $this->ensureProductMediaReferenceAllowed($imageUrl, $store, 'variant_builder');

                    $imageRows[] = [
                        'url' => $imageUrl,
                        'alt_text' => $this->nullableString($imageRow['alt_text'] ?? null) ?? $this->nullableString($row['value'] ?? null),
                        'position' => max(0, (int) ($imageRow['position'] ?? count($imageRows))),
                    ];
                }

                $legacyImageUrl = $this->nullableString($row['existing_url'] ?? ($row['image_url'] ?? null));

                if ($request->hasFile("variant_builder.$group.$index.upload")) {
                    $legacyImageUrl = $this->mediaStorageService->storeProductImage(
                        store: $store,
                        product: $product,
                        file: $request->file("variant_builder.$group.$index.upload"),
                    );
                    $uploadedImagePaths[] = $legacyImageUrl;
                }

                if ($imageRows === [] && $legacyImageUrl !== null) {
                    $this->ensureProductMediaReferenceAllowed($legacyImageUrl, $store, 'variant_builder');

                    $imageRows[] = [
                        'url' => $legacyImageUrl,
                        'alt_text' => $this->nullableString($row['image_alt_text'] ?? ($row['value'] ?? null)),
                        'position' => 0,
                    ];
                }

                $imageRows = $this->normalizeVariantBuilderImageRows($imageRows);

                $rows[] = array_filter([
                    'color_key' => $this->nullableString($row['color_key'] ?? null),
                    'group_name' => $this->nullableString($row['group_name'] ?? null),
                    'value' => $this->nullableString($row['value'] ?? null),
                    'image_url' => $imageRows[0]['url'] ?? null,
                    'image_alt_text' => $imageRows[0]['alt_text'] ?? $this->nullableString($row['image_alt_text'] ?? ($row['value'] ?? null)),
                    'images' => $imageRows,
                ], static fn (mixed $value): bool => $value !== null && $value !== []);
            }

            $variantBuilder[$group] = $rows;
        }

        return $variantBuilder;
    }

    /**
     * @param  array<string, mixed>  $variantBuilder
     * @return list<string>
     */
    private function extractVariantBuilderImagePaths(array $variantBuilder): array
    {
        $paths = [];

        foreach (['warna', 'ukuran', 'lainnya'] as $group) {
            foreach ((array) ($variantBuilder[$group] ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $imageUrl = $this->nullableString($row['image_url'] ?? null);

                if ($imageUrl !== null) {
                    $paths[] = $imageUrl;
                }

                foreach ((array) ($row['images'] ?? []) as $imageRow) {
                    if (! is_array($imageRow)) {
                        continue;
                    }

                    $imageUrl = $this->nullableString($imageRow['url'] ?? ($imageRow['existing_url'] ?? null));

                    if ($imageUrl !== null) {
                        $paths[] = $imageUrl;
                    }
                }
            }
        }

        return array_values(array_unique($paths));
    }

    private function ensureProductMediaReferenceAllowed(string $value, Store $store, string $field): void
    {
        if (
            $this->mediaStorageService->isExternalUrl($value)
            || $this->mediaStorageService->isStoreProductMediaPath($store, $value)
        ) {
            return;
        }

        throw ValidationException::withMessages([
            $field => 'Use a valid product image.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $specs
     * @param  array<int, mixed>  $customSpecs
     * @return array<int, array{key: string, value: string, position: int}>
     */
    private function sanitizeSpecRows(array $specs, array $customSpecs): array
    {
        $supportedKeys = [
            'material',
            'fit_model',
            'length',
            'care_instructions',
            'ingredients',
            'how_to_use',
            'notes_warnings',
        ];

        $rows = [];
        $seen = [];

        foreach ($supportedKeys as $key) {
            $value = $this->nullableString($specs[$key] ?? null);

            if ($value === null) {
                continue;
            }

            $rows[] = [
                'key' => $key,
                'value' => $value,
                'position' => count($rows),
            ];
            $seen[$key] = true;
        }

        foreach ($customSpecs as $row) {
            if (! is_array($row)) {
                continue;
            }

            $key = trim((string) ($row['key'] ?? ''));
            $value = $this->nullableString($row['value'] ?? null);

            if ($key === '' || $value === null) {
                continue;
            }

            $normalizedKey = Str::of($key)
                ->lower()
                ->slug('_')
                ->substr(0, 80)
                ->value();

            if ($normalizedKey === '' || isset($seen[$normalizedKey])) {
                continue;
            }

            $rows[] = [
                'key' => $normalizedKey,
                'value' => $value,
                'position' => count($rows),
            ];
            $seen[$normalizedKey] = true;
        }

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function syncVariants(Product $product, array $rows, bool $hasVariants, ?int $actorUserId = null): void
    {
        $existing = $product->variants()->get()->keyBy('id');
        $variantIdErrors = [];

        foreach ($rows as $index => $row) {
            $variantId = (int) ($row['id'] ?? 0);

            if ($variantId > 0 && ! $existing->has($variantId)) {
                $variantIdErrors["variant_rows.$index.id"] = 'Selected variant must belong to this product.';
            }
        }

        if ($variantIdErrors !== []) {
            throw ValidationException::withMessages($variantIdErrors);
        }

        $keptIds = [];

        foreach ($rows as $row) {
            if (! $hasVariants && $row['id'] === null) {
                /** @var ProductVariant|null $defaultVariant */
                $defaultVariant = $existing->firstWhere('is_default', true);

                if ($defaultVariant !== null) {
                    $row['id'] = $defaultVariant->id;
                }
            }

            $variantData = [
                'sku' => $row['sku'],
                'option1_value' => $hasVariants ? $row['option1_value'] : null,
                'option2_value' => $hasVariants ? $row['option2_value'] : null,
                'option3_value' => $hasVariants ? ($row['option3_value'] ?? null) : null,
                'price_amount' => $hasVariants ? $row['price_amount'] : null,
                'cost_price' => $hasVariants ? $row['cost_price'] : null,
                'compare_at_price_amount' => $hasVariants ? ($row['compare_at_price_amount'] ?? null) : null,
                'weight_grams' => $hasVariants ? ($row['weight_grams'] ?? null) : null,
                'stock_on_hand' => $row['stock_on_hand'],
                'reserved_quantity' => 0,
                'is_default' => ! $hasVariants,
            ];

            if ($row['id'] !== null && $existing->has($row['id'])) {
                $variant = $existing->get($row['id']);

                if ($variant !== null) {
                    $stockBefore = (int) $variant->stock_on_hand;
                    $reservedBefore = (int) $variant->reserved_quantity;
                    $variantData['reserved_quantity'] = $variant->reserved_quantity;
                    $variant->update($variantData);
                    $this->recordManualStockMovement(
                        product: $product,
                        variant: $variant->fresh(),
                        stockBefore: $stockBefore,
                        stockAfter: (int) $variantData['stock_on_hand'],
                        reservedBefore: $reservedBefore,
                        reservedAfter: (int) $variantData['reserved_quantity'],
                        actorUserId: $actorUserId,
                    );
                    $keptIds[] = $variant->id;

                    continue;
                }
            }

            $created = $product->variants()->create($variantData);
            $keptIds[] = $created->id;
        }

        if ($keptIds !== []) {
            $product->variants()
                ->whereNotIn('id', $keptIds)
                ->delete();
        }
    }

    private function recordManualStockMovement(
        Product $product,
        ProductVariant $variant,
        int $stockBefore,
        int $stockAfter,
        int $reservedBefore,
        int $reservedAfter,
        ?int $actorUserId = null,
    ): void {
        $quantityDelta = $stockAfter - $stockBefore;

        if ($quantityDelta === 0) {
            return;
        }

        $this->stockMovementRecorder->record(
            product: $product,
            variant: $variant,
            eventType: $quantityDelta > 0 ? 'manual_add' : 'manual_remove',
            quantityDelta: $quantityDelta,
            stockBefore: $stockBefore,
            stockAfter: $stockAfter,
            reservedBefore: $reservedBefore,
            reservedAfter: $reservedAfter,
            actorUserId: $actorUserId,
            referenceType: Product::class,
            referenceId: $product->id,
        );
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function defaultOptionLabels(string $productType): array
    {
        return match ($productType) {
            'fashion' => ['Color', 'Size'],
            'skincare' => ['Size/Volume', 'Type'],
            default => [null, null],
        };
    }

    /**
     * @return array<int, string>
     */
    private function parseOptionValues(string $raw): array
    {
        $parts = preg_split('/[\r\n,]+/', $raw) ?: [];
        $values = [];

        foreach ($parts as $part) {
            $value = trim($part);

            if ($value === '') {
                continue;
            }

            $values[] = $value;
        }

        return array_values(array_unique($values));
    }

    private function generateUniqueSlug(int $storeId, string $title, ?int $ignoreProductId): string
    {
        $baseSlug = Str::slug($title);

        if ($baseSlug === '') {
            $baseSlug = 'product';
        }

        $candidate = $baseSlug;
        $index = 2;

        while ($this->slugExists($storeId, $candidate, $ignoreProductId)) {
            $candidate = $baseSlug.'-'.$index;
            $index++;
        }

        return $candidate;
    }

    private function slugExists(int $storeId, string $slug, ?int $ignoreProductId): bool
    {
        $query = Product::query()
            ->where('store_id', $storeId)
            ->where('slug', $slug);

        if ($ignoreProductId !== null) {
            $query->where('id', '!=', $ignoreProductId);
        }

        return $query->exists();
    }

    private function ensureProductBelongsToStore(Product $product, Store $store): void
    {
        if ($product->store_id !== $store->id) {
            abort(404);
        }
    }

    private function resolveAdminStore(Request $request): Store|RedirectResponse
    {
        $store = app(AdminStoreResolver::class)->resolve($request->user());

        return $store instanceof Store
            ? $store
            : redirect()->route('admin.create-store');
    }

    private function normalizeProductRequestInput(Request $request): void
    {
        $input = $request->input();

        foreach (['price_amount', 'cost_price', 'compare_at_price_amount'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = $this->normalizeIntegerInput($input[$field]);
            }
        }

        $input['weight_grams'] = $this->normalizeIntegerInput($input['weight_grams'] ?? null) ?? self::DEFAULT_WEIGHT_GRAMS;

        if (isset($input['variant_rows']) && is_array($input['variant_rows'])) {
            foreach ($input['variant_rows'] as $key => $row) {
                if (! is_array($row)) {
                    continue;
                }

                foreach (['price_amount', 'cost_price', 'compare_at_price_amount'] as $field) {
                    if (array_key_exists($field, $row)) {
                        $row[$field] = $this->normalizeIntegerInput($row[$field]);
                    }
                }

                $row['weight_grams'] = $this->normalizeIntegerInput($row['weight_grams'] ?? null) ?? self::DEFAULT_WEIGHT_GRAMS;
                $input['variant_rows'][$key] = $row;
            }
        }

        $request->merge($input);
    }

    private function normalizeIntegerInput(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $normalized = str_replace(',', '', trim((string) $value));

        return $normalized === '' ? null : $normalized;
    }

    private function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(0, (int) ($this->normalizeIntegerInput($value) ?? 0));
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $stringValue = trim((string) $value);

        return $stringValue === '' ? null : $stringValue;
    }
}
