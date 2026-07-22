<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorePaymentFeeProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'provider_code',
        'platform_fee_mode',
        'percentage_fee_bps',
        'fixed_fee',
        'minimum_fee',
        'maximum_fee',
        'absorbs_provider_fee',
        'currency',
        'version',
        'effective_from',
    ];

    protected function casts(): array
    {
        return [
            'absorbs_provider_fee' => 'boolean',
            'effective_from' => 'datetime',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
