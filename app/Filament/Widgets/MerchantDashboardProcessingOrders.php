<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantDashboard;
use App\Services\MerchantAccessService;
use App\Services\MerchantDashboardQueryService;
use Filament\Actions\Action;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class MerchantDashboardProcessingOrders extends TableWidget
{
    use InteractsWithMerchantDashboard;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('merchant.dashboard.orders.heading'))
            ->description(__('merchant.dashboard.orders.description'))
            ->records(fn () => app(MerchantDashboardQueryService::class)->processingOrders($this->dashboardStore()))
            ->columns([
                TextColumn::make('order_number')
                    ->label(__('merchant.dashboard.orders.columns.order'))
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('customer')
                    ->label(__('merchant.dashboard.orders.columns.customer'))
                    ->wrap(),
                TextColumn::make('created_at')
                    ->label(__('merchant.dashboard.orders.columns.date'))
                    ->dateTime('d M Y'),
                TextColumn::make('total_amount')
                    ->label(__('merchant.dashboard.orders.columns.total'))
                    ->state(fn (array $record): string => $this->formatDashboardCurrency((int) $record['total_amount'])),
                TextColumn::make('status')
                    ->label(__('merchant.dashboard.orders.columns.status'))
                    ->badge()
                    ->color(fn (string $state): string => $state === __('merchant.dashboard.statuses.packed') ? 'warning' : 'gray'),
            ])
            ->headerActions([
                Action::make('viewAllOrders')
                    ->label(__('merchant.dashboard.actions.view_all'))
                    ->icon('heroicon-m-arrow-right')
                    ->color('gray')
                    ->url(url('/admin/orders'))
                    ->visible(fn (): bool => $this->canAccessDashboardModule(MerchantAccessService::MODULE_ORDERS)),
            ])
            ->recordUrl(fn (array $record): ?string => $this->canAccessDashboardModule(MerchantAccessService::MODULE_ORDERS)
                ? url('/admin/orders/'.$record['id'])
                : null)
            ->emptyStateHeading(__('merchant.dashboard.orders.empty_heading'))
            ->emptyStateDescription(__('merchant.dashboard.orders.empty_description'))
            ->paginated(false);
    }
}
