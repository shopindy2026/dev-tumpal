<?php

namespace App\Filament\Pages;

use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantPaymentOnboardingReadService;
use Filament\Actions\Action;
use Filament\Support\Enums\Size;

class PaymentOnboarding extends BasePaymentOnboardingPage
{
    protected static ?string $slug = 'settings/payments/onboarding';

    protected string $view = 'filament.pages.payment-onboarding';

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
        return 'Set up your payment account';
    }

    public function getSubheading(): ?string
    {
        return 'Continue to the business profile step to connect your payment account.';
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
        return 'overview';
    }
}
