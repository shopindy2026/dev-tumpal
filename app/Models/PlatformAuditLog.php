<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformAuditLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'actor_user_id',
        'action',
        'entity_type',
        'entity_id',
        'route_name',
        'method',
        'details_json',
    ];

    protected function casts(): array
    {
        return [
            'details_json' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    public function actorLabel(): string
    {
        return $this->actor?->name
            ?? $this->actor?->email
            ?? 'Platform operator';
    }
}
