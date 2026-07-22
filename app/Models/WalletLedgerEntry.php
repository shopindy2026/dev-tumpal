<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WalletLedgerEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'merchant_wallet_id',
        'entry_number',
        'type',
        'direction',
        'from_bucket',
        'to_bucket',
        'amount',
        'reference_type',
        'reference_id',
        'provider_reference_id',
        'notes',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'metadata_json' => 'array',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function merchantWallet(): BelongsTo
    {
        return $this->belongsTo(MerchantWallet::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
