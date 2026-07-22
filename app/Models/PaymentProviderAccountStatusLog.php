<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentProviderAccountStatusLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'payment_provider_account_id',
        'from_onboarding_status',
        'to_onboarding_status',
        'from_provider_status',
        'to_provider_status',
        'from_verification_status',
        'to_verification_status',
        'from_payments_enabled',
        'to_payments_enabled',
        'source',
        'actor_type',
        'actor_id',
        'reason',
        'payload_json',
    ];

    protected $hidden = [
        'payload_json',
    ];

    protected function casts(): array
    {
        return [
            'from_payments_enabled' => 'boolean',
            'to_payments_enabled' => 'boolean',
            'payload_json' => 'array',
        ];
    }

    public function paymentProviderAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentProviderAccount::class);
    }
}
