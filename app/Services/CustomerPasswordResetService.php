<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Store;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class CustomerPasswordResetService
{
    private const EXPIRY_MINUTES = 60;

    public function __construct(
        private readonly EmailIdentityService $emailIdentityService,
        private readonly ResendEmailClient $resendEmailClient,
    ) {}

    public function sendResetLink(Store $store, string $email, string $resetBaseUrl): void
    {
        $customer = Customer::query()
            ->where('store_id', $store->id)
            ->whereRaw('LOWER(email) = ?', [strtolower($email)])
            ->whereNotNull('password')
            ->first();

        if ($customer === null) {
            return;
        }

        if (! $this->emailIdentityService->canSendStoreTransactionalEmail()) {
            return;
        }

        $normalizedEmail = strtolower($customer->email);
        $plainToken = Str::random(64);

        DB::table('customer_password_reset_tokens')
            ->updateOrInsert(
                [
                    'store_id' => $store->id,
                    'email' => $normalizedEmail,
                ],
                [
                    'token' => Hash::make($plainToken),
                    'created_at' => now(),
                ],
            );

        $store->loadMissing('notificationSettings');

        $resetUrl = $resetBaseUrl.route('storefront.account.password.reset', [
            'token' => $plainToken,
            'email' => $customer->email,
        ], false);
        $identity = $this->emailIdentityService->storeCustomer($store);
        $subject = 'Reset your '.$store->name.' password';
        $text = implode("\n\n", [
            'Hi '.$customer->name.',',
            'We received a request to reset your password for '.$store->name.'.',
            'Open this secure link to choose a new password:',
            $resetUrl,
            'This password reset link will expire in '.self::EXPIRY_MINUTES.' minutes.',
            'If you did not request this, you can ignore this email.',
        ]);

        try {
            $this->resendEmailClient->send([
                'from' => $identity['from'],
                'to' => [(string) $customer->email],
                'subject' => $subject,
                'html' => view('emails.storefront.customer-password-reset', [
                    'customer' => $customer,
                    'store' => $store,
                    'resetUrl' => $resetUrl,
                    'subject' => $subject,
                ])->render(),
                'text' => $text,
                'reply_to' => $identity['reply_to_email'],
                'tags' => [
                    ['name' => 'lane', 'value' => 'store_to_customer'],
                    ['name' => 'event', 'value' => 'customer_password_reset'],
                ],
            ], sprintf('customer-password-reset-%s-%s-%s', $store->id, $customer->id, sha1($resetUrl)));
        } catch (Throwable $throwable) {
            $this->deleteResetToken($store, $normalizedEmail);

            throw $throwable;
        }
    }

    public function reset(Store $store, string $email, string $plainToken, string $password): bool
    {
        $normalizedEmail = strtolower($email);

        $tokenRecord = DB::table('customer_password_reset_tokens')
            ->where('store_id', $store->id)
            ->where('email', $normalizedEmail)
            ->first();

        if ($tokenRecord === null) {
            return false;
        }

        if (! Hash::check($plainToken, $tokenRecord->token)) {
            return false;
        }

        if (Carbon::parse($tokenRecord->created_at)->diffInMinutes(now()) > self::EXPIRY_MINUTES) {
            DB::table('customer_password_reset_tokens')
                ->where('store_id', $store->id)
                ->where('email', $normalizedEmail)
                ->delete();

            return false;
        }

        $customer = Customer::query()
            ->where('store_id', $store->id)
            ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
            ->first();

        if ($customer === null) {
            return false;
        }

        $customer->forceFill([
            'password' => $password,
            'remember_token' => Str::random(60),
        ])->save();

        DB::table('customer_password_reset_tokens')
            ->where('store_id', $store->id)
            ->where('email', $normalizedEmail)
            ->delete();

        event(new PasswordReset($customer));

        return true;
    }

    private function deleteResetToken(Store $store, string $normalizedEmail): void
    {
        DB::table('customer_password_reset_tokens')
            ->where('store_id', $store->id)
            ->where('email', $normalizedEmail)
            ->delete();
    }
}
