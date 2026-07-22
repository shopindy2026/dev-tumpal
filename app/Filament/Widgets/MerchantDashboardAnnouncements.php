<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantDashboard;
use Filament\Widgets\Widget;

class MerchantDashboardAnnouncements extends Widget
{
    use InteractsWithMerchantDashboard;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.merchant-dashboard-announcements';

    protected function getViewData(): array
    {
        $this->dashboardStore();

        return [];
    }
}
