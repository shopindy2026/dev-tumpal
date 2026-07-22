<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderReturn extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELED = 'canceled';

    protected $table = 'returns';

    protected $fillable = [
        'store_id',
        'order_id',
        'created_by_user_id',
        'return_number',
        'status',
        'reason',
        'notes',
        'requested_at',
        'processed_at',
        'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'processed_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReturnItem::class, 'return_id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class, 'return_id');
    }

    public function statusLabel(): string
    {
        return match ((string) $this->status) {
            self::STATUS_OPEN => __('Open'),
            self::STATUS_PROCESSING => __('Processing'),
            self::STATUS_COMPLETED => __('Completed'),
            self::STATUS_CANCELED => __('Canceled'),
            default => __(ucfirst(str_replace('_', ' ', (string) $this->status))),
        };
    }

    public function statusColor(): string
    {
        return match ((string) $this->status) {
            self::STATUS_COMPLETED => 'success',
            self::STATUS_PROCESSING => 'warning',
            self::STATUS_CANCELED => 'danger',
            default => 'gray',
        };
    }
}
