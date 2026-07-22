<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class PaymentProviderAccount extends Model
{
    use HasFactory;

    public const ACCOUNT_TYPE_MANAGED = 'managed';

    public const ACCOUNT_TYPE_OWNED = 'owned';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PENDING_PROVIDER_ACCOUNT = 'pending_provider_account';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_PENDING_VERIFICATION = 'pending_verification';

    public const STATUS_NEEDS_ACTION = 'needs_action';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_SUSPENDED = 'suspended';

    public const ONBOARDING_NOT_STARTED = 'not_started';

    public const ONBOARDING_DRAFT = 'draft';

    public const ONBOARDING_SUBMITTED = 'submitted';

    public const ONBOARDING_NEEDS_ACTION = 'needs_action';

    public const ONBOARDING_COMPLETED = 'completed';

    public const PROVIDER_UNKNOWN = 'unknown';

    public const PROVIDER_INVITED = 'invited';

    public const PROVIDER_REGISTERED = 'registered';

    public const PROVIDER_AWAITING_DOCS = 'awaiting_docs';

    public const PROVIDER_PENDING_VERIFICATION = 'pending_verification';

    public const PROVIDER_LIVE = 'live';

    public const PROVIDER_SUSPENDED = 'suspended';

    public const PROVIDER_REJECTED = 'rejected';

    public const VERIFICATION_METHOD_UNKNOWN = 'unknown';

    public const VERIFICATION_METHOD_API_SUBMISSION = 'api_submission';

    public const VERIFICATION_METHOD_PLATFORM_MANAGED = 'platform_managed';

    public const VERIFICATION_NOT_STARTED = 'not_started';

    public const VERIFICATION_AWAITING_SUBMISSION = 'awaiting_submission';

    public const VERIFICATION_SUBMITTED = 'submitted';

    public const VERIFICATION_AWAITING_DOCS = 'awaiting_docs';

    public const VERIFICATION_PENDING_REVIEW = 'pending_review';

    public const VERIFICATION_NEEDS_ACTION = 'needs_action';

    public const VERIFICATION_VERIFIED = 'verified';

    public const VERIFICATION_REJECTED = 'rejected';

    public const WEBHOOK_STATUS_UNKNOWN = 'unknown';

    public const WEBHOOK_STATUS_PENDING = 'pending';

    public const WEBHOOK_STATUS_CONFIGURED = 'configured';

    public const WEBHOOK_STATUS_READY = 'ready';

    public const WEBHOOK_STATUS_BROKEN = 'broken';

    public const WEBHOOK_STATUS_PLATFORM_MANAGED = 'platform_managed';

    public const CAPABILITIES_PENDING = 'pending';

    public const CAPABILITIES_LIMITED = 'limited';

    public const CAPABILITIES_ACTIVE = 'active';

    public const CAPABILITIES_RESTRICTED = 'restricted';

    protected $fillable = [
        'store_id',
        'provider_code',
        'provider_account_id',
        'business_name',
        'business_email',
        'provider_account_type',
        'provider_verification_method',
        'provider_next_action',
        'status',
        'onboarding_status',
        'provider_status',
        'verification_status',
        'capabilities_status',
        'payments_enabled',
        'payouts_enabled',
        'account_holder_id',
        'webhook_status',
        'webhook_configured_at',
        'last_webhook_received_at',
        'submitted_at',
        'registered_at',
        'activated_at',
        'disabled_at',
        'last_provider_sync_at',
        'needs_action_reason',
        'rejection_reason',
        'missing_requirements_json',
        'provider_status_payload_json',
        'provider_next_action_payload_json',
        'metadata_json',
    ];

    protected $hidden = [
        'provider_status_payload_json',
        'provider_next_action_payload_json',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'payments_enabled' => 'boolean',
            'payouts_enabled' => 'boolean',
            'webhook_configured_at' => 'datetime',
            'last_webhook_received_at' => 'datetime',
            'submitted_at' => 'datetime',
            'registered_at' => 'datetime',
            'activated_at' => 'datetime',
            'disabled_at' => 'datetime',
            'last_provider_sync_at' => 'datetime',
            'missing_requirements_json' => 'array',
            'provider_status_payload_json' => 'array',
            'provider_next_action_payload_json' => 'array',
            'metadata_json' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function paymentAttempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    public function onboardingProfile(): HasOne
    {
        return $this->hasOne(MerchantPaymentOnboardingProfile::class);
    }

    public function platformReview(): HasOne
    {
        return $this->hasOne(MerchantPaymentPlatformReview::class);
    }

    public function onboardingRepresentatives(): HasMany
    {
        return $this->hasMany(MerchantPaymentOnboardingRepresentative::class);
    }

    public function onboardingDocuments(): HasMany
    {
        return $this->hasMany(MerchantPaymentOnboardingDocument::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(PaymentProviderAccountStatusLog::class);
    }

    public function requirementRows(): HasMany
    {
        return $this->hasMany(PaymentProviderAccountRequirement::class);
    }

    public function isProvisioned(): bool
    {
        return $this->hasRealProviderIdentity()
            && $this->status === self::STATUS_ACTIVE
            && $this->isPaymentsEnabled();
    }

    public function isPendingProviderAccount(): bool
    {
        return $this->status === self::STATUS_PENDING_PROVIDER_ACCOUNT;
    }

    public function hasRealProviderIdentity(): bool
    {
        return filled($this->provider_account_id)
            && ! str_starts_with((string) $this->provider_account_id, 'pending-');
    }

    public function isPaymentsEnabled(): bool
    {
        $providerAllowsPayments = $this->provider_status === self::PROVIDER_LIVE
            || (
                $this->isOwnedAccount()
                && $this->provider_status === self::PROVIDER_REGISTERED
                && $this->verification_status === self::VERIFICATION_VERIFIED
            );

        if (! $providerAllowsPayments) {
            return false;
        }

        if ((bool) $this->payments_enabled) {
            return true;
        }

        return $this->isOwnedAccount()
            && $this->verification_status === self::VERIFICATION_VERIFIED;
    }

    public function isWebhookOperational(): bool
    {
        return in_array($this->webhook_status, [
            self::WEBHOOK_STATUS_CONFIGURED,
            self::WEBHOOK_STATUS_READY,
            self::WEBHOOK_STATUS_PLATFORM_MANAGED,
        ], true);
    }

    public function hasBlockingRequirementRows(): bool
    {
        return $this->relationLoaded('requirementRows')
            ? $this->requirementRows
                ->whereNull('resolved_at')
                ->contains(fn (PaymentProviderAccountRequirement $row): bool => $row->isBlocking())
            : $this->requirementRows()
                ->whereNull('resolved_at')
                ->get()
                ->contains(fn (PaymentProviderAccountRequirement $row): bool => $row->isBlocking());
    }

    public function isReadyForPayouts(): bool
    {
        return $this->hasRealProviderIdentity()
            && (bool) $this->payouts_enabled
            && $this->status === self::STATUS_ACTIVE;
    }

    public function isOwnedAccount(): bool
    {
        return $this->provider_account_type === self::ACCOUNT_TYPE_OWNED;
    }
}
