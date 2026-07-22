<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HttpSecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_responses_receive_basic_security_headers(): void
    {
        $this->get('/merchant/login')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Permissions-Policy', 'camera=(), geolocation=(), microphone=()')
            ->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');
    }

    public function test_merchant_authentication_pages_cannot_be_cached(): void
    {
        $response = $this->get('/merchant/login')
            ->assertOk()
            ->assertHeader('Pragma', 'no-cache')
            ->assertHeader('Expires', '0');

        $cacheControl = (string) $response->headers->get('Cache-Control');

        foreach (['no-store', 'private', 'max-age=0', 'must-revalidate'] as $directive) {
            self::assertStringContainsString($directive, $cacheControl);
        }
    }

    public function test_public_marketing_responses_are_not_forced_to_no_store(): void
    {
        $response = $this->get('/api/marketing/shell');

        $response->assertOk();
        self::assertStringNotContainsString(
            'no-store',
            (string) $response->headers->get('Cache-Control'),
        );
    }
}
