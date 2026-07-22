<?php

namespace App\Filament\Pages;

use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantPaymentOnboardingReadService;
use Filament\Actions\Action;
use Filament\Support\Enums\Size;

class PaymentOnboardingReview extends BasePaymentOnboardingPage
{
    protected static ?string $slug = 'settings/payments/onboarding/review';

    protected string $view = 'filament.pages.payment-onboarding-review';

    public function mount(
        EnsureStorePaymentCoreDefaultsService $paymentCoreDefaultsService,
        MerchantPaymentOnboardingReadService $merchantPaymentOnboardingReadService,
    ): void {
        parent::mount($paymentCoreDefaultsService, $merchantPaymentOnboardingReadService);

        if ($this->store !== null) {
            $this->redirect('/admin/settings/payments/onboarding/business', navigate: true);
        }
    }

    public function getTitle(): string
    {
        return 'Review & submit';
    }

    public function getSubheading(): ?string
    {
        return 'Review the Owned payment-account foundation details before Shopindy submits them.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToPayments')
                ->label('Back to Payments')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->size(Size::Small)
                ->url(Payments::getUrl()),
        ];
    }

    protected function currentStepKey(): string
    {
        return 'review';
    }
}
