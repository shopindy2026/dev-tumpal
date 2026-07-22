<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Validation\ValidationException;

class StorePaymentMethodSettingsSaveService
{
    public function __construct(
        private readonly StorePaymentMethodAvailabilityService $storePaymentMethodAvailabilityService,
        private readonly StorePaymentMethodSettingService $storePaymentMethodSettingService,
    ) {}

    /**
     * @param  array<int, mixed>  $enabledMethodCodes
     *
     * @throws ValidationException
     */
    public function save(Store $store, array $enabledMethodCodes): void
    {
        $availableCodes = $this->storePaymentMethodAvailabilityService->configurableMethodCodes($store);
        $selectedCodes = array_values(array_unique(array_filter(array_map(
            static fn (mixed $code): string => is_string($code) ? trim($code) : '',
            $enabledMethodCodes,
        ))));

        if ($availableCodes === []) {
            throw ValidationException::withMessages([
                'enabled_method_codes' => 'No payment methods are currently available for this store.',
            ]);
        }

        $invalidCodes = array_values(array_diff($selectedCodes, $availableCodes));

        if ($invalidCodes !== []) {
            throw ValidationException::withMessages([
                'enabled_method_codes' => 'One or more selected payment methods are not available for this store.',
            ]);
        }

        if ($selectedCodes === []) {
            throw ValidationException::withMessages([
                'enabled_method_codes' => 'Select at least one available payment method.',
            ]);
        }

        $preservedHiddenEnabledCodes = array_values(array_diff(
            $this->storePaymentMethodSettingService->enabledMethodCodesWithDefaults($store),
            $availableCodes,
        ));

        $this->storePaymentMethodSettingService->updateEnabledMethodCodes(
            $store,
            array_values(array_unique(array_merge($selectedCodes, $preservedHiddenEnabledCodes))),
        );
    }
}
