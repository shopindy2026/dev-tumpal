<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformNavigationItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'group_id',
        'label_id',
        'label_en',
        'url',
        'page_reference',
        'item_type',
        'sort_order',
        'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(PlatformNavigationGroup::class, 'group_id');
    }
}
