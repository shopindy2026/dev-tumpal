<?php

namespace App\Http\Controllers\Merchant\Auth;

use App\Http\Controllers\Controller;
use App\Services\MerchantAuthAppearanceService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationPromptController extends Controller
{
    public function __invoke(Request $request, MerchantAuthAppearanceService $appearanceService): Response
    {
        return Inertia::render('Merchant/Auth/VerifyEmail', [
            'authTheme' => 'shopindy-platform',
            'platformTheme' => $appearanceService->resolve(),
            'csrfToken' => csrf_token(),
            'email' => (string) $request->user()?->email,
            'routes' => [
                'home' => '/',
                'resend' => route('merchant.verification.send', absolute: false),
                'logout' => route('merchant.logout', absolute: false),
            ],
        ]);
    }
}
