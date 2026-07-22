<?php

namespace App\Services;

use App\Models\XenditSplitRule;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SyncXenditSplitRuleRegistryService
{
    public function __construct(
        private readonly XenditSplitRuleRegistryService $registryService,
        private readonly XenditCreateSplitRuleService $createSplitRuleService,
    ) {
    }

    public function ensureReady(
        string $methodCode,
        string $commissionPercent,
        string $currency = XenditSplitRuleRegistryService::DEFAULT_CURRENCY,
        string $destinationMode = XenditSplitRule::DESTINATION_MODE_PLATFORM,
    ): XenditSplitRule {
        $normalizedMethodCode = $this->registryService->configuredMethodCode($methodCode);
        $normalizedCommissionPercent = number_format((float) $commissionPercent, 2, '.', '');
        $normalizedCurrency = $this->normalizedCurrency($currency);
        $normalizedDestinationMode = $this->normalizedDestinationMode($destinationMode);
        $environmentKey = $this->registryService->environmentKey();
        $lockKey = 'xendit-split-rule-sync:'.$this->registryService->registryKey(
            $normalizedMethodCode,
            $normalizedCommissionPercent,
            $normalizedCurrency,
            $normalizedDestinationMode,
        );
        $attributes = [
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => $environmentKey,
            'method_code' => $normalizedMethodCode,
            'commission_percent' => $normalizedCommissionPercent,
            'currency' => $normalizedCurrency,
            'destination_mode' => $normalizedDestinationMode,
        ];

        /** @var XenditSplitRule $row */
        $row = Cache::lock($lockKey, 10)->block(5, function () use (
            $attributes,
            $methodCode,
            $commissionPercent,
            $currency,
            $destinationMode,
            $normalizedMethodCode,
            $normalizedCommissionPercent,
            $normalizedCurrency,
            $normalizedDestinationMode,
        ): XenditSplitRule {
            $row = $this->registryService->lookup($methodCode, $commissionPercent, $currency, $destinationMode)
                ?? $this->createPendingRow($attributes);

            if ($row->sync_status === XenditSplitRule::STATUS_READY && filled($row->provider_split_rule_id)) {
                return $row;
            }

            try {
                $providerRule = $this->createSplitRuleService->create(
                    $normalizedMethodCode,
                    $normalizedCommissionPercent,
                    $normalizedCurrency,
                    $normalizedDestinationMode,
                );

                $row->forceFill([
                    'provider_split_rule_id' => $providerRule['provider_split_rule_id'],
                    'sync_status' => XenditSplitRule::STATUS_READY,
                    'last_synced_at' => now(),
                    'last_error_message' => null,
                ])->save();
            } catch (Throwable $throwable) {
                $row->forceFill([
                    'sync_status' => XenditSplitRule::STATUS_SYNC_FAILED,
                    'last_error_message' => $throwable->getMessage(),
                ])->save();
            }

            return $row->fresh();
        });

        return $row;
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function createPendingRow(array $attributes): XenditSplitRule
    {
        $now = now();

        XenditSplitRule::query()->insertOrIgnore([array_merge($attributes, [
            'provider_split_rule_id' => null,
            'sync_status' => XenditSplitRule::STATUS_PENDING_SYNC,
            'last_synced_at' => null,
            'last_error_message' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ])]);

        return XenditSplitRule::query()
            ->where($attributes)
            ->firstOrFail();
    }

    private function normalizedCurrency(string $currency): string
    {
        $normalized = strtoupper(trim($currency));

        return $normalized !== '' ? $normalized : XenditSplitRuleRegistryService::DEFAULT_CURRENCY;
    }

    private function normalizedDestinationMode(string $destinationMode): string
    {
        $normalized = trim($destinationMode);

        return $normalized !== '' ? $normalized : XenditSplitRule::DESTINATION_MODE_PLATFORM;
    }
}
