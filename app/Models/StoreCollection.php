<?php

namespace App\Models;

use App\Services\MediaStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StoreCollection extends Model
{
    use HasFactory;

    /**
     * @var string
     */
    protected $table = 'collections';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'status',
        'name',
        'slug',
        'description',
        'image_url',
        'manual_sort',
        'rules_json',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'manual_sort' => 'boolean',
            'rules_json' => 'array',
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
     * @return HasMany<CollectionProduct, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CollectionProduct::class, 'collection_id')->orderBy('position');
    }

    /**
     * @return BelongsToMany<Product, $this>
     */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'collection_products', 'collection_id', 'product_id')
            ->withPivot('position')
            ->orderBy('collection_products.position');
    }

    public function getImageUrlAttribute(?string $value): ?string
    {
        /** @var MediaStorageService $media */
        $media = app(MediaStorageService::class);

        return $media->resolveUrl($value);
    }
}
