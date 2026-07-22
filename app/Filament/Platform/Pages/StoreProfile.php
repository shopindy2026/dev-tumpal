<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Models\Store;
use App\Services\PlatformCoreOpsService;
use Filament\Panel;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Illuminate\Support\Facades\Route;

class StoreProfile extends Page
{
    use InteractsWithPlatformAdmin;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'stores/{store}';

    protected string $view = 'filament.platform.pages.store-profile';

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
        return 'Store '.$this->storeRecord?->name;
    }

    public function getSubheading(): ?string
    {
        return 'Review this store’s profile, status, and operational context.';
    }

    protected function getViewData(): array
    {
        return app(PlatformCoreOpsService::class)->storeProfile(
            $this->storeRecord,
            filled(request()->query('order')) ? (string) request()->query('order') : null,
        );
    }
}
