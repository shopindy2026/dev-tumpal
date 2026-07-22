<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantPaymentOnboardingRepresentative extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'payment_provider_account_id',
        'merchant_payment_onboarding_profile_id',
        'full_name',
        'email',
        'phone',
        'role_title',
        'date_of_birth',
        'nationality',
        'id_document_type',
        'id_document_number',
        'status',
    ];

    protected $hidden = [
        'id_document_number',
    ];

    protected function casts(): array
    {
        return [
            'id_document_number' => 'encrypted',
            'date_of_birth' => 'date',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function paymentProviderAccount(): BelongsTo
    {
        return $this->belongsTo(PaymentProviderAccount::class);
    }

    public function onboardingProfile(): BelongsTo
    {
        return $this->belongsTo(MerchantPaymentOnboardingProfile::class, 'merchant_payment_onboarding_profile_id');
    }
}
