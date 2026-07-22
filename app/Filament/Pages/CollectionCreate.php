<?php

namespace App\Filament\Pages;

use App\Models\Store;
use App\Services\MerchantAccessService;

class CollectionCreate extends CollectionFormPage
{
    protected static ?string $slug = 'collections/create';

    protected string $view = 'filament.pages.collection-create';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modulePermission = MerchantAccessService::MODULE_COLLECTIONS;

    public function mount(): void
    {
        $this->store = $this->resolveAdminStore();

        if (! $this->store instanceof Store) {
            $this->redirectRoute('admin.create-store', navigate: true);

            return;
        }

        $this->fillFormFromCollection();
    }

    public function getTitle(): string
    {
        return __('merchant.pages.collections.create_title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.collections.create_subheading');
    }
}
