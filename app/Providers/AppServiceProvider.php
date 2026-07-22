<?php

namespace App\Providers;

use App\Contracts\ManagedShippingGateway;
use App\Contracts\RegistrarGateway;
use App\Filament\Exports\CustomerExporter;
use App\Http\Middleware\EnsureCentralAppHost;
use App\Models\PlatformSiteSetting;
use App\Observers\PlatformSiteSettingObserver;
use App\Policies\FilamentExportPolicy;
use App\Rules\StrongPassword;
use App\Services\MerchantAccessService;
use App\Services\PlatformEmail\PlatformEmailService;
use App\Services\PlatformEmail\ResendPlatformEmailService;
use App\Services\RajaOngkirEnterpriseShippingGateway;
use App\Services\ResellerCampRegistrarGateway;
use App\Support\CurrentStore;
use App\Support\MerchantAuthRateLimitKeys;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(CurrentStore::class, fn () => new CurrentStore);
        $this->app->bind(RegistrarGateway::class, ResellerCampRegistrarGateway::class);
        $this->app->bind(ManagedShippingGateway::class, RajaOngkirEnterpriseShippingGateway::class);
        $this->app->bind(PlatformEmailService::class, ResendPlatformEmailService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        PlatformSiteSetting::observe(PlatformSiteSettingObserver::class);

        Password::defaults(fn (): Password => Password::min(8)
            ->max(128)
            ->rules([new StrongPassword]));

        Gate::policy(Export::class, FilamentExportPolicy::class);
        app(Router::class)->pushMiddlewareToGroup('filament.actions', EnsureCentralAppHost::class);

        Export::creating(function (Export $export): void {
            if ($export->exporter !== CustomerExporter::class) {
                return;
            }

            $membership = app(MerchantAccessService::class)->currentMembership(auth()->user());

            if ($membership !== null) {
                $export->store_id = $membership->store_id;
            }
        });

        RateLimiter::for('merchant-domain-actions', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('create-store-submissions', function (Request $request): Limit {
            return Limit::perMinute(6)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('create-store-handle-checks', function (Request $request): Limit {
            return Limit::perMinute(30)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip()));
        });

        RateLimiter::for('caddy-ask-endpoint', function (Request $request): Limit {
            return Limit::perMinute(120)->by((string) $request->ip());
        });

        RateLimiter::for('password-reset-requests', function (Request $request): Limit {
            $email = strtolower(trim((string) $request->input('email', '')));
            $key = implode('|', [
                strtolower($request->getHost()),
                $email,
                (string) $request->ip(),
            ]);

            return Limit::perMinute(4)->by($key);
        });

        RateLimiter::for(MerchantAuthRateLimitKeys::LOGIN_LIMITER, function (Request $request): Limit {
            return Limit::perMinute(5)
                ->by(MerchantAuthRateLimitKeys::login($request))
                ->response(function (Request $request, array $headers) {
                    $retryAfter = max(1, (int) ($headers['Retry-After'] ?? 60));
                    $response = redirect('/merchant/login')
                        ->withErrors([
                            'email' => "Too many login attempts. Please try again in {$retryAfter} seconds.",
                        ])
                        ->withInput($request->only('email', 'remember'));

                    $response->headers->add($headers);

                    return $response;
                });
        });

        RateLimiter::for(MerchantAuthRateLimitKeys::REGISTRATION_LIMITER, function (Request $request): Limit {
            return Limit::perHour(3)
                ->by(MerchantAuthRateLimitKeys::registration($request))
                ->response(function (Request $request, array $headers) {
                    $retryAfter = max(1, (int) ($headers['Retry-After'] ?? 3600));
                    $retryMinutes = max(1, (int) ceil($retryAfter / 60));
                    $response = redirect('/merchant/register')
                        ->withErrors([
                            'email' => "Too many registration attempts. Please try again in {$retryMinutes} minutes.",
                        ])
                        ->withInput($request->except(['password', 'password_confirmation']));

                    $response->headers->add($headers);

                    return $response;
                });
        });

        RateLimiter::for('pending-registration-verification', function (Request $request): Limit {
            $key = strtolower((string) $request->input('pending_token')).'|'.$request->ip();

            return Limit::perMinute(6)
                ->by($key)
                ->response(fn (Request $request, array $headers) => $this->pendingRegistrationThrottleResponse(
                    $request,
                    $headers,
                    'Terlalu banyak percobaan. Tunggu sebentar sebelum mencoba kode lagi.',
                ));
        });

        RateLimiter::for('pending-registration-resend', function (Request $request): Limit {
            $key = strtolower((string) $request->input('pending_token')).'|'.$request->ip();

            return Limit::perHour(3)
                ->by($key)
                ->response(fn (Request $request, array $headers) => $this->pendingRegistrationThrottleResponse(
                    $request,
                    $headers,
                    'Batas kirim ulang kode telah tercapai. Silakan coba lagi nanti.',
                ));
        });

        RateLimiter::for('pending-registration-actions', function (Request $request): Limit {
            $key = strtolower((string) $request->input('pending_token')).'|'.$request->ip();

            return Limit::perMinute(6)->by($key);
        });

        ResetPassword::createUrlUsing(function (object $notifiable, string $token): string {
            return url(route('merchant.password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));
        });
    }

    private function pendingRegistrationThrottleResponse(Request $request, array $headers, string $message): Response
    {
        $response = redirect('/merchant/register')
            ->withErrors(['verification_code' => $message]);
        $response->headers->add($headers);

        return $response;
    }
}
