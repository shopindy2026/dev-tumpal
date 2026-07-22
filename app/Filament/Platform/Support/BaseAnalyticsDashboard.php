<?php

namespace App\Filament\Platform\Support;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\Platform\Analytics\PlatformAnalyticsFilterService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;

abstract class BaseAnalyticsDashboard extends BaseDashboard
{
    use HasFiltersForm;
    use InteractsWithPlatformAdmin;

    protected static string | \UnitEnum | null $navigationGroup = 'Analytics';

    public function mount(): void
    {
        $this->requirePlatformAdmin();

        $filterService = app(PlatformAnalyticsFilterService::class);

        if (! is_array($this->filters) || $this->filters === []) {
            $this->filters = $filterService->defaultFilterInput();
            $this->getFiltersForm()->fill($this->filters);
        }

        $this->dispatchSessionNotifications();
    }

    public function getColumns(): int | array
    {
        return [
            'md' => 2,
            'xl' => 4,
        ];
    }

    public function filtersForm(Schema $schema): Schema
    {
        $filterService = app(PlatformAnalyticsFilterService::class);

        return $schema
            ->components([
                Section::make($this->filtersSectionHeading())
                    ->description($this->filtersSectionDescription())
                    ->columnSpanFull()
                    ->schema([
                        Select::make('preset')
                            ->label('Date range preset')
                            ->options($filterService->presetOptions())
                            ->default($filterService->defaultFilterInput()['preset'])
                            ->native(false)
                            ->required(),
                        DatePicker::make('start_date')
                            ->label('Start date')
                            ->native(false)
                            ->displayFormat('d M Y'),
                        DatePicker::make('end_date')
                            ->label('End date')
                            ->native(false)
                            ->displayFormat('d M Y'),
                    ])
                    ->columns([
                        'md' => 3,
                        'xl' => 3,
                    ]),
            ]);
    }

    protected function filtersSectionHeading(): string
    {
        return 'Analytics filters';
    }

    protected function filtersSectionDescription(): string
    {
        return 'All widgets on this page use the same reporting window.';
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return [];
    }
}
