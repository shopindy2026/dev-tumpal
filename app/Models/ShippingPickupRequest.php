<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShippingPickupRequest extends Model
{
    protected $fillable = [
        'store_id', 'provider_code', 'provider_environment', 'status', 'pickup_date', 'pickup_time',
        'pickup_timezone', 'pickup_vehicle', 'origin_snapshot_json', 'requested_by_user_id',
        'requested_at', 'completed_at', 'failure_reason', 'provider_request_json', 'provider_response_json',
    ];

    protected function casts(): array
    {
        return [
            'pickup_date' => 'date', 'origin_snapshot_json' => 'array', 'provider_request_json' => 'array',
            'provider_response_json' => 'array', 'requested_at' => 'datetime', 'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Store, $this> */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /** @return HasMany<ShippingPickupRequestItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ShippingPickupRequestItem::class);
    }
}
