<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Models\Store;
use App\Services\Platform\StoreRiskReviewService;
use Filament\Panel;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Illuminate\Support\Facades\Route;

class RiskReview extends Page
{
    use InteractsWithPlatformAdmin;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'risk/{store}';

    protected string $view = 'filament.platform.pages.risk-review';

    public ?Store $storeRecord = null;

    public static function routes(Panel $panel, ?PageConfiguration $configuration = null): void
    {
        $middleware = static::getRouteMiddleware($panel);

        if ($configuration) {
            $middleware = [
                ...$middleware,
                "page-configuration:{$configuration->getKey()}",
            ];
        }

        Route::get(static::getRoutePath($panel), static::class)
            ->middleware($middleware)
            ->withoutMiddleware(static::getWithoutRouteMiddleware($panel))
            ->whereNumber('store')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $store): void
    {
        $this->requirePlatformAdmin();
        $this->storeRecord = Store::query()->findOrFail($store);
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Risk review for '.$this->storeRecord?->name;
    }

    public function getSubheading(): ?string
    {
        return 'Inspect this store’s risk signals, level, notes, and operator actions.';
    }

    protected function getViewData(): array
    {
        return app(StoreRiskReviewService::class)->review($this->storeRecord, $this->requirePlatformAdmin());
    }
}
