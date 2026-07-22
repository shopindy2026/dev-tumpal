<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    use HasFactory;

    public const DEFAULT_CODE = 'basic_merchant';

    protected $fillable = [
        'code',
        'name',
        'billing_interval',
        'currency',
        'trial_days',
        'intro_duration_months',
        'intro_monthly_amount',
        'standard_monthly_amount',
        'prepay_3_discount_bps',
        'prepay_6_discount_bps',
        'prepay_12_discount_bps',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function storeSubscriptions(): HasMany
    {
        return $this->hasMany(StoreSubscription::class);
    }

    /**
     * @return HasMany<SubscriptionPlanPaymentMethodRate, $this>
     */
    public function paymentMethodRates(): HasMany
    {
        return $this->hasMany(SubscriptionPlanPaymentMethodRate::class);
    }

    public function monthlyAmountForPhase(string $phase): int
    {
        return $phase === StoreSubscription::PHASE_INTRO
            ? (int) $this->intro_monthly_amount
            : (int) $this->standard_monthly_amount;
    }

    public function discountBpsForMonths(int $months): int
    {
        return match ($months) {
            6 => (int) $this->prepay_6_discount_bps,
            12 => (int) $this->prepay_12_discount_bps,
            default => (int) $this->prepay_3_discount_bps,
        };
    }
}
