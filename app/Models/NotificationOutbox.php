<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationOutbox extends Model
{
    use HasFactory;

    protected $table = 'notification_outbox';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const AUDIENCE_CUSTOMER = 'customer';

    public const AUDIENCE_MERCHANT = 'merchant';

    public const AUDIENCE_BILLING = 'billing';

    public const EVENT_ORDER_CREATED = 'order_created';

    public const EVENT_ORDER_PAID = 'order_paid';

    public const EVENT_ORDER_SHIPPED = 'order_shipped';

    public const EVENT_ORDER_EXPIRED = 'order_expired';

    public const EVENT_MERCHANT_ORDER_CREATED = 'merchant_order_created';

    public const EVENT_MERCHANT_ORDER_PAID = 'merchant_order_paid';

    public const EVENT_BILLING_INVOICE_CREATED = 'billing_invoice_created';

    public const EVENT_BILLING_INVOICE_REMINDER = 'billing_invoice_reminder';

    public const EVENT_DOMAIN_PENDING_REVIEW = 'domain_pending_review';

    public const EVENT_DOMAIN_EXPIRING_SOON = 'domain_expiring_soon';

    public const EVENT_DOMAIN_RENEWAL_FAILED = 'domain_renewal_failed';

    public const EVENT_DOMAIN_DNS_DRIFT_DETECTED = 'domain_dns_drift_detected';

    public const EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED = 'domain_identity_fallback_restored';

    protected $fillable = [
        'store_id',
        'event_key',
        'audience',
        'channel',
        'language',
        'recipient',
        'subject',
        'body',
        'provider_message_id',
        'sender_scope',
        'sender_name',
        'sender_email',
        'reply_to_email',
        'provider',
        'target_type',
        'target_id',
        'dedupe_key',
        'payload_json',
        'status',
        'queued_at',
        'processing_started_at',
        'attempt_count',
        'sent_at',
        'failed_at',
        'cancelled_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'payload_json' => 'array',
            'queued_at' => 'datetime',
            'processing_started_at' => 'datetime',
            'attempt_count' => 'integer',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
