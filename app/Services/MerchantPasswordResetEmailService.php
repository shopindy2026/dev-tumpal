<?php

namespace App\Services;

use App\Models\User;
use App\Services\PlatformEmail\PlatformEmailService;

class MerchantPasswordResetEmailService
{
    public function __construct(
        private readonly PlatformEmailService $platformEmailService,
    ) {}

    public function send(User $user, string $token): void
    {
        $this->platformEmailService->sendMerchantPasswordReset(
            $user,
            url(route('merchant.password.reset', [
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], false)),
        );
    }
}
