<?php

namespace App\Http\Controllers\Storefront\Customer\Auth;

use App\Http\Controllers\Storefront\StorefrontController;
use App\Services\CustomerAccountService;
use App\Services\CustomerPasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Response as InertiaResponse;

class NewPasswordController extends StorefrontController
{
    public function create(Request $request, string $token): InertiaResponse
    {
        return $this->storefrontInertia('CustomerResetPassword', [
            'authPage' => [
                'title' => 'Reset password',
                'subtitle' => 'Choose a new password for your account.',
                'routes' => [
                    'submit' => route('storefront.account.password.store'),
                ],
                'defaults' => [
                    'token' => $token,
                    'email' => old('email', (string) $request->query('email', '')),
                ],
            ],
        ]);
    }

    public function store(Request $request, CustomerAccountService $customerAccountService, CustomerPasswordResetService $customerPasswordResetService): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $email = strtolower(trim((string) $request->input('email')));
        $customerAccountService->backfillLegacyCustomerByEmail($this->currentStore(), $email);

        if ($customerPasswordResetService->reset(
            $this->currentStore(),
            $email,
            (string) $request->input('token'),
            (string) $request->input('password'),
        )) {
            return redirect('/account/login')->with('status', 'Your password has been reset.');
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => 'This password reset link is invalid or has expired.']);
    }
}
