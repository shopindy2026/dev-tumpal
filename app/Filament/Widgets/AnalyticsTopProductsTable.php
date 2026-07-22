<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class AnalyticsTopProductsTable extends TableWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 40;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('merchant.analytics.tables.products.heading'))
            ->description(__('merchant.analytics.tables.products.description'))
            ->records(fn () => app(MerchantAnalyticsQueryService::class)->productRows(
                $this->analyticsStoreId(),
                $this->analyticsPeriod(),
                10,
            ))
            ->columns([
                TextColumn::make('product')
                    ->label(__('merchant.analytics.tables.products.product'))
                    ->description(fn (array $record): string => $record['variant'])
                    ->weight(FontWeight::SemiBold)
                    ->wrap(),
                TextColumn::make('sku')
                    ->label('SKU'),
                TextColumn::make('orders')
                    ->label(__('merchant.analytics.tables.products.orders'))
                    ->numeric(),
                TextColumn::make('units')
                    ->label(__('merchant.analytics.tables.products.units'))
                    ->numeric()
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('gross_item_sales')
                    ->label(__('merchant.analytics.tables.products.gross_sales'))
                    ->state(fn (array $record): string => $this->formatCurrency((int) $record['gross_item_sales'])),
                TextColumn::make('average_price')
                    ->label(__('merchant.analytics.tables.products.average_price'))
                    ->state(fn (array $record): string => $this->formatCurrency((int) $record['average_price'])),
            ])
            ->emptyStateHeading(__('merchant.analytics.tables.products.empty_heading'))
            ->emptyStateDescription(__('merchant.analytics.tables.products.empty_description'))
            ->paginated(false)
            ->striped();
    }
}
