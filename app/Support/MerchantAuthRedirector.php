<?php

namespace App\Support;

use App\Models\User;
use App\Services\MerchantAccessService;
use Illuminate\Contracts\Auth\Authenticatable;

class MerchantAuthRedirector
{
    public static function destinationFor(?Authenticatable $user): string
    {
        if (! $user instanceof User) {
            return '/merchant/login';
        }

        if ($user->isPlatformAdmin()) {
            return '/platform';
        }

        if (! $user->storeUsers()->exists()) {
            return '/admin/create-store';
        }

        return app(MerchantAccessService::class)->defaultAdminDestination($user);
    }
}
