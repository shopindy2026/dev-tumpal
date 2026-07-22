<?php

namespace App\Services;

use App\Models\XenditSplitRule;
use Illuminate\Database\Eloquent\Builder;

class XenditSplitRuleRegistryService
{
    public const DEFAULT_CURRENCY = 'IDR';

    public function __construct(
        private readonly XenditOwnedPaymentMethodCatalogService $methodCatalogService,
    ) {
    }

    public function registryKey(
        string $methodCode,
        string $commissionPercent,
        string $currency = self::DEFAULT_CURRENCY,
        string $destinationMode = XenditSplitRule::DESTINATION_MODE_PLATFORM,
    ): string {
        return implode(':', [
            XenditSplitRule::PROVIDER_NAME_XENDIT,
            $this->environmentKey(),
            $this->configuredMethodCode($methodCode),
            $this->formatCommissionPercent($commissionPercent),
            $this->normalizeCurrency($currency),
            $this->normalizeDestinationMode($destinationMode),
        ]);
    }

    public function lookup(
        string $methodCode,
        string $commissionPercent,
        string $currency = self::DEFAULT_CURRENCY,
        string $destinationMode = XenditSplitRule::DESTINATION_MODE_PLATFORM,
    ): ?XenditSplitRule {
        return $this->queryFor($methodCode, $commissionPercent, $currency, $destinationMode)->first();
    }

    public function readyRule(
        string $methodCode,
        string $commissionPercent,
        string $currency = self::DEFAULT_CURRENCY,
        string $destinationMode = XenditSplitRule::DESTINATION_MODE_PLATFORM,
    ): ?XenditSplitRule {
        return $this->queryFor($methodCode, $commissionPercent, $currency, $destinationMode)
            ->where('sync_status', XenditSplitRule::STATUS_READY)
            ->first();
    }

    public function requireReady(
        string $methodCode,
        string $commissionPercent,
        string $currency = self::DEFAULT_CURRENCY,
        string $destinationMode = XenditSplitRule::DESTINATION_MODE_PLATFORM,
    ): XenditSplitRule {
        $rule = $this->readyRule($methodCode, $commissionPercent, $currency, $destinationMode);

        if (! $rule instanceof XenditSplitRule || ! filled($rule->provider_split_rule_id)) {
            throw new \RuntimeException(sprintf(
                'A ready Xendit split rule is required for method [%s] at [%s%%] in [%s].',
                $this->configuredMethodCode($methodCode),
                $this->formatCommissionPercent($commissionPercent),
                $this->normalizeCurrency($currency),
            ));
        }

        return $rule;
    }

    private function queryFor(
        string $methodCode,
        string $commissionPercent,
        string $currency,
        string $destinationMode,
    ): Builder {
        return XenditSplitRule::query()
            ->where('provider_name', XenditSplitRule::PROVIDER_NAME_XENDIT)
            ->where('environment_key', $this->environmentKey())
            ->where('method_code', $this->configuredMethodCode($methodCode))
            ->where('commission_percent', $this->formatCommissionPercent($commissionPercent))
            ->where('currency', $this->normalizeCurrency($currency))
            ->where('destination_mode', $this->normalizeDestinationMode($destinationMode));
    }

    public function environmentKey(): string
    {
        $configuredKey = trim((string) config('services.xendit.provider_environment_key', ''));

        if ($configuredKey !== '') {
            return $configuredKey;
        }

        $baseUrl = trim((string) config('services.xendit.base_url', ''));
        $secretKey = trim((string) config('services.xendit.secret_key', ''));

        return 'cfg-'.substr(hash('sha256', $baseUrl.'|'.$secretKey), 0, 16);
    }

    public function configuredMethodCode(string $methodCode): string
    {
        return $this->methodCatalogService->assertMethodCodeConfigured($methodCode);
    }

    private function formatCommissionPercent(string|int|float $commissionPercent): string
    {
        return number_format((float) $commissionPercent, 2, '.', '');
    }

    private function normalizeCurrency(string $currency): string
    {
        $normalized = strtoupper(trim($currency));

        return $normalized !== '' ? $normalized : self::DEFAULT_CURRENCY;
    }

    private function normalizeDestinationMode(string $destinationMode): string
    {
        $normalized = trim($destinationMode);

        return $normalized !== '' ? $normalized : XenditSplitRule::DESTINATION_MODE_PLATFORM;
    }
}
