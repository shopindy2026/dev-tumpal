<?php

namespace App\Filament\Platform\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Contracts\Support\Htmlable;

class Login extends BaseLogin
{
    public function getTitle(): string | Htmlable
    {
        return 'Platform login';
    }

    public function getHeading(): string | Htmlable | null
    {
        return 'Platform login';
    }

    public function getSubheading(): string | Htmlable | null
    {
        return 'Sign in to manage the platform.';
    }
}
