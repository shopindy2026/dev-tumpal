<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPrepayOrder extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'store_id',
        'store_subscription_id',
        'subscription_invoice_id',
        'months_purchased',
        'gross_amount',
        'discount_bps',
        'discount_amount',
        'net_amount',
        'starts_from_period',
        'covers_until_period',
        'status',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'starts_from_period' => 'datetime',
            'covers_until_period' => 'datetime',
            'paid_at' => 'datetime',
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

    public function subscriptionInvoice(): BelongsTo
    {
        return $this->belongsTo(SubscriptionInvoice::class);
    }
}
