<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantPaymentOnboardingDocument extends Model
{
    use HasFactory;

    public const TYPE_KTP_PHOTO = 'ktp_photo';

    public const TYPE_KTP_SELFIE_PHOTO = 'ktp_selfie_photo';

    public const STATUS_DRAFT = 'draft';

    public const STATUS_UPLOADED = 'uploaded';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_REPLACED = 'replaced';

    public const PROVIDER_SUBMISSION_NOT_SUBMITTED = 'not_submitted';

    public const PROVIDER_SUBMISSION_HANDOFF_REQUIRED = 'handoff_required';

    public const PROVIDER_SUBMISSION_SUBMITTED = 'submitted';

    public const PROVIDER_SUBMISSION_PENDING_REVIEW = 'pending_review';

    public const PROVIDER_SUBMISSION_ACCEPTED = 'accepted';

    public const PROVIDER_SUBMISSION_REJECTED = 'rejected';

    public const PROVIDER_SUBMISSION_SUPERSEDED = 'superseded';

    protected $fillable = [
        'store_id',
        'payment_provider_account_id',
        'merchant_payment_onboarding_profile_id',
        'document_type',
        'storage_disk',
        'storage_path',
        'provider_file_id',
        'provider_submission_status',
        'provider_document_reference',
        'status',
        'uploaded_at',
        'submitted_at',
        'verified_at',
        'rejected_at',
        'rejection_reason',
        'provider_rejection_reason',
        'provider_last_synced_at',
        'submitted_to_provider_at',
        'accepted_by_provider_at',
        'rejected_by_provider_at',
        'provider_payload_json',
    ];

    protected $hidden = [
        'storage_path',
        'provider_payload_json',
    ];

    protected function casts(): array
    {
        return [
            'storage_path' => 'encrypted',
            'uploaded_at' => 'datetime',
            'submitted_at' => 'datetime',
            'verified_at' => 'datetime',
            'rejected_at' => 'datetime',
            'provider_last_synced_at' => 'datetime',
            'submitted_to_provider_at' => 'datetime',
            'accepted_by_provider_at' => 'datetime',
            'rejected_by_provider_at' => 'datetime',
            'provider_payload_json' => 'array',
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
