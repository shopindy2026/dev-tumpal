<?php

namespace App\Http\Middleware;

use Filament\Http\Middleware\Authenticate;

class AuthenticateMerchantPanel extends Authenticate
{
    protected function redirectTo($request): string
    {
        return route('merchant.login');
    }
}
