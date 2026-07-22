<?php

namespace App\Filament\Concerns;

use App\Models\Store;

trait ResolvesAdminStore
{
    protected function resolveAdminStore(): ?Store
    {
        $user = auth()->user();

        if ($user === null) {
            abort(403);
        }

        $membership = $user->storeUsers()
            ->with('store')
            ->first();

        if ($membership === null || $membership->store === null) {
            return null;
        }

        if ($membership->role !== 'admin') {
            abort(403);
        }

        return $membership->store;
    }
}
