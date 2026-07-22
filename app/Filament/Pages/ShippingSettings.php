<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;

class ShippingSettings extends BaseShippingSettingsPage
{
    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationLabel = 'Shipping';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'settings/shipping';

    protected string $view = 'filament.pages.shipping-settings';

    public function getTitle(): string
    {
        return __('merchant.pages.shipping.title');
    }

    public function getSubheading(): ?string
    {
        return __('merchant.pages.shipping.subheading');
    }

    public function getMaxContentWidth(): Width
    {
        return Width::SevenExtraLarge;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToSettings')
                ->label('Back to Settings')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(Settings::getUrl()),
        ];
    }
}
