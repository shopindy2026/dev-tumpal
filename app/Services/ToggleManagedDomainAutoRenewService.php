<?php

namespace App\Services;

use App\Models\ManagedDomain;
use Illuminate\Support\Facades\DB;

class ToggleManagedDomainAutoRenewService
{
    public function toggle(ManagedDomain $managedDomain, bool $enabled): ManagedDomain
    {
        return DB::transaction(function () use ($managedDomain, $enabled): ManagedDomain {
            /** @var ManagedDomain $lockedManagedDomain */
            $lockedManagedDomain = ManagedDomain::query()
                ->whereKey($managedDomain->id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedManagedDomain->forceFill([
                'auto_renew_enabled' => $enabled,
            ])->save();

            return $lockedManagedDomain->fresh();
        });
    }
}
