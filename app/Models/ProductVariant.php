<?php

namespace App\Models;

use App\Support\ResolvedProductImage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class ProductVariant extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'sku',
        'option1_value',
        'option2_value',
        'option3_value',
        'price_amount',
        'cost_price',
        'compare_at_price_amount',
        'weight_grams',
        'stock_on_hand',
        'reserved_quantity',
        'is_default',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<VariantImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(VariantImage::class, 'variant_id')->orderBy('position');
    }

    /**
     * @return HasMany<StockMovement, $this>
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'variant_id')->latest('id');
    }

    public function label(): string
    {
        $parts = array_values(array_filter([
            $this->option1_value,
            $this->option2_value,
            $this->option3_value,
        ], static fn (?string $value): bool => $value !== null && trim($value) !== ''));

        if ($parts === []) {
            return 'Default';
        }

        return implode(' / ', $parts);
    }

    /**
     * @return Collection<int, VariantImage|ProductImage|ResolvedProductImage>
     */
    public function resolvedImages(): Collection
    {
        $variantImages = $this->images;

        if ($variantImages->isNotEmpty()) {
            return $variantImages;
        }

        $variantBuilderImages = $this->product->variantBuilderImagesForValues(
            option1Value: $this->option1_value,
            option2Value: $this->option2_value,
            option3Value: $this->option3_value,
        );

        if ($variantBuilderImages->isNotEmpty()) {
            return $variantBuilderImages;
        }

        return $this->product->images;
    }
}
