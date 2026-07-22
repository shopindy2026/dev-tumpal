<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentTrackingEvent extends Model
{
    protected $fillable = [
        'store_id', 'order_shipment_id', 'provider_code', 'provider_event_key', 'provider_status_code',
        'provider_status', 'normalized_status', 'description', 'occurred_at', 'payload_json',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'payload_json' => 'array'];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(OrderShipment::class, 'order_shipment_id');
    }
}
