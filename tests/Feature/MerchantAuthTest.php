<?php

namespace Tests\Feature;

use App\Models\PendingMerchantRegistration;
use App\Models\PlatformSiteSetting;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\MerchantAuthAppearanceService;
use App\Support\MerchantRegistrationHandoff;
use Filament\Facades\Filament;
use Filament\Support\Colors\Color;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class MerchantAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD_RESET_STATUS = 'If this email is registered, we\'ll send a password reset link.';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.resend.base_url' => 'https://api.resend.com',
        ]);
    }

    public function test_guest_can_view_merchant_auth_pages(): void
    {
        $this->get('/merchant/register')
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Merchant/Auth/Register', false)
                ->where('authTheme', 'shopindy-platform')
                ->where('routes.home', '/')
                ->where('routes.submit', '/merchant/register')
                ->where('routes.login', '/merchant/login')
                ->where('csrfToken', csrf_token()));

        $this->get('/merchant/login')
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Merchant/Auth/Login', false)
                ->where('authTheme', 'shopindy-platform')
                ->where('routes.home', '/')
                ->where('routes.submit', '/merchant/login')
                ->where('routes.register', '/merchant/register')
                ->where('routes.forgotPassword', '/merchant/forgot-password')
                ->where('csrfToken', csrf_token()));

        $this->get('/merchant/forgot-password')
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Merchant/Auth/ForgotPassword', false)
                ->where('authTheme', 'shopindy-platform')
                ->where('routes.home', '/')
                ->where('routes.submit', '/merchant/forgot-password')
                ->where('routes.login', '/merchant/login')
                ->where('csrfToken', csrf_token()));
    }

    public function test_merchant_auth_pages_use_platform_brand_and_theme_settings(): void
    {
        foreach ([
            'brand.brand_name_id' => 'Shopindy Baru',
            'brand.brand_logo' => 'platform/landing/brand-logo/shopindy-logo.png',
            'theme.primary_color' => '#123456',
            'theme.primary_foreground_color' => '#ffffff',
            'theme.primary_glow_color' => '#345678',
            'theme.accent_color' => '#defabc',
            'theme.accent_foreground_color' => '#102030',
        ] as $key => $value) {
            PlatformSiteSetting::query()->create([
                'key' => $key,
                'group' => str($key)->before('.')->toString(),
                'value_type' => 'string',
                'value' => $value,
            ]);
        }

        $this->get('/merchant/login')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('platformTheme.brand.name', 'Shopindy Baru')
                ->where('platformTheme.brand.logo', '/storage/platform/landing/brand-logo/shopindy-logo.png')
                ->where('platformTheme.theme.primaryColor', '#123456')
                ->where('platformTheme.theme.primaryForegroundColor', '#ffffff')
                ->where('platformTheme.theme.primaryGlowColor', '#345678')
                ->where('platformTheme.theme.accentColor', '#defabc')
                ->where('platformTheme.theme.accentForegroundColor', '#102030'));

        $this->get('/merchant/register')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('platformTheme.brand.name', 'Shopindy Baru')
                ->where('platformTheme.brand.logo', '/storage/platform/landing/brand-logo/shopindy-logo.png')
                ->where('platformTheme.theme.primaryColor', '#123456')
                ->where('platformTheme.theme.primaryForegroundColor', '#ffffff')
                ->where('platformTheme.theme.primaryGlowColor', '#345678')
                ->where('platformTheme.theme.accentColor', '#defabc')
                ->where('platformTheme.theme.accentForegroundColor', '#102030'));

        $this->get('/merchant/forgot-password')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('platformTheme.brand.name', 'Shopindy Baru')
                ->where('platformTheme.brand.logo', '/storage/platform/landing/brand-logo/shopindy-logo.png')
                ->where('platformTheme.theme.primaryColor', '#123456')
                ->where('platformTheme.theme.primaryForegroundColor', '#ffffff')
                ->where('platformTheme.theme.primaryGlowColor', '#345678')
                ->where('platformTheme.theme.accentColor', '#defabc')
                ->where('platformTheme.theme.accentForegroundColor', '#102030'));
    }

    public function test_merchant_auth_appearance_is_cached_and_invalidated_when_theme_settings_change(): void
    {
        $setting = PlatformSiteSetting::query()->create([
            'key' => 'theme.primary_color',
            'group' => 'theme',
            'value_type' => 'string',
            'value' => '#123456',
        ]);
        $service = app(MerchantAuthAppearanceService::class);

        Cache::forget(MerchantAuthAppearanceService::CACHE_KEY);
        DB::enableQueryLog();

        $this->assertSame('#123456', data_get($service->resolve(), 'theme.primaryColor'));
        $queriesAfterInitialResolve = count(DB::getQueryLog());

        $this->assertSame('#123456', data_get($service->resolve(), 'theme.primaryColor'));
        $this->assertSame($queriesAfterInitialResolve, count(DB::getQueryLog()));
        $this->assertSame(1, $queriesAfterInitialResolve);

        DB::disableQueryLog();
        $setting->update(['value' => '#654321']);

        $this->assertSame('#654321', data_get($service->resolve(), 'theme.primaryColor'));
    }

    public function test_merchant_admin_panel_uses_platform_branding_and_primary_color(): void
    {
        foreach ([
            'brand.brand_name_id' => 'Shopindy Dashboard',
            'brand.brand_logo' => 'platform/landing/brand-logo/dashboard-logo.png',
            'brand.brand_icon' => 'platform/landing/brand-icon/dashboard-icon.png',
            'theme.primary_color' => '#0f766e',
        ] as $key => $value) {
            PlatformSiteSetting::query()->create([
                'key' => $key,
                'group' => str($key)->before('.')->toString(),
                'value_type' => 'string',
                'value' => $value,
            ]);
        }

        $panel = Filament::getPanel('admin');

        $this->assertSame('Shopindy Dashboard', $panel->getBrandName());
        $this->assertSame('/storage/platform/landing/brand-logo/dashboard-logo.png', $panel->getBrandLogo());
        $iconUrl = '/storage/platform/landing/brand-icon/dashboard-icon.png';
        $versionedIconUrl = $iconUrl.'?v='.substr(hash('sha256', $iconUrl), 0, 12);
        $this->assertSame(
            $versionedIconUrl,
            $panel->getFavicon(),
        );
        $this->assertSame(Color::hex('#0f766e'), $panel->getColors()['primary']);

        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'favicon-merchant');

        $this->actingAs($merchant)
            ->get('/admin')
            ->assertOk()
            ->assertSee($versionedIconUrl, false);

        PlatformSiteSetting::query()->where('key', 'brand.brand_icon')->firstOrFail()->delete();

        $logoUrl = '/storage/platform/landing/brand-logo/dashboard-logo.png';
        $this->assertSame(
            $logoUrl.'?v='.substr(hash('sha256', $logoUrl), 0, 12),
            $panel->getFavicon(),
        );
    }

    public function test_authenticated_user_without_store_is_redirected_away_from_guest_auth_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/merchant/register')
            ->assertRedirect('/admin/create-store');
    }

    public function test_authenticated_user_with_store_is_redirected_to_onboarding_from_guest_auth_pages(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->get('/merchant/login')
            ->assertRedirect('/admin/onboarding');
    }

    public function test_register_creates_merchant_user_authenticates_and_redirects_to_create_store(): void
    {
        config()->set('services.resend.key', 'test-resend-api-key');
        $verificationCode = null;
        Http::fake(function (HttpRequest $request) use (&$verificationCode) {
            if (preg_match('/\b(\d{6})\b/', (string) data_get($request->data(), 'text'), $matches) === 1) {
                $verificationCode = $matches[1];
            }

            return Http::response(['id' => 'email_registration_code_123'], 200);
        });

        $response = $this->post('/merchant/register', [
            'name' => 'Merchant One',
            'store' => '  Batik Solo Modern  ',
            'email' => 'merchant1@example.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'terms_accepted' => '1',
        ]);

        $response->assertRedirect('/merchant/register');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'merchant1@example.test']);
        self::assertMatchesRegularExpression('/^\d{6}$/', (string) $verificationCode);

        $pending = PendingMerchantRegistration::query()
            ->where('email', 'merchant1@example.test')
            ->firstOrFail();

        self::assertSame('Batik Solo Modern', $pending->store_name);
        self::assertNotSame('Secret1234', $pending->password_hash);

        $this->get('/merchant/register')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('pendingVerification.token', $pending->public_token)
                ->where('pendingVerification.maskedEmail', 'me*******@example.test')
                ->where('pendingVerification.canCancel', true));

        $verificationResponse = $this->post('/merchant/register/verify', [
            'pending_token' => $pending->public_token,
            'verification_code' => $verificationCode,
        ]);

        $verificationResponse
            ->assertRedirect('/admin/create-store')
            ->assertSessionHas(MerchantRegistrationHandoff::STORE_NAME_SESSION_KEY, 'Batik Solo Modern');

        $user = User::query()->where('email', 'merchant1@example.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        self::assertNotNull($user->email_verified_at);
        self::assertTrue(Hash::check('Secret1234', $user->password));
        $this->assertDatabaseMissing('pending_merchant_registrations', ['id' => $pending->id]);

        $this->get('/admin/create-store')
            ->assertOk()
            ->assertSee('value="Batik Solo Modern"', false)
            ->assertSee('value="batik-solo-modern"', false);
    }

    public function test_register_rejects_missing_terms_acceptance(): void
    {
        $response = $this->from('/merchant/register')->post('/merchant/register', [
            'name' => 'Merchant Without Consent',
            'store' => 'No Consent Store',
            'email' => 'no-consent@example.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
        ]);

        $response
            ->assertRedirect('/merchant/register')
            ->assertSessionHasErrors([
                'terms_accepted' => 'Anda harus menyetujui Syarat Layanan dan Kebijakan Privasi.',
            ]);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'no-consent@example.test']);
    }

    public function test_register_rejects_mismatched_password_confirmation(): void
    {
        $response = $this->from('/merchant/register')->post('/merchant/register', [
            'name' => 'Merchant Password Check',
            'store' => 'Password Check Store',
            'email' => 'password-check@example.test',
            'password' => 'secret1234',
            'password_confirmation' => 'different1234',
            'terms_accepted' => '1',
        ]);

        $response
            ->assertRedirect('/merchant/register')
            ->assertSessionHasErrors('password');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'password-check@example.test']);
    }

    public function test_merchant_login_and_registration_routes_use_dedicated_rate_limiters(): void
    {
        $this->assertContains(
            'throttle:merchant-login',
            Route::getRoutes()->getByName('merchant.login.store')?->middleware() ?? [],
        );
        $this->assertContains(
            'throttle:merchant-registration',
            Route::getRoutes()->getByName('merchant.register.store')?->middleware() ?? [],
        );
        $this->assertContains(
            'throttle:pending-registration-verification',
            Route::getRoutes()->getByName('merchant.registration.verify')?->middleware() ?? [],
        );
        $this->assertContains(
            'throttle:pending-registration-resend',
            Route::getRoutes()->getByName('merchant.registration.resend')?->middleware() ?? [],
        );
    }

    public function test_login_is_rate_limited_by_normalized_email_and_ip_with_retry_time(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->from('/merchant/login')->post('/merchant/login', [
                'email' => '  RATE-LIMITED@EXAMPLE.TEST ',
                'password' => 'wrong-password',
            ])->assertRedirect('/merchant/login');
        }

        $response = $this->from('/merchant/login')->post('/merchant/login', [
            'email' => 'rate-limited@example.test',
            'password' => 'wrong-password',
        ]);

        $response
            ->assertRedirect('/merchant/login')
            ->assertSessionHasErrors('email')
            ->assertHeader('Retry-After');

        $message = session('errors')?->first('email') ?? '';
        self::assertStringContainsString('Please try again in', $message);
        self::assertStringContainsString('seconds', $message);
    }

    public function test_successful_login_clears_previous_failed_login_attempts(): void
    {
        $user = User::factory()->create([
            'email' => 'reset-limit@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            $this->post('/merchant/login', [
                'email' => 'reset-limit@example.test',
                'password' => 'wrong-password',
            ]);
        }

        $this->post('/merchant/login', [
            'email' => 'reset-limit@example.test',
            'password' => 'secret1234',
        ])->assertRedirect('/admin/create-store');

        $this->post('/merchant/logout');

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->from('/merchant/login')->post('/merchant/login', [
                'email' => 'reset-limit@example.test',
                'password' => 'wrong-password',
            ])->assertRedirect('/merchant/login');
        }

        $this->from('/merchant/login')->post('/merchant/login', [
            'email' => 'reset-limit@example.test',
            'password' => 'wrong-password',
        ])->assertHeader('Retry-After');
    }

    public function test_registration_is_limited_to_three_attempts_per_ip_per_hour(): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->from('/merchant/register')->post('/merchant/register', [
                'name' => '',
                'email' => "attempt-{$attempt}@example.test",
                'password' => '',
                'password_confirmation' => '',
                'terms_accepted' => '1',
            ])->assertRedirect('/merchant/register');
        }

        $response = $this->from('/merchant/register')->post('/merchant/register', [
            'name' => 'Fourth Attempt',
            'email' => 'attempt-4@example.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'terms_accepted' => '1',
        ]);

        $response
            ->assertRedirect('/merchant/register')
            ->assertSessionHasErrors('email')
            ->assertHeader('Retry-After');

        $message = session('errors')?->first('email') ?? '';
        self::assertStringContainsString('Please try again in', $message);
        self::assertStringContainsString('minutes', $message);

        $this->assertDatabaseMissing('users', ['email' => 'attempt-4@example.test']);
    }

    public function test_register_sends_merchant_verification_email_via_resend_platform_sender(): void
    {
        config()->set('services.resend.key', 'test-resend-api-key');

        Http::preventStrayRequests();
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'email_merchant_verify_123'], 200),
        ]);

        $response = $this->post('/merchant/register', [
            'name' => 'Merchant Verify',
            'store' => 'Merchant Verify Store',
            'email' => 'merchant-verify@example.com',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'terms_accepted' => '1',
        ]);

        $response->assertRedirect('/merchant/register');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'merchant-verify@example.com']);

        Http::assertSent(function (HttpRequest $request): bool {
            $payload = $request->data();
            $html = (string) data_get($payload, 'html');
            $text = (string) data_get($payload, 'text');

            return $request->url() === 'https://api.resend.com/emails'
                && $request->hasHeader('Authorization', 'Bearer test-resend-api-key')
                && data_get($payload, 'from') === 'Shopindy <support@shopindy.email>'
                && data_get($payload, 'to.0') === 'merchant-verify@example.com'
                && data_get($payload, 'reply_to') === 'support@shopindy.com'
                && data_get($payload, 'subject') === 'Your Shopindy verification code'
                && preg_match('/\b\d{6}\b/', $html) === 1
                && preg_match('/\b\d{6}\b/', $text) === 1
                && data_get($payload, 'tags.1.value') === 'merchant_registration_code';
        });
    }

    public function test_login_redirects_to_create_store_when_user_has_no_store_membership(): void
    {
        $user = User::factory()->create([
            'email' => 'nostore@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        $response = $this->post('/merchant/login', [
            'email' => 'nostore@example.test',
            'password' => 'secret1234',
        ]);

        $response->assertRedirect('/admin/create-store');
        $this->assertAuthenticatedAs($user);
    }

    public function test_unverified_merchant_can_sign_in_but_is_gated_before_create_store(): void
    {
        $user = User::factory()->create([
            'email' => 'unverified@example.test',
            'password' => Hash::make('secret1234'),
            'email_verified_at' => null,
        ]);

        $response = $this->post('/merchant/login', [
            'email' => 'unverified@example.test',
            'password' => 'secret1234',
        ]);

        $response->assertRedirect('/admin/create-store');
        $this->assertAuthenticatedAs($user);

        $this->get('/admin/create-store')
            ->assertRedirect('/merchant/verification-required');

        $this->get('/merchant/verification-required')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('Merchant/Auth/VerifyEmail', false)
                ->where('email', 'unverified@example.test')
                ->where('routes.resend', '/merchant/email/verification-notification'));
    }

    public function test_login_redirects_to_onboarding_when_user_has_store_membership(): void
    {
        $user = User::factory()->create([
            'email' => 'hasstore@example.test',
            'password' => Hash::make('secret1234'),
        ]);
        $this->createStoreForUser($user, 'tokoku');

        $response = $this->post('/merchant/login', [
            'email' => 'hasstore@example.test',
            'password' => 'secret1234',
        ]);

        $response->assertRedirect('/admin/onboarding');
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_returns_merchant_to_intended_admin_page(): void
    {
        $user = User::factory()->create([
            'email' => 'deep-link@example.test',
            'password' => Hash::make('secret1234'),
        ]);
        $this->createStoreForUser($user, 'deep-link-store');

        $this->get('/admin/orders')
            ->assertRedirect(route('merchant.login'));

        $this->post('/merchant/login', [
            'email' => 'deep-link@example.test',
            'password' => 'secret1234',
        ])->assertRedirect(url('/admin/orders'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_filament_admin_logout_redirects_directly_to_merchant_login(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'logout-store');

        $this->actingAs($user)
            ->post('/admin/logout')
            ->assertRedirect(route('merchant.login'));

        $this->assertGuest();
    }

    public function test_filament_platform_logout_still_redirects_to_platform_login(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)
            ->post('/platform/logout')
            ->assertRedirect(route('filament.platform.auth.login'));

        $this->assertGuest();
    }

    public function test_unverified_merchant_with_store_sees_verification_banner_in_admin_shell(): void
    {
        $user = User::factory()->create([
            'email' => 'store-owner@example.test',
            'email_verified_at' => null,
        ]);
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->get('/admin/onboarding')
            ->assertOk()
            ->assertSee(__('Verify your email address'))
            ->assertSee(__('Dismiss banner'))
            ->assertSee(__('Resend verification email'))
            ->assertSee('border-primary-200', false)
            ->assertSee('bg-primary-50', false);
    }

    public function test_dismissed_verification_banner_stays_hidden_for_current_session(): void
    {
        $user = User::factory()->create([
            'email' => 'store-owner-dismiss@example.test',
            'email_verified_at' => null,
        ]);
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->post('/admin/banners/dismiss', [
                'banner' => 'email_verification',
            ])
            ->assertRedirect();

        $this->actingAs($user)
            ->get('/admin/onboarding')
            ->assertOk()
            ->assertDontSee(__('Verify your email address'))
            ->assertDontSee(__('Resend verification email'));
    }

    public function test_login_shows_error_for_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'merchant@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        $response = $this->from('/merchant/login')->post('/merchant/login', [
            'email' => 'merchant@example.test',
            'password' => 'not-the-right-password',
        ]);

        $response->assertRedirect('/merchant/login');
        $response->assertSessionHasErrors(['email']);
        $this->assertGuest();
    }

    public function test_forgot_password_sends_reset_link_via_resend_platform_sender(): void
    {
        config()->set('services.resend.key', 'test-resend-api-key');

        Http::preventStrayRequests();
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'email_merchant_reset_123'], 200),
        ]);

        $user = User::factory()->create([
            'email' => 'forgot@example.test',
        ]);

        $response = $this->from('/merchant/forgot-password')->post('/merchant/forgot-password', [
            'email' => 'forgot@example.test',
        ]);

        $response->assertRedirect('/merchant/forgot-password');
        $response->assertSessionHas('status', self::PASSWORD_RESET_STATUS);

        Http::assertSent(function (HttpRequest $request) use ($user): bool {
            $payload = $request->data();
            $html = (string) data_get($payload, 'html');
            $text = (string) data_get($payload, 'text');

            return $request->url() === 'https://api.resend.com/emails'
                && $request->hasHeader('Authorization', 'Bearer test-resend-api-key')
                && data_get($payload, 'from') === 'Shopindy <support@shopindy.email>'
                && data_get($payload, 'to.0') === $user->email
                && data_get($payload, 'reply_to') === 'support@shopindy.com'
                && data_get($payload, 'subject') === 'Reset your Shopindy password'
                && str_contains($html, '/merchant/reset-password/')
                && str_contains($html, 'email=forgot%40example.test')
                && str_contains($text, '/merchant/reset-password/')
                && str_contains($text, 'email=forgot%40example.test');
        });
    }

    public function test_forgot_password_returns_neutral_success_for_unknown_email(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'unexpected'], 200),
        ]);

        $response = $this->from('/merchant/forgot-password')->post('/merchant/forgot-password', [
            'email' => 'missing@example.test',
        ]);

        $response->assertRedirect('/merchant/forgot-password');
        $response->assertSessionHas('status', self::PASSWORD_RESET_STATUS);
        $response->assertSessionDoesntHaveErrors();

        Http::assertNothingSent();
    }

    public function test_forgot_password_requests_are_rate_limited(): void
    {
        Cache::flush();

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.10'])
                ->from('/merchant/forgot-password')
                ->post('/merchant/forgot-password', [
                    'email' => 'throttled@example.test',
                ])->assertSessionHas('status', self::PASSWORD_RESET_STATUS);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.10'])
            ->from('/merchant/forgot-password')
            ->post('/merchant/forgot-password', [
                'email' => 'throttled@example.test',
            ])->assertTooManyRequests();
    }

    public function test_reset_password_updates_password_and_redirects_to_login_with_success_message(): void
    {
        $user = User::factory()->create([
            'email' => 'reset@example.test',
            'password' => Hash::make('old-password'),
        ]);

        $token = Password::broker()->createToken($user);

        $response = $this->post('/merchant/reset-password', [
            'token' => $token,
            'email' => 'reset@example.test',
            'password' => 'New-password-123',
            'password_confirmation' => 'New-password-123',
        ]);

        $response->assertRedirect('/merchant/login');
        $response->assertSessionHas('status', 'Your password has been reset.');

        $user->refresh();

        self::assertTrue(Hash::check('New-password-123', $user->password));
    }

    public function test_guest_reaching_admin_create_store_is_redirected_to_merchant_login(): void
    {
        $this->get('/admin/create-store')->assertRedirect('/merchant/login');
    }

    public function test_signed_merchant_verification_link_marks_email_verified(): void
    {
        $user = User::factory()->create([
            'email' => 'verify-me@example.test',
            'email_verified_at' => null,
        ]);

        $verificationUrl = URL::temporarySignedRoute(
            'merchant.verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->email),
            ],
        );

        $this->actingAs($user)
            ->get($verificationUrl)
            ->assertRedirect('/admin/create-store');

        $user->refresh();

        $this->assertNotNull($user->email_verified_at);
    }

    public function test_logged_in_merchant_clicking_signed_verification_link_sees_visible_success_message_on_admin_page(): void
    {
        $user = User::factory()->create([
            'email' => 'visible-success@example.test',
            'email_verified_at' => null,
        ]);
        $this->createStoreForUser($user, 'verifiedstore');

        $verificationUrl = URL::temporarySignedRoute(
            'merchant.verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->email),
            ],
        );

        $this->actingAs($user);

        $response = $this->get($verificationUrl);

        $response->assertRedirect('/admin/onboarding');

        $this->followRedirects($response)
            ->assertSee('Your email address has been verified.');
    }

    public function test_guest_clicking_signed_merchant_verification_link_marks_email_verified_and_redirects_to_login_with_success_message(): void
    {
        $user = User::factory()->create([
            'email' => 'guest-verify@example.test',
            'email_verified_at' => null,
        ]);

        $verificationUrl = URL::temporarySignedRoute(
            'merchant.verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->email),
            ],
        );

        $this->get($verificationUrl)
            ->assertRedirect('/merchant/login');

        $this->followRedirects($this->get($verificationUrl))
            ->assertSee('Your email address has been verified.');

        $user->refresh();

        $this->assertNotNull($user->email_verified_at);
    }

    public function test_tampered_merchant_verification_link_is_rejected(): void
    {
        $user = User::factory()->create([
            'email' => 'tamper@example.test',
            'email_verified_at' => null,
        ]);

        $verificationUrl = URL::temporarySignedRoute(
            'merchant.verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->email),
            ],
        );

        $tamperedUrl = str_replace(sha1($user->email), 'not-the-right-hash', $verificationUrl);

        $this->actingAs($user)
            ->get($tamperedUrl)
            ->assertForbidden();

        $user->refresh();

        $this->assertNull($user->email_verified_at);
    }

    public function test_unverified_merchant_can_resend_verification_email(): void
    {
        config()->set('services.resend.key', 'test-resend-api-key');

        Http::preventStrayRequests();
        Http::fake([
            'https://api.resend.com/emails' => Http::response(['id' => 'email_resend_verify_123'], 200),
        ]);

        $user = User::factory()->create([
            'email' => 'resend@example.test',
            'email_verified_at' => null,
        ]);

        $this->actingAs($user)
            ->post('/merchant/email/verification-notification')
            ->assertRedirect('/admin/create-store');

        Http::assertSentCount(1);
        Http::assertSent(fn (HttpRequest $request): bool => data_get($request->data(), 'to.0') === 'resend@example.test');
    }

    private function createStoreForUser(User $user, string $handle): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
            'contact_email' => null,
            'contact_phone' => null,
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $handle.'.localhost',
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        return $store;
    }
}
