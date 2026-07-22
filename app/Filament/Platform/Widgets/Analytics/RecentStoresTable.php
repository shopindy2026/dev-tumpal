<?php

namespace App\Filament\Platform\Widgets\Analytics;

use App\Models\Store;
use App\Services\Platform\Analytics\PlatformGrowthAnalyticsService;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RecentStoresTable extends BaseAnalyticsTableWidget
{
    protected static ?int $sort = 60;

    public function table(Table $table): Table
    {
        $growth = app(PlatformGrowthAnalyticsService::class);

        return $table
            ->heading('Recent stores')
            ->description('Stores created in the selected reporting window with current publish, first-order, and billing context.')
            ->query($growth->recentStoresQuery($this->analyticsFilters()))
            ->columns([
                TextColumn::make('name')
                    ->label('Store')
                    ->description(fn (Store $record): string => '@'.$record->handle)
                    ->weight('medium'),
                TextColumn::make('owner_label')
                    ->label('Owner')
                    ->state(fn (Store $record): string => $growth->ownerLabel($record))
                    ->wrap(),
                TextColumn::make('created_at')
                    ->label('Created at')
                    ->dateTime('Y-m-d H:i')
                    ->sortable(),
                TextColumn::make('published_status')
                    ->label('Published status')
                    ->state(fn (Store $record): string => ucfirst(str_replace('_', ' ', (string) $record->status)))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Published' => 'success',
                        'Suspended' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('first_order_status')
                    ->label('First order status')
                    ->state(fn (Store $record): string => filled($record->first_paid_order_at) ? 'Reached' : 'Not yet')
                    ->description(fn (Store $record): ?string => filled($record->first_paid_order_at) ? date('Y-m-d', strtotime((string) $record->first_paid_order_at)) : null)
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Reached' ? 'success' : 'gray'),
                TextColumn::make('current_billing_status')
                    ->label('Current billing status')
                    ->state(fn (Store $record): string => $record->subscription?->labelForStatus() ?? 'Trial active')
                    ->description(fn (Store $record): ?string => $record->subscription?->labelForPhase())
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Checkout blocked' => 'danger',
                        'Past due' => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('action')
                    ->label('Action')
                    ->state('View store profile')
                    ->url(fn (Store $record): string => '/platform/stores/'.$record->id)
                    ->color('primary'),
            ])
            ->defaultPaginationPageOption(5)
            ->paginated([5]);
    }
}
