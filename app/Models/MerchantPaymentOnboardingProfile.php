<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class MerchantPaymentOnboardingProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'payment_provider_account_id',
        'entity_type',
        'business_name',
        'legal_business_name',
        'business_email',
        'ktp_number',
        'business_phone',
        'business_description',
        'industry_category',
        'country_of_incorporation',
        'registration_date',
        'registration_number',
        'tax_identification_number',
        'website_url',
        'address_line1',
        'address_line2',
        'city',
        'province',
        'postal_code',
        'country_code',
        'status',
        'submitted_at',
        'last_updated_by_user_id',
    ];

    protected $hidden = [
        'ktp_number',
    ];

    protected function casts(): array
    {
        return [
            'ktp_number' => 'encrypted',
            'registration_date' => 'date',
            'submitted_at' => 'datetime',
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

    public function lastUpdatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_updated_by_user_id');
    }

    public function representatives(): HasMany
    {
        return $this->hasMany(MerchantPaymentOnboardingRepresentative::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(MerchantPaymentOnboardingDocument::class);
    }

    public function platformReview(): HasOne
    {
        return $this->hasOne(MerchantPaymentPlatformReview::class);
    }
}
