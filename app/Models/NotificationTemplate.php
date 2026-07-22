<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationTemplate extends Model
{
    use HasFactory;

    public const SCOPE_PLATFORM_DEFAULT = 'platform_default';
    public const SCOPE_STORE_OVERRIDE = 'store_override';

    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const LANGUAGE_ID = 'id';
    public const LANGUAGE_EN = 'en';

    public const AUDIENCE_CUSTOMER = 'customer';
    public const AUDIENCE_MERCHANT = 'merchant';
    public const AUDIENCE_BILLING = 'billing';

    protected $fillable = [
        'store_id',
        'scope',
        'template_key',
        'event_key',
        'audience',
        'channel',
        'language',
        'subject',
        'body',
        'is_active',
        'draft_subject',
        'draft_body',
        'draft_is_active',
        'published_at',
        'draft_saved_at',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'draft_is_active' => 'boolean',
            'published_at' => 'datetime',
            'draft_saved_at' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function isPublishedOverride(): bool
    {
        return $this->scope === self::SCOPE_STORE_OVERRIDE
            && $this->published_at !== null
            && filled($this->body)
            && $this->is_active !== null;
    }
}
