<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreSupportNote extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'platform_admin_user_id',
        'body',
        'tags_json',
    ];

    protected function casts(): array
    {
        return [
            'tags_json' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function platformAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'platform_admin_user_id');
    }

    public function tagSummary(): string
    {
        $tags = collect($this->tags_json)->filter(fn ($value) => is_string($value) && trim($value) !== '');

        return $tags->isEmpty() ? 'No tags' : $tags->implode(', ');
    }
}
