<?php

namespace App\Models;

use App\Services\MediaStorageService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VariantImage extends Model
{
    use HasFactory;

    public $timestamps = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'variant_id',
        'url',
        'position',
        'alt_text',
    ];

    /**
     * @return BelongsTo<ProductVariant, $this>
     */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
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
