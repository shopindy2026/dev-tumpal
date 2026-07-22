<?php

namespace App\Http\Controllers\Storefront\Customer\Auth;

use App\Http\Controllers\Storefront\StorefrontController;
use App\Services\CustomerAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Response as InertiaResponse;

class AuthenticatedSessionController extends StorefrontController
{
    public function create(): InertiaResponse|RedirectResponse
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('storefront.account.dashboard');
        }

        return $this->storefrontInertia('CustomerLogin', [
            'authPage' => [
                'title' => 'Sign in',
                'subtitle' => 'Access your orders and account details.',
                'routes' => [
                    'submit' => route('storefront.account.login.store'),
                    'forgotPassword' => route('storefront.account.password.request'),
                    'register' => route('storefront.account.register'),
                ],
                'defaults' => [
                    'email' => old('email'),
                    'remember' => (bool) old('remember'),
                ],
            ],
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request, CustomerAccountService $customerAccountService): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $normalizedEmail = strtolower(trim((string) $credentials['email']));
        $customerAccountService->backfillLegacyCustomerByEmail($this->currentStore(), $normalizedEmail);

        if (! Auth::guard('customer')->attempt([
            'store_id' => $this->currentStore()->id,
            'email' => $normalizedEmail,
            'password' => (string) $credentials['password'],
        ], (bool) ($credentials['remember'] ?? false))) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('storefront.account.dashboard', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('customer')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/account/login');
    }
}
