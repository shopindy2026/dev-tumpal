<?php

namespace App\Filament\Pages;

use App\Models\Store;
use App\Services\MerchantAccessService;

class ProductCreate extends ProductFormPage
{
    protected static ?string $slug = 'products/create';

    protected string $view = 'filament.pages.product-create';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modulePermission = MerchantAccessService::MODULE_PRODUCTS;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->fillFormFromProduct();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.products.create_title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.products.create_subheading');
    }
}
