<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillingOverride extends Model
{
    use HasFactory;

    public const TYPE_CHECKOUT_ENABLE = 'checkout_enable';

    protected $fillable = [
        'store_id',
        'type',
        'reason',
        'starts_at',
        'ends_at',
        'created_by_platform_admin_id',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function platformAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_platform_admin_id');
    }

    public function isActiveNow(): bool
    {
        return (bool) $this->is_active
            && $this->starts_at !== null
            && $this->ends_at !== null
            && now()->between($this->starts_at, $this->ends_at);
    }
}
