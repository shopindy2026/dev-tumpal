<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreRiskFlag extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_IGNORED = 'ignored';

    protected $fillable = [
        'store_id',
        'category',
        'signal_key',
        'signal_label',
        'points',
        'status',
        'observed_value',
        'context_json',
        'explanation',
        'first_detected_at',
        'last_detected_at',
        'resolved_at',
        'ignored_at',
    ];

    protected function casts(): array
    {
        return [
            'context_json' => 'array',
            'first_detected_at' => 'datetime',
            'last_detected_at' => 'datetime',
            'resolved_at' => 'datetime',
            'ignored_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function statusLabel(): string
    {
        return ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    public function statusColor(): string
    {
        return match ((string) $this->status) {
            self::STATUS_ACTIVE => 'danger',
            self::STATUS_RESOLVED => 'success',
            self::STATUS_IGNORED => 'gray',
            default => 'gray',
        };
    }
}
