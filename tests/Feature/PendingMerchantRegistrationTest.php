<?php

namespace Tests\Feature;

use App\Models\PendingMerchantRegistration;
use App\Services\PendingMerchantRegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PendingMerchantRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.resend.key' => 'test-resend-api-key',
            'services.resend.base_url' => 'https://api.resend.com',
        ]);
    }

    public function test_repeat_registration_resumes_pending_record_without_automatically_resending(): void
    {
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'email_1'], 200)]);

        $this->postRegistration('resume@example.test')->assertRedirect('/merchant/register');
        Http::assertSentCount(1);
        $pending = PendingMerchantRegistration::query()->firstOrFail();

        $this->flushSession();

        $this->postRegistration('resume@example.test')->assertRedirect('/merchant/register');

        Http::assertSentCount(1);
        self::assertSame(1, PendingMerchantRegistration::query()->count());
        $this->get('/merchant/register')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->where('pendingVerification.token', $pending->public_token)
                ->where('pendingVerification.canCancel', false));
    }

    public function test_wrong_code_is_limited_and_resend_resets_attempts_with_a_new_code(): void
    {
        $codes = [];
        Http::fake(function (HttpRequest $request) use (&$codes) {
            preg_match('/\b(\d{6})\b/', (string) data_get($request->data(), 'text'), $matches);
            $codes[] = $matches[1] ?? '';

            return Http::response(['id' => 'email_'.count($codes)], 200);
        });

        $this->postRegistration('attempts@example.test');
        $pending = PendingMerchantRegistration::query()->firstOrFail();

        for ($attempt = 0; $attempt < PendingMerchantRegistrationService::MAX_CODE_ATTEMPTS; $attempt++) {
            $this->from('/merchant/register')->post('/merchant/register/verify', [
                'pending_token' => $pending->public_token,
                'verification_code' => '999999',
            ])->assertSessionHasErrors('verification_code');
        }

        $this->from('/merchant/register')->post('/merchant/register/verify', [
            'pending_token' => $pending->public_token,
            'verification_code' => $codes[0],
        ])->assertSessionHasErrors([
            'verification_code' => 'Terlalu banyak percobaan kode. Kirim ulang kode untuk mencoba lagi.',
        ]);

        $this->travel(PendingMerchantRegistrationService::RESEND_COOLDOWN_SECONDS + 1)->seconds();
        $this->post('/merchant/register/resend', [
            'pending_token' => $pending->public_token,
        ])->assertRedirect('/merchant/register');

        self::assertCount(2, $codes);
        $pending->refresh();
        self::assertSame(0, $pending->attempt_count);
        self::assertSame(1, $pending->resend_count);

        $this->from('/merchant/register')->post('/merchant/register/verify', [
            'pending_token' => $pending->public_token,
            'verification_code' => $codes[0],
        ])->assertSessionHasErrors('verification_code');

        $this->post('/merchant/register/verify', [
            'pending_token' => $pending->public_token,
            'verification_code' => $codes[1],
        ])->assertRedirect('/admin/create-store');

        $this->assertAuthenticated();
    }

    public function test_owner_can_cancel_but_resuming_browser_cannot_delete_pending_registration(): void
    {
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'email_1'], 200)]);

        $this->postRegistration('cancel@example.test');
        $pending = PendingMerchantRegistration::query()->firstOrFail();
        $ownerSession = session()->all();

        $this->flushSession();
        $this->postRegistration('cancel@example.test');
        $this->post('/merchant/register/cancel', [
            'pending_token' => $pending->public_token,
            'intent' => 'cancel',
        ])->assertForbidden();
        $this->assertDatabaseHas('pending_merchant_registrations', ['id' => $pending->id]);

        $this->withSession($ownerSession)->post('/merchant/register/cancel', [
            'pending_token' => $pending->public_token,
            'intent' => 'cancel',
        ])->assertRedirect('/merchant/register');

        $this->assertDatabaseMissing('pending_merchant_registrations', ['id' => $pending->id]);
        $this->assertDatabaseMissing('users', ['email' => 'cancel@example.test']);
    }

    public function test_expired_pending_registration_is_pruned(): void
    {
        Http::fake(['https://api.resend.com/emails' => Http::response(['id' => 'email_1'], 200)]);
        $this->postRegistration('expired@example.test');

        $this->travel(PendingMerchantRegistrationService::PENDING_LIFETIME_MINUTES + 1)->minutes();
        $this->artisan('merchant-registration:prune-pending')
            ->expectsOutput('Deleted 1 expired pending merchant registrations.')
            ->assertSuccessful();

        $this->assertDatabaseCount('pending_merchant_registrations', 0);
    }

    public function test_email_delivery_failure_leaves_no_pending_or_permanent_account(): void
    {
        Http::fake(['https://api.resend.com/emails' => Http::response(['message' => 'failed'], 500)]);

        $this->from('/merchant/register')
            ->post('/merchant/register', $this->registrationPayload('failure@example.test'))
            ->assertRedirect('/merchant/register')
            ->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('pending_merchant_registrations', ['email' => 'failure@example.test']);
        $this->assertDatabaseMissing('users', ['email' => 'failure@example.test']);
        $this->assertGuest();
    }

    private function postRegistration(string $email): TestResponse
    {
        return $this->post('/merchant/register', $this->registrationPayload($email));
    }

    /** @return array<string, string> */
    private function registrationPayload(string $email): array
    {
        return [
            'name' => 'Pending Merchant',
            'store' => 'Pending Store',
            'email' => $email,
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'terms_accepted' => '1',
        ];
    }
}
