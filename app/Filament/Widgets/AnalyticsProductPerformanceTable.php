<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Pagination\LengthAwarePaginator;

class AnalyticsProductPerformanceTable extends TableWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 35;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('merchant.analytics.product_performance.heading'))
            ->description(__('merchant.analytics.product_performance.description'))
            ->records(fn (
                ?string $search,
                ?string $sortColumn,
                ?string $sortDirection,
                ?array $filters,
                int $page,
                int $recordsPerPage,
            ): LengthAwarePaginator => app(MerchantAnalyticsQueryService::class)->productPerformanceRows(
                storeId: $this->analyticsStoreId(),
                period: $this->analyticsPeriod(),
                search: $search,
                status: is_string($filters['status']['value'] ?? null) ? $filters['status']['value'] : null,
                sortColumn: $sortColumn,
                sortDirection: $sortDirection,
                page: $page,
                perPage: $recordsPerPage,
            ))
            ->searchable()
            ->searchPlaceholder(__('merchant.analytics.product_performance.search'))
            ->defaultSort('gross_item_sales', 'desc')
            ->columns([
                TextColumn::make('product')
                    ->label(__('merchant.analytics.product_performance.columns.product'))
                    ->description(fn (array $record): string => $record['code'])
                    ->weight(FontWeight::SemiBold)
                    ->searchable()
                    ->sortable()
                    ->wrap(),
                TextColumn::make('status')
                    ->label(__('merchant.analytics.product_performance.columns.status'))
                    ->formatStateUsing(fn (string $state): string => __('merchant.analytics.product_performance.statuses.'.$state))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'archived' => 'warning',
                        'deleted' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('product_viewers')
                    ->label(__('merchant.analytics.product_performance.columns.viewers'))
                    ->state(fn (array $record): string => $this->nullableInteger($record['product_viewers']))
                    ->sortable(),
                TextColumn::make('cart_visitors')
                    ->label(__('merchant.analytics.product_performance.columns.cart_visitors'))
                    ->state(fn (array $record): string => $this->nullableInteger($record['cart_visitors']))
                    ->sortable(),
                TextColumn::make('paid_orders')
                    ->label(__('merchant.analytics.product_performance.columns.paid_orders'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('units_sold')
                    ->label(__('merchant.analytics.product_performance.columns.units_sold'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('product_conversion')
                    ->label(__('merchant.analytics.product_performance.columns.product_conversion'))
                    ->state(fn (array $record): string => $this->nullablePercent($record['product_conversion'])),
                TextColumn::make('cart_conversion')
                    ->label(__('merchant.analytics.product_performance.columns.cart_conversion'))
                    ->state(fn (array $record): string => $this->nullablePercent($record['cart_conversion'])),
                TextColumn::make('gross_item_sales')
                    ->label(__('merchant.analytics.product_performance.columns.gross_item_sales'))
                    ->state(fn (array $record): string => $this->formatCurrency((int) $record['gross_item_sales']))
                    ->sortable(),
                TextColumn::make('returned_units')
                    ->label(__('merchant.analytics.product_performance.columns.returned_units'))
                    ->numeric()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('merchant.analytics.product_performance.filters.status'))
                    ->options([
                        'active' => __('merchant.analytics.product_performance.statuses.active'),
                        'draft' => __('merchant.analytics.product_performance.statuses.draft'),
                        'archived' => __('merchant.analytics.product_performance.statuses.archived'),
                        'deleted' => __('merchant.analytics.product_performance.statuses.deleted'),
                    ])
                    ->native(false),
            ])
            ->paginationPageOptions([15, 25, 50])
            ->defaultPaginationPageOption(15)
            ->emptyStateHeading(__('merchant.analytics.product_performance.empty_heading'))
            ->emptyStateDescription(__('merchant.analytics.product_performance.empty_description'))
            ->striped();
    }

    private function nullableInteger(mixed $value): string
    {
        return is_numeric($value)
            ? $this->formatInteger((int) $value)
            : __('merchant.analytics.comparison.unavailable_short');
    }

    private function nullablePercent(mixed $value): string
    {
        return is_numeric($value)
            ? number_format((float) $value, 1, ',', '.').'%'
            : '—';
    }
}
