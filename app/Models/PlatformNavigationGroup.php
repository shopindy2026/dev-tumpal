<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformNavigationGroup extends Model
{
    use HasFactory;

    protected $fillable = [
        'location',
        'group_key',
        'label_id',
        'label_en',
        'description_id',
        'description_en',
        'sort_order',
        'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PlatformNavigationItem::class, 'group_id')->orderBy('sort_order');
    }
}
