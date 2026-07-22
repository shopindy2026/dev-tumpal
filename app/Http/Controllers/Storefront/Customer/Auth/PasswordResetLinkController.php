<?php

namespace App\Http\Controllers\Storefront\Customer\Auth;

use App\Http\Controllers\Storefront\StorefrontController;
use App\Services\CustomerAccountService;
use App\Services\CustomerPasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Response as InertiaResponse;

class PasswordResetLinkController extends StorefrontController
{
    private const RESET_LINK_STATUS = 'If this email is registered, we\'ll send a password reset link.';

    public function create(): InertiaResponse|RedirectResponse
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('storefront.account.dashboard');
        }

        return $this->storefrontInertia('CustomerForgotPassword', [
            'authPage' => [
                'title' => 'Forgot your password?',
                'subtitle' => 'Enter your email and we will send you a reset link.',
                'routes' => [
                    'submit' => route('storefront.account.password.email'),
                    'login' => route('storefront.account.login'),
                ],
                'defaults' => [
                    'email' => old('email'),
                ],
            ],
        ]);
    }

    public function store(Request $request, CustomerAccountService $customerAccountService, CustomerPasswordResetService $customerPasswordResetService): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        $email = strtolower(trim((string) $request->string('email')->value()));
        $customerAccountService->backfillLegacyCustomerByEmail($this->currentStore(), $email);
        $customerPasswordResetService->sendResetLink(
            $this->currentStore(),
            $email,
            $request->getSchemeAndHttpHost(),
        );

        return back()->with('status', self::RESET_LINK_STATUS);
    }
}
