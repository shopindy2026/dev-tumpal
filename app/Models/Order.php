<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    public const PAYMENT_STATUS_UNPAID = 'unpaid';

    public const PAYMENT_STATUS_PENDING = 'pending';

    public const PAYMENT_STATUS_EXPIRED = 'expired';

    public const PAYMENT_STATUS_PAID = 'paid';

    public const PAYMENT_STATUS_PARTIALLY_REFUNDED = 'partially_refunded';

    public const PAYMENT_STATUS_REFUNDED = 'refunded';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'customer_id',
        'order_number',
        'customer_email_snapshot',
        'customer_phone_snapshot',
        'currency',
        'status',
        'payment_status',
        'fulfillment_status',
        'items_subtotal_amount',
        'discount_code_snapshot',
        'discount_type_snapshot',
        'discount_value_snapshot',
        'discount_amount',
        'items_subtotal_after_discount_amount',
        'shipping_amount',
        'total_amount',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'referrer',
    ];

    /** @var list<string> */
    protected $hidden = [
        'analytics_visitor_hash_snapshot',
    ];

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->with(['product', 'variant']);
    }

    /**
     * @return HasOne<PaymentIntent, $this>
     */
    public function paymentIntent(): HasOne
    {
        return $this->hasOne(PaymentIntent::class);
    }

    /**
     * @return HasMany<PaymentAttempt, $this>
     */
    public function paymentAttempts(): HasManyThrough
    {
        return $this->hasManyThrough(
            PaymentAttempt::class,
            PaymentIntent::class,
            'order_id',
            'payment_intent_id',
            'id',
            'id',
        )->orderByDesc('payment_attempts.attempt_number');
    }

    /**
     * @return HasMany<Transaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * @return HasMany<OrderReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(OrderReturn::class);
    }

    /**
     * @return HasManyThrough<Refund, Transaction, $this>
     */
    public function refunds(): HasManyThrough
    {
        return $this->hasManyThrough(
            Refund::class,
            Transaction::class,
            'order_id',
            'transaction_id',
            'id',
            'id',
        );
    }

    /**
     * @return HasOne<OrderShipment, $this>
     */
    public function shipment(): HasOne
    {
        return $this->hasOne(OrderShipment::class);
    }

    /**
     * @return HasMany<OrderAddress, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(OrderAddress::class);
    }

    /**
     * @return HasOne<OrderAddress, $this>
     */
    public function shippingAddress(): HasOne
    {
        return $this->hasOne(OrderAddress::class)->where('type', 'shipping');
    }

    /**
     * @return HasOne<OrderShippingLine, $this>
     */
    public function shippingLine(): HasOne
    {
        return $this->hasOne(OrderShippingLine::class);
    }

    /**
     * @return HasOne<DiscountRedemption, $this>
     */
    public function discountRedemption(): HasOne
    {
        return $this->hasOne(DiscountRedemption::class);
    }

    public function storefrontStatusKey(): string
    {
        if ($this->fulfillment_status === 'shipped' || $this->shipment?->status === 'shipped') {
            return 'shipped';
        }

        return match ($this->normalizedPaymentStatus()) {
            self::PAYMENT_STATUS_PAID,
            self::PAYMENT_STATUS_REFUNDED,
            self::PAYMENT_STATUS_PARTIALLY_REFUNDED => 'paid',
            self::PAYMENT_STATUS_EXPIRED => 'expired',
            default => 'pending',
        };
    }

    public function storefrontStatusLabel(): string
    {
        return match ($this->storefrontStatusKey()) {
            'paid' => __('Paid'),
            'expired' => __('Payment Expired'),
            'shipped' => __('Shipped'),
            default => __('Awaiting Payment'),
        };
    }

    public function paymentStatusLabel(): string
    {
        return match ($this->normalizedPaymentStatus()) {
            self::PAYMENT_STATUS_UNPAID => __('Unpaid'),
            self::PAYMENT_STATUS_PENDING => __('Awaiting Payment'),
            self::PAYMENT_STATUS_EXPIRED => __('Payment Expired'),
            self::PAYMENT_STATUS_PAID => __('Paid'),
            self::PAYMENT_STATUS_PARTIALLY_REFUNDED => __('Partially Refunded'),
            self::PAYMENT_STATUS_REFUNDED => __('Refunded'),
            default => __('Unpaid'),
        };
    }

    public function paymentStatusColor(): string
    {
        return match ($this->normalizedPaymentStatus()) {
            self::PAYMENT_STATUS_PAID => 'success',
            self::PAYMENT_STATUS_PARTIALLY_REFUNDED => 'warning',
            self::PAYMENT_STATUS_REFUNDED => 'gray',
            self::PAYMENT_STATUS_EXPIRED => 'danger',
            self::PAYMENT_STATUS_PENDING => 'warning',
            default => 'gray',
        };
    }

    public function paymentStatusIcon(): string
    {
        return match ($this->normalizedPaymentStatus()) {
            self::PAYMENT_STATUS_PAID => 'heroicon-m-check-badge',
            self::PAYMENT_STATUS_PARTIALLY_REFUNDED => 'heroicon-m-arrow-uturn-left',
            self::PAYMENT_STATUS_REFUNDED => 'heroicon-m-arrow-uturn-left',
            self::PAYMENT_STATUS_EXPIRED => 'heroicon-m-x-circle',
            self::PAYMENT_STATUS_PENDING => 'heroicon-m-clock',
            default => 'heroicon-m-credit-card',
        };
    }

    public function orderStatusLabel(): string
    {
        return match ((string) $this->status) {
            'open' => __('Open'),
            'cancelled' => __('Cancelled'),
            'closed' => __('Closed'),
            default => __(ucfirst((string) $this->status)),
        };
    }

    public function orderStatusColor(): string
    {
        return match ((string) $this->status) {
            'closed' => 'success',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }

    public function fulfillmentStatusLabel(): string
    {
        return match ((string) $this->fulfillment_status) {
            'unfulfilled' => __('Unfulfilled'),
            'packed' => __('Packed'),
            'shipped' => __('Shipped'),
            default => __(ucfirst(str_replace('_', ' ', (string) $this->fulfillment_status))),
        };
    }

    public function fulfillmentStatusColor(): string
    {
        return match ((string) $this->fulfillment_status) {
            'shipped' => 'success',
            'packed' => 'warning',
            default => 'gray',
        };
    }

    public function latestVisiblePaymentAttempt(): ?PaymentAttempt
    {
        return $this->paymentAttempts()
            ->where('payment_attempts.status', '!=', PaymentAttempt::STATUS_SUPERSEDED)
            ->orderByDesc('payment_attempts.attempt_number')
            ->first();
    }

    public function scopeForMerchantPaymentTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            self::PAYMENT_STATUS_PENDING,
            self::PAYMENT_STATUS_UNPAID,
            self::PAYMENT_STATUS_EXPIRED,
            self::PAYMENT_STATUS_PAID => $query->where('payment_status', $tab),
            'refunded' => $query->whereIn('payment_status', [
                self::PAYMENT_STATUS_PARTIALLY_REFUNDED,
                self::PAYMENT_STATUS_REFUNDED,
            ]),
            default => $query,
        };
    }

    private function normalizedPaymentStatus(): string
    {
        return match (strtoupper((string) $this->payment_status)) {
            'UNPAID' => self::PAYMENT_STATUS_UNPAID,
            'PAYMENT_PENDING', 'PENDING' => self::PAYMENT_STATUS_PENDING,
            'UNPAID_EXPIRED', 'EXPIRED' => self::PAYMENT_STATUS_EXPIRED,
            'PAID' => self::PAYMENT_STATUS_PAID,
            'PARTIALLY_REFUNDED' => self::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            'REFUNDED' => self::PAYMENT_STATUS_REFUNDED,
            default => self::PAYMENT_STATUS_UNPAID,
        };
    }
}
