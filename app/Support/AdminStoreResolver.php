<?php

namespace App\Support;

use App\Models\Store;
use App\Models\StoreUser;
use Illuminate\Contracts\Auth\Authenticatable;

class AdminStoreResolver
{
    public function __construct(
        private readonly CurrentMerchantMembershipResolver $membershipResolver,
    ) {
    }

    public function resolve(?Authenticatable $user): ?Store
    {
        return $this->resolveMembership($user)?->store;
    }

    public function resolveMembership(?Authenticatable $user): ?StoreUser
    {
        return $this->membershipResolver->resolve($user);
    }
}
