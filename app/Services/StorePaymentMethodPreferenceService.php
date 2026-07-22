<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StorePaymentMethodPreference;

class StorePaymentMethodPreferenceService
{
    public function __construct(
        private readonly XenditOwnedPaymentRuntimeConfigService $runtimeConfigService,
    ) {
    }

    public function ensureForStore(Store $store): StorePaymentMethodPreference
    {
        return StorePaymentMethodPreference::query()->firstOrCreate(
            ['store_id' => $store->id],
            $this->defaultAttributes(),
        );
    }

    /**
     * @param  array<string, bool>  $attributes
     */
    public function updateForStore(Store $store, array $attributes): StorePaymentMethodPreference
    {
        $preference = $this->ensureForStore($store);

        $preference->update([
            'prefers_virtual_accounts' => (bool) ($attributes['prefers_virtual_accounts'] ?? true),
            'prefers_direct_debit' => (bool) ($attributes['prefers_direct_debit'] ?? true),
            'prefers_e_wallets' => (bool) ($attributes['prefers_e_wallets'] ?? true),
            'prefers_qr_codes' => (bool) ($attributes['prefers_qr_codes'] ?? true),
        ]);

        return $preference->fresh();
    }

    public function resetForStore(Store $store): StorePaymentMethodPreference
    {
        $preference = $this->ensureForStore($store);
        $preference->update($this->defaultAttributes());

        return $preference->fresh();
    }

    /**
     * @return list<array{key: string, label: string, field: string, preferred: bool, stateLabel: string, helper: string}>
     */
    public function paymentMethods(Store $store): array
    {
        $preference = $this->ensureForStore($store);

        return collect($this->runtimeConfigService->supportedPaymentMethodFamiliesWithPreferenceFields())
            ->map(function (array $family) use ($preference): array {
                $preferred = (bool) data_get($preference, (string) $family['field'], true);

                return [
                    'key' => (string) $family['key'],
                    'label' => (string) $family['label'],
                    'field' => (string) $family['field'],
                    'preferred' => $preferred,
                    'stateLabel' => $preferred ? 'Preferred' : 'Not preferred',
                    'helper' => 'This is your store preference only. Supported methods may still appear in hosted payment pages depending on provider behavior.',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array{key: string, label: string, field: string, preferred: bool, stateLabel: string, helper: string}>  $paymentMethods
     * @return array{supported: string, preferred: string, preferences: list<string>}
     */
    public function paymentMethodSummaries(array $paymentMethods): array
    {
        return [
            'supported' => collect($paymentMethods)
                ->pluck('label')
                ->implode(', '),
            'preferred' => collect($paymentMethods)
                ->where('preferred', true)
                ->pluck('label')
                ->implode(', '),
            'preferences' => collect($paymentMethods)
                ->map(fn (array $method): string => $method['label'].': '.$method['stateLabel'])
                ->values()
                ->all(),
        ];
    }

    /**
     * @return array{headline: string, body: string}
     */
    public function preferenceTruth(): array
    {
        return [
            'headline' => 'Choose which payment families you prefer for your store',
            'body' => 'These are merchant preferences for your store only. Supported methods may still appear in hosted payment pages depending on provider behavior.',
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function defaultAttributes(): array
    {
        return [
            'prefers_virtual_accounts' => true,
            'prefers_direct_debit' => true,
            'prefers_e_wallets' => true,
            'prefers_qr_codes' => true,
        ];
    }
}
