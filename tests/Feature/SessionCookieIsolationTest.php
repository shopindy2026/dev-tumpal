<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class SessionCookieIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://app.shopindy.test',
            'app.identity_domain_suffix' => 'app.shopindy.test',
            'session.cookie' => '__Host-shopindy-session',
            'session.domain' => '.shopindy.test',
            'session.path' => '/',
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'session.partitioned' => false,
        ]);
    }

    public function test_central_auth_uses_hardened_host_only_cookie(): void
    {
        $response = $this->get('https://app.shopindy.test/merchant/login');

        $response->assertOk();
        $cookie = $this->responseCookie($response, '__Host-shopindy-session');

        $this->assertHostOnlyHardenedCookie($cookie);
    }

    public function test_identity_storefront_uses_hardened_host_only_cookie(): void
    {
        $this->createPublishedStore('tokoku', 'tokoku.app.shopindy.test');

        $response = $this->get('https://tokoku.app.shopindy.test/account/login');

        $response->assertOk();
        $cookie = $this->responseCookie($response, '__Host-shopindy-session');

        $this->assertHostOnlyHardenedCookie($cookie);
    }

    public function test_byo_storefront_uses_the_same_host_only_storefront_policy(): void
    {
        $this->createPublishedStore('brand', 'brand.example.test');

        $response = $this->get('https://brand.example.test/account/login');

        $response->assertOk();
        $this->assertHostOnlyHardenedCookie(
            $this->responseCookie($response, '__Host-shopindy-session'),
        );
    }

    public function test_legacy_parent_session_domain_configuration_is_ignored(): void
    {
        config()->set('session.domain', '.shopindy.test');

        $centralCookie = $this->responseCookie(
            $this->get('https://app.shopindy.test/merchant/login'),
            '__Host-shopindy-session',
        );

        self::assertNull($centralCookie->getDomain());
        self::assertNull(config('session.domain'));
    }

    public function test_local_http_can_use_non_prefixed_non_secure_cookie_names(): void
    {
        config([
            'app.url' => 'http://localhost',
            'session.cookie' => 'shopindy-session',
            'session.secure' => false,
        ]);

        $response = $this->get('http://localhost/merchant/login');
        $cookie = $this->responseCookie($response, 'shopindy-session');

        self::assertFalse($cookie->isSecure());
        self::assertTrue($cookie->isHttpOnly());
        self::assertNull($cookie->getDomain());
        self::assertSame('lax', $cookie->getSameSite());
    }

    public function test_invalid_cookie_name_fails_closed(): void
    {
        config()->set('session.cookie', 'invalid;cookie');
        $this->withoutExceptionHandling();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The configured Shopindy session cookie name is invalid.');

        $this->get('https://app.shopindy.test/merchant/login');
    }

    public function test_host_prefixed_cookie_fails_closed_without_secure_configuration(): void
    {
        config()->set('session.secure', false);
        $this->withoutExceptionHandling();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage(
            '__Host- Shopindy session cookies require SESSION_SECURE_COOKIE=true and SESSION_PATH=/.',
        );

        $this->get('https://app.shopindy.test/merchant/login');
    }

    public function test_production_accepts_the_complete_hardened_cookie_policy(): void
    {
        $this->useProductionEnvironment();
        config()->set('session.encrypt', true);

        $response = $this->get('https://app.shopindy.test/merchant/login');

        $response->assertOk();
        $this->assertHostOnlyHardenedCookie(
            $this->responseCookie($response, '__Host-shopindy-session'),
        );
    }

    #[DataProvider('unsafeProductionSettings')]
    public function test_production_rejects_unsafe_cookie_settings(string $key, mixed $value, string $expectedMessage): void
    {
        $this->useProductionEnvironment();
        config([
            'session.encrypt' => true,
            $key => $value,
        ]);
        $this->withoutExceptionHandling();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage($expectedMessage);

        $this->get('https://app.shopindy.test/merchant/login');
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function unsafeProductionSettings(): array
    {
        return [
            'ordinary cookie name' => ['session.cookie', 'shopindy-session', 'SESSION_COOKIE must use the __Host- prefix'],
            'insecure cookie' => ['session.secure', false, 'SESSION_SECURE_COOKIE must be true'],
            'javascript-readable cookie' => ['session.http_only', false, 'SESSION_HTTP_ONLY must be true'],
            'scoped cookie path' => ['session.path', '/merchant', 'SESSION_PATH must be /'],
            'cross-site cookie' => ['session.same_site', 'none', 'SESSION_SAME_SITE must be lax'],
            'partitioned cookie' => ['session.partitioned', true, 'SESSION_PARTITIONED_COOKIE must be false'],
            'unencrypted session payload' => ['session.encrypt', false, 'SESSION_ENCRYPT must be true'],
        ];
    }

    private function assertHostOnlyHardenedCookie(Cookie $cookie): void
    {
        self::assertNull($cookie->getDomain());
        self::assertSame('/', $cookie->getPath());
        self::assertTrue($cookie->isSecure());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('lax', $cookie->getSameSite());
        self::assertFalse($cookie->isPartitioned());
    }

    private function useProductionEnvironment(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');
    }

    private function responseCookie(TestResponse $response, string $name): Cookie
    {
        $cookie = $this->findCookie($response, $name);

        self::assertInstanceOf(Cookie::class, $cookie, "Response did not contain {$name}.");

        return $cookie;
    }

    private function findCookie(TestResponse $response, string $name): ?Cookie
    {
        return collect($response->headers->getCookies())
            ->first(fn (Cookie $cookie): bool => $cookie->getName() === $name);
    }

    private function createPublishedStore(string $handle, string $hostname): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'published',
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => StoreDomain::TYPE_IDENTITY,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        return $store;
    }
}
