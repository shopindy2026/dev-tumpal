<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutBankAccount extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    protected $fillable = [
        'store_id',
        'payout_channel_id',
        'provider_code',
        'bank_code',
        'bank_name',
        'account_holder_name',
        'account_number',
        'account_number_last_four',
        'status',
        'is_default',
        'metadata_json',
    ];

    protected $hidden = [
        'account_number',
    ];

    protected function casts(): array
    {
        return [
            'account_number' => 'encrypted',
            'is_default' => 'boolean',
            'metadata_json' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function payoutChannel(): BelongsTo
    {
        return $this->belongsTo(PayoutChannel::class);
    }

    public function displayLabel(): string
    {
        return sprintf(
            '%s • %s • %s',
            $this->bankDisplayName(),
            $this->account_holder_name,
            $this->maskedAccountNumber(),
        );
    }

    public function bankDisplayName(): string
    {
        $bankName = trim((string) $this->bank_name);

        return $bankName !== '' ? $bankName : strtoupper((string) $this->bank_code);
    }

    public function maskedAccountNumber(): string
    {
        return '••••'.$this->account_number_last_four;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }
}
