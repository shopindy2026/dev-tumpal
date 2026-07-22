<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ShipmentLabelDocument extends Model
{
    protected $fillable = [
        'store_id', 'shipping_pickup_request_id', 'provider_code', 'provider_environment', 'page_format',
        'status', 'storage_disk', 'storage_path', 'content_sha256', 'provider_path',
        'provider_order_numbers_json', 'generated_at', 'failure_reason', 'provider_response_json',
    ];

    protected function casts(): array
    {
        return ['provider_order_numbers_json' => 'array', 'provider_response_json' => 'array', 'generated_at' => 'datetime'];
    }

    /** @return BelongsToMany<OrderShipment, $this> */
    public function shipments(): BelongsToMany
    {
        return $this->belongsToMany(OrderShipment::class, 'shipment_label_document_items');
    }
}
