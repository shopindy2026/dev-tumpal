<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreWalletPolicy extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'release_mode',
        'release_delay_days',
        'payout_mode',
        'risk_level',
        'requires_manual_review_on_stale_paid_attempt',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'requires_manual_review_on_stale_paid_attempt' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
