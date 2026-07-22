<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Refund extends Model
{
    use HasFactory;

    public const MODE_AUTOMATIC = 'automatic';

    public const MODE_MANUAL = 'manual';

    public const STATUS_REQUESTED = 'requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'store_id',
        'transaction_id',
        'payment_attempt_id',
        'return_id',
        'refund_number',
        'provider_code',
        'provider_refund_id',
        'xendit_payment_request_id',
        'xendit_for_user_id',
        'refund_mode',
        'requested_amount',
        'approved_amount',
        'succeeded_amount',
        'currency',
        'status',
        'reason',
        'notes',
        'requested_at',
        'processed_at',
        'failed_at',
        'failure_code',
        'failure_message',
        'request_payload_json',
        'raw_response_json',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'processed_at' => 'datetime',
            'failed_at' => 'datetime',
            'request_payload_json' => 'array',
            'raw_response_json' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function paymentAttempt(): BelongsTo
    {
        return $this->belongsTo(PaymentAttempt::class);
    }

    public function returnRecord(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class, 'return_id');
    }

    public function modeLabel(): string
    {
        return match ((string) $this->refund_mode) {
            self::MODE_MANUAL => __('Manual refund'),
            default => __('Provider refund'),
        };
    }

    public function merchantStatusLabel(): string
    {
        return match ((string) $this->status) {
            self::STATUS_REQUESTED => __('Refund requested'),
            self::STATUS_APPROVED, self::STATUS_PROCESSING => __('Refund pending'),
            self::STATUS_SUCCEEDED => __('Refunded'),
            self::STATUS_FAILED, self::STATUS_REJECTED => __('Refund failed'),
            default => __(ucfirst(str_replace('_', ' ', (string) $this->status))),
        };
    }

    public function merchantStatusColor(): string
    {
        return match ((string) $this->status) {
            self::STATUS_SUCCEEDED => 'success',
            self::STATUS_REQUESTED, self::STATUS_APPROVED, self::STATUS_PROCESSING => 'warning',
            self::STATUS_FAILED, self::STATUS_REJECTED => 'danger',
            default => 'gray',
        };
    }

    public function displayAmount(): int
    {
        return (int) ($this->succeeded_amount ?? $this->approved_amount ?? $this->requested_amount ?? 0);
    }

    public function paymentRequestId(): ?string
    {
        return $this->xendit_payment_request_id
            ?: $this->transaction?->provider_payment_request_id;
    }

    public function subAccountContext(): ?string
    {
        return $this->xendit_for_user_id
            ?: $this->paymentAttempt?->xendit_for_user_id;
    }

    public function completedAt()
    {
        return $this->processed_at ?? $this->failed_at;
    }
}
