<?php

namespace App\Filament\Widgets;

use App\Models\Order;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\Locked;

class OrderOverviewStats extends StatsOverviewWidget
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

    public string $paymentTab = 'all';

    protected function getStats(): array
    {
        $aggregate = Order::query()
            ->where('store_id', $this->storeId)
            ->when(
                $this->paymentTab !== 'all',
                fn ($query) => $query->forMerchantPaymentTab($this->paymentTab),
            )
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as gross_sales')
            ->selectRaw('COALESCE(AVG(total_amount), 0) as average_order_value')
            ->first();

        $ordersCount = (int) ($aggregate?->orders_count ?? 0);
        $grossSales = (int) ($aggregate?->gross_sales ?? 0);
        $averageOrderValue = (int) round((float) ($aggregate?->average_order_value ?? 0));

        return [
            Stat::make(__('Orders'), number_format($ordersCount))
                ->description($this->scopeDescription())
                ->icon(Heroicon::OutlinedShoppingBag)
                ->color('gray'),
            Stat::make(__('Gross sales'), $this->formatCurrency($grossSales))
                ->description(__('Total order value in this scope'))
                ->icon(Heroicon::OutlinedBanknotes)
                ->color('success'),
            Stat::make(__('Average order value'), $this->formatCurrency($averageOrderValue))
                ->description(__('Average order total in this scope'))
                ->icon(Heroicon::OutlinedScale)
                ->color('primary'),
        ];
    }

    private function formatCurrency(int $value): string
    {
        return 'IDR '.number_format($value);
    }

    private function scopeDescription(): string
    {
        return match ($this->paymentTab) {
            Order::PAYMENT_STATUS_PENDING => __('Awaiting payment orders in this scope'),
            Order::PAYMENT_STATUS_UNPAID => __('Unpaid orders in this scope'),
            Order::PAYMENT_STATUS_EXPIRED => __('Expired orders in this scope'),
            Order::PAYMENT_STATUS_PAID => __('Paid orders in this scope'),
            'refunded' => __('Refunded orders in this scope'),
            default => __('All orders in this scope'),
        };
    }
}
