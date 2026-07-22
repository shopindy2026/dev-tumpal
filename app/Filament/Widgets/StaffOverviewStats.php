<?php

namespace App\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class StaffOverviewStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    protected ?string $heading = 'Staff summary';

    protected ?string $description = 'Review the current team structure for this store.';

    protected ?string $pollingInterval = null;

    /**
     * @var array{total_admins?: int, total_staff?: int, active_team_members?: int, pending_invites?: int}
     */
    public array $summary = [];

    protected function getStats(): array
    {
        return [
            Stat::make('Total Store Admins', number_format((int) ($this->summary['total_admins'] ?? 0)))
                ->icon(Heroicon::OutlinedShieldCheck)
                ->color('primary'),
            Stat::make('Total Staff', number_format((int) ($this->summary['total_staff'] ?? 0)))
                ->icon(Heroicon::OutlinedUserGroup)
                ->color('gray'),
            Stat::make('Pending Invites', number_format((int) ($this->summary['pending_invites'] ?? 0)))
                ->icon(Heroicon::OutlinedEnvelope)
                ->color('warning'),
            Stat::make('Active Team Members', number_format((int) ($this->summary['active_team_members'] ?? 0)))
                ->icon(Heroicon::OutlinedUsers)
                ->color('success'),
        ];
    }
}
