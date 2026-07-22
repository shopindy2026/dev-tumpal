<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayoutChannel extends Model
{
    protected $fillable = [
        'provider_code',
        'channel_code',
        'channel_name',
        'channel_category',
        'currency',
        'minimum_amount',
        'maximum_amount',
        'minimum_increment',
        'is_enabled',
        'raw_payload_json',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'minimum_amount' => 'integer',
            'maximum_amount' => 'integer',
            'minimum_increment' => 'integer',
            'is_enabled' => 'boolean',
            'raw_payload_json' => 'array',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<PayoutChannel>  $query
     * @return Builder<PayoutChannel>
     */
    public function scopeEnabledBanks(Builder $query, string $providerCode, string $currency = 'IDR'): Builder
    {
        return $query
            ->where('provider_code', $providerCode)
            ->where('channel_category', 'BANK')
            ->where('currency', $currency)
            ->where('is_enabled', true)
            ->orderBy('channel_name');
    }

    public function payoutBankAccounts(): HasMany
    {
        return $this->hasMany(PayoutBankAccount::class);
    }

    public function merchantDisplayName(): string
    {
        $channelName = trim((string) $this->channel_name);

        return $channelName !== '' ? $channelName : strtoupper((string) $this->channel_code);
    }
}
