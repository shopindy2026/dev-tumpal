<?php

namespace App\Filament\Pages;

use App\Services\RajaOngkirLocationService;
use Filament\Actions\Action;
use Filament\Support\Enums\Size;
use Filament\Support\Enums\Width;
use RuntimeException;

class ShippingOrigin extends BaseShippingSettingsPage
{
    protected static ?string $slug = 'settings/shipping/origin';

    protected string $view = 'filament.pages.shipping-origin';

    public function getTitle(): string
    {
        return 'Origin pengiriman';
    }

    public function getSubheading(): ?string
    {
        return 'Atur alamat asal pengiriman pesanan Anda.';
    }

    public function getMaxContentWidth(): Width
    {
        return Width::SevenExtraLarge;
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

    protected function getViewData(): array
    {
        $shippingSettings = $this->currentShippingSettingsOrFail();
        $selectedProvinceId = (int) old('origin_province_id', $shippingSettings->origin_province_id);
        $selectedCityId = (int) old('origin_city_id', $shippingSettings->origin_city_id);
        $selectedDistrictId = (int) old('origin_district_id', $shippingSettings->origin_district_id);
        $locationService = app(RajaOngkirLocationService::class);
        $providerError = null;
        $provinceOptions = [];
        $cityOptions = [];
        $districtOptions = [];
        $subdistrictOptions = [];

        try {
            $provinceOptions = $locationService->provinces();
            $cityOptions = $selectedProvinceId > 0 ? $locationService->cities($selectedProvinceId) : [];
            $districtOptions = $selectedCityId > 0 ? $locationService->districts($selectedCityId) : [];
            $subdistrictOptions = $selectedDistrictId > 0 ? $locationService->subdistricts($selectedDistrictId) : [];
        } catch (RuntimeException $exception) {
            $providerError = $exception->getMessage();
        }

        return array_merge(parent::getViewData(), [
            'provinceOptions' => $provinceOptions,
            'cityOptions' => $cityOptions,
            'districtOptions' => $districtOptions,
            'subdistrictOptions' => $subdistrictOptions,
            'locationProviderError' => $providerError,
        ]);
    }
}
