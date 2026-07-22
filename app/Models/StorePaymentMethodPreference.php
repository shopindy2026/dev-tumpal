<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StorePaymentMethodPreference extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'prefers_virtual_accounts',
        'prefers_direct_debit',
        'prefers_e_wallets',
        'prefers_qr_codes',
    ];

    protected function casts(): array
    {
        return [
            'prefers_virtual_accounts' => 'boolean',
            'prefers_direct_debit' => 'boolean',
            'prefers_e_wallets' => 'boolean',
            'prefers_qr_codes' => 'boolean',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
