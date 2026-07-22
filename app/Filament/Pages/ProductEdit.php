<?php

namespace App\Filament\Pages;

use App\Models\Product;
use App\Models\Store;
use App\Services\MerchantAccessService;

class ProductEdit extends ProductFormPage
{
    protected static ?string $slug = 'products/{product}/edit';

    protected string $view = 'filament.pages.product-edit';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modulePermission = MerchantAccessService::MODULE_PRODUCTS;

    public function mount(Product $product): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        if ($product->store_id !== $this->store->id) {
            abort(404);
        }

        $product = $product->load([
            'images',
            'defaultVariant',
            'variants.images',
            'specs',
        ]);

        $this->productId = $product->id;

        $this->fillFormFromProduct($product);
    }

    public function getTitle(): string
    {
        return __('merchant.pages.products.edit_title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.products.edit_subheading');
    }
}
