<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SubscriptionInvoice extends Model
{
    use HasFactory;

    public const KIND_RECURRING = 'recurring';
    public const KIND_PREPAY = 'prepay';

    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PAID = 'paid';
    public const STATUS_PAST_DUE = 'past_due';
    public const STATUS_VOIDED = 'voided';
    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'store_id',
        'store_subscription_id',
        'invoice_number',
        'invoice_kind',
        'phase_snapshot',
        'price_snapshot_json',
        'billing_period_starts_at',
        'billing_period_ends_at',
        'subtotal_amount',
        'discount_amount',
        'total_amount',
        'currency',
        'status',
        'payment_link_url',
        'payment_link_reference',
        'payment_provider',
        'provider_payload_json',
        'issued_at',
        'due_at',
        'paid_at',
        'expired_at',
        'voided_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'price_snapshot_json' => 'array',
            'provider_payload_json' => 'array',
            'billing_period_starts_at' => 'datetime',
            'billing_period_ends_at' => 'datetime',
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'expired_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function storeSubscription(): BelongsTo
    {
        return $this->belongsTo(StoreSubscription::class);
    }

    public function prepayOrder(): HasOne
    {
        return $this->hasOne(SubscriptionPrepayOrder::class);
    }

    public function statusLabel(): string
    {
        return match ((string) $this->status) {
            self::STATUS_PAID => 'Paid',
            self::STATUS_PAST_DUE => 'Past due',
            self::STATUS_VOIDED => 'Voided',
            self::STATUS_EXPIRED => 'Expired',
            default => 'Unpaid',
        };
    }

    public function statusColor(): string
    {
        return match ((string) $this->status) {
            self::STATUS_PAID => 'success',
            self::STATUS_PAST_DUE, self::STATUS_EXPIRED => 'danger',
            self::STATUS_VOIDED => 'gray',
            default => 'warning',
        };
    }

    public function isPayable(): bool
    {
        return in_array((string) $this->status, [self::STATUS_UNPAID, self::STATUS_PAST_DUE], true)
            && $this->paid_at === null
            && $this->voided_at === null;
    }
}
