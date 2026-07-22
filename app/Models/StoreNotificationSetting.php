<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreNotificationSetting extends Model
{
    use HasFactory;

    protected $appends = [
        'merchant_domain_lifecycle_email_enabled',
        'merchant_domain_dns_email_enabled',
    ];

    protected $fillable = [
        'store_id',
        'customer_whatsapp_enabled',
        'customer_email_enabled',
        'merchant_whatsapp_enabled',
        'merchant_email_enabled',
        'default_language',
        'sender_display_name',
        'reply_to_email',
    ];

    protected function casts(): array
    {
        return [
            'customer_whatsapp_enabled' => 'boolean',
            'customer_email_enabled' => 'boolean',
            'merchant_whatsapp_enabled' => 'boolean',
            'merchant_email_enabled' => 'boolean',
            'default_language' => 'string',
            'sender_display_name' => 'string',
            'reply_to_email' => 'string',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    protected function merchantDomainLifecycleEmailEnabled(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => (bool) $this->merchant_email_enabled,
        );
    }

    protected function merchantDomainDnsEmailEnabled(): Attribute
    {
        return Attribute::make(
            get: fn (): bool => (bool) $this->merchant_email_enabled,
        );
    }
}
