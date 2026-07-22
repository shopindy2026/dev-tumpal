<?php

namespace App\Support;

use Illuminate\Http\Request;

final class MerchantAuthRateLimitKeys
{
    public const LOGIN_LIMITER = 'merchant-login';

    public const REGISTRATION_LIMITER = 'merchant-registration';

    public static function login(Request $request): string
    {
        $email = strtolower(trim((string) $request->input('email', '')));

        return implode('|', [
            strtolower($request->getHost()),
            $email,
            (string) $request->ip(),
        ]);
    }

    public static function registration(Request $request): string
    {
        return (string) $request->ip();
    }

    public static function loginCacheKey(Request $request): string
    {
        // Named throttle middleware hashes the limiter name and configured key.
        return md5(self::LOGIN_LIMITER.self::login($request));
    }
}
