<?php

namespace App\Services;

use App\Models\PayoutChannel;

class SyncXenditPayoutChannelsService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
    ) {}

    public function sync(string $currency = 'IDR'): int
    {
        $response = $this->xenditApiClient->get('/payouts_channels', null, [
            'currency' => $currency,
            'channel_category' => 'BANK',
        ]);
        $payload = $this->xenditApiClient->ensureSuccessful($response, 'payout channel sync');
        $syncedCodes = [];

        foreach ($payload as $channel) {
            if (! is_array($channel) || ! $this->isSupportedBankChannel($channel, $currency)) {
                continue;
            }

            $channelCode = strtoupper((string) ($channel['channel_code'] ?? ''));
            $syncedCodes[] = $channelCode;

            PayoutChannel::query()->updateOrCreate(
                [
                    'provider_code' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
                    'channel_code' => $channelCode,
                ],
                [
                    'channel_name' => (string) ($channel['channel_name'] ?? $channelCode),
                    'channel_category' => (string) ($channel['channel_category'] ?? 'BANK'),
                    'currency' => (string) ($channel['currency'] ?? $currency),
                    'minimum_amount' => $this->nullableInteger(data_get($channel, 'amount_limits.minimum')),
                    'maximum_amount' => $this->nullableInteger(data_get($channel, 'amount_limits.maximum')),
                    'minimum_increment' => $this->nullableInteger(data_get($channel, 'amount_limits.minimum_increment')),
                    'is_enabled' => true,
                    'raw_payload_json' => $channel,
                    'last_synced_at' => now(),
                ],
            );
        }

        if ($syncedCodes !== []) {
            PayoutChannel::query()
                ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
                ->where('channel_category', 'BANK')
                ->where('currency', $currency)
                ->whereNotIn('channel_code', array_unique($syncedCodes))
                ->update(['is_enabled' => false]);
        }

        return count(array_unique($syncedCodes));
    }

    /**
     * @param  array<string, mixed>  $channel
     */
    private function isSupportedBankChannel(array $channel, string $currency): bool
    {
        return strtoupper((string) ($channel['channel_category'] ?? '')) === 'BANK'
            && strtoupper((string) ($channel['currency'] ?? '')) === strtoupper($currency)
            && str_starts_with(strtoupper((string) ($channel['channel_code'] ?? '')), 'ID_');
    }

    private function nullableInteger(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
