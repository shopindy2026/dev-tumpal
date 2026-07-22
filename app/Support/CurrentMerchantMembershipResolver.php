<?php

namespace App\Support;

use App\Models\StoreUser;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

class CurrentMerchantMembershipResolver
{
    public const SESSION_KEY = 'admin_current_store_id';

    public function resolve(?Authenticatable $user): ?StoreUser
    {
        if (! $user instanceof User) {
            return null;
        }

        $memberships = $user->storeUsers()
            ->with('store')
            ->orderBy('id')
            ->get();

        if ($memberships->isEmpty()) {
            return null;
        }

        $request = request();
        $sessionStoreId = $this->sessionStoreId($request);

        $membership = $sessionStoreId !== null
            ? $memberships->firstWhere('store_id', $sessionStoreId)
            : null;

        if (! $membership instanceof StoreUser) {
            $membership = $memberships->first();
        }

        if ($membership instanceof StoreUser) {
            $this->rememberStoreId($request, (int) $membership->store_id);
        }

        return $membership;
    }

    private function sessionStoreId(?Request $request): ?int
    {
        if (! $request instanceof Request || ! $request->hasSession()) {
            return null;
        }

        $storeId = $request->session()->get(self::SESSION_KEY);

        if (! is_numeric($storeId)) {
            return null;
        }

        return (int) $storeId;
    }

    private function rememberStoreId(?Request $request, int $storeId): void
    {
        if (! $request instanceof Request || ! $request->hasSession()) {
            return;
        }

        $request->session()->put(self::SESSION_KEY, $storeId);
    }
}
