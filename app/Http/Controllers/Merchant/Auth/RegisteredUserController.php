<?php

namespace App\Http\Controllers\Merchant\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MerchantAuthAppearanceService;
use App\Services\PendingMerchantRegistrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly MerchantAuthAppearanceService $appearanceService,
        private readonly PendingMerchantRegistrationService $pendingRegistrationService,
    ) {}

    public function create(Request $request): InertiaResponse
    {
        $pendingRegistration = $this->pendingRegistrationService->pendingForRequest($request);

        return Inertia::render('Merchant/Auth/Register', [
            'authTheme' => 'shopindy-platform',
            'platformTheme' => $this->appearanceService->resolve(),
            'csrfToken' => csrf_token(),
            'routes' => [
                'home' => '/',
                'submit' => route('merchant.register.store', absolute: false),
                'login' => route('merchant.login', absolute: false),
                'verifyRegistration' => route('merchant.registration.verify', absolute: false),
                'resendRegistrationCode' => route('merchant.registration.resend', absolute: false),
                'cancelRegistration' => route('merchant.registration.cancel', absolute: false),
            ],
            'pendingVerification' => $pendingRegistration === null
                ? null
                : $this->pendingRegistrationService->presentation($request, $pendingRegistration),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'store' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms_accepted' => ['accepted'],
        ], [
            'terms_accepted.accepted' => 'Anda harus menyetujui Syarat Layanan dan Kebijakan Privasi.',
        ]);

        $email = strtolower(trim((string) $validated['email']));

        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'Email ini sudah digunakan. Silakan masuk ke akun Anda.',
            ]);
        }

        $result = $this->pendingRegistrationService->begin($request, [
            'name' => (string) $validated['name'],
            'store' => (string) $validated['store'],
            'email' => $email,
            'password' => (string) $validated['password'],
        ]);

        return redirect('/merchant/register')->with(
            'status',
            $result['created']
                ? 'Kode verifikasi telah dikirim ke email Anda.'
                : 'Verifikasi email masih tertunda. Masukkan kode sebelumnya atau kirim ulang kode.',
        );
    }
}
