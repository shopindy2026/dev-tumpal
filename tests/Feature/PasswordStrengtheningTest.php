<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PasswordStrengtheningTest extends TestCase
{
    public function test_password_policy_accepts_a_compliant_password(): void
    {
        $validator = $this->validator('SecurePass1');

        self::assertFalse($validator->fails());
    }

    #[DataProvider('invalidPasswords')]
    public function test_password_policy_rejects_invalid_passwords(string $password): void
    {
        self::assertTrue($this->validator($password)->fails());
    }

    public function test_password_policy_allows_common_and_personal_passwords_when_baseline_is_met(): void
    {
        self::assertFalse($this->validator('Password123')->fails());
        self::assertFalse($this->validator('OwnerAccount1', [
            'email' => 'owneraccount@example.test',
        ])->fails());
    }

    public function test_merchant_reset_page_loads_the_advisory_strength_scorer(): void
    {
        $this->get('/merchant/reset-password/test-token?email=merchant%40example.test')
            ->assertOk()
            ->assertSee('password-warning', false)
            ->assertSee('password-strength-reset', false);
    }

    /** @return array<string, array{string}> */
    public static function invalidPasswords(): array
    {
        return [
            'shorter than eight characters' => ['Abc123'],
            'contains a space' => ['Secure Pass1'],
            'missing uppercase letter' => ['securepass1'],
            'missing number' => ['SecurePassword'],
            'longer than 128 characters' => [str_repeat('A', 128).'1'],
        ];
    }

    /** @param array<string, string> $context */
    private function validator(string $password, array $context = []): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make([
            ...$context,
            'password' => $password,
            'password_confirmation' => $password,
        ], [
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
    }
}
