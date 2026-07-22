<?php

namespace App\Http\Controllers\Storefront\Customer\Auth;

use App\Http\Controllers\Storefront\StorefrontController;
use App\Services\CustomerAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Response as InertiaResponse;

class RegisteredUserController extends StorefrontController
{
    public function create(): InertiaResponse|RedirectResponse
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('storefront.account.dashboard');
        }

        return $this->storefrontInertia('CustomerRegister', [
            'authPage' => [
                'title' => 'Create account',
                'subtitle' => 'Save your details and view your order history.',
                'routes' => [
                    'submit' => route('storefront.account.register.store'),
                    'login' => route('storefront.account.login'),
                ],
                'defaults' => [
                    'name' => old('name'),
                    'email' => old('email'),
                ],
            ],
        ]);
    }

    public function store(Request $request, CustomerAccountService $customerAccountService): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $customer = $customerAccountService->registerCustomer($this->currentStore(), $validated);

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        return redirect()->intended(route('storefront.account.dashboard', absolute: false));
    }
}
