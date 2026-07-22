<?php

namespace App\Http\Controllers\Storefront;

use App\Services\EnterpriseShippingDestinationService;
use App\Services\EnterpriseShippingQuoteService;
use App\Services\MerchantBillingService;
use App\Services\RajaOngkirDestinationSearchService;
use App\Services\RajaOngkirShippingRateService;
use App\Services\StoreShippingReadinessService;
use App\Services\StoreShippingSettingsService;
use App\Support\StorefrontCart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CheckoutShippingController extends StorefrontController
{
    public function searchDestinations(
        Request $request,
        RajaOngkirDestinationSearchService $destinationSearchService,
        EnterpriseShippingDestinationService $enterpriseDestinationService,
        StoreShippingSettingsService $settingsService,
    ): JsonResponse {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $store = $this->currentStore();
            $settings = $settingsService->ensureForStore($store);

            return response()->json([
                'data' => $settings->enterprise_delivery_enabled
                    ? $enterpriseDestinationService->search($store, $request->session()->getId(), (string) ($validated['search'] ?? ''))
                    : $destinationSearchService->search((string) ($validated['search'] ?? '')),
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'data' => [],
            ], 422);
        }
    }

    public function rates(
        Request $request,
        StorefrontCart $cart,
        StoreShippingReadinessService $shippingReadinessService,
        RajaOngkirShippingRateService $shippingRateService,
        EnterpriseShippingDestinationService $enterpriseDestinationService,
        EnterpriseShippingQuoteService $enterpriseQuoteService,
        StoreShippingSettingsService $settingsService,
        MerchantBillingService $merchantBillingService,
    ): JsonResponse {
        $store = $this->currentStore();
        $billingState = $merchantBillingService->checkoutState($store);

        if ((bool) ($billingState['blocked'] ?? false)) {
            return response()->json([
                'message' => 'Checkout is temporarily unavailable for this store.',
                'data' => [],
            ], 422);
        }

        $validated = $request->validate([
            'shipping_destination_payload' => ['required', 'string', 'max:4000'],
        ]);

        $destination = json_decode((string) $validated['shipping_destination_payload'], true);
        $settings = $settingsService->ensureForStore($store);

        if ($settings->enterprise_delivery_enabled) {
            $token = is_array($destination) ? (string) ($destination['destination_token'] ?? '') : '';
            $resolvedDestination = $enterpriseDestinationService->resolve($store, $request->session()->getId(), $token);
            $cartSummary = $cart->summary($store);

            try {
                $shippingReadinessService->assertCartCanBeQuoted($store, $cartSummary);
                $quote = $enterpriseQuoteService->create($store, $settings, $cartSummary, $resolvedDestination);
            } catch (RuntimeException|ValidationException $exception) {
                if ($exception instanceof RuntimeException) {
                    $settingsService->recordRateTestFailure($store, $resolvedDestination, $exception->getMessage());
                    $shippingReadinessService->sync($store);
                }

                return response()->json(['message' => $exception->getMessage(), 'data' => []], 422);
            }

            return response()->json(['data' => $quote]);
        }

        if (! is_array($destination) || (int) ($destination['subdistrict_id'] ?? 0) <= 0) {
            return response()->json([
                'message' => 'Select a valid destination before loading shipping methods.',
                'data' => [],
            ], 422);
        }

        $cartSummary = $cart->summary($store);

        try {
            $shippingReadinessService->assertCartCanBeQuoted($store, $cartSummary);
            $quote = $shippingRateService->calculateForCart($store, $cartSummary['items'], $destination);
        } catch (RuntimeException|ValidationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'data' => [],
            ], 422);
        }

        return response()->json([
            'data' => [
                'destination' => $destination,
                'package' => $quote['package'],
                'rates' => $quote['rates'],
            ],
        ]);
    }
}
