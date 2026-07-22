<?php

namespace App\Filament\Widgets;

use App\Models\Store;
use App\Services\CustomerCrmMetricsService;
use App\Support\AdminStoreResolver;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Locked;

class CustomerOverviewStats extends StatsOverviewWidget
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

    protected function getStats(): array
    {
        $summary = app(CustomerCrmMetricsService::class)->summaryForStore($this->currentStoreOrFail());

        return [
            Stat::make(__('Customers'), number_format($summary['customers_count']))
                ->description(__('Customer profiles in this store'))
                ->icon(Heroicon::OutlinedUsers)
                ->color('gray'),
            Stat::make(__('Email eligible'), number_format($summary['email_eligible_count']))
                ->description(__('Has email and has not opted out'))
                ->icon(Heroicon::OutlinedEnvelope)
                ->color('success'),
            Stat::make(__('Repeat buyers'), number_format($summary['repeat_buyers_count']))
                ->description(__('Two or more paid orders'))
                ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
                ->color('primary'),
            Stat::make('VIP', number_format($summary['vip_customers_count']))
                ->description(__('High order count or lifetime value'))
                ->icon(Heroicon::OutlinedStar)
                ->color('warning'),
        ];
    }

    private function currentStoreOrFail(): Store
    {
        $store = app(AdminStoreResolver::class)->resolve(auth()->user());

        abort_unless($store instanceof Store, 404);

        return $store;
    }
}
