<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShipmentProviderAttempt extends Model
{
    protected $fillable = [
        'store_id', 'order_shipment_id', 'shipping_pickup_request_id', 'operation', 'attempt_key',
        'status', 'request_json', 'response_json', 'http_status', 'provider_error_code',
        'failure_reason', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return ['request_json' => 'array', 'response_json' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<OrderShipment, $this> */
    public function shipment(): BelongsTo
    {
        return $this->belongsTo(OrderShipment::class, 'order_shipment_id');
    }
}
