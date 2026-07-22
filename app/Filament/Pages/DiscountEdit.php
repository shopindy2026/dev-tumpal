<?php

namespace App\Filament\Pages;

use App\Models\Discount;
use App\Models\Store;
use App\Services\MerchantAccessService;

class DiscountEdit extends DiscountFormPage
{
    protected static ?string $slug = 'discounts/{discount}/edit';

    protected string $view = 'filament.pages.discount-edit';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modulePermission = MerchantAccessService::MODULE_DISCOUNTS;

    public function mount(Discount $discount): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        if ($discount->store_id !== $this->store->id) {
            abort(404);
        }

        $this->fillFormFromDiscount($discount);
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.discounts.edit_title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.discounts.edit_subheading');
    }
}
