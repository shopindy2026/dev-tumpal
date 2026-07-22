<?php

namespace App\Services;

use App\Models\StoreDomain;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetPrimaryStoreDomainService
{
    /**
     * @throws ValidationException
     */
    public function setPrimary(StoreDomain $domain): StoreDomain
    {
        if ($domain->status !== StoreDomain::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'domain' => 'Only active domains can become primary.',
            ]);
        }

        DB::transaction(function () use ($domain): void {
            StoreDomain::query()
                ->where('store_id', $domain->store_id)
                ->update(['is_primary' => false]);

            $domain->forceFill([
                'is_primary' => true,
            ])->save();
        });

        return $domain->fresh();
    }
}
