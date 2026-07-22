<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Models\SubscriptionInvoice;
use App\Services\Platform\Analytics\PlatformRevenueAnalyticsService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RecentBillingTable extends BaseAnalyticsTableWidget
{
    protected static ?int $sort = 61;

    public function table(Table $table): Table
    {
        return $table
            ->heading('Recent billing activity')
            ->description('Recent subscription invoice activity in the selected reporting window. Revenue here is platform subscription billing only.')
            ->query(app(PlatformRevenueAnalyticsService::class)->recentBillingQuery($this->analyticsFilters()))
            ->columns([
                TextColumn::make('store.name')
                    ->label('Store')
                    ->description(fn (SubscriptionInvoice $record): string => '@'.($record->store?->handle ?? 'store'))
                    ->weight('medium'),
                TextColumn::make('billing_status')
                    ->label('Billing status')
                    ->state(fn (SubscriptionInvoice $record): string => $record->statusLabel())
                    ->badge()
                    ->color(fn (SubscriptionInvoice $record): string => $record->statusColor()),
                TextColumn::make('plan_context')
                    ->label('Current plan / price context')
                    ->state(fn (SubscriptionInvoice $record): string => ($record->storeSubscription?->subscriptionPlan?->name ?? 'Basic merchant').' • '.ucfirst((string) $record->phase_snapshot))
                    ->description(fn (SubscriptionInvoice $record): string => 'Invoice '.($record->invoice_number ?? '-'))
                    ->wrap(),
                TextColumn::make('last_invoice_amount')
                    ->label('Last invoice amount')
                    ->state(fn (SubscriptionInvoice $record): string => 'IDR '.number_format((int) $record->total_amount, 0, ',', '.')),
                TextColumn::make('timing')
                    ->label('Last paid at / due at')
                    ->state(fn (SubscriptionInvoice $record): string => $record->paid_at?->format('Y-m-d H:i') ?? ($record->due_at?->format('Y-m-d H:i') ?? '-'))
                    ->description(fn (SubscriptionInvoice $record): string => $record->paid_at ? 'Paid at' : 'Due at'),
                TextColumn::make('current_lifecycle_state')
                    ->label('Current lifecycle state')
                    ->state(fn (SubscriptionInvoice $record): string => $record->storeSubscription?->labelForStatus() ?? 'Unknown')
                    ->description(fn (SubscriptionInvoice $record): ?string => $record->storeSubscription?->labelForPhase())
                    ->badge()
                    ->color(fn (SubscriptionInvoice $record): string => match ($record->storeSubscription?->status) {
                        'blocked', 'suspended' => 'danger',
                        'past_due' => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('action')
                    ->label('Action')
                    ->state('View store profile')
                    ->url(fn (SubscriptionInvoice $record): string => '/platform/stores/'.$record->store_id)
                    ->color('primary'),
            ])
            ->defaultPaginationPageOption(5)
            ->paginated([5]);
    }
}
