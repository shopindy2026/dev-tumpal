<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OrderShipment extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'status',
        'courier_name',
        'tracking_number',
        'tracking_url',
        'notes',
        'packed_at',
        'shipped_at',
        'provider_code',
        'provider_environment',
        'provider_order_id',
        'provider_order_number',
        'booking_status',
        'pickup_status',
        'delivery_status',
        'tracking_source',
        'awb_number',
        'provider_live_tracking_url',
        'provider_booking_id',
        'provider_shipping_cost_amount',
        'provider_shipping_cashback_amount',
        'provider_service_fee_amount',
        'provider_additional_cost_amount',
        'provider_insurance_amount',
        'booking_requested_at',
        'booked_at',
        'pickup_requested_at',
        'pickup_scheduled_at',
        'picked_up_at',
        'delivered_at',
        'canceled_at',
        'last_provider_sync_at',
        'last_provider_error',
        'provider_payload_json',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'packed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'booking_requested_at' => 'datetime',
            'booked_at' => 'datetime',
            'pickup_requested_at' => 'datetime',
            'pickup_scheduled_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'delivered_at' => 'datetime',
            'canceled_at' => 'datetime',
            'last_provider_sync_at' => 'datetime',
            'provider_payload_json' => 'array',
        ];
    }

    public function statusLabel(): string
    {
        return match ((string) $this->status) {
            'packed' => 'Packed',
            'shipped' => 'Shipped',
            default => 'Unfulfilled',
        };
    }

    public function statusColor(): string
    {
        return match ((string) $this->status) {
            'shipped' => 'success',
            'packed' => 'warning',
            default => 'gray',
        };
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<ShipmentTrackingEvent, $this> */
    public function trackingEvents(): HasMany
    {
        return $this->hasMany(ShipmentTrackingEvent::class)->orderBy('occurred_at');
    }

    /** @return HasMany<ShipmentProviderAttempt, $this> */
    public function providerAttempts(): HasMany
    {
        return $this->hasMany(ShipmentProviderAttempt::class);
    }

    /** @return HasMany<ShippingPickupRequestItem, $this> */
    public function pickupRequestItems(): HasMany
    {
        return $this->hasMany(ShippingPickupRequestItem::class);
    }

    /** @return BelongsToMany<ShipmentLabelDocument, $this> */
    public function labelDocuments(): BelongsToMany
    {
        return $this->belongsToMany(ShipmentLabelDocument::class, 'shipment_label_document_items')->latest('shipment_label_documents.id');
    }

    public function isManagedDelivery(): bool
    {
        return $this->provider_code === 'rajaongkir_delivery';
    }

    public function hasProviderAwb(): bool
    {
        return filled($this->awb_number) && $this->tracking_source === 'provider';
    }
}
