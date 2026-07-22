<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\Platform\StoreRiskReviewService;
use Filament\Pages\Page;

class RiskFlags extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-queue-list';

    protected static ?string $navigationLabel = 'Risk Flags';

    protected static ?int $navigationSort = 7;

    protected static ?string $slug = 'risk/flags';

    protected string $view = 'filament.platform.pages.risk-flags';

    /**
     * @var array{search:string,store:string,category:string,status:string,timeframe:string}
     */
    public array $filters = [
        'search' => '',
        'store' => '',
        'category' => '',
        'status' => '',
        'timeframe' => '',
    ];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->filters = [
            'search' => trim((string) request()->query('search', '')),
            'store' => (string) request()->query('store', ''),
            'category' => (string) request()->query('category', ''),
            'status' => (string) request()->query('status', ''),
            'timeframe' => (string) request()->query('timeframe', ''),
        ];
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Risk flags';
    }

    public function getSubheading(): ?string
    {
        return 'Review individual risk flags and their current status.';
    }

    protected function getViewData(): array
    {
        return app(StoreRiskReviewService::class)->flags($this->filters, $this->requirePlatformAdmin());
    }
}
