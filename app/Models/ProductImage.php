<?php

namespace App\Models;

use App\Services\MediaStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductImage extends Model
{
    use HasFactory;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'product_id',
        'url',
        'position',
        'alt_text',
    ];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function getUrlAttribute(?string $value): ?string
    {
        /** @var MediaStorageService $media */
        $media = app(MediaStorageService::class);

        return $media->resolveUrl($value);
    }

    public function getStoredUrlAttribute(): ?string
    {
        $value = $this->getRawOriginal('url');

        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
