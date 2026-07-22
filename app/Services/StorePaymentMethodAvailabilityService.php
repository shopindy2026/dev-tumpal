<?php

namespace App\Services;

use App\Models\Store;

class StorePaymentMethodAvailabilityService
{
    public function __construct(
        private readonly StorePaymentMethodSettingService $storePaymentMethodSettingService,
        private readonly SubscriptionPlanPaymentMethodRateService $subscriptionPlanPaymentMethodRateService,
        private readonly XenditSplitRuleRegistryService $xenditSplitRuleRegistryService,
        private readonly XenditOwnedPaymentMethodCatalogService $catalogService,
    ) {
    }

    /**
     * @return list<array{
     *     code: string,
     *     label: string,
     *     family: string,
     *     runtime_class: string,
     *     runtime_label: string,
     *     session_supported: bool,
     *     payment_request_supported: bool,
     *     is_enabled: bool,
     *     is_ready: bool,
     *     is_checkout_available: bool
     * }>
     */
    public function methods(Store $store): array
    {
        $settings = $this->storePaymentMethodSettingService->catalog($store)->keyBy('method_code');
        $methods = [];

        foreach ($this->catalogService->catalog() as $method) {
            $setting = $settings->get($method['code']);
            $isEnabled = $setting === null || (bool) $setting->is_enabled;
            $commissionPercent = $this->commissionPercentForStoreAndMethod($store, $method['code']);
            $isReady = $commissionPercent !== null
                && $this->xenditSplitRuleRegistryService->readyRule(
                    $method['code'],
                    $commissionPercent,
                ) !== null;

            $methods[] = [
                'code' => $method['code'],
                'label' => $method['label'],
                'family' => $method['family'],
                'runtime_class' => $method['runtime_class'],
                'runtime_label' => $this->storePaymentMethodSettingService->runtimeClassLabel($method['runtime_class']),
                'session_supported' => (bool) $method['session_supported'],
                'payment_request_supported' => (bool) $method['payment_request_supported'],
                'is_enabled' => $isEnabled,
                'is_ready' => $isReady,
                'is_checkout_available' => $isEnabled && $isReady,
            ];
        }

        return $methods;
    }

    /**
     * @return list<array{
     *     family: string,
     *     methods: list<array{
     *         code: string,
     *         label: string,
     *         family: string,
     *         runtime_class: string,
     *         runtime_label: string,
     *         session_supported: bool,
     *         payment_request_supported: bool,
     *         is_enabled: bool,
     *         is_ready: bool,
     *         is_checkout_available: bool
     *     }>
     * }>
     */
    public function groupedForMerchantSettings(Store $store): array
    {
        return collect($this->methods($store))
            ->filter(fn (array $method): bool => (bool) ($method['is_ready'] ?? false))
            ->groupBy('family')
            ->map(fn ($methods, string $family): array => [
                'family' => $family,
                'methods' => $methods->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{
     *     family: string,
     *     methods: list<array{
     *         code: string,
     *         label: string,
     *         family: string,
     *         runtime_class: string,
     *         runtime_label: string,
     *         session_supported: bool,
     *         payment_request_supported: bool,
     *         is_enabled: bool,
     *         is_ready: bool,
     *         is_checkout_available: bool
     *     }>
     * }>
     */
    public function groupedForCheckout(Store $store): array
    {
        return collect($this->groupedForMerchantSettings($store))
            ->map(function (array $group): ?array {
                $methods = collect($group['methods'] ?? [])
                    ->filter(fn (array $method): bool => (bool) ($method['is_checkout_available'] ?? false))
                    ->values()
                    ->all();

                if ($methods === []) {
                    return null;
                }

                return [
                    'family' => $group['family'],
                    'methods' => $methods,
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function configurableMethodCodes(Store $store): array
    {
        return collect($this->groupedForMerchantSettings($store))
            ->flatMap(fn (array $group): array => array_values(array_map(
                static fn (array $method): string => (string) $method['code'],
                $group['methods'],
            )))
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function checkoutAvailableMethodCodes(Store $store): array
    {
        return collect($this->groupedForCheckout($store))
            ->flatMap(fn (array $group): array => array_values(array_map(
                static fn (array $method): string => (string) $method['code'],
                $group['methods'],
            )))
            ->values()
            ->all();
    }

    /**
     * @return array{
     *     headline: string,
     *     body: string,
     *     groups: list<array{
     *         family: string,
     *         methods: list<array{
     *             code: string,
     *             label: string,
     *             family: string,
     *             runtime_class: string,
     *             runtime_label: string,
     *             session_supported: bool,
     *             payment_request_supported: bool,
     *             is_enabled: bool,
     *             is_ready: bool,
     *             is_checkout_available: bool
     *         }>
     *     }>,
     *     enabled_summary: string,
     *     disabled_summary: string,
     *     has_available_methods: bool,
     *     empty_state: array{title: string, body: string},
     *     selection_helper: string
     * }
     */
    public function truth(Store $store): array
    {
        $groups = $this->groupedForMerchantSettings($store);
        $enabledLabels = [];
        $disabledLabels = [];

        foreach ($groups as $group) {
            foreach ($group['methods'] as $method) {
                if ($method['is_enabled']) {
                    $enabledLabels[] = $method['label'];
                    continue;
                }

                $disabledLabels[] = $method['label'];
            }
        }

        return [
            'headline' => 'Choose which payment methods customers can use for this store',
            'body' => 'Only payment methods that are fully ready for checkout appear below.',
            'groups' => $groups,
            'enabled_summary' => $enabledLabels !== []
                ? implode(', ', $enabledLabels)
                : 'No available methods enabled yet',
            'disabled_summary' => $disabledLabels !== []
                ? implode(', ', $disabledLabels)
                : 'No available methods disabled',
            'has_available_methods' => $groups !== [],
            'empty_state' => [
                'title' => 'No payment methods are currently available',
                'body' => 'This store cannot show payment methods yet because checkout availability is still being prepared.',
            ],
            'selection_helper' => 'At least one available payment method must remain enabled for this store.',
        ];
    }

    private function commissionPercentForStoreAndMethod(Store $store, string $methodCode): ?string
    {
        try {
            return $this->subscriptionPlanPaymentMethodRateService->commissionPercentForStoreAndMethod($store, $methodCode);
        } catch (\RuntimeException) {
            return null;
        }
    }
}
