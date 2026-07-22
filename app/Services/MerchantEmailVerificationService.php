<?php

namespace App\Services;

use App\Models\User;
use App\Services\PlatformEmail\PlatformEmailService;
use Illuminate\Support\Facades\URL;

class MerchantEmailVerificationService
{
    public function __construct(
        private readonly PlatformEmailService $platformEmailService,
    ) {}

    public function send(User $user): void
    {
        $this->platformEmailService->sendMerchantVerification(
            $user,
            URL::temporarySignedRoute(
                'merchant.verification.verify',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                [
                    'id' => $user->getKey(),
                    'hash' => sha1($user->getEmailForVerification()),
                ],
            ),
        );
    }
}
