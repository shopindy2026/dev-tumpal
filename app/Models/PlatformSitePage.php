<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformSitePage extends Model
{
    use HasFactory;

    protected $fillable = [
        'page_key',
        'page_type',
        'name',
        'slug',
        'status',
        'is_enabled',
        'locale_visibility_json',
        'seo_title_id',
        'seo_title_en',
        'seo_description_id',
        'seo_description_en',
        'og_title_id',
        'og_title_en',
        'og_description_id',
        'og_description_en',
        'og_image',
        'is_noindex',
        'draft_updated_at',
        'draft_updated_by',
        'published_at',
        'published_by',
        'has_unpublished_changes',
        'published_payload_json',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_noindex' => 'boolean',
            'has_unpublished_changes' => 'boolean',
            'locale_visibility_json' => 'array',
            'published_payload_json' => 'array',
            'draft_updated_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function sections(): HasMany
    {
        return $this->hasMany(PlatformSiteSection::class, 'page_id')->orderBy('sort_order');
    }

    public function draftUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'draft_updated_by');
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
