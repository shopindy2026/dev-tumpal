<?php

namespace App\Filament\Platform\Pages;

use App\Filament\Platform\Pages\Concerns\InteractsWithPlatformAdmin;
use App\Services\PlatformCoreOpsService;
use Filament\Pages\Page;

class PaymentKycReviews extends Page
{
    use InteractsWithPlatformAdmin;

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-identification';

    protected static ?string $navigationLabel = 'Payment KYC Reviews';

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'payment-kyc-reviews';

    protected string $view = 'filament.platform.pages.payment-kyc-reviews';

    public function mount(): void
    {
        $this->requirePlatformAdmin();
        $this->dispatchSessionNotifications();
    }

    public function getTitle(): string
    {
        return 'Payment KYC reviews';
    }

    public function getSubheading(): ?string
    {
        return 'Review merchant-submitted payment KYC and release stores only after Xendit is active.';
    }

    protected function getViewData(): array
    {
        return [
            'reviews' => app(PlatformCoreOpsService::class)->paymentKycReviews(),
        ];
    }
}
