<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\PlatformCoreOpsService;
use Filament\Pages\Page;

class Stores extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationLabel = 'Stores';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'stores';

    protected string $view = 'filament.platform.pages.stores';

    /**
     * @var array{search:string,store_status:string,payments_status:string,billing_state:string,shipping_readiness:string,domain_state:string}
     */
    public array $filters = [
        'search' => '',
        'store_status' => '',
        'payments_status' => '',
        'billing_state' => '',
        'shipping_readiness' => '',
        'domain_state' => '',
    ];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->filters = [
            'search' => trim((string) request()->query('search', '')),
            'store_status' => (string) request()->query('store_status', ''),
            'payments_status' => (string) request()->query('payments_status', ''),
            'billing_state' => (string) request()->query('billing_state', ''),
            'shipping_readiness' => (string) request()->query('shipping_readiness', ''),
            'domain_state' => (string) request()->query('domain_state', ''),
        ];
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Stores';
    }

    public function getSubheading(): ?string
    {
        return 'Review stores and their operational status.';
    }

    protected function getViewData(): array
    {
        $service = app(PlatformCoreOpsService::class);

        return [
            'filters' => $this->filters,
            'stores' => $service->paginateStores($this->filters),
        ];
    }
}
