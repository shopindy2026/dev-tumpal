<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutRequest extends Model
{
    use HasFactory;

    public const STATUS_REQUESTED = 'requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELED = 'canceled';

    protected $fillable = [
        'store_id',
        'merchant_wallet_id',
        'payout_bank_account_id',
        'payout_number',
        'provider_code',
        'provider_payout_id',
        'xendit_for_user_id',
        'amount',
        'currency',
        'reserved_amount',
        'status',
        'bank_code',
        'bank_account_name',
        'bank_account_number',
        'requested_at',
        'approved_at',
        'processing_at',
        'completed_at',
        'failed_at',
        'failure_code',
        'failure_reason',
        'request_payload_json',
        'raw_response_json',
    ];

    protected $hidden = [
        'bank_account_number',
    ];

    protected function casts(): array
    {
        return [
            'bank_account_number' => 'encrypted',
            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'processing_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
            'request_payload_json' => 'array',
            'raw_response_json' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function merchantWallet(): BelongsTo
    {
        return $this->belongsTo(MerchantWallet::class);
    }

    public function payoutBankAccount(): BelongsTo
    {
        return $this->belongsTo(PayoutBankAccount::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_REQUESTED => __('merchant.finance.status.requested'),
            self::STATUS_APPROVED => __('merchant.finance.status.approved'),
            self::STATUS_PROCESSING => __('merchant.finance.status.processing'),
            self::STATUS_COMPLETED => __('merchant.finance.status.completed'),
            self::STATUS_FAILED => __('merchant.finance.status.failed'),
            self::STATUS_REJECTED => __('merchant.finance.status.rejected'),
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'success',
            self::STATUS_FAILED, self::STATUS_REJECTED, self::STATUS_CANCELED => 'danger',
            self::STATUS_APPROVED, self::STATUS_PROCESSING => 'warning',
            default => 'gray',
        };
    }

    public function destinationSummary(): string
    {
        $bankCode = strtoupper((string) $this->bank_code);
        $bankCode = str_starts_with($bankCode, 'ID_') ? substr($bankCode, 3) : $bankCode;

        return trim(sprintf(
            '%s • %s',
            $bankCode,
            $this->maskedAccountNumber(),
        ));
    }

    public function maskedAccountNumber(): string
    {
        $digits = preg_replace('/\s+/', '', (string) $this->bank_account_number);

        if (strlen($digits) <= 4) {
            return $digits;
        }

        return str_repeat('•', max(strlen($digits) - 4, 2)).substr($digits, -4);
    }

    public function requestedByLabel(): string
    {
        return (string) (data_get($this->request_payload_json, 'requested_by.name')
            ?? data_get($this->request_payload_json, 'requested_by.email')
            ?? __('merchant.finance.status.merchant_admin'));
    }

    public function merchantStatusLabel(): string
    {
        return match ((string) $this->status) {
            self::STATUS_REQUESTED => __('merchant.finance.status.payout_requested'),
            self::STATUS_APPROVED, self::STATUS_PROCESSING => __('merchant.finance.status.payout_pending'),
            self::STATUS_COMPLETED => __('merchant.finance.status.paid_out'),
            self::STATUS_FAILED, self::STATUS_REJECTED, self::STATUS_CANCELED => __('merchant.finance.status.payout_failed'),
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function payoutId(): ?string
    {
        return $this->provider_payout_id;
    }

    public function subAccountContext(): ?string
    {
        return $this->xendit_for_user_id
            ?: data_get($this->request_payload_json, 'xendit_for_user_id');
    }

    public function finalizedAt()
    {
        return $this->completed_at ?? $this->failed_at;
    }
}
