<?php

namespace App\Filament\Pages;

use App\Models\Store;
use App\Models\StoreCollection;
use App\Services\MerchantAccessService;

class CollectionEdit extends CollectionFormPage
{
    protected static ?string $slug = 'collections/{collection}/edit';

    protected string $view = 'filament.pages.collection-edit';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modulePermission = MerchantAccessService::MODULE_COLLECTIONS;

    public function mount(StoreCollection $collection): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        if ($collection->store_id !== $this->store->id) {
            abort(404);
        }

        $this->fillFormFromCollection($collection->load([
            'items.product.images',
        ]));
    }

    public function getTitle(): string
    {
        return __('merchant.pages.collections.edit_title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.collections.edit_subheading');
    }
}
