<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Support\Enums\Size;

class ShippingStatus extends BaseShippingSettingsPage
{
    protected static ?string $slug = 'settings/shipping/status';

    protected string $view = 'filament.pages.shipping-status';

    public function getTitle(): string
    {
        return 'Shipping status';
    }

    public function getSubheading(): ?string
    {
        return 'Review what is blocking shipping readiness and what to fix next.';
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
