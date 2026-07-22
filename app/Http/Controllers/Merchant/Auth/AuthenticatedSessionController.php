<?php

namespace App\Http\Controllers\Merchant\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MerchantAuthAppearanceService;
use App\Support\MerchantAuthRateLimitKeys;
use App\Support\MerchantAuthRedirector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class AuthenticatedSessionController extends Controller
{
    public function __construct(
        private readonly MerchantAuthAppearanceService $appearanceService,
    ) {}

    public function create(): InertiaResponse
    {
        return Inertia::render('Merchant/Auth/Login', [
            'authTheme' => 'shopindy-platform',
            'platformTheme' => $this->appearanceService->resolve(),
            'csrfToken' => csrf_token(),
            'routes' => [
                'home' => '/',
                'submit' => route('merchant.login.store', absolute: false),
                'register' => route('merchant.register', absolute: false),
                'forgotPassword' => route('merchant.password.request', absolute: false),
            ],
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ]);

        $remember = (bool) ($credentials['remember'] ?? false);

        if (! Auth::attempt([
            'email' => strtolower(trim((string) $credentials['email'])),
            'password' => (string) $credentials['password'],
        ], $remember)) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        $request->session()->regenerate();
        RateLimiter::clear(MerchantAuthRateLimitKeys::loginCacheKey($request));

        $user = $request->user();
        $destination = MerchantAuthRedirector::destinationFor($user);

        if (! $user instanceof User || $user->isPlatformAdmin() || ! $user->storeUsers()->exists()) {
            return redirect()->to($destination);
        }

        return redirect()->intended($destination);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/merchant/login');
    }
}
