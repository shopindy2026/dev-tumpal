<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Support\Enums\Size;

class ShippingTestRates extends BaseShippingSettingsPage
{
    protected static ?string $slug = 'settings/shipping/test-rates';

    protected string $view = 'filament.pages.shipping-test-rates';

    public function getTitle(): string
    {
        return 'Test shipping rates';
    }

    public function getSubheading(): ?string
    {
        return 'Check shipping options using your current store shipping setup.';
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
