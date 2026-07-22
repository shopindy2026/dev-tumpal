<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantPaymentOnboardingBusinessSaveService;
use App\Support\AdminStoreResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MerchantPaymentOnboardingController extends Controller
{
    public function __construct(
        private readonly EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
    ) {}

    public function saveBusiness(
        Request $request,
        MerchantPaymentOnboardingBusinessSaveService $merchantPaymentOnboardingBusinessSaveService,
    ): RedirectResponse {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        $result = $merchantPaymentOnboardingBusinessSaveService->save(
            $store,
            array_merge($request->only([
                'business_name',
                'business_email',
                'ktp_number',
            ]), [
                'ktp_photo' => $request->file('ktp_photo'),
                'ktp_selfie_photo' => $request->file('ktp_selfie_photo'),
            ]),
            $request->user(),
            (string) $request->input('intent', 'save_draft'),
        );

        return redirect()
            ->to($result['redirect'])
            ->with('status', $result['status']);
    }

    public function saveAddress(Request $request): RedirectResponse
    {
        return $this->redirectDeferredSubstep($request);
    }

    public function saveRepresentative(Request $request): RedirectResponse
    {
        return $this->redirectDeferredSubstep($request);
    }

    public function uploadDocument(Request $request): RedirectResponse
    {
        return $this->redirectDeferredSubstep($request);
    }

    public function submit(Request $request): RedirectResponse
    {
        return $this->redirectDeferredSubstep($request);
    }

    private function redirectDeferredSubstep(Request $request): RedirectResponse
    {
        $store = $this->resolveAdminStore($request);

        if ($store instanceof RedirectResponse) {
            return $store;
        }

        return redirect()
            ->to('/admin/settings/payments/onboarding/business')
            ->withErrors([
                'onboarding' => 'Continue payment onboarding from the business profile step.',
            ]);
    }

    private function resolveAdminStore(Request $request): Store|RedirectResponse
    {
        $store = app(AdminStoreResolver::class)->resolve($request->user());

        return $store instanceof Store
            ? $store
            : redirect()->route('admin.create-store');
    }
}
