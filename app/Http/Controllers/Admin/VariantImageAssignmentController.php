<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\MediaStorageService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VariantImageAssignmentController extends Controller
{
    public function __construct(
        private readonly MediaStorageService $mediaStorageService,
    ) {}

    public function update(Request $request, Product $product, ProductVariant $variant): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        if ($product->store_id !== $store->id || $variant->product_id !== $product->id) {
            abort(404);
        }

        $validated = $request->validate([
            'images' => ['nullable', 'array'],
            'images.*.existing_url' => ['nullable', 'string', 'max:2048'],
            'images.*.url' => ['nullable', 'string', 'max:2048'],
            'images.*.upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('media.image_max_kb', 5120)],
            'images.*.alt_text' => ['nullable', 'string', 'max:200'],
            'images.*.position' => ['nullable', 'integer', 'min:0'],
            'primary_row' => ['nullable', 'string'],
        ]);

        $uploadedImagePaths = [];
        $staleImagePaths = [];

        try {
            DB::transaction(function () use ($request, $validated, $store, $product, $variant, &$uploadedImagePaths, &$staleImagePaths): void {
                $existingImagePaths = $variant->images()
                    ->get()
                    ->map(static fn ($image): ?string => $image->stored_url)
                    ->all();

                $rows = $this->sanitizeImageRows(
                    request: $request,
                    rows: (array) ($validated['images'] ?? []),
                    primaryRow: (string) ($validated['primary_row'] ?? ''),
                    store: $store,
                    product: $product,
                    variant: $variant,
                    uploadedImagePaths: $uploadedImagePaths,
                );

                $variant->images()->delete();

                if ($rows !== []) {
                    $variant->images()->createMany($rows);
                }

                $staleImagePaths = $this->mediaStorageService->managedPathsPendingDeletion(
                    existingValues: $existingImagePaths,
                    activeValues: array_column($rows, 'url'),
                );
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

        return redirect()
            ->to("/admin/products/{$product->id}/edit")
            ->with('status', 'Variant images saved');
    }

    /**
     * @param  array<int|string, mixed>  $rows
     * @param  list<string>  $uploadedImagePaths
     * @return array<int, array{url: string, alt_text: ?string, position: int}>
     */
    private function sanitizeImageRows(
        Request $request,
        array $rows,
        string $primaryRow,
        Store $store,
        Product $product,
        ProductVariant $variant,
        array &$uploadedImagePaths,
    ): array {
        $cleaned = [];

        foreach ($rows as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            $url = $this->nullableString($row['existing_url'] ?? ($row['url'] ?? null));

            if ($request->hasFile("images.$key.upload")) {
                $url = $this->mediaStorageService->storeVariantImage(
                    store: $store,
                    product: $product,
                    variant: $variant,
                    file: $request->file("images.$key.upload"),
                );
                $uploadedImagePaths[] = $url;
            }

            if ($url === null) {
                continue;
            }

            $this->ensureProductMediaReferenceAllowed($url, $store);

            $cleaned[] = [
                'row_key' => (string) $key,
                'url' => $url,
                'alt_text' => $this->nullableString($row['alt_text'] ?? null),
                'position' => max(0, (int) ($row['position'] ?? count($cleaned))),
            ];
        }

        if ($primaryRow !== '') {
            foreach ($cleaned as &$row) {
                if ($row['row_key'] === $primaryRow) {
                    $row['position'] = -1;
                    break;
                }
            }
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

        $result = [];

        foreach ($cleaned as $index => $row) {
            $result[] = [
                'url' => (string) $row['url'],
                'alt_text' => $row['alt_text'],
                'position' => $index,
            ];
        }

        return $result;
    }

    private function ensureProductMediaReferenceAllowed(string $value, Store $store): void
    {
        if (
            $this->mediaStorageService->isExternalUrl($value)
            || $this->mediaStorageService->isStoreProductMediaPath($store, $value)
        ) {
            return;
        }

        throw ValidationException::withMessages([
            'images' => 'Use a valid variant image.',
        ]);
    }

    private function resolveAdminStore(Request $request): Store|RedirectResponse
    {
        $store = app(AdminStoreResolver::class)->resolve($request->user());

        return $store instanceof Store
            ? $store
            : redirect()->route('admin.create-store');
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
