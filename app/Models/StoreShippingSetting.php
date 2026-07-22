<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreShippingSetting extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'store_id',
        'domestic_shipping_enabled',
        'origin_contact_name',
        'origin_phone',
        'origin_address_line_1',
        'origin_address_line_2',
        'origin_postal_code',
        'origin_province_id',
        'origin_province_name',
        'origin_city_id',
        'origin_city_name',
        'origin_district_id',
        'origin_district_name',
        'origin_subdistrict_id',
        'origin_subdistrict_name',
        'weight_unit',
        'dimensions_enabled',
        'default_package_length',
        'default_package_width',
        'default_package_height',
        'is_ready',
        'last_readiness_check_at',
        'last_readiness_error',
        'last_rate_tested_at',
        'last_rate_test_succeeded_at',
        'last_rate_test_error',
        'last_rate_test_destination_json',
        'last_rate_test_response_json',
        'delivery_provider_code',
        'origin_email',
        'delivery_origin_destination_id',
        'delivery_origin_label',
        'delivery_origin_latitude',
        'delivery_origin_longitude',
        'delivery_origin_payload_json',
        'enterprise_delivery_enabled',
        'enterprise_certified_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'domestic_shipping_enabled' => 'boolean',
            'dimensions_enabled' => 'boolean',
            'is_ready' => 'boolean',
            'last_readiness_check_at' => 'datetime',
            'last_rate_tested_at' => 'datetime',
            'last_rate_test_succeeded_at' => 'datetime',
            'last_rate_test_destination_json' => 'array',
            'last_rate_test_response_json' => 'array',
            'delivery_origin_payload_json' => 'array',
            'enterprise_delivery_enabled' => 'boolean',
            'enterprise_certified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
