<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentProviderAccountRequirement extends Model
{
    use HasFactory;

    public const STATUS_MISSING = 'missing';

    public const STATUS_PENDING_REVIEW = 'pending_review';

    public const STATUS_NEEDS_ACTION = 'needs_action';

    public const STATUS_HANDOFF_REQUIRED = 'handoff_required';

    public const STATUS_SATISFIED = 'satisfied';

    public const STATUS_BLOCKED = 'blocked';

    public const SOURCE_LOCAL = 'local';

    public const SOURCE_PROVIDER = 'provider';

    public const SOURCE_INFERRED = 'inferred';

    protected $fillable = [
        'store_id',
        'payment_provider_account_id',
        'merchant_payment_onboarding_document_id',
        'scope',
        'requirement_code',
        'merchant_label',
        'description',
        'status',
        'source',
        'provider_reference',
        'provider_payload_json',
        'first_seen_at',
        'last_seen_at',
        'resolved_at',
    ];

    protected $hidden = [
        'provider_payload_json',
    ];

    protected function casts(): array
    {
        return [
            'provider_payload_json' => 'array',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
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

    public function onboardingDocument(): BelongsTo
    {
        return $this->belongsTo(MerchantPaymentOnboardingDocument::class, 'merchant_payment_onboarding_document_id');
    }

    public function isBlocking(): bool
    {
        return in_array($this->status, [
            self::STATUS_MISSING,
            self::STATUS_NEEDS_ACTION,
            self::STATUS_HANDOFF_REQUIRED,
            self::STATUS_BLOCKED,
        ], true);
    }
}
