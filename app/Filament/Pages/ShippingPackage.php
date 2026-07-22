<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Support\Enums\Size;

class ShippingPackage extends BaseShippingSettingsPage
{
    protected static ?string $slug = 'settings/shipping/package';

    protected string $view = 'filament.pages.shipping-package';

    public function getTitle(): string
    {
        return 'Package defaults';
    }

    public function getSubheading(): ?string
    {
        return 'Review the package data used for shipping calculations.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToShipping')
                ->label('Back to Shipping')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(ShippingSettings::getUrl()),
        ];
    }
}
