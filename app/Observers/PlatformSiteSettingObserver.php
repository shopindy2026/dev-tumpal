<?php

namespace App\Observers;

use App\Models\PlatformSiteSetting;
use App\Services\MerchantAuthAppearanceService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class PlatformSiteSettingObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(PlatformSiteSetting $setting): void
    {
        if ($this->affectsMerchantAuthAppearance($setting)) {
            app(MerchantAuthAppearanceService::class)->forget();
        }
    }

    public function deleted(PlatformSiteSetting $setting): void
    {
        if ($this->affectsMerchantAuthAppearance($setting)) {
            app(MerchantAuthAppearanceService::class)->forget();
        }
    }

    private function affectsMerchantAuthAppearance(PlatformSiteSetting $setting): bool
    {
        return $setting->group === 'brand' || $setting->group === 'theme';
    }
}
