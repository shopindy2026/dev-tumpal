<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\PlatformCoreOpsService;
use Filament\Pages\Page;

class AuditLogs extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Audit Logs';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'audit';

    protected string $view = 'filament.platform.pages.audit-logs';

    /**
     * @var array{log_type:string,store:string,actor:string,action:string,timeframe:string,search:string}
     */
    public array $filters = [
        'log_type' => 'all',
        'store' => '',
        'actor' => '',
        'action' => '',
        'timeframe' => '',
        'search' => '',
    ];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->filters = [
            'log_type' => (string) request()->query('log_type', 'all'),
            'store' => (string) request()->query('store', ''),
            'actor' => trim((string) request()->query('actor', '')),
            'action' => trim((string) request()->query('action', '')),
            'timeframe' => (string) request()->query('timeframe', ''),
            'search' => trim((string) request()->query('search', '')),
        ];
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Audit logs';
    }

    public function getSubheading(): ?string
    {
        return 'Review merchant and platform actions across the platform.';
    }

    protected function getViewData(): array
    {
        $service = app(PlatformCoreOpsService::class);

        return [
            'filters' => $this->filters,
            'logs' => $service->paginateAuditLogs($this->filters),
            'storeOptions' => $service->storeOptions(),
        ];
    }
}
