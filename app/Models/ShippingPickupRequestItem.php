<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShippingPickupRequestItem extends Model
{
    protected $fillable = ['shipping_pickup_request_id', 'order_shipment_id', 'status', 'provider_order_number', 'awb_number', 'failure_reason'];

    public function pickupRequest(): BelongsTo
    {
        return $this->belongsTo(ShippingPickupRequest::class, 'shipping_pickup_request_id');
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(OrderShipment::class, 'order_shipment_id');
    }
}
