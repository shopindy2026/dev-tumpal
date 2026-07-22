<?php

namespace App\Http\Controllers\Merchant\Auth;

use App\Http\Controllers\Controller;
use App\Services\MerchantAuthAppearanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class PasswordResetLinkController extends Controller
{
    private const RESET_LINK_STATUS = 'If this email is registered, we\'ll send a password reset link.';

    public function __construct(
        private readonly MerchantAuthAppearanceService $appearanceService,
    ) {}

    public function create(): InertiaResponse
    {
        return Inertia::render('Merchant/Auth/ForgotPassword', [
            'authTheme' => 'shopindy-platform',
            'platformTheme' => $this->appearanceService->resolve(),
            'csrfToken' => csrf_token(),
            'routes' => [
                'home' => '/',
                'submit' => route('merchant.password.email', absolute: false),
                'login' => route('merchant.login', absolute: false),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        Password::sendResetLink([
            'email' => strtolower(trim((string) $request->string('email')->value())),
        ]);

        return back()->with('status', self::RESET_LINK_STATUS);
    }
}
