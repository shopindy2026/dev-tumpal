<?php

namespace App\Filament\Widgets;

use App\Models\Store;
use App\Services\MerchantDeliveryOperationsService;
use App\Support\AdminStoreResolver;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Locked;

class DeliveryOverviewStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = [
        'default' => 12,
        'xl' => 10,
    ];

    protected int|string|array $columnStart = [
        'default' => 1,
        'xl' => 2,
    ];

    protected ?string $pollingInterval = null;

    #[Locked]
    public int $storeId;

    public string $quickView = MerchantDeliveryOperationsService::QUICK_VIEW_ALL;

    protected function getStats(): array
    {
        $store = $this->currentStoreOrFail();
        $stats = app(MerchantDeliveryOperationsService::class)->statsForQuickView($store, $this->quickView);

        return [
            Stat::make(__('Orders'), number_format($stats['orders_count']))
                ->description(__('Deliveries in this scope'))
                ->icon(Heroicon::OutlinedTruck)
                ->color('gray'),
            Stat::make(__('Ready to pack'), number_format($stats['ready_to_pack_count']))
                ->description(__('Ready to pack deliveries in this scope'))
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->color('warning'),
            Stat::make(__('Packed'), number_format($stats['packed_count']))
                ->description(__('Packed deliveries in this scope'))
                ->icon(Heroicon::OutlinedArchiveBox)
                ->color('primary'),
            Stat::make(__('Shipped'), number_format($stats['shipped_count']))
                ->description(__('Shipped deliveries in this scope'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success'),
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $store = app(AdminStoreResolver::class)->resolve(auth()->user());

        abort_unless($store instanceof Store, 404);

        return $store;
    }
}
