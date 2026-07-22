<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class AnalyticsPaymentMethodsTable extends TableWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 50;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('merchant.analytics.tables.payments.heading'))
            ->description(__('merchant.analytics.tables.payments.description'))
            ->records(fn () => app(MerchantAnalyticsQueryService::class)->paymentMethodRows(
                $this->analyticsStoreId(),
                $this->analyticsPeriod(),
            ))
            ->columns([
                TextColumn::make('method')
                    ->label(__('merchant.analytics.tables.payments.method'))
                    ->description(fn (array $record): string => strtoupper((string) $record['method_code']))
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('completed')
                    ->label(__('merchant.analytics.tables.payments.completed'))
                    ->numeric(),
                TextColumn::make('paid')
                    ->label(__('merchant.analytics.tables.payments.paid'))
                    ->numeric()
                    ->color('success'),
                TextColumn::make('expired')
                    ->label(__('merchant.analytics.tables.payments.expired'))
                    ->numeric()
                    ->color('warning'),
                TextColumn::make('failed')
                    ->label(__('merchant.analytics.tables.payments.failed'))
                    ->numeric()
                    ->color('danger'),
                TextColumn::make('success_rate')
                    ->label(__('merchant.analytics.tables.payments.success_rate'))
                    ->state(fn (array $record): string => $record['success_rate'] === null
                        ? '—'
                        : number_format((float) $record['success_rate'], 1, ',', '.').'%')
                    ->badge()
                    ->color(fn (array $record): string => match (true) {
                        $record['success_rate'] === null => 'gray',
                        (float) $record['success_rate'] >= 80 => 'success',
                        (float) $record['success_rate'] >= 60 => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('paid_amount')
                    ->label(__('merchant.analytics.tables.payments.paid_amount'))
                    ->state(fn (array $record): string => $this->formatCurrency((int) $record['paid_amount'])),
            ])
            ->emptyStateHeading(__('merchant.analytics.tables.payments.empty_heading'))
            ->emptyStateDescription(__('merchant.analytics.tables.payments.empty_description'))
            ->paginated(false)
            ->striped();
    }
}
