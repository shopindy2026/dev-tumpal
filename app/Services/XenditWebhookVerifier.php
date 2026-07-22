<?php

namespace App\Services;

use Illuminate\Http\Request;

class XenditWebhookVerifier
{
    public function verify(Request $request): bool
    {
        $configuredToken = (string) config('services.xendit.webhook_token');
        $providedToken = (string) $request->header('x-callback-token', '');

        return $configuredToken !== ''
            && $providedToken !== ''
            && hash_equals($configuredToken, $providedToken);
    }
}
