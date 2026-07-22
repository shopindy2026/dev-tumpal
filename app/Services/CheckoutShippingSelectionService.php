<?php

namespace App\Services;

use App\Models\Store;
use Illuminate\Validation\ValidationException;

class CheckoutShippingSelectionService
{
    public function __construct(
        private readonly StoreShippingReadinessService $shippingReadinessService,
        private readonly RajaOngkirShippingRateService $shippingRateService,
        private readonly StoreShippingSettingsService $settingsService,
        private readonly EnterpriseShippingQuoteService $enterpriseQuoteService,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, mixed>  $cartSummary
     * @return array{destination: array<string, mixed>, selected_rate: array<string, mixed>, package: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function resolve(Store $store, array $validated, array $cartSummary): array
    {
        $this->shippingReadinessService->assertCartCanBeQuoted($store, $cartSummary);

        $settings = $this->settingsService->ensureForStore($store);

        if ($settings->enterprise_delivery_enabled) {
            return $this->enterpriseQuoteService->resolve(
                $store,
                $cartSummary,
                (string) ($validated['shipping_quote_key'] ?? ''),
                (string) ($validated['shipping_rate_key'] ?? ''),
            );
        }

        $destination = json_decode((string) ($validated['shipping_destination_payload'] ?? ''), true);

        if (! is_array($destination) || (int) ($destination['subdistrict_id'] ?? 0) <= 0) {
            throw ValidationException::withMessages([
                'shipping_destination_payload' => 'Select a valid shipping destination before continuing.',
            ]);
        }

        $quote = $this->shippingRateService->calculateForCart($store, $cartSummary['items'], $destination);

        if ($quote['rates'] === []) {
            throw ValidationException::withMessages([
                'shipping_service_code' => 'No shipping methods are available for the selected destination right now.',
            ]);
        }

        $selectedRate = collect($quote['rates'])->first(function (array $rate) use ($validated): bool {
            return $rate['courier_code'] === strtolower((string) ($validated['shipping_courier_code'] ?? ''))
                && $rate['service_code'] === (string) ($validated['shipping_service_code'] ?? '');
        });

        if (! is_array($selectedRate)) {
            throw ValidationException::withMessages([
                'shipping_service_code' => 'Select a valid shipping method before continuing.',
            ]);
        }

        return [
            'destination' => $destination,
            'selected_rate' => $selectedRate,
            'package' => $quote['package'],
        ];
    }
}
