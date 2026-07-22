<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentIntent extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';
    public const STATUS_PAYMENT_PENDING = 'payment_pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_MANUAL_REVIEW = 'manual_review';

    protected $fillable = [
        'store_id',
        'order_id',
        'customer_id',
        'intent_number',
        'amount',
        'currency',
        'status',
        'expires_at',
        'paid_at',
        'canceled_at',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'canceled_at' => 'datetime',
            'metadata_json' => 'array',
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class)->orderByDesc('attempt_number');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function latestCustomerVisibleAttempt(): ?PaymentAttempt
    {
        return $this->paymentAttempts()
            ->where('status', '!=', PaymentAttempt::STATUS_SUPERSEDED)
            ->orderByDesc('attempt_number')
            ->first();
    }
}
