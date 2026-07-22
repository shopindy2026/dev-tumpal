<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithMerchantAnalytics;
use App\Models\Refund;
use App\Services\Merchant\Analytics\MerchantAnalyticsQueryService;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class AnalyticsRecentRefundsTable extends TableWidget
{
    use InteractsWithMerchantAnalytics;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected static ?int $sort = 60;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('merchant.analytics.tables.refunds.heading'))
            ->description(__('merchant.analytics.tables.refunds.description'))
            ->records(fn () => app(MerchantAnalyticsQueryService::class)->refundRows(
                $this->analyticsStoreId(),
                $this->analyticsPeriod(),
            )->take(10))
            ->columns([
                TextColumn::make('processed_at')
                    ->label(__('merchant.analytics.tables.refunds.date'))
                    ->dateTime('d M Y, H:i')
                    ->timezone(fn (): string => $this->analyticsStore()->reportingTimezone()),
                TextColumn::make('refund_number')
                    ->label(__('merchant.analytics.tables.refunds.refund'))
                    ->weight(FontWeight::SemiBold),
                TextColumn::make('transaction.order.order_number')
                    ->label(__('merchant.analytics.tables.refunds.order'))
                    ->placeholder('—'),
                TextColumn::make('refund_mode')
                    ->label(__('merchant.analytics.tables.refunds.method'))
                    ->state(fn (Refund $record): string => $record->modeLabel())
                    ->badge()
                    ->color('gray'),
                TextColumn::make('provider_code')
                    ->label(__('merchant.analytics.tables.refunds.provider'))
                    ->placeholder('—'),
                TextColumn::make('succeeded_amount')
                    ->label(__('merchant.analytics.tables.refunds.amount'))
                    ->state(fn (Refund $record): string => $this->formatCurrency((int) $record->succeeded_amount)),
            ])
            ->emptyStateHeading(__('merchant.analytics.tables.refunds.empty_heading'))
            ->emptyStateDescription(__('merchant.analytics.tables.refunds.empty_description'))
            ->paginated(false)
            ->striped();
    }
}
