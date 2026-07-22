<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StorePaymentMethodSetting;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class StorePaymentMethodSettingService
{
    public function __construct(
        private readonly XenditOwnedPaymentMethodCatalogService $catalogService,
    ) {
    }

    /**
     * @return Collection<int, StorePaymentMethodSetting>
     */
    public function ensureForStore(Store $store): Collection
    {
        foreach ($this->catalogService->catalog() as $method) {
            StorePaymentMethodSetting::query()->firstOrCreate(
                [
                    'store_id' => $store->id,
                    'method_code' => $method['code'],
                ],
                [
                    'is_enabled' => true,
                ],
            );
        }

        return $this->catalog($store);
    }

    /**
     * @return Collection<int, StorePaymentMethodSetting>
     */
    public function catalog(Store $store): Collection
    {
        $settings = StorePaymentMethodSetting::query()
            ->where('store_id', $store->id)
            ->whereIn('method_code', $this->catalogService->methodCodes())
            ->get()
            ->keyBy('method_code');

        return collect($this->catalogService->methodCodes())
            ->map(fn (string $code): ?StorePaymentMethodSetting => $settings->get($code))
            ->filter()
            ->values();
    }

    /**
     * @param  array<int, string>  $codes
     * @return Collection<int, StorePaymentMethodSetting>
     */
    public function updateEnabledMethodCodes(Store $store, array $codes): Collection
    {
        $normalizedCodes = $this->normalizeCodes($codes);

        if ($normalizedCodes === []) {
            throw ValidationException::withMessages([
                'enabled_method_codes' => 'Select at least one payment method.',
            ]);
        }

        $allowedCodes = $this->catalogService->methodCodes();
        $invalidCodes = array_values(array_diff($normalizedCodes, $allowedCodes));

        if ($invalidCodes !== []) {
            throw ValidationException::withMessages([
                'enabled_method_codes' => 'One or more selected payment methods are not supported.',
            ]);
        }

        $this->ensureForStore($store);

        foreach ($this->catalogService->methodCodes() as $code) {
            StorePaymentMethodSetting::query()
                ->where('store_id', $store->id)
                ->where('method_code', $code)
                ->update([
                    'is_enabled' => in_array($code, $normalizedCodes, true),
                ]);
        }

        return $this->catalog($store);
    }

    /**
     * @return list<string>
     */
    public function enabledMethodCodes(Store $store): array
    {
        return $this->catalog($store)
            ->where('is_enabled', true)
            ->pluck('method_code')
            ->values()
            ->all();
    }

    /**
     * @return list<string>
     */
    public function enabledMethodCodesWithDefaults(Store $store): array
    {
        $settings = $this->catalog($store)->keyBy('method_code');

        return collect($this->catalogService->methodCodes())
            ->filter(function (string $code) use ($settings): bool {
                $setting = $settings->get($code);

                return $setting === null || (bool) $setting->is_enabled;
            })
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
     *             is_enabled: bool
     *         }>
     *     }>,
     *     enabled_summary: string,
     *     disabled_summary: string
     * }
     */
    public function truth(Store $store): array
    {
        $groups = $this->groupedMethods($store);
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
            'headline' => 'Choose which exact payment methods customers can use for this store',
            'body' => 'These exact Xendit methods are enabled per store and shown in Shopindy checkout.',
            'groups' => $groups,
            'enabled_summary' => $enabledLabels !== []
                ? implode(', ', $enabledLabels)
                : 'No methods enabled yet',
            'disabled_summary' => $disabledLabels !== []
                ? implode(', ', $disabledLabels)
                : 'No methods disabled',
        ];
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
     *         is_enabled: bool
     *     }>
     * }>
     */
    public function groupedMethods(Store $store): array
    {
        $settings = $this->catalog($store)->keyBy('method_code');

        return collect($this->catalogService->catalog())
            ->groupBy('family')
            ->map(function ($methods, string $family) use ($settings): array {
                return [
                    'family' => $family,
                    'methods' => $methods
                        ->map(function (array $method) use ($settings): array {
                            $setting = $settings->get($method['code']);

                            return [
                                'code' => $method['code'],
                                'label' => $method['label'],
                                'family' => $method['family'],
                                'runtime_class' => $method['runtime_class'],
                                'runtime_label' => $this->runtimeClassLabel($method['runtime_class']),
                                'session_supported' => (bool) $method['session_supported'],
                                'payment_request_supported' => (bool) $method['payment_request_supported'],
                                'is_enabled' => (bool) data_get($setting, 'is_enabled', true),
                            ];
                        })
                        ->values()
                        ->all(),
                ];
            })
            ->values()
            ->all();
    }

    public function runtimeClassLabel(string $runtimeClass): string
    {
        return match ($runtimeClass) {
            'local_render' => 'Shopindy-rendered instructions',
            'redirect' => 'Xendit handoff',
            default => 'Unknown runtime',
        };
    }

    /**
     * @param  array<int, string>  $codes
     * @return list<string>
     */
    private function normalizeCodes(array $codes): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $code): string => is_string($code) ? trim($code) : '',
            $codes,
        ))));
    }
}
