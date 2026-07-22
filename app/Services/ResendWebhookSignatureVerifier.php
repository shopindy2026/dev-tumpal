<?php

namespace App\Services;

use Illuminate\Http\Request;

class ResendWebhookSignatureVerifier
{
    private const TOLERANCE_SECONDS = 300;

    public function verify(Request $request): bool
    {
        $secret = (string) config('services.resend.webhook_secret');
        $webhookId = (string) $request->header('svix-id', '');
        $timestamp = (string) $request->header('svix-timestamp', '');
        $signatureHeader = (string) $request->header('svix-signature', '');

        if ($secret === '' || $webhookId === '' || $timestamp === '' || $signatureHeader === '') {
            return false;
        }

        if (! ctype_digit($timestamp)) {
            return false;
        }

        if (abs(now()->timestamp - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $secret = str_starts_with($secret, 'whsec_')
            ? substr($secret, strlen('whsec_'))
            : $secret;

        $secretBytes = base64_decode($secret, true);

        if ($secretBytes === false) {
            return false;
        }

        $expectedSignature = base64_encode(hash_hmac(
            'sha256',
            $webhookId.'.'.$timestamp.'.'.$request->getContent(),
            $secretBytes,
            true,
        ));

        foreach (preg_split('/\s+/', trim($signatureHeader)) ?: [] as $signature) {
            [$version, $providedSignature] = array_pad(explode(',', $signature, 2), 2, null);

            if ($version === 'v1' && is_string($providedSignature) && hash_equals($expectedSignature, $providedSignature)) {
                return true;
            }
        }

        return false;
    }
}
