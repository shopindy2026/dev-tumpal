<?php

namespace App\Filament\Widgets;

use App\Models\Store;
use App\Services\MerchantFinanceService;
use App\Support\AdminStoreResolver;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Locked;

class WalletOverviewStats extends StatsOverviewWidget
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
        $overview = app(MerchantFinanceService::class)->walletOverview($this->currentStoreOrFail());
        $wallet = data_get($overview, 'wallet');
        $netBalance = (int) ($wallet?->net_balance ?? 0);
        $availableBalance = (int) ($wallet?->available_balance ?? 0);
        $pendingBalance = (int) ($wallet?->pending_balance ?? 0);

        return [
            Stat::make(__('merchant.finance.wallet.stats.balance'), $this->formatCurrency($netBalance))
                ->description(__('merchant.finance.wallet.stats.balance_description'))
                ->icon(Heroicon::OutlinedWallet)
                ->color($netBalance < 0 ? 'danger' : ($netBalance > 0 ? 'success' : 'gray')),
            Stat::make(__('merchant.finance.wallet.stats.available'), $this->formatCurrency($availableBalance))
                ->description($availableBalance > 0 ? __('merchant.finance.wallet.stats.available_description') : __('merchant.finance.wallet.stats.available_empty_description'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->color($availableBalance > 0 ? 'success' : 'gray'),
            Stat::make(__('merchant.finance.wallet.stats.pending'), $this->formatCurrency($pendingBalance))
                ->description(__('merchant.finance.wallet.stats.pending_description'))
                ->icon(Heroicon::OutlinedClock)
                ->color($pendingBalance > 0 ? 'warning' : 'gray'),
        ];
    }

    private function formatCurrency(int $value): string
    {
        return 'IDR '.number_format($value);
    }

    private function currentStoreOrFail(): Store
    {
        $store = app(AdminStoreResolver::class)->resolve(auth()->user());

        abort_unless(
            $store instanceof Store
            && isset($this->storeId)
            && $store->id === $this->storeId,
            404,
        );

        return $store;
    }
}
