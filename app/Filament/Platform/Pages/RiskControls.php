<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\Platform\StoreRiskReviewService;
use Filament\Pages\Page;

class RiskControls extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-shield-exclamation';

    protected static ?string $navigationLabel = 'Risk Controls';

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'risk';

    protected string $view = 'filament.platform.pages.risk-controls';

    /**
     * @var array{search:string,risk_level:string,operator_state:string,category:string,recency:string,unresolved:string,sort:string}
     */
    public array $filters = [
        'search' => '',
        'risk_level' => '',
        'operator_state' => '',
        'category' => '',
        'recency' => '',
        'unresolved' => '',
        'sort' => 'score_desc',
    ];

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->filters = [
            'search' => trim((string) request()->query('search', '')),
            'risk_level' => (string) request()->query('risk_level', ''),
            'operator_state' => (string) request()->query('operator_state', ''),
            'category' => (string) request()->query('category', ''),
            'recency' => (string) request()->query('recency', ''),
            'unresolved' => (string) request()->query('unresolved', ''),
            'sort' => (string) request()->query('sort', 'score_desc'),
        ];
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Risk controls';
    }

    public function getSubheading(): ?string
    {
        return 'Review flagged stores, explainable risk signals, and operator actions.';
    }

    protected function getViewData(): array
    {
        return app(StoreRiskReviewService::class)->queue($this->filters, $this->requirePlatformAdmin());
    }
}
