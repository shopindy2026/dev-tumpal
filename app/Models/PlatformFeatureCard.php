<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlatformFeatureCard extends Model
{
    use HasFactory;

    protected $fillable = [
        'feature_key',
        'icon_or_image',
        'title_id',
        'title_en',
        'body_id',
        'body_en',
        'cta_label_id',
        'cta_label_en',
        'cta_url',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
