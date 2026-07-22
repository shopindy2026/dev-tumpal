<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Models\PayoutRequest;
use Filament\Panel;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Illuminate\Support\Facades\Route;

class PayoutDetail extends Page
{
    use InteractsWithPlatformAdmin;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'payout-requests/{payout}';

    protected string $view = 'filament.platform.pages.payout-detail';

    public ?PayoutRequest $payoutRequest = null;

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
            ->whereNumber('payout')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $payout): void
    {
        $this->requirePlatformAdmin();
        $this->payoutRequest = PayoutRequest::query()->with('store')->whereKey($payout)->firstOrFail();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Payout requests';
    }

    public function getSubheading(): ?string
    {
        return 'Review and process merchant payout requests.';
    }

    protected function getViewData(): array
    {
        return [
            'payout' => $this->payoutRequest,
        ];
    }
}
