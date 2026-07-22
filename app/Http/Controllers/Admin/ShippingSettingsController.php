<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\ManagedShippingGateway;
use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\EnterpriseShippingDestinationService;
use App\Services\RajaOngkirDestinationSearchService;
use App\Services\RajaOngkirLocationService;
use App\Services\RajaOngkirShippingRateService;
use App\Services\StoreShippingReadinessService;
use App\Services\StoreShippingSettingsService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ShippingSettingsController extends Controller
{
    public function saveOrigin(
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        StoreShippingSettingsService $settingsService,
        StoreShippingReadinessService $readinessService,
        EnterpriseShippingDestinationService $enterpriseDestinationService,
    ): RedirectResponse {
        $store = $this->resolveStore($request, $adminStoreResolver);
        $validated = $request->validate([
            'intent' => ['required', 'string', 'in:save_draft,save_check'],
            'origin_contact_name' => ['nullable', 'string', 'max:120'],
            'origin_phone' => ['nullable', 'string', 'max:40'],
            'origin_email' => ['nullable', 'email', 'max:190'],
            'origin_address_line_1' => ['nullable', 'string', 'max:255'],
            'origin_address_line_2' => ['nullable', 'string', 'max:255'],
            'origin_postal_code' => ['nullable', 'string', 'max:20'],
            'origin_province_id' => ['nullable', 'integer', 'min:1'],
            'origin_province_name' => ['nullable', 'string', 'max:120'],
            'origin_city_id' => ['nullable', 'integer', 'min:1'],
            'origin_city_name' => ['nullable', 'string', 'max:120'],
            'origin_district_id' => ['nullable', 'integer', 'min:1'],
            'origin_district_name' => ['nullable', 'string', 'max:120'],
            'origin_subdistrict_id' => ['nullable', 'integer', 'min:1'],
            'origin_subdistrict_name' => ['nullable', 'string', 'max:120'],
            'delivery_origin_destination_id' => ['nullable', 'integer', 'min:1'],
            'delivery_origin_label' => ['nullable', 'string', 'max:255'],
            'delivery_origin_latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'delivery_origin_longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'delivery_origin_payload_json' => ['nullable', 'array'],
            'delivery_origin_token' => ['nullable', 'uuid'],
            'enterprise_delivery_enabled' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('enterprise_delivery_enabled') && filled($validated['delivery_origin_token'] ?? null)) {
            $destination = $enterpriseDestinationService->resolve($store, $request->session()->getId(), (string) $validated['delivery_origin_token']);
            $validated['delivery_origin_destination_id'] = $destination['provider_destination_id'];
            $validated['delivery_origin_label'] = $destination['label'];
            $validated['delivery_origin_payload_json'] = $destination;
        }

        $settingsService->updateOrigin($store, $validated);
        $settings = $readinessService->sync($store);

        if ($validated['intent'] === 'save_check') {
            if (! $settings->is_ready) {
                return redirect('/admin/settings/shipping/origin')
                    ->with('error', 'Origin pengiriman disimpan, tetapi checkout pengiriman belum siap.');
            }

            return redirect('/admin/settings/shipping')->with('status', 'Origin pengiriman disimpan.');
        }

        return redirect('/admin/settings/shipping')->with('status', 'Draft origin pengiriman disimpan.');
    }

    public function savePackage(
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        StoreShippingSettingsService $settingsService,
        StoreShippingReadinessService $readinessService,
    ): RedirectResponse {
        $store = $this->resolveStore($request, $adminStoreResolver);
        $validated = $request->validate([
            'weight_unit' => ['required', 'string', 'in:g'],
            'dimensions_enabled' => ['nullable', 'boolean'],
            'default_package_length' => ['nullable', 'integer', 'min:1'],
            'default_package_width' => ['nullable', 'integer', 'min:1'],
            'default_package_height' => ['nullable', 'integer', 'min:1'],
        ]);

        $settingsService->updatePackageDefaults($store, $validated);
        $readinessService->sync($store);

        return redirect('/admin/settings/shipping')->with('status', 'Package defaults saved.');
    }

    public function provinces(RajaOngkirLocationService $locationService): JsonResponse
    {
        try {
            return response()->json([
                'data' => $locationService->provinces(),
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'data' => [],
            ], 422);
        }
    }

    public function cities(Request $request, RajaOngkirLocationService $locationService): JsonResponse
    {
        $validated = $request->validate([
            'province_id' => ['required', 'integer', 'min:1'],
        ]);

        try {
            return response()->json([
                'data' => $locationService->cities((int) $validated['province_id']),
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'data' => [],
            ], 422);
        }
    }

    public function districts(Request $request, RajaOngkirLocationService $locationService): JsonResponse
    {
        $validated = $request->validate([
            'city_id' => ['required', 'integer', 'min:1'],
        ]);

        try {
            return response()->json([
                'data' => $locationService->districts((int) $validated['city_id']),
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'data' => [],
            ], 422);
        }
    }

    public function subdistricts(Request $request, RajaOngkirLocationService $locationService): JsonResponse
    {
        $validated = $request->validate([
            'district_id' => ['required', 'integer', 'min:1'],
        ]);

        try {
            return response()->json([
                'data' => $locationService->subdistricts((int) $validated['district_id']),
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'data' => [],
            ], 422);
        }
    }

    public function searchDestinations(
        Request $request,
        RajaOngkirDestinationSearchService $destinationSearchService,
        EnterpriseShippingDestinationService $enterpriseDestinationService,
        AdminStoreResolver $adminStoreResolver,
    ): JsonResponse {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            if ($request->boolean('enterprise')) {
                $store = $this->resolveStore($request, $adminStoreResolver);

                return response()->json([
                    'data' => $enterpriseDestinationService->search($store, $request->session()->getId(), (string) ($validated['search'] ?? '')),
                ]);
            }

            return response()->json([
                'data' => $destinationSearchService->search((string) ($validated['search'] ?? '')),
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'data' => [],
            ], 422);
        }
    }

    public function testRates(
        Request $request,
        AdminStoreResolver $adminStoreResolver,
        RajaOngkirShippingRateService $shippingRateService,
        StoreShippingSettingsService $settingsService,
        StoreShippingReadinessService $readinessService,
        EnterpriseShippingDestinationService $enterpriseDestinationService,
        ManagedShippingGateway $managedShippingGateway,
    ): JsonResponse {
        $store = $this->resolveStore($request, $adminStoreResolver);
        $validated = $request->validate([
            'shipping_destination_payload' => ['required', 'string', 'max:4000'],
            'test_weight_grams' => ['required', 'integer', 'min:1'],
            'length' => ['nullable', 'integer', 'min:1'],
            'width' => ['nullable', 'integer', 'min:1'],
            'height' => ['nullable', 'integer', 'min:1'],
        ]);

        $destination = json_decode((string) $validated['shipping_destination_payload'], true);
        $settings = $settingsService->ensureForStore($store);

        if (! is_array($destination) || (! $settings->enterprise_delivery_enabled && (int) ($destination['subdistrict_id'] ?? 0) <= 0)) {
            throw ValidationException::withMessages([
                'shipping_destination_payload' => 'Select a valid destination before checking rates.',
            ]);
        }

        if ($settings->enterprise_delivery_enabled) {
            $token = is_array($destination) ? (string) ($destination['destination_token'] ?? '') : '';
            $destination = $enterpriseDestinationService->resolve($store, $request->session()->getId(), $token);

            try {
                $quote = $managedShippingGateway->calculate([
                    'shipper_destination_id' => (int) $settings->delivery_origin_destination_id,
                    'receiver_destination_id' => (int) $destination['provider_destination_id'],
                    'weight_grams' => (int) $validated['test_weight_grams'],
                    'item_value_amount' => 1,
                ]);

                if ($quote['rates'] === []) {
                    throw new RuntimeException('No approved Enterprise regular delivery services were returned.');
                }
            } catch (RuntimeException $exception) {
                $settingsService->recordRateTestFailure($store, $destination, $exception->getMessage());
                $readinessService->sync($store);

                return response()->json(['message' => $exception->getMessage(), 'data' => []], 422);
            }

            $settingsService->recordRateTestSuccess($store, $destination, $quote['response']);
            $readinessService->sync($store);

            return response()->json(['data' => ['destination' => $destination, 'package' => ['weight_grams' => (int) $validated['test_weight_grams']], 'rates' => $quote['rates']]]);
        }

        try {
            $quote = $shippingRateService->calculateForPackage($settings, $destination, [
                'weight_grams' => (int) $validated['test_weight_grams'],
                'length' => $validated['length'] ?? null,
                'width' => $validated['width'] ?? null,
                'height' => $validated['height'] ?? null,
            ]);
        } catch (RuntimeException $exception) {
            $settingsService->recordRateTestFailure($store, $destination, $exception->getMessage());
            $readinessService->sync($store);

            return response()->json([
                'message' => $exception->getMessage(),
                'data' => [],
            ], 422);
        }

        $settingsService->recordRateTestSuccess($store, $destination, $quote['raw_response']);
        $readinessService->sync($store);

        return response()->json([
            'data' => [
                'destination' => $destination,
                'package' => $quote['package'],
                'rates' => $quote['rates'],
            ],
        ]);
    }

    private function resolveStore(Request $request, AdminStoreResolver $adminStoreResolver): Store
    {
        $store = $adminStoreResolver->resolve($request->user());

        if (! $store instanceof Store) {
            abort(403);
        }

        return $store;
    }
}
