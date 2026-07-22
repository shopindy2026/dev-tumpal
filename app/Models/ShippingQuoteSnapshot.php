<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShippingQuoteSnapshot extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id', 'quote_key', 'provider_code', 'provider_environment', 'cart_fingerprint',
        'origin_payload_json', 'destination_payload_json', 'package_payload_json', 'item_value_amount',
        'currency', 'rates_payload_json', 'provider_request_json', 'provider_response_json',
        'quoted_at', 'expires_at', 'consumed_at',
    ];

    protected function casts(): array
    {
        return [
            'origin_payload_json' => 'array', 'destination_payload_json' => 'array',
            'package_payload_json' => 'array', 'rates_payload_json' => 'array',
            'provider_request_json' => 'array', 'provider_response_json' => 'array',
            'quoted_at' => 'datetime', 'expires_at' => 'datetime', 'consumed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function isUsable(): bool
    {
        return $this->consumed_at === null && $this->expires_at?->isFuture() === true;
    }
}
