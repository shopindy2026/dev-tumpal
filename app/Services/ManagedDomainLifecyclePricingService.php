<?php

namespace App\Services;

use App\Models\ManagedDomain;
use App\Models\ManagedDomainOrder;

class ManagedDomainLifecyclePricingService
{
    public function __construct(
        private readonly ManagedDomainPricingSettingsService $managedDomainPricingSettingsService,
    ) {}

    /**
     * @return array{amount: int, currency: string, source: string}
     */
    public function quote(ManagedDomain $managedDomain, string $orderType = 'renewal'): array
    {
        if (! in_array($orderType, ['renewal', 'restore'], true)) {
            throw new \RuntimeException('Managed domain lifecycle pricing only supports renewal or restore quotes.');
        }

        return [
            'amount' => match ($orderType) {
                'restore' => $this->restoreAmount($managedDomain),
                default => $this->renewalAmount($managedDomain),
            },
            'currency' => $this->currency(),
            'source' => $this->sourceLabel($managedDomain, $orderType),
        ];
    }

    public function renewalAmount(ManagedDomain $managedDomain): int
    {
        $configuredAmount = $this->configuredAmount('renewal', $this->tld($managedDomain));

        if ($configuredAmount !== null) {
            return $configuredAmount;
        }

        $historicalAmount = $this->historicalAmount($managedDomain, 'renewal');

        if ($historicalAmount !== null) {
            return $historicalAmount;
        }

        throw new \RuntimeException(
            'Managed domain renewal pricing is not configured for .'.$this->tld($managedDomain).' and no prior renewal price exists yet.'
        );
    }

    public function restoreAmount(ManagedDomain $managedDomain): int
    {
        $configuredAmount = $this->configuredAmount('restore', $this->tld($managedDomain));

        if ($configuredAmount !== null) {
            return $configuredAmount;
        }

        $historicalAmount = $this->historicalAmount($managedDomain, 'restore');

        if ($historicalAmount !== null) {
            return $historicalAmount;
        }

        return $this->renewalAmount($managedDomain) * $this->restoreMultiplier();
    }

    public function currency(): string
    {
        return $this->managedDomainPricingSettingsService->currency();
    }

    private function restoreMultiplier(): int
    {
        return max(1, $this->managedDomainPricingSettingsService->restoreMultiplier());
    }

    private function tld(ManagedDomain $managedDomain): string
    {
        $segments = explode('.', strtolower($managedDomain->domain_name));

        return (string) end($segments);
    }

    private function configuredAmount(string $orderType, string $tld): ?int
    {
        $configuredAmounts = match ($orderType) {
            'restore' => $this->managedDomainPricingSettingsService->restoreAmounts(),
            default => $this->managedDomainPricingSettingsService->renewalAmounts(),
        };

        $rawAmount = $configuredAmounts[$tld] ?? null;

        if (! is_numeric($rawAmount)) {
            return null;
        }

        $amount = (int) $rawAmount;

        return $amount > 0 ? $amount : null;
    }

    private function historicalAmount(ManagedDomain $managedDomain, string $orderType): ?int
    {
        /** @var ManagedDomainOrder|null $order */
        $order = $managedDomain->orders()
            ->where('order_type', $orderType)
            ->where('amount', '>', 0)
            ->whereNotNull('currency')
            ->latest('id')
            ->first();

        if (! $order instanceof ManagedDomainOrder) {
            return null;
        }

        return max(1, (int) $order->amount);
    }

    private function sourceLabel(ManagedDomain $managedDomain, string $orderType): string
    {
        if ($this->configuredAmount($orderType, $this->tld($managedDomain)) !== null) {
            return 'config';
        }

        if ($this->historicalAmount($managedDomain, $orderType) !== null) {
            return 'historical_'.$orderType;
        }

        return $orderType === 'restore' ? 'renewal_multiplier' : 'unresolved';
    }
}
