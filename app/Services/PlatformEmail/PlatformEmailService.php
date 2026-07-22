<?php

namespace App\Services\PlatformEmail;

use App\Models\PendingMerchantRegistration;
use App\Models\User;

interface PlatformEmailService
{
    /**
     * @return array{provider_message_id:string|null,transport:string,provider:string}
     */
    public function sendPendingMerchantRegistrationCode(
        PendingMerchantRegistration $pendingRegistration,
        string $verificationCode,
    ): array;

    /**
     * @return array{provider_message_id:string|null,transport:string,provider:string}
     */
    public function sendMerchantVerification(User $user, string $verificationUrl): array;

    /**
     * @return array{provider_message_id:string|null,transport:string,provider:string}
     */
    public function sendMerchantPasswordReset(User $user, string $resetUrl): array;
}
