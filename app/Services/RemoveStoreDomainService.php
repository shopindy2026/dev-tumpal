<?php

namespace App\Services;

use App\Models\StoreDomain;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RemoveStoreDomainService
{
    /**
     * @throws ValidationException
     */
    public function remove(StoreDomain $domain): void
    {
        if ($domain->type === StoreDomain::TYPE_IDENTITY) {
            throw ValidationException::withMessages([
                'domain' => 'Your identity domain cannot be removed.',
            ]);
        }

        DB::transaction(function () use ($domain): void {
            $storeId = $domain->store_id;
            $wasPrimary = $domain->is_primary;

            $domain->delete();

            if (! $wasPrimary) {
                return;
            }

            StoreDomain::query()
                ->where('store_id', $storeId)
                ->where('type', StoreDomain::TYPE_IDENTITY)
                ->where('status', StoreDomain::STATUS_ACTIVE)
                ->limit(1)
                ->update(['is_primary' => true]);
        });
    }
}
