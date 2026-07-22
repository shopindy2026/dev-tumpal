<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderShippingLine extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'provider_code',
        'courier_code',
        'courier_name',
        'service_code',
        'service_name',
        'service_description',
        'shipping_type',
        'etd_min_days',
        'etd_max_days',
        'etd_text',
        'cost_amount',
        'currency',
        'origin_snapshot_json',
        'destination_snapshot_json',
        'rate_payload_json',
        'quote_key',
        'rate_key',
        'provider_environment',
        'provider_destination_id',
        'service_category',
        'shipping_cost_gross_amount',
        'shipping_cashback_amount',
        'shipping_cost_net_amount',
        'service_fee_amount',
        'additional_cost_amount',
        'insurance_amount',
        'provider_rate_snapshot_json',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'origin_snapshot_json' => 'array',
            'destination_snapshot_json' => 'array',
            'rate_payload_json' => 'array',
            'provider_rate_snapshot_json' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function hasPreviewPlaceholder(): bool
    {
        $values = [
            $this->courier_code,
            $this->courier_name,
            $this->service_code,
            $this->service_name,
            $this->service_description,
        ];

        foreach ($values as $value) {
            if (str_contains(strtolower(trim((string) $value)), 'preview')) {
                return true;
            }
        }

        return false;
    }

    public function displayServiceSummary(): ?string
    {
        if ($this->hasPreviewPlaceholder()) {
            return null;
        }

        $parts = array_filter([
            $this->courier_name ?: ($this->courier_code ? strtoupper((string) $this->courier_code) : null),
            $this->service_name ?: $this->service_code,
        ], static fn (mixed $value): bool => filled($value));

        return $parts === [] ? null : implode(' ', $parts);
    }

    public function displayServiceDescription(): ?string
    {
        if ($this->hasPreviewPlaceholder()) {
            return null;
        }

        return filled($this->service_description) ? (string) $this->service_description : null;
    }
}
