<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlatformFaqItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'category',
        'faq_group',
        'question_id',
        'question_en',
        'answer_id',
        'answer_en',
        'sort_order',
        'is_visible',
        'is_featured_home',
        'is_featured_pricing',
    ];

    protected function casts(): array
    {
        return [
            'is_visible' => 'boolean',
            'is_featured_home' => 'boolean',
            'is_featured_pricing' => 'boolean',
        ];
    }
}
