<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Models\MerchantPaymentPlatformReview;
use App\Services\PlatformCoreOpsService;
use Filament\Panel;
use Filament\Pages\Page;
use Filament\Pages\PageConfiguration;
use Illuminate\Support\Facades\Route;

class PaymentKycReviewDetail extends Page
{
    use InteractsWithPlatformAdmin;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'payment-kyc-reviews/{review}';

    protected string $view = 'filament.platform.pages.payment-kyc-review-detail';

    public ?MerchantPaymentPlatformReview $reviewRecord = null;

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
            ->whereNumber('review')
            ->name(static::getRelativeRouteName($panel));
    }

    public function mount(string $review): void
    {
        $this->requirePlatformAdmin();
        $this->reviewRecord = MerchantPaymentPlatformReview::query()->findOrFail($review);
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Payment KYC review #'.$this->reviewRecord?->id;
    }

    public function getSubheading(): ?string
    {
        return 'Review merchant KYC details together with the current Xendit activation state.';
    }

    protected function getViewData(): array
    {
        return app(PlatformCoreOpsService::class)->paymentKycReviewDetail($this->reviewRecord);
    }
}
