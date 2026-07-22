<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\PlatformCoreOpsService;
use Filament\Pages\Page;

class GlobalSearch extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-magnifying-glass';

    protected static ?string $navigationLabel = 'Global Search';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'search';

    protected string $view = 'filament.platform.pages.search';

    /**
     * @var array{query:string,result_type:string,store_status:string,payments_status:string,billing_state:string}
     */
    public array $filters = [
        'query' => '',
        'result_type' => 'all',
        'store_status' => '',
        'payments_status' => '',
        'billing_state' => '',
    ];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->filters = [
            'query' => trim((string) request()->query('query', '')),
            'result_type' => (string) request()->query('result_type', 'all'),
            'store_status' => (string) request()->query('store_status', ''),
            'payments_status' => (string) request()->query('payments_status', ''),
            'billing_state' => (string) request()->query('billing_state', ''),
        ];
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Global search';
    }

    public function getSubheading(): ?string
    {
        return 'Find stores and orders across the platform.';
    }

    protected function getViewData(): array
    {
        return [
            'filters' => $this->filters,
            ...app(PlatformCoreOpsService::class)->search($this->filters),
        ];
    }
}
