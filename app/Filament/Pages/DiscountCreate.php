<?php

namespace App\Filament\Pages;

use App\Models\Store;
use App\Services\MerchantAccessService;

class DiscountCreate extends DiscountFormPage
{
    protected static ?string $slug = 'discounts/create';

    protected string $view = 'filament.pages.discount-create';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modulePermission = MerchantAccessService::MODULE_DISCOUNTS;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->fillFormFromDiscount();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.discounts.create_title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.discounts.create_subheading');
    }
}
