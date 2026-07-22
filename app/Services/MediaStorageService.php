<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreCollection;
use App\Models\StoreTheme;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaStorageService
{
    public function disk(): string
    {
        return (string) config('media.disk', 'public');
    }

    public function resolveUrl(?string $value): ?string
    {
        $value = $this->normalize($value);

        if ($value === null) {
            return null;
        }

        if ($this->isExternalUrl($value)) {
            return $value;
        }

        return Storage::disk($this->disk())->url($value);
    }

    public function isExternalUrl(?string $value): bool
    {
        $value = $this->normalize($value);

        if ($value === null) {
            return false;
        }

        return preg_match('/^https?:\\/\\//i', $value) === 1;
    }

    public function isSvgUpload(UploadedFile $file): bool
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: '');
        $mimeType = strtolower((string) $file->getMimeType());

        return $extension === 'svg' || str_contains($mimeType, 'svg');
    }

    public function isSafeSvgUpload(UploadedFile $file): bool
    {
        $path = $file->getRealPath();

        if (! is_string($path) || ! is_file($path)) {
            return false;
        }

        $contents = file_get_contents($path);

        if (! is_string($contents) || trim($contents) === '') {
            return false;
        }

        foreach ($this->unsafeSvgPatterns() as $pattern) {
            if (preg_match($pattern, $contents) === 1) {
                return false;
            }
        }

        return true;
    }

    public function isManagedPath(?string $value): bool
    {
        $value = $this->normalize($value);

        if ($value === null || $this->isExternalUrl($value)) {
            return false;
        }

        if (! $this->isSafeRelativeStoragePath($value)) {
            return false;
        }

        return str_starts_with($value, 's/')
            || str_starts_with($value, 'platform/');
    }

    public function storeLogo(Store $store, UploadedFile $file): string
    {
        return $this->storeUploadedFile(
            file: $file,
            directory: sprintf('s/%d/branding/logo', $store->id),
        );
    }

    public function isStoreLogoPath(Store $store, ?string $value): bool
    {
        $value = $this->normalize($value);

        if ($value === null || $this->isExternalUrl($value)) {
            return false;
        }

        return $this->isDirectChildOfDirectory(sprintf('s/%d/branding/logo', $store->id), $value)
            && preg_match('/\\.(jpe?g|png|webp|svg)$/i', $value) === 1;
    }

    public function storePlatformAsset(UploadedFile $file, string $assetType): string
    {
        return $this->storeUploadedFile(
            file: $file,
            directory: 'platform/landing/'.Str::slug($assetType),
        );
    }

    public function storeProductImage(Store $store, Product $product, UploadedFile $file): string
    {
        return $this->storeUploadedFile(
            file: $file,
            directory: sprintf('s/%d/products/%d/images', $store->id, $product->id),
        );
    }

    public function storePendingProductImage(Store $store, UploadedFile $file): string
    {
        return $this->storeUploadedFile(
            file: $file,
            directory: sprintf('s/%d/products/pending/images', $store->id),
        );
    }

    public function storeCollectionImage(Store $store, StoreCollection $collection, UploadedFile $file): string
    {
        return $this->storeUploadedFile(
            file: $file,
            directory: sprintf('s/%d/collections/%d/image', $store->id, $collection->id),
        );
    }

    public function storeThemeImage(Store $store, UploadedFile $file): string
    {
        return $this->storeUploadedFile(
            file: $file,
            directory: $this->themeImageDirectory($store),
        );
    }

    public function themeImageDirectory(Store $store): string
    {
        return sprintf('s/%d/themes/images', $store->id);
    }

    /**
     * @return list<array{path: string, name: string, url: string, size_bytes: int, last_modified: int}>
     */
    public function listThemeImages(Store $store): array
    {
        $disk = Storage::disk($this->disk());
        $directory = $this->themeImageDirectory($store);

        return collect($disk->files($directory))
            ->filter(fn (string $path): bool => $this->isStoreThemeImagePath($store, $path))
            ->map(fn (string $path): array => [
                'path' => $path,
                'name' => basename($path),
                'url' => $disk->url($path),
                'size_bytes' => (int) $disk->size($path),
                'last_modified' => (int) $disk->lastModified($path),
            ])
            ->sortByDesc('last_modified')
            ->values()
            ->all();
    }

    public function isStoreThemeImagePath(Store $store, ?string $value): bool
    {
        $value = $this->normalize($value);

        if ($value === null || $this->isExternalUrl($value)) {
            return false;
        }

        return $this->isDirectChildOfDirectory($this->themeImageDirectory($store), $value)
            && preg_match('/\\.(jpe?g|png|webp)$/i', $value) === 1;
    }

    public function isStoreProductMediaPath(Store $store, ?string $value): bool
    {
        $value = $this->normalize($value);

        if ($value === null || $this->isExternalUrl($value)) {
            return false;
        }

        return $this->isSafeRelativeStoragePath($value)
            && str_starts_with($value, sprintf('s/%d/products/', $store->id))
            && preg_match('/\\.(jpe?g|png|webp)$/i', $value) === 1;
    }

    public function deleteThemeImage(Store $store, string $path): bool
    {
        if (! $this->isStoreThemeImagePath($store, $path)) {
            return false;
        }

        $disk = Storage::disk($this->disk());

        if (! $disk->exists($path)) {
            return false;
        }

        return $disk->delete($path);
    }

    public function themeImageIsReferenced(Store $store, string $path): bool
    {
        if (! $this->isStoreThemeImagePath($store, $path)) {
            return false;
        }

        $references = StoreTheme::query()
            ->where('store_id', $store->id)
            ->get()
            ->flatMap(fn (StoreTheme $theme): array => $this->collectThemeReferences([
                $theme->draft_settings_json,
                $theme->published_settings_json,
                $theme->global_settings_json,
            ]))
            ->filter()
            ->values();

        $url = $this->resolveUrl($path);

        return $references->contains($path)
            || ($url !== null && $references->contains($url));
    }

    public function storeVariantImage(Store $store, Product $product, ProductVariant $variant, UploadedFile $file): string
    {
        return $this->storeUploadedFile(
            file: $file,
            directory: sprintf('s/%d/products/%d/variants/%d/images', $store->id, $product->id, $variant->id),
        );
    }

    public function deleteIfManaged(?string $value): void
    {
        $value = $this->normalize($value);

        if (! $this->isManagedPath($value)) {
            return;
        }

        $disk = Storage::disk($this->disk());

        if ($disk->exists($value)) {
            $disk->delete($value);
        }
    }

    /**
     * @param  array<int, string|null>  $existingValues
     * @param  array<int, string|null>  $activeValues
     * @return list<string>
     */
    public function managedPathsPendingDeletion(array $existingValues, array $activeValues): array
    {
        $active = array_values(array_unique(array_filter(array_map(
            fn (mixed $value): ?string => $this->normalize(is_string($value) ? $value : null),
            $activeValues,
        ))));

        $stale = [];

        foreach ($existingValues as $value) {
            $normalized = $this->normalize($value);

            if ($normalized === null || ! $this->isManagedPath($normalized)) {
                continue;
            }

            if (! in_array($normalized, $active, true)) {
                $stale[] = $normalized;
            }
        }

        return array_values(array_unique($stale));
    }

    private function storeUploadedFile(UploadedFile $file, string $directory): string
    {
        $extension = strtolower($file->extension() ?: $file->guessExtension() ?: 'bin');
        $filename = now()->format('YmdHis').'_'.Str::lower((string) Str::ulid()).'.'.$extension;

        return $file->storeAs(
            path: $directory,
            name: $filename,
            options: ['disk' => $this->disk()],
        );
    }

    private function normalize(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function isDirectChildOfDirectory(string $directory, string $value): bool
    {
        if (! $this->isSafeRelativeStoragePath($value)) {
            return false;
        }

        $lastSlashPosition = strrpos($value, '/');

        if ($lastSlashPosition === false) {
            return false;
        }

        return substr($value, 0, $lastSlashPosition) === $directory;
    }

    private function isSafeRelativeStoragePath(string $value): bool
    {
        if (
            str_starts_with($value, '/')
            || str_ends_with($value, '/')
            || str_contains($value, '\\')
            || str_contains($value, '//')
            || preg_match('/[[:cntrl:]]/', $value) === 1
        ) {
            return false;
        }

        foreach (explode('/', $value) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function unsafeSvgPatterns(): array
    {
        return [
            '/<\s*script\b/i',
            '/<\s*(?:iframe|object|embed|foreignObject)\b/i',
            '/<\?xml-stylesheet\b/i',
            '/\son[a-z]+\s*=/i',
            '/(?:href|xlink:href|src)\s*=\s*([\'"]?)\s*(?:javascript:|data:|https?:\/\/)/i',
            '/url\s*\(\s*([\'"]?)\s*javascript:/i',
            '/expression\s*\(/i',
        ];
    }

    /**
     * @return list<string>
     */
    private function collectThemeReferences(mixed $value): array
    {
        if (is_string($value)) {
            return [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        return collect(Arr::flatten($value))
            ->filter(static fn (mixed $item): bool => is_string($item))
            ->values()
            ->all();
    }
}
