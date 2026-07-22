<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantPaymentOnboardingDraftService;
use App\Services\RefreshMerchantPaymentAccountStatusService;
use App\Services\StorePaymentMethodSettingsSaveService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PaymentSettingsController extends Controller
{
    public function store(Request $request, MerchantPaymentOnboardingDraftService $merchantPaymentOnboardingDraftService): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $validated = $request->validate([
            'business_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        $merchantPaymentOnboardingDraftService->saveBusiness($store, [
            'business_name' => (string) $validated['business_name'],
            'business_email' => (string) $validated['email'],
        ], $request->user());

        return redirect()
            ->to('/admin/settings/payments/onboarding/review')
            ->with('status', 'Business profile saved. Continue onboarding.')
            ->with('status_type', 'success');
    }

    public function refresh(Request $request, RefreshMerchantPaymentAccountStatusService $refreshMerchantPaymentAccountStatusService): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $providerAccount = $store->paymentProviderAccounts()
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->latest('id')
            ->first();

        if ($providerAccount === null || ! $providerAccount->hasRealProviderIdentity()) {
            return redirect()
                ->back()
                ->with('error', 'Complete payment setup before refreshing provider status.');
        }

        $refreshMerchantPaymentAccountStatusService->refresh($store);

        return redirect()
            ->back()
            ->with('status', 'Payment account status refreshed.')
            ->with('status_type', 'success');
    }

    public function updateMethodSettings(
        Request $request,
        StorePaymentMethodSettingsSaveService $storePaymentMethodSettingsSaveService,
    ): RedirectResponse {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $validated = $request->validate([
            'enabled_method_codes' => ['present', 'array'],
            'enabled_method_codes.*' => ['string'],
        ]);

        $storePaymentMethodSettingsSaveService->save(
            $store,
            (array) ($validated['enabled_method_codes'] ?? []),
        );

        return redirect()
            ->to('/admin/settings/payments')
            ->with('status', 'Payment method settings updated.')
            ->with('status_type', 'success');
    }

    private function resolveAdminStore(Request $request): Store|RedirectResponse
    {
        $store = app(AdminStoreResolver::class)->resolve($request->user());

        return $store instanceof Store
            ? $store
            : redirect()->route('admin.create-store');
    }
}
