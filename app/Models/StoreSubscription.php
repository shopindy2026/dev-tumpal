<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class StoreSubscription extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAST_DUE = 'past_due';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_SUSPENDED = 'suspended';

    public const PHASE_TRIAL = 'trial';

    public const PHASE_INTRO = 'intro';

    public const PHASE_STANDARD = 'standard';

    protected $fillable = [
        'store_id',
        'subscription_plan_id',
        'status',
        'current_phase',
        'started_at',
        'trial_ends_at',
        'intro_ends_at',
        'current_period_starts_at',
        'current_period_ends_at',
        'prepaid_through_period_end',
        'next_invoice_at',
        'past_due_since',
        'past_due_days',
        'grace_ends_at',
        'blocked_at',
        'last_evaluated_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'trial_ends_at' => 'datetime',
            'intro_ends_at' => 'datetime',
            'current_period_starts_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'prepaid_through_period_end' => 'datetime',
            'next_invoice_at' => 'datetime',
            'past_due_since' => 'datetime',
            'past_due_days' => 'integer',
            'grace_ends_at' => 'datetime',
            'blocked_at' => 'datetime',
            'last_evaluated_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function subscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class)->latest('issued_at');
    }

    public function latestInvoice(): HasOne
    {
        return $this->hasOne(SubscriptionInvoice::class)->latestOfMany('issued_at');
    }

    public function prepayOrders(): HasMany
    {
        return $this->hasMany(SubscriptionPrepayOrder::class)->latest('created_at');
    }

    public function labelForPhase(): string
    {
        return match ((string) $this->current_phase) {
            self::PHASE_TRIAL => 'Trial',
            self::PHASE_INTRO => 'Intro',
            self::PHASE_STANDARD => 'Standard',
            default => ucfirst((string) $this->current_phase),
        };
    }

    public function labelForStatus(): string
    {
        return match ((string) $this->status) {
            self::STATUS_PAST_DUE => 'Past due',
            self::STATUS_BLOCKED => 'Checkout blocked',
            self::STATUS_SUSPENDED => 'Subscription suspended',
            default => 'Active',
        };
    }
}
