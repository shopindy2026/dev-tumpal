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

class MerchantDashboardTopProducts extends TableWidget
{
    use InteractsWithMerchantDashboard;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 1;

    protected string $view = 'filament.widgets.merchant-dashboard-compact-table';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('merchant.dashboard.products.heading'))
            ->description(__('merchant.dashboard.products.description'))
            ->records(fn () => app(MerchantDashboardQueryService::class)->topProducts($this->dashboardStore(), 4))
            ->columns([
                TextColumn::make('product')
                    ->label(__('merchant.dashboard.products.columns.product'))
                    ->description(fn (array $record): string => collect([$record['variant'], $record['sku']])->filter()->implode(' · '))
                    ->weight(FontWeight::SemiBold)
                    ->wrap(),
                TextColumn::make('units')
                    ->label(__('merchant.dashboard.products.columns.units'))
                    ->numeric()
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('gross_item_sales')
                    ->label(__('merchant.dashboard.products.columns.sales'))
                    ->state(fn (array $record): string => $this->formatDashboardCurrency((int) $record['gross_item_sales'])),
            ])
            ->headerActions([
                Action::make('viewProductAnalytics')
                    ->label(__('merchant.dashboard.actions.product_analytics'))
                    ->icon('heroicon-m-arrow-right')
                    ->color('gray')
                    ->url(url('/admin/analytics?analytics-tab=products'))
                    ->visible(fn (): bool => $this->canAccessDashboardModule(MerchantAccessService::MODULE_FINANCE)),
            ])
            ->emptyStateHeading(__('merchant.dashboard.products.empty_heading'))
            ->emptyStateDescription(__('merchant.dashboard.products.empty_description'))
            ->paginated(false);
    }
}
