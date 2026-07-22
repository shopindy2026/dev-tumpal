<?php

namespace App\Models;

use App\Services\MediaStorageService;
use App\Support\ResolvedProductImage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class Product extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'status',
        'title',
        'kode_barang',
        'slug',
        'description_html',
        'product_type',
        'has_variants',
        'track_inventory',
        'variant_builder_json',
        'option1_name',
        'option2_name',
        'price_amount',
        'cost_price',
        'compare_at_price_amount',
        'weight_grams',
        'length_mm',
        'width_mm',
        'height_mm',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'has_variants' => 'boolean',
            'track_inventory' => 'boolean',
            'variant_builder_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return HasMany<ProductVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * @return HasOne<ProductVariant, $this>
     */
    public function defaultVariant(): HasOne
    {
        return $this->hasOne(ProductVariant::class)->where('is_default', true);
    }

    /**
     * @return HasMany<ProductImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    /**
     * @return HasMany<ProductAttribute, $this>
     */
    public function specs(): HasMany
    {
        return $this->hasMany(ProductAttribute::class)->orderBy('position');
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    /**
     * @return HasMany<CollectionProduct, $this>
     */
    public function collectionItems(): HasMany
    {
        return $this->hasMany(CollectionProduct::class, 'product_id');
    }

    /**
     * @return BelongsToMany<StoreCollection, $this>
     */
    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(StoreCollection::class, 'collection_products', 'product_id', 'collection_id')
            ->withPivot('position')
            ->orderBy('collection_products.position');
    }

    public function resolvedThumbnailUrl(): ?string
    {
        $productImageUrl = $this->images->first()?->url;

        if ($productImageUrl !== null && trim($productImageUrl) !== '') {
            return $productImageUrl;
        }

        return $this->variantBuilderImages()->first()?->url;
    }

    /**
     * @return Collection<int, ResolvedProductImage>
     */
    public function variantBuilderImagesForValues(
        ?string $option1Value,
        ?string $option2Value = null,
        ?string $option3Value = null,
    ): Collection {
        $optionValues = [$option1Value, $option2Value, $option3Value];

        return collect($this->variantBuilderGroupOrder())
            ->map(fn (string $group, int $index): array => [
                'group' => $group,
                'value' => $optionValues[$index] ?? null,
            ])
            ->map(fn (array $mapping): array => [
                'group' => $mapping['group'],
                'value' => $this->filledString($mapping['value'] ?? null),
            ])
            ->filter(fn (array $mapping): bool => $mapping['value'] !== null)
            ->flatMap(fn (array $mapping): array => $this->variantBuilderImages(
                group: (string) $mapping['group'],
                value: (string) $mapping['value'],
            )->all())
            ->unique('url')
            ->values();
    }

    /**
     * @return list<string>
     */
    private function variantBuilderGroupOrder(): array
    {
        $builder = is_array($this->variant_builder_json) ? $this->variant_builder_json : [];
        $groups = array_values(array_filter(
            (array) ($builder['active_groups'] ?? []),
            static fn (mixed $group): bool => in_array($group, ['warna', 'ukuran', 'lainnya'], true),
        ));

        return $groups !== [] ? $groups : ['warna', 'ukuran', 'lainnya'];
    }

    /**
     * @return Collection<int, ResolvedProductImage>
     */
    public function variantBuilderImages(?string $group = null, ?string $value = null): Collection
    {
        $builder = is_array($this->variant_builder_json) ? $this->variant_builder_json : [];
        $groups = $group !== null ? [$group] : ['warna', 'ukuran', 'lainnya'];

        return collect($groups)
            ->flatMap(function (string $group) use ($builder, $value): array {
                return collect((array) ($builder[$group] ?? []))
                    ->filter(fn (mixed $row): bool => is_array($row))
                    ->flatMap(function (array $row) use ($value): array {
                        $rowValue = $this->filledString($row['value'] ?? null);

                        if ($value !== null && $rowValue !== $value) {
                            return [];
                        }

                        return $this->variantBuilderImageRows($row, $rowValue)->all();
                    })
                    ->filter()
                    ->values()
                    ->all();
            })
            ->unique('url')
            ->values();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return Collection<int, ResolvedProductImage>
     */
    private function variantBuilderImageRows(array $row, ?string $defaultAltText): Collection
    {
        $images = collect((array) ($row['images'] ?? []))
            ->filter(fn (mixed $image): bool => is_array($image))
            ->map(function (array $image) use ($row, $defaultAltText): ?array {
                $imageUrl = $this->resolvedMediaUrl($image['url'] ?? ($image['existing_url'] ?? null));

                if ($imageUrl === null) {
                    return null;
                }

                return [
                    'url' => $imageUrl,
                    'alt_text' => $this->filledString($image['alt_text'] ?? null)
                        ?? $this->filledString($row['image_alt_text'] ?? null)
                        ?? $defaultAltText,
                    'position' => is_numeric($image['position'] ?? null) ? max(0, (int) $image['position']) : 0,
                ];
            })
            ->filter()
            ->sortBy('position')
            ->values();

        if ($images->isEmpty()) {
            $imageUrl = $this->resolvedMediaUrl($row['image_url'] ?? null);

            if ($imageUrl !== null) {
                $images = collect([[
                    'url' => $imageUrl,
                    'alt_text' => $this->filledString($row['image_alt_text'] ?? null) ?? $defaultAltText,
                    'position' => 0,
                ]]);
            }
        }

        return $images
            ->unique('url')
            ->values()
            ->map(static fn (array $image): ResolvedProductImage => new ResolvedProductImage(
                url: $image['url'],
                alt_text: $image['alt_text'],
            ));
    }

    private function resolvedMediaUrl(mixed $value): ?string
    {
        $path = $this->filledString($value);

        if ($path === null) {
            return null;
        }

        return app(MediaStorageService::class)->resolveUrl($path);
    }

    private function filledString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $stringValue = trim((string) $value);

        return $stringValue === '' ? null : $stringValue;
    }
}
