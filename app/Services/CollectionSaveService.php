<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Store;
use App\Models\StoreCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;

class CollectionSaveService
{
    public function __construct(
        private readonly MediaStorageService $mediaStorageService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(Store $store, array $data, ?StoreCollection $collection = null): StoreCollection
    {
        if ($collection instanceof StoreCollection) {
            abort_unless($collection->store_id === $store->id, 404);
        }

        $validated = Validator::make($data, [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string'],
            'image_file' => [
                'nullable',
                File::image(allowSvg: true)->max(config('media.image_max_kb', 5120)),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (
                        $value instanceof UploadedFile
                        && $this->mediaStorageService->isSvgUpload($value)
                        && ! $this->mediaStorageService->isSafeSvgUpload($value)
                    ) {
                        $fail(__('The collection SVG contains unsafe content.'));
                    }
                },
            ],
            'status' => ['required', 'in:draft,active'],
            'selected_product_ids' => ['nullable', 'array'],
            'selected_product_ids.*' => ['nullable', 'integer'],
        ])->validate();

        $productIds = $this->normalizeOrderedProductIds((array) ($validated['selected_product_ids'] ?? []));
        $this->ensureProductsBelongToStore($store, $productIds);

        $oldImagePath = $collection?->getRawOriginal('image_url');
        $newImagePath = $oldImagePath;
        $uploadedImagePath = null;

        try {
            $savedCollection = DB::transaction(function () use ($store, $collection, $validated, $productIds, &$newImagePath, &$uploadedImagePath): StoreCollection {
                $target = $collection ?? new StoreCollection;
                $target->store_id = $store->id;
                $target->status = (string) $validated['status'];
                $target->name = trim((string) $validated['name']);
                $target->slug = $this->generateUniqueSlug(
                    storeId: $store->id,
                    name: $target->name,
                    ignoreCollectionId: $target->exists ? $target->id : null,
                );
                $target->description = $this->nullableString($validated['description'] ?? null);
                $target->image_url = $newImagePath;
                $target->manual_sort = true;
                // TODO(M4B): Store and enforce automated rules in rules_json when rules-based collections are introduced.
                $target->rules_json = null;
                $target->save();

                if (($validated['image_file'] ?? null) instanceof UploadedFile) {
                    $uploadedImagePath = $this->mediaStorageService->storeCollectionImage(
                        store: $store,
                        collection: $target,
                        file: $validated['image_file'],
                    );
                    $newImagePath = $uploadedImagePath;
                    $target->image_url = $newImagePath;
                    $target->save();
                }

                $target->items()->delete();

                if ($productIds !== []) {
                    $rows = [];

                    foreach ($productIds as $position => $productId) {
                        $rows[] = [
                            'product_id' => $productId,
                            'position' => $position,
                        ];
                    }

                    $target->items()->createMany($rows);
                }

                return $target->fresh([
                    'items.product.images',
                    'products',
                ]);
            });
        } catch (\Throwable $exception) {
            if ($uploadedImagePath !== null) {
                $this->mediaStorageService->deleteIfManaged($uploadedImagePath);
            }

            throw $exception;
        }

        if ($oldImagePath !== $newImagePath) {
            $this->mediaStorageService->deleteIfManaged($oldImagePath);
        }

        return $savedCollection;
    }

    /**
     * @param  list<int>  $productIds
     */
    private function ensureProductsBelongToStore(Store $store, array $productIds): void
    {
        if ($productIds === []) {
            return;
        }

        $matchedCount = Product::query()
            ->where('store_id', $store->id)
            ->whereIn('id', $productIds)
            ->count();

        if ($matchedCount !== count($productIds)) {
            throw ValidationException::withMessages([
                'selected_product_ids' => 'One or more selected products are invalid for this store.',
            ]);
        }
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    private function normalizeOrderedProductIds(array $ids): array
    {
        $normalized = [];

        foreach ($ids as $id) {
            $productId = (int) $id;

            if ($productId <= 0 || in_array($productId, $normalized, true)) {
                continue;
            }

            $normalized[] = $productId;
        }

        return $normalized;
    }

    private function generateUniqueSlug(int $storeId, string $name, ?int $ignoreCollectionId = null): string
    {
        $baseSlug = Str::slug($name);

        if ($baseSlug === '') {
            $baseSlug = 'collection';
        }

        $candidate = Str::limit($baseSlug, 200, '');
        $suffix = 1;

        while (true) {
            $exists = StoreCollection::query()
                ->where('store_id', $storeId)
                ->where('slug', $candidate)
                ->when(
                    $ignoreCollectionId !== null,
                    static fn ($query) => $query->where('id', '!=', $ignoreCollectionId),
                )
                ->exists();

            if (! $exists) {
                return $candidate;
            }

            $suffix++;
            $candidate = Str::limit($baseSlug, max(1, 200 - (strlen((string) $suffix) + 1)), '').'-'.$suffix;
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $stringValue = trim((string) $value);

        if ($stringValue === '') {
            return null;
        }

        $textContent = html_entity_decode(strip_tags($stringValue), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $normalizedTextContent = preg_replace('/[\s\x{00A0}]+/u', '', $textContent) ?? '';

        return $normalizedTextContent === '' ? null : $stringValue;
    }
}
