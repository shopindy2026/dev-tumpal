<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlatformTestimonial extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'role_or_company',
        'quote_id',
        'quote_en',
        'image',
        'brand_logo',
        'link',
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
