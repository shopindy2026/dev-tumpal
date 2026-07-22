<?php

namespace App\Policies;

use App\Filament\Exports\CustomerExporter;
use App\Models\User;
use App\Services\CustomerExportRetentionService;
use App\Services\MerchantAccessService;
use Filament\Actions\Exports\Models\Export;

class FilamentExportPolicy
{
    public function view(User $user, Export $export): bool
    {
        if ((int) $export->user_id !== (int) $user->id) {
            return false;
        }

        if ($export->exporter === CustomerExporter::class) {
            $membership = app(MerchantAccessService::class)->currentMembership($user);
            $exportStoreId = (int) $export->getAttribute('store_id');

            return app(MerchantAccessService::class)->canAccessModule(
                $membership,
                MerchantAccessService::MODULE_CUSTOMERS,
            )
                && $exportStoreId > 0
                && $membership !== null
                && (int) $membership->store_id === $exportStoreId
                && ! app(CustomerExportRetentionService::class)->isExpired($export);
        }

        return true;
    }
}
