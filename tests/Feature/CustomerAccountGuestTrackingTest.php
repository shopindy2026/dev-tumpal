<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\ManagedDomain;
use App\Models\Order;
use App\Models\OrderAddress;
use App\Models\OrderItem;
use App\Models\OrderShipment;
use App\Models\OrderShippingLine;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CustomerPasswordResetService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\ResendEmailClient;
use App\Services\StoreThemeService;
use App\Services\SystemSettingsService;
use App\Services\XenditGetPaymentStatusService;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\TestCase;

class CustomerAccountGuestTrackingTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD_RESET_STATUS = 'If this email is registered, we\'ll send a password reset link.';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.resend.key', 'test-resend-api-key');
        config()->set('services.resend.base_url', 'https://api.resend.com');

        Http::fake(function (HttpRequest $request) {
            $payload = json_decode($request->body(), true) ?? [];

            return match (true) {
                $request->method() === 'POST' && $request->url() === 'https://api.resend.com/emails' => Http::response([
                    'id' => 'email_customer_reset_123',
                ], 200),
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/v2/accounts' => Http::response([
                    'id' => 'subacct-'.$payload['metadata']['store_id'],
                    'status' => 'ACTIVE',
                ], 200),
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/sessions' => Http::response([
                    'id' => 'sess-'.$payload['metadata']['payment_attempt_id'],
                    'status' => 'ACTIVE',
                    'payment_link_url' => 'https://checkout.xendit.test/sessions/'.$payload['metadata']['payment_attempt_id'],
                    'payment_request_id' => 'pr-'.$payload['metadata']['payment_attempt_id'],
                    'expires_at' => now()->addDay()->toIso8601String(),
                ], 200),
                default => Http::response([], 404),
            };
        });
    }

    public function test_storefront_customer_registration_creates_customer_and_not_user(): void
    {
        $store = $this->createPublishedStore();

        $response = $this->post($this->tenantUrl('/account/register'), [
            'name' => 'Customer One',
            'email' => 'customer@example.com',
            'password' => 'SecretPass1',
            'password_confirmation' => 'SecretPass1',
        ]);

        $customer = Customer::query()
            ->where('store_id', $store->id)
            ->where('email', 'customer@example.com')
            ->first();

        $response->assertRedirect('/account');
        $this->assertNotNull($customer);
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->assertDatabaseMissing('users', [
            'email' => 'customer@example.com',
        ]);
    }

    public function test_storefront_customer_login_authenticates_customers_not_users(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'email' => 'customer@example.com',
            'password' => 'secret-pass',
        ]);

        User::factory()->create([
            'email' => 'customer@example.com',
            'password' => 'other-pass',
        ]);

        $this->post($this->tenantUrl('/account/login'), [
            'email' => $customer->email,
            'password' => 'other-pass',
        ])->assertSessionHasErrors([
            'email' => 'These credentials do not match our records.',
        ]);

        $this->post($this->tenantUrl('/account/login'), [
            'email' => strtoupper($customer->email),
            'password' => 'secret-pass',
            'remember' => '1',
        ])->assertRedirect('/account');

        $this->assertAuthenticatedAs($customer->fresh(), 'customer');
    }

    public function test_byo_storefront_login_uses_host_only_session_cookie_when_platform_session_domain_is_configured(): void
    {
        config()->set('session.domain', '.shopindy.test');
        config()->set('session.base_domain', '.shopindy.test');

        $store = $this->createPublishedStore(handle: 'tokoku', hostname: 'tokoku.shopindy.test');
        $customer = $this->createCustomer($store, [
            'email' => 'customer@example.com',
            'password' => 'secret-pass',
        ]);

        StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->update(['is_primary' => false]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.test',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $response = $this->get($this->tenantUrl('/account/login', 'brand.test'));

        $response->assertOk();

        $sessionCookie = collect($response->headers->getCookies())
            ->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));
        $csrfToken = data_get($response->viewData('page'), 'props.csrfToken');

        $this->assertNotNull($sessionCookie);
        $this->assertNull($sessionCookie->getDomain());
        $this->assertIsString($csrfToken);

        $this->withMiddleware(VerifyCsrfToken::class)
            ->withUnencryptedCookie($sessionCookie->getName(), $sessionCookie->getValue())
            ->post($this->tenantUrl('/account/login', 'brand.test'), [
                '_token' => $csrfToken,
                'email' => $customer->email,
                'password' => 'secret-pass',
            ])
            ->assertRedirect('/account');

        $this->assertAuthenticatedAs($customer->fresh(), 'customer');
    }

    public function test_shopindy_purchased_storefront_login_uses_host_only_session_cookie_when_platform_session_domain_is_configured(): void
    {
        config()->set('session.domain', '.shopindy.test');
        config()->set('session.base_domain', '.shopindy.test');

        $store = $this->createPublishedStore(handle: 'tokoku', hostname: 'tokoku.shopindy.test');
        $customer = $this->createCustomer($store, [
            'email' => 'customer@example.com',
            'password' => 'secret-pass',
        ]);
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.test',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-brand-test',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
            'activated_at' => now(),
        ]);

        StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->update(['is_primary' => false]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $managedDomain->domain_name,
            'managed_domain_id' => $managedDomain->id,
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $response = $this->get($this->tenantUrl('/account/login', 'brand.test'));

        $response->assertOk();

        $sessionCookie = collect($response->headers->getCookies())
            ->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));
        $csrfToken = data_get($response->viewData('page'), 'props.csrfToken');

        $this->assertNotNull($sessionCookie);
        $this->assertNull($sessionCookie->getDomain());
        $this->assertIsString($csrfToken);

        $this->withMiddleware(VerifyCsrfToken::class)
            ->withUnencryptedCookie($sessionCookie->getName(), $sessionCookie->getValue())
            ->post($this->tenantUrl('/account/login', 'brand.test'), [
                '_token' => $csrfToken,
                'email' => $customer->email,
                'password' => 'secret-pass',
            ])
            ->assertRedirect('/account');

        $this->assertAuthenticatedAs($customer->fresh(), 'customer');
    }

    public function test_guest_account_dashboard_redirects_to_customer_login_not_merchant_login(): void
    {
        $this->createPublishedStore();

        $this->get($this->tenantUrl('/account'))
            ->assertRedirect('/account/login');
    }

    public function test_customer_registered_on_store_a_cannot_log_in_on_store_b(): void
    {
        $storeA = $this->createPublishedStore(handle: 'storea', hostname: 'storea.localhost');
        $this->createPublishedStore(handle: 'storeb', hostname: 'storeb.localhost');

        $customer = $this->createCustomer($storeA, [
            'email' => 'shared@example.com',
            'password' => 'secret-pass',
        ]);

        $this->post($this->tenantUrl('/account/login', 'storeb.localhost'), [
            'email' => $customer->email,
            'password' => 'secret-pass',
        ])->assertSessionHasErrors([
            'email' => 'These credentials do not match our records.',
        ]);

        $this->assertGuest('customer');
    }

    public function test_customer_registered_on_store_b_cannot_log_in_on_store_a(): void
    {
        $this->createPublishedStore(handle: 'storea', hostname: 'storea.localhost');
        $storeB = $this->createPublishedStore(handle: 'storeb', hostname: 'storeb.localhost');

        $customer = $this->createCustomer($storeB, [
            'email' => 'shared@example.com',
            'password' => 'secret-pass',
        ]);

        $this->post($this->tenantUrl('/account/login', 'storea.localhost'), [
            'email' => $customer->email,
            'password' => 'secret-pass',
        ])->assertSessionHasErrors([
            'email' => 'These credentials do not match our records.',
        ]);

        $this->assertGuest('customer');
    }

    public function test_same_email_can_exist_in_multiple_stores_and_each_login_only_works_on_its_own_store(): void
    {
        $storeA = $this->createPublishedStore(handle: 'storea', hostname: 'storea.localhost');
        $storeB = $this->createPublishedStore(handle: 'storeb', hostname: 'storeb.localhost');

        $customerA = $this->createCustomer($storeA, [
            'email' => 'same@example.com',
            'password' => 'alpha-pass',
        ]);

        $customerB = $this->createCustomer($storeB, [
            'email' => 'same@example.com',
            'password' => 'beta-pass',
        ]);

        $this->post($this->tenantUrl('/account/login', 'storea.localhost'), [
            'email' => 'same@example.com',
            'password' => 'alpha-pass',
        ])->assertRedirect('/account');

        $this->assertAuthenticatedAs($customerA->fresh(), 'customer');

        $this->post($this->tenantUrl('/account/login', 'storeb.localhost'), [
            'email' => 'same@example.com',
            'password' => 'alpha-pass',
        ])->assertSessionHasErrors([
            'email' => 'These credentials do not match our records.',
        ]);

        $this->assertGuest('customer');

        $this->post($this->tenantUrl('/account/login', 'storeb.localhost'), [
            'email' => 'same@example.com',
            'password' => 'beta-pass',
        ])->assertRedirect('/account');

        $this->assertAuthenticatedAs($customerB->fresh(), 'customer');
    }

    public function test_authenticated_customer_is_redirected_away_from_storefront_auth_pages(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'password' => 'secret-pass',
        ]);

        $this->actingAs($customer, 'customer')
            ->get($this->tenantUrl('/account/login'))
            ->assertRedirect('/account');

        $this->actingAs($customer, 'customer')
            ->get($this->tenantUrl('/account/register'))
            ->assertRedirect('/account');

        $this->actingAs($customer, 'customer')
            ->get($this->tenantUrl('/account/forgot-password'))
            ->assertRedirect('/account');
    }

    public function test_customer_can_request_and_reset_password_from_the_storefront(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'email' => 'customer@example.com',
            'password' => 'secret-pass',
        ]);

        $resetUrl = null;

        $this->post($this->tenantUrl('/account/forgot-password'), [
            'email' => $customer->email,
        ])->assertSessionHas('status', self::PASSWORD_RESET_STATUS);

        Http::assertSent(function (HttpRequest $request) use ($customer, &$resetUrl): bool {
            if ($request->url() !== 'https://api.resend.com/emails') {
                return false;
            }

            $payload = $request->data();
            $text = (string) data_get($payload, 'text');
            $resetUrl = $this->extractResetUrl($text);

            return $request->hasHeader('Authorization', 'Bearer test-resend-api-key')
                && data_get($payload, 'from') === 'Tokoku via Shopindy <notifications@shopindy.email>'
                && data_get($payload, 'to.0') === $customer->email
                && data_get($payload, 'reply_to') === 'support@tokoku.test'
                && data_get($payload, 'subject') === 'Reset your Tokoku password'
                && str_contains((string) data_get($payload, 'html'), 'http://tokoku.localhost/account/reset-password/')
                && str_contains($text, 'http://tokoku.localhost/account/reset-password/')
                && str_contains($text, 'email=customer%40example.com');
        });

        $this->assertNotNull($resetUrl);

        $path = (string) parse_url($resetUrl, PHP_URL_PATH);
        $token = basename($path);
        parse_str((string) parse_url($resetUrl, PHP_URL_QUERY), $query);

        $this->post($this->tenantUrl('/account/reset-password'), [
            'token' => $token,
            'email' => $query['email'],
            'password' => 'NewSecret1',
            'password_confirmation' => 'NewSecret1',
        ])
            ->assertRedirect('/account/login')
            ->assertSessionHas('status', 'Your password has been reset.');

        $this->assertTrue(Hash::check('NewSecret1', (string) $customer->fresh()->password));
    }

    public function test_forgot_password_on_foreign_store_does_not_send_notification_or_authenticate_customer(): void
    {
        $storeA = $this->createPublishedStore(handle: 'storea', hostname: 'storea.localhost');
        $this->createPublishedStore(handle: 'storeb', hostname: 'storeb.localhost');
        $customer = $this->createCustomer($storeA, [
            'email' => 'customer@example.com',
            'password' => 'secret-pass',
        ]);

        $this->post($this->tenantUrl('/account/forgot-password', 'storeb.localhost'), [
            'email' => $customer->email,
        ])->assertSessionHas('status', self::PASSWORD_RESET_STATUS);

        Http::assertNotSent(fn (HttpRequest $request): bool => $request->url() === 'https://api.resend.com/emails');
        $this->assertGuest('customer');
    }

    public function test_reset_password_token_from_one_store_cannot_be_used_on_another_store(): void
    {
        $storeA = $this->createPublishedStore(handle: 'storea', hostname: 'storea.localhost');
        $this->createPublishedStore(handle: 'storeb', hostname: 'storeb.localhost');
        $customer = $this->createCustomer($storeA, [
            'email' => 'customer@example.com',
            'password' => 'secret-pass',
        ]);

        $resetUrl = null;

        $this->post($this->tenantUrl('/account/forgot-password', 'storea.localhost'), [
            'email' => $customer->email,
        ])->assertSessionHas('status', self::PASSWORD_RESET_STATUS);

        Http::assertSent(function (HttpRequest $request) use (&$resetUrl): bool {
            if ($request->url() !== 'https://api.resend.com/emails') {
                return false;
            }

            $resetUrl = $this->extractResetUrl((string) data_get($request->data(), 'text'));

            return $resetUrl !== null
                && str_contains($resetUrl, 'http://storea.localhost/account/reset-password/');
        });

        $this->assertNotNull($resetUrl);

        $path = (string) parse_url($resetUrl, PHP_URL_PATH);
        $token = basename($path);
        parse_str((string) parse_url($resetUrl, PHP_URL_QUERY), $query);

        $this->post($this->tenantUrl('/account/reset-password', 'storeb.localhost'), [
            'token' => $token,
            'email' => $query['email'],
            'password' => 'NewSecret1',
            'password_confirmation' => 'NewSecret1',
        ])
            ->assertSessionHasErrors(['email' => 'This password reset link is invalid or has expired.']);

        $this->assertTrue(Hash::check('secret-pass', (string) $customer->fresh()->password));
        $this->assertGuest('customer');
    }

    public function test_customer_forgot_password_returns_neutral_success_for_unknown_email(): void
    {
        $this->createPublishedStore();

        $this->post($this->tenantUrl('/account/forgot-password'), [
            'email' => 'missing@example.com',
        ])
            ->assertSessionHas('status', self::PASSWORD_RESET_STATUS)
            ->assertSessionDoesntHaveErrors();

        Http::assertNotSent(fn (HttpRequest $request): bool => $request->url() === 'https://api.resend.com/emails');
    }

    public function test_customer_forgot_password_requests_are_rate_limited(): void
    {
        $this->createPublishedStore();
        Cache::flush();

        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.20'])
                ->post($this->tenantUrl('/account/forgot-password'), [
                    'email' => 'throttled@example.com',
                ])->assertSessionHas('status', self::PASSWORD_RESET_STATUS);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.10.10.20'])
            ->post($this->tenantUrl('/account/forgot-password'), [
                'email' => 'throttled@example.com',
            ])->assertTooManyRequests();
    }

    public function test_customer_reset_token_is_not_created_when_email_sending_is_disabled(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'email' => 'disabled@example.com',
            'password' => 'secret-pass',
        ]);

        app(SystemSettingsService::class)->set('email.email_sending_enabled', false, null, 'email', 'boolean');

        $this->post($this->tenantUrl('/account/forgot-password'), [
            'email' => $customer->email,
        ])->assertSessionHas('status', self::PASSWORD_RESET_STATUS);

        $this->assertFalse(DB::table('customer_password_reset_tokens')
            ->where('store_id', $store->id)
            ->where('email', 'disabled@example.com')
            ->exists());

        Http::assertNotSent(fn (HttpRequest $request): bool => $request->url() === 'https://api.resend.com/emails');
    }

    public function test_customer_reset_token_is_deleted_when_email_send_fails(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'email' => 'failure@example.com',
            'password' => 'secret-pass',
        ]);

        $this->mock(ResendEmailClient::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Resend email failed with status 500'));

        $exception = null;

        try {
            app(CustomerPasswordResetService::class)->sendResetLink(
                $store,
                (string) $customer->email,
                'http://tokoku.localhost',
            );
        } catch (RuntimeException $caught) {
            $exception = $caught;
        }

        $this->assertNotNull($exception);
        $this->assertStringContainsString('Resend email failed', $exception->getMessage());

        $this->assertFalse(DB::table('customer_password_reset_tokens')
            ->where('store_id', $store->id)
            ->where('email', 'failure@example.com')
            ->exists());
    }

    public function test_merchant_login_still_uses_users_and_customer_credentials_do_not_grant_admin_access(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'email' => 'shopper@example.com',
            'password' => 'secret-pass',
        ]);

        $this->post('/merchant/login', [
            'email' => $customer->email,
            'password' => 'secret-pass',
        ])->assertSessionHasErrors([
            'email' => 'These credentials do not match our records.',
        ]);

        $merchantUser = User::factory()->create([
            'email' => 'merchant@example.com',
            'password' => 'merchant-pass',
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $merchantUser->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        $this->post('/merchant/login', [
            'email' => $merchantUser->email,
            'password' => 'merchant-pass',
        ])->assertRedirect('/admin/onboarding');
    }

    public function test_account_dashboard_shows_verification_banner_and_only_current_store_orders(): void
    {
        $store = $this->createPublishedStore();
        $otherStore = $this->createPublishedStore(handle: 'other', hostname: 'other.localhost');
        $customer = $this->createCustomer($store, [
            'name' => 'Ayu Customer',
            'email' => 'ayu@example.com',
            'email_verified_at' => null,
            'password' => 'secret-pass',
        ]);
        $otherCustomer = $this->createCustomer($otherStore, [
            'name' => 'Ayu Customer',
            'email' => 'ayu@example.com',
            'password' => 'secret-pass',
        ]);

        $ownOrder = $this->createOrder($store, $customer, 'ORD-1001');
        $otherOrder = $this->createOrder($otherStore, $otherCustomer, 'ORD-2001');

        $response = $this->actingAs($customer, 'customer')->get($this->tenantUrl('/account'));

        $response
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'AccountDashboard')
                ->where('account.customer.name', 'Ayu Customer')
                ->where('account.customer.email', 'ayu@example.com')
                ->where('account.customer.emailVerifiedAt', null)
                ->where('account.orders.0.orderNumber', $ownOrder->order_number))
            ->assertDontSee($otherOrder->order_number);
    }

    public function test_customer_session_is_store_scoped_across_hosts(): void
    {
        $store = $this->createPublishedStore();
        $otherStore = $this->createPublishedStore(handle: 'other', hostname: 'other.localhost');

        $customer = $this->createCustomer($store, [
            'email' => 'same@example.com',
            'password' => 'secret-pass',
        ]);

        $this->createCustomer($otherStore, [
            'email' => 'same@example.com',
            'password' => 'other-pass',
        ]);

        $this->actingAs($customer, 'customer')
            ->get($this->tenantUrl('/account', 'other.localhost'))
            ->assertRedirect(route('storefront.account.login', absolute: false));

        $this->assertGuest('customer');
    }

    public function test_customer_can_view_their_own_order_detail_but_not_another_customers_order(): void
    {
        $store = $this->createPublishedStore();
        $ownerCustomer = $this->createCustomer($store, [
            'email' => 'owner@example.com',
            'password' => 'owner-pass',
        ]);
        $intruderCustomer = $this->createCustomer($store, [
            'email' => 'intruder@example.com',
            'password' => 'intruder-pass',
        ]);

        $ownOrder = $this->createOrder($store, $ownerCustomer, 'ORD-3001', paymentStatus: 'paid', fulfillmentStatus: 'shipped');
        $otherOrder = $this->createOrder($store, $intruderCustomer, 'ORD-3002');

        $this->actingAs($ownerCustomer, 'customer')
            ->get($this->tenantUrl('/account/orders/'.$ownOrder->order_number))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'AccountOrderShow')
                ->where('order.orderNumber', $ownOrder->order_number)
                ->where('order.statusLabel', $ownOrder->storefrontStatusLabel()));

        $this->actingAs($ownerCustomer, 'customer')
            ->get($this->tenantUrl('/account/orders/'.$otherOrder->order_number))
            ->assertNotFound();
    }

    public function test_guest_can_track_order_with_email_and_normalized_phone(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'name' => 'Guest Customer',
            'email' => 'guest@example.com',
            'phone_raw' => '081234567890',
            'phone_normalized' => PhoneNormalizer::normalize('081234567890'),
            'password' => null,
        ]);
        $order = $this->createOrder($store, $customer, 'ORD-4001', customerPhoneSnapshot: '081234567890');

        $this->post($this->tenantUrl('/track-order'), [
            'order_number' => $order->order_number,
            'contact' => 'guest@example.com',
        ])->assertRedirect('/orders/'.$order->order_number);

        $this->flushSession();

        $this->post($this->tenantUrl('/track-order'), [
            'order_number' => $order->order_number,
            'contact' => '6281234567890',
        ])->assertRedirect('/orders/'.$order->order_number);

        $this->get($this->tenantUrl('/orders/'.$order->order_number))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'OrderStatus')
                ->where('order.orderNumber', $order->order_number));
    }

    public function test_order_status_page_requires_guest_tracking_session_or_signed_in_owner(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'email' => 'customer@example.com',
            'password' => 'secret-pass',
        ]);
        $order = $this->createOrder($store, $customer, 'ORD-5001', paymentStatus: 'pending');

        $this->get($this->tenantUrl('/orders/'.$order->order_number))->assertNotFound();

        $this->actingAs($customer, 'customer')
            ->get($this->tenantUrl('/orders/'.$order->order_number))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'OrderStatus')
                ->where('order.orderNumber', $order->order_number)
                ->where('order.statusKey', 'pending')
                ->where('order.statusLabel', __('Awaiting Payment')));
    }

    public function test_customer_account_order_detail_shows_selected_channel_for_local_instruction_attempts(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'email' => 'customer@example.com',
            'password' => 'secret-pass',
        ]);
        $order = $this->createOrder($store, $customer, 'ORD-5002', paymentStatus: 'pending');
        $attempt = $order->latestVisiblePaymentAttempt();

        $attempt?->forceFill([
            'payment_method_code' => PaymentAttempt::METHOD_XENDIT_PAYMENT_REQUEST,
            'xendit_channel_code' => 'QRIS',
            'customer_instruction_mode' => PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION,
            'customer_instruction_payload_json' => [
                'type' => 'qris',
                'descriptor' => 'QR_STRING',
                'value' => '00020101021226690016COM.NOBUBANK.WWW01189360050300000879140214555500000000000303UMI51440014ID.CO.QRIS.WWW0215ID20260000000010303UMI5204541153033605802ID5912TOKOKU STORE6007JAKARTA61051234562070703A0163041D3F',
                'expires_at' => now()->addHour()->toIso8601String(),
            ],
            'provider_checkout_url' => null,
        ])->save();

        $this->actingAs($customer, 'customer')
            ->get($this->tenantUrl('/account/orders/'.$order->order_number))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'AccountOrderShow')
                ->where('order.orderNumber', $order->order_number)
                ->where('order.paymentPresentation.page_mode', 'local_instruction')
                ->where('order.paymentPresentation.selected_channel_label', 'QRIS')
                ->where('order.latestVisiblePaymentAttempt.providerCheckoutUrl', null));
    }

    public function test_paid_local_instruction_attempt_does_not_prompt_customer_to_finish_payment(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'email' => 'customer@example.com',
            'password' => 'secret-pass',
        ]);
        $order = $this->createOrder($store, $customer, 'ORD-5003', paymentStatus: Order::PAYMENT_STATUS_PAID);
        $attempt = $order->latestVisiblePaymentAttempt();

        $attempt?->forceFill([
            'payment_method_code' => PaymentAttempt::METHOD_XENDIT_PAYMENT_REQUEST,
            'xendit_channel_code' => 'QRIS',
            'customer_instruction_mode' => PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION,
            'customer_instruction_payload_json' => [
                'type' => 'qris',
                'descriptor' => 'QR_STRING',
                'value' => '00020101021226690016COM.NOBUBANK.WWW01189360050300000879140214555500000000000303UMI51440014ID.CO.QRIS.WWW0215ID20260000000010303UMI5204541153033605802ID5912TOKOKU STORE6007JAKARTA61051234562070703A0163041D3F',
                'expires_at' => now()->addHour()->toIso8601String(),
            ],
            'provider_checkout_url' => null,
            'status' => PaymentAttempt::STATUS_PAID,
        ])->save();

        $this->actingAs($customer, 'customer')
            ->get($this->tenantUrl('/account/orders/'.$order->order_number))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'AccountOrderShow')
                ->where('order.orderNumber', $order->order_number)
                ->where('order.statusKey', 'paid')
                ->where('order.statusLabel', __('Paid'))
                ->where('order.paymentPresentation.page_mode', 'standard_status')
                ->where('order.paymentPresentation.instruction', null));
    }

    public function test_customer_account_order_detail_reconciles_a_completed_xendit_session_on_page_load(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store, [
            'email' => 'customer@example.com',
            'password' => 'secret-pass',
        ]);
        $order = $this->createOrder($store, $customer, 'ORD-5004', paymentStatus: 'pending');
        $attempt = $order->latestVisiblePaymentAttempt();

        $attempt?->forceFill([
            'payment_method_code' => PaymentAttempt::METHOD_XENDIT_PAYMENT_LINK,
            'xendit_session_id' => 'sess-'.$order->order_number,
            'xendit_channel_code' => 'DANA',
            'customer_instruction_mode' => PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT,
            'commission_percent' => '5.00',
            'xendit_split_rule_id' => 'splitru_dana_500',
            'status' => PaymentAttempt::STATUS_PENDING,
        ])->save();

        $this->mock(XenditGetPaymentStatusService::class, function ($mock) use ($attempt, $order): void {
            $mock->shouldReceive('get')
                ->once()
                ->withArgs(fn ($resolvedAttempt): bool => $resolvedAttempt instanceof PaymentAttempt && $resolvedAttempt->id === $attempt?->id)
                ->andReturn([
                    'id' => 'sess-'.$order->order_number,
                    'status' => 'COMPLETED',
                    'payment_id' => 'pay-'.$order->order_number,
                    'payment_request_id' => 'pr-'.$order->order_number,
                    'channel_code' => 'DANA',
                    'paid_amount' => 170000,
                    'processor_fee_amount' => 2500,
                ]);
        });

        $this->actingAs($customer, 'customer')
            ->get($this->tenantUrl('/account/orders/'.$order->order_number))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'AccountOrderShow')
                ->where('order.orderNumber', $order->order_number)
                ->where('order.statusKey', 'paid')
                ->where('order.statusLabel', __('Paid'))
                ->where('order.paymentPresentation.page_mode', 'standard_status'));

        $this->assertDatabaseHas('transactions', [
            'payment_attempt_id' => $attempt?->id,
        ]);
        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
        ]);
        $this->assertDatabaseHas('payment_attempts', [
            'id' => $attempt?->id,
            'status' => PaymentAttempt::STATUS_PAID,
            'xendit_latest_payment_id' => 'pay-'.$order->order_number,
        ]);
    }

    public function test_legacy_linked_customer_row_can_backfill_password_continuity_for_login(): void
    {
        $store = $this->createPublishedStore();
        $legacyUser = User::factory()->create([
            'email' => 'legacy@example.com',
            'password' => 'secret-pass',
        ]);

        $legacyCustomer = $this->createCustomer($store, [
            'user_id' => $legacyUser->id,
            'name' => 'Legacy Customer',
            'email' => $legacyUser->email,
            'phone_raw' => '081234567890',
            'phone_normalized' => PhoneNormalizer::normalize('081234567890'),
            'password' => null,
        ]);

        $this->post($this->tenantUrl('/account/login'), [
            'email' => $legacyUser->email,
            'password' => 'secret-pass',
        ])->assertRedirect('/account');

        $this->assertTrue(Hash::check('secret-pass', (string) $legacyCustomer->fresh()->password));
        $this->assertAuthenticatedAs($legacyCustomer->fresh(), 'customer');
    }

    public function test_legacy_storefront_user_without_customer_row_is_backfilled_into_customer_auth(): void
    {
        $store = $this->createPublishedStore();
        $legacyUser = User::factory()->create([
            'name' => 'Legacy Shopper',
            'email' => 'legacy-shopper@example.com',
            'password' => 'secret-pass',
        ]);

        $this->post($this->tenantUrl('/account/login'), [
            'email' => $legacyUser->email,
            'password' => 'secret-pass',
        ])->assertRedirect('/account');

        $customer = Customer::query()
            ->where('store_id', $store->id)
            ->where('email', $legacyUser->email)
            ->first();

        $this->assertNotNull($customer);
        $this->assertSame($legacyUser->id, $customer->user_id);
        $this->assertTrue(Hash::check('secret-pass', (string) $customer->password));
        $this->assertAuthenticatedAs($customer, 'customer');
    }

    public function test_merchant_user_is_not_auto_backfilled_into_customer_auth(): void
    {
        $store = $this->createPublishedStore();
        $merchantUser = User::factory()->create([
            'email' => 'merchant-only@example.com',
            'password' => 'merchant-pass',
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $merchantUser->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        $this->post($this->tenantUrl('/account/login'), [
            'email' => $merchantUser->email,
            'password' => 'merchant-pass',
        ])->assertSessionHasErrors([
            'email' => 'These credentials do not match our records.',
        ]);

        $this->assertDatabaseMissing('customers', [
            'store_id' => $store->id,
            'email' => $merchantUser->email,
        ]);
    }

    private function createPublishedStore(string $handle = 'tokoku', string $hostname = 'tokoku.localhost'): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => 'support@'.$handle.'.test',
            'contact_phone' => '628123456789',
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        app(StoreThemeService::class)->ensureForStore($store);
        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store);

        return $store;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCustomer(Store $store, array $attributes = []): Customer
    {
        $phoneRaw = fake()->unique()->numerify('08##########');

        $defaults = [
            'store_id' => $store->id,
            'user_id' => null,
            'name' => 'Customer Name',
            'email' => 'customer-'.fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'phone_raw' => $phoneRaw,
            'phone_normalized' => PhoneNormalizer::normalize($phoneRaw),
            'password' => 'secret-pass',
            'remember_token' => null,
            'whatsapp_opt_in' => true,
            'email_opt_in' => true,
        ];

        return Customer::query()->create(array_merge($defaults, $attributes));
    }

    private function extractResetUrl(string $text): ?string
    {
        preg_match('/https?:\\/\\/\\S+\\/account\\/reset-password\\/\\S+/', $text, $matches);

        return isset($matches[0]) ? rtrim($matches[0], " \t\n\r\0\x0B.") : null;
    }

    private function createOrder(
        Store $store,
        Customer $customer,
        string $orderNumber,
        string $paymentStatus = 'paid',
        string $fulfillmentStatus = 'unfulfilled',
        ?string $customerPhoneSnapshot = null,
    ): Order {
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Order Product '.$orderNumber,
            'slug' => strtolower($orderNumber).'-product',
            'description_html' => 'Product snapshot for '.$orderNumber,
            'product_type' => 'fashion',
            'has_variants' => false,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 150000,
            'compare_at_price_amount' => null,
            'weight_grams' => 250,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => $orderNumber,
            'customer_email_snapshot' => $customer->email,
            'customer_phone_snapshot' => $customerPhoneSnapshot ?? $customer->phone_raw,
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => $paymentStatus,
            'fulfillment_status' => $fulfillmentStatus,
            'items_subtotal_amount' => 150000,
            'discount_amount' => 0,
            'shipping_amount' => 20000,
            'total_amount' => 170000,
            'utm_source' => null,
            'utm_medium' => null,
            'utm_campaign' => null,
            'referrer' => null,
        ]);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'variant_id' => null,
            'title_snapshot' => $product->title,
            'variant_snapshot' => null,
            'unit_price_amount' => 150000,
            'quantity' => 1,
            'line_subtotal_amount' => 150000,
        ]);

        $defaults = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);
        $paidLikeStatuses = ['paid', 'partially_refunded', 'refunded'];
        $attemptPaidAt = in_array($paymentStatus, $paidLikeStatuses, true) ? now() : null;

        $paymentIntent = PaymentIntent::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'intent_number' => 'PI-'.$orderNumber,
            'amount' => 170000,
            'currency' => 'IDR',
            'status' => match ($paymentStatus) {
                'expired' => PaymentIntent::STATUS_EXPIRED,
                'paid', 'partially_refunded', 'refunded' => PaymentIntent::STATUS_PAID,
                default => PaymentIntent::STATUS_PAYMENT_PENDING,
            },
            'expires_at' => now()->addDay(),
            'paid_at' => $attemptPaidAt,
            'canceled_at' => null,
            'metadata_json' => ['order_number' => $orderNumber],
        ]);

        $paymentAttempt = PaymentAttempt::query()->create([
            'payment_intent_id' => $paymentIntent->id,
            'payment_provider_account_id' => $defaults['provider_account']->id,
            'attempt_number' => 1,
            'provider_code' => 'xendit',
            'payment_method_code' => in_array($paymentStatus, $paidLikeStatuses, true) ? 'virtual_account' : 'xendit_payment_link',
            'provider_reference_id' => 'sess-'.$orderNumber,
            'provider_payment_request_id' => 'pr-'.$orderNumber,
            'provider_checkout_url' => 'https://checkout.xendit.test/orders/'.$orderNumber,
            'status' => match ($paymentStatus) {
                'expired' => PaymentAttempt::STATUS_EXPIRED,
                'paid', 'partially_refunded', 'refunded' => PaymentAttempt::STATUS_PAID,
                default => PaymentAttempt::STATUS_PENDING,
            },
            'requested_amount' => 170000,
            'currency' => 'IDR',
            'expires_at' => now()->addDay(),
            'paid_at' => $attemptPaidAt,
            'expired_at' => $paymentStatus === 'expired' ? now() : null,
            'failed_at' => null,
            'request_payload_json' => ['source' => 'test_fixture'],
            'raw_response_json' => ['source' => 'test_fixture'],
        ]);

        if (in_array($paymentStatus, $paidLikeStatuses, true)) {
            Transaction::query()->create([
                'store_id' => $store->id,
                'order_id' => $order->id,
                'payment_intent_id' => $paymentIntent->id,
                'payment_attempt_id' => $paymentAttempt->id,
                'transaction_number' => 'TXN-'.$orderNumber,
                'provider_code' => 'manual_local',
                'provider_reference_id' => 'pay-'.$orderNumber,
                'provider_payment_request_id' => 'req-'.$orderNumber,
                'payment_method_code' => 'virtual_account',
                'gross_amount' => 170000,
                'provider_fee_amount' => 0,
                'platform_fee_amount' => 0,
                'net_amount' => 170000,
                'currency' => 'IDR',
                'fee_rule_version' => 1,
                'status' => match ($paymentStatus) {
                    'partially_refunded' => Transaction::STATUS_PARTIALLY_REFUNDED,
                    'refunded' => Transaction::STATUS_REFUNDED,
                    default => Transaction::STATUS_PAID,
                },
                'release_mode_snapshot' => 'delay_days',
                'release_delay_days_snapshot' => 7,
                'requires_manual_review_snapshot' => true,
                'release_status' => Transaction::RELEASE_PENDING,
                'expected_release_at' => now()->addDays(7),
                'released_to_available_at' => null,
                'paid_at' => $attemptPaidAt,
                'settled_at' => null,
                'metadata_json' => ['order_number' => $orderNumber],
            ]);
        }

        OrderAddress::query()->create([
            'order_id' => $order->id,
            'type' => 'shipping',
            'recipient_name' => $customer->name ?? 'Customer',
            'phone' => $customer->phone_raw,
            'address_line1' => 'Jl. Example No. 10',
            'address_line2' => null,
            'province_id' => 31,
            'city_id' => 3171,
            'subdistrict_id' => 3171010,
            'postal_code' => '10110',
        ]);

        OrderShippingLine::query()->create([
            'order_id' => $order->id,
            'courier_code' => 'jne',
            'service_code' => 'reg',
            'service_name' => 'JNE REG',
            'etd_text' => '2-3 days',
            'cost_amount' => 20000,
        ]);

        if ($fulfillmentStatus === 'shipped') {
            OrderShipment::query()->create([
                'order_id' => $order->id,
                'status' => 'shipped',
                'courier_name' => 'JNE',
                'tracking_number' => 'TRACK-'.$orderNumber,
                'shipped_at' => now()->subDay(),
            ]);
        }

        return $order;
    }

    private function tenantUrl(string $path, string $hostname = 'tokoku.localhost'): string
    {
        return 'http://'.$hostname.$path;
    }
}
