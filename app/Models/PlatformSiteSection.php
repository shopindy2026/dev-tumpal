<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformSiteSection extends Model
{
    use HasFactory;

    protected $fillable = [
        'page_id',
        'section_type',
        'section_key',
        'sort_order',
        'is_enabled',
        'draft_settings_json',
        'published_settings_json',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'draft_settings_json' => 'array',
            'published_settings_json' => 'array',
        ];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(PlatformSitePage::class, 'page_id');
    }
}
