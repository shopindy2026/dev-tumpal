<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    use HasFactory;

    public const STATUS_PAID = 'paid';
    public const STATUS_MANUAL_REVIEW = 'manual_review';
    public const STATUS_PARTIALLY_REFUNDED = 'partially_refunded';
    public const STATUS_REFUNDED = 'refunded';

    public const RELEASE_PENDING = 'pending_release';
    public const RELEASE_AVAILABLE = 'available';
    public const RELEASE_ON_HOLD = 'on_hold';
    public const RELEASE_MANUAL_REVIEW = 'manual_review';

    protected $fillable = [
        'store_id',
        'order_id',
        'payment_intent_id',
        'payment_attempt_id',
        'transaction_number',
        'provider_code',
        'provider_reference_id',
        'provider_payment_request_id',
        'payment_method_code',
        'provider_split_rule_id',
        'gross_amount',
        'commission_percent',
        'merchant_entitlement_amount',
        'platform_gross_fee_amount',
        'processor_fee_amount',
        'platform_net_revenue_amount',
        'provider_fee_amount',
        'platform_fee_amount',
        'net_amount',
        'currency',
        'fee_rule_version',
        'status',
        'release_mode_snapshot',
        'release_delay_days_snapshot',
        'requires_manual_review_snapshot',
        'release_status',
        'expected_release_at',
        'released_to_available_at',
        'paid_at',
        'settled_at',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'commission_percent' => 'decimal:2',
            'merchant_entitlement_amount' => 'integer',
            'platform_gross_fee_amount' => 'integer',
            'processor_fee_amount' => 'integer',
            'platform_net_revenue_amount' => 'integer',
            'requires_manual_review_snapshot' => 'boolean',
            'expected_release_at' => 'datetime',
            'released_to_available_at' => 'datetime',
            'paid_at' => 'datetime',
            'settled_at' => 'datetime',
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

    public function paymentIntent(): BelongsTo
    {
        return $this->belongsTo(PaymentIntent::class);
    }

    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function statusLabel(): string
    {
        return match ((string) $this->status) {
            self::STATUS_PAID => 'Paid',
            self::STATUS_PARTIALLY_REFUNDED => 'Partially Refunded',
            self::STATUS_REFUNDED => 'Refunded',
            self::STATUS_MANUAL_REVIEW => 'Manual Review',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function releaseStatusLabel(): string
    {
        return match ((string) $this->release_status) {
            self::RELEASE_PENDING => 'Pending release',
            self::RELEASE_AVAILABLE => 'Available',
            self::RELEASE_ON_HOLD => 'On hold',
            self::RELEASE_MANUAL_REVIEW => 'Manual review',
            default => ucfirst(str_replace('_', ' ', (string) $this->release_status)),
        };
    }

    public function merchantEntitlementAmount(): int
    {
        return (int) ($this->merchant_entitlement_amount ?? $this->net_amount ?? 0);
    }

    public function platformGrossFeeAmount(): int
    {
        return (int) ($this->platform_gross_fee_amount ?? $this->platform_fee_amount ?? 0);
    }

    public function processorFeeAmount(): ?int
    {
        if ($this->processor_fee_amount !== null) {
            return (int) $this->processor_fee_amount;
        }

        if ($this->provider_fee_amount !== null && (int) $this->provider_fee_amount > 0) {
            return (int) $this->provider_fee_amount;
        }

        return null;
    }

    public function platformNetRevenueAmount(): ?int
    {
        if ($this->platform_net_revenue_amount !== null) {
            return (int) $this->platform_net_revenue_amount;
        }

        $processorFeeAmount = $this->processorFeeAmount();

        if ($processorFeeAmount === null) {
            return null;
        }

        return $this->platformGrossFeeAmount() - $processorFeeAmount;
    }

    public function processorFeeKnown(): bool
    {
        return $this->processorFeeAmount() !== null;
    }
}
