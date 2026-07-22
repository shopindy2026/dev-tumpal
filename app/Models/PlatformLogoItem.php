<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlatformLogoItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'logo_image',
        'alt_text_id',
        'alt_text_en',
        'url',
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
