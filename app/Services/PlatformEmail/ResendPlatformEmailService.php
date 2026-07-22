<?php

namespace App\Services\PlatformEmail;

use App\Models\PendingMerchantRegistration;
use App\Models\User;
use App\Services\EmailIdentityService;
use App\Services\ResendEmailClient;
use RuntimeException;

class ResendPlatformEmailService implements PlatformEmailService
{
    public function __construct(
        private readonly EmailIdentityService $emailIdentityService,
        private readonly ResendEmailClient $resendEmailClient,
    ) {}

    public function sendPendingMerchantRegistrationCode(
        PendingMerchantRegistration $pendingRegistration,
        string $verificationCode,
    ): array {
        if (! $this->emailIdentityService->canSendPlatformEmail()) {
            throw new RuntimeException('Platform email sending is disabled.');
        }

        $identity = $this->emailIdentityService->platformSupport();
        $subject = 'Your Shopindy verification code';
        $text = implode("\n\n", [
            'Hi '.$pendingRegistration->name.',',
            'Use this code to verify your Shopindy registration:',
            $verificationCode,
            'This code expires in 10 minutes.',
            'If you did not start this registration, you can ignore this email.',
        ]);

        return $this->resendEmailClient->send([
            'from' => $identity['from'],
            'to' => [(string) $pendingRegistration->email],
            'subject' => $subject,
            'html' => view('emails.platform.merchant-registration-code', [
                'pendingRegistration' => $pendingRegistration,
                'verificationCode' => $verificationCode,
                'subject' => $subject,
            ])->render(),
            'text' => $text,
            'reply_to' => $identity['reply_to_email'],
            'tags' => [
                ['name' => 'lane', 'value' => 'platform_to_merchant'],
                ['name' => 'event', 'value' => 'merchant_registration_code'],
            ],
        ], sprintf(
            'merchant-registration-code-%s-%s',
            $pendingRegistration->public_token,
            sha1($verificationCode),
        ));
    }

    public function sendMerchantVerification(User $user, string $verificationUrl): array
    {
        if (! $this->emailIdentityService->canSendPlatformEmail()) {
            throw new RuntimeException('Platform email sending is disabled.');
        }

        $identity = $this->emailIdentityService->platformSupport();
        $subject = 'Verify your Shopindy email';
        $text = implode("\n\n", [
            'Hi '.$user->name.',',
            'Verify your Shopindy account email by opening this secure link:',
            $verificationUrl,
            'If you did not create a Shopindy account, you can ignore this email.',
        ]);

        return $this->resendEmailClient->send([
            'from' => $identity['from'],
            'to' => [(string) $user->email],
            'subject' => $subject,
            'html' => view('emails.platform.merchant-verification', [
                'user' => $user,
                'verificationUrl' => $verificationUrl,
                'subject' => $subject,
            ])->render(),
            'text' => $text,
            'reply_to' => $identity['reply_to_email'],
            'tags' => [
                ['name' => 'lane', 'value' => 'platform_to_merchant'],
                ['name' => 'event', 'value' => 'merchant_email_verification'],
            ],
        ], sprintf('merchant-verification-%s-%s', $user->getKey(), $user->updated_at?->timestamp ?? now()->timestamp));
    }

    public function sendMerchantPasswordReset(User $user, string $resetUrl): array
    {
        if (! $this->emailIdentityService->canSendPlatformEmail()) {
            throw new RuntimeException('Platform email sending is disabled.');
        }

        $identity = $this->emailIdentityService->platformSupport();
        $subject = 'Reset your Shopindy password';
        $text = implode("\n\n", [
            'Hi '.$user->name.',',
            'We received a request to reset your Shopindy password.',
            'Open this secure link to choose a new password:',
            $resetUrl,
            'This password reset link will expire in '.config('auth.passwords.users.expire', 60).' minutes.',
            'If you did not request this, you can ignore this email.',
        ]);

        return $this->resendEmailClient->send([
            'from' => $identity['from'],
            'to' => [(string) $user->email],
            'subject' => $subject,
            'html' => view('emails.platform.merchant-password-reset', [
                'user' => $user,
                'resetUrl' => $resetUrl,
                'subject' => $subject,
            ])->render(),
            'text' => $text,
            'reply_to' => $identity['reply_to_email'],
            'tags' => [
                ['name' => 'lane', 'value' => 'platform_to_merchant'],
                ['name' => 'event', 'value' => 'merchant_password_reset'],
            ],
        ], sprintf('merchant-password-reset-%s-%s', $user->getKey(), sha1($resetUrl)));
    }
}
