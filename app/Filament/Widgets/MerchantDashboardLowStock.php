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

class MerchantDashboardLowStock extends TableWidget
{
    use InteractsWithMerchantDashboard;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 1;

    protected string $view = 'filament.widgets.merchant-dashboard-compact-table';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('merchant.dashboard.inventory.heading'))
            ->description(__('merchant.dashboard.inventory.description'))
            ->records(fn () => app(MerchantDashboardQueryService::class)->lowStock($this->dashboardStore(), 4))
            ->columns([
                TextColumn::make('product')
                    ->label(__('merchant.dashboard.inventory.columns.product'))
                    ->description(fn (array $record): string => collect([$record['variant'], $record['sku']])->filter()->implode(' · '))
                    ->weight(FontWeight::SemiBold)
                    ->wrap(),
                TextColumn::make('available_quantity')
                    ->label(__('merchant.dashboard.inventory.columns.available'))
                    ->badge()
                    ->color(fn (int $state): string => $state === 0 ? 'danger' : 'warning')
                    ->formatStateUsing(fn (int $state): string => trans_choice('merchant.dashboard.inventory.units', $state, ['count' => $state])),
            ])
            ->headerActions([
                Action::make('manageInventory')
                    ->label(__('merchant.dashboard.actions.manage_inventory'))
                    ->icon('heroicon-m-arrow-right')
                    ->color('gray')
                    ->url(url('/admin/inventory'))
                    ->visible(fn (): bool => $this->canAccessDashboardModule(MerchantAccessService::MODULE_PRODUCTS)),
            ])
            ->emptyStateHeading(__('merchant.dashboard.inventory.empty_heading'))
            ->emptyStateDescription(__('merchant.dashboard.inventory.empty_description'))
            ->paginated(false);
    }
}
