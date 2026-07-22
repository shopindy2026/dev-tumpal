<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentAttempt extends Model
{
    use HasFactory;

    public const RUNTIME_FLOW_SESSION = 'session';
    public const RUNTIME_FLOW_PAYMENT_REQUEST = 'payment_request';

    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_FAILED = 'failed';
    public const STATUS_SUPERSEDED = 'superseded';
    public const STATUS_MANUAL_REVIEW = 'manual_review';

    public const METHOD_XENDIT_PAYMENT_LINK = 'xendit_payment_link';
    public const METHOD_XENDIT_PAYMENT_REQUEST = 'xendit_payment_request';

    public const CUSTOMER_INSTRUCTION_MODE_REDIRECT = 'redirect';
    public const CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION = 'local_instruction';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'payment_intent_id',
        'payment_provider_account_id',
        'attempt_number',
        'provider_code',
        'payment_method_code',
        'provider_reference_id',
        'provider_payment_request_id',
        'xendit_for_user_id',
        'xendit_split_rule_id',
        'xendit_session_id',
        'xendit_latest_payment_id',
        'xendit_channel_code',
        'commission_percent',
        'xendit_capture_method',
        'xendit_split_rule_registry_key',
        'customer_instruction_mode',
        'customer_instruction_payload_json',
        'provider_checkout_url',
        'status',
        'requested_amount',
        'gross_paid_amount',
        'currency',
        'expires_at',
        'paid_at',
        'expired_at',
        'failed_at',
        'request_payload_json',
        'raw_response_json',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'expired_at' => 'datetime',
            'failed_at' => 'datetime',
            'gross_paid_amount' => 'integer',
            'commission_percent' => 'decimal:2',
            'request_payload_json' => 'array',
            'raw_response_json' => 'array',
            'customer_instruction_payload_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<PaymentIntent, $this>
     */
    public function paymentIntent(): BelongsTo
    {
        return $this->belongsTo(PaymentIntent::class);
    }

    /**
     * @return BelongsTo<PaymentProviderAccount, $this>
     */
    public function paymentProviderAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentProviderAccount::class);
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function isCustomerVisible(): bool
    {
        return $this->status !== self::STATUS_SUPERSEDED;
    }

    public function statusLabel(): string
    {
        return match ((string) $this->status) {
            self::STATUS_PENDING => 'Awaiting Payment',
            self::STATUS_PAID => 'Paid',
            self::STATUS_EXPIRED => 'Expired',
            self::STATUS_FAILED => 'Failed',
            self::STATUS_SUPERSEDED => 'Superseded',
            self::STATUS_MANUAL_REVIEW => 'Manual Review',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function statusColor(): string
    {
        return match ((string) $this->status) {
            self::STATUS_PAID => 'success',
            self::STATUS_PENDING => 'warning',
            self::STATUS_EXPIRED, self::STATUS_FAILED => 'danger',
            self::STATUS_MANUAL_REVIEW => 'warning',
            default => 'gray',
        };
    }

    public function paymentMethodLabel(): string
    {
        return match ((string) $this->payment_method_code) {
            self::METHOD_XENDIT_PAYMENT_LINK => 'Hosted checkout',
            self::METHOD_XENDIT_PAYMENT_REQUEST => 'Payment request',
            'xendit_pending_setup' => 'Payment setup pending',
            'local_fake_pending' => 'Local test payment',
            default => ucfirst(str_replace('_', ' ', (string) $this->payment_method_code)),
        };
    }
}
