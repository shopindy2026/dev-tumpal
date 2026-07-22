<?php

namespace App\Filament\Pages;

use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantPaymentOnboardingReadService;
use Filament\Actions\Action;
use Filament\Support\Enums\Size;

class PaymentOnboardingRepresentative extends BasePaymentOnboardingPage
{
    protected static ?string $slug = 'settings/payments/onboarding/representative';

    protected string $view = 'filament.pages.payment-onboarding-representative';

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
        return 'Representative details';
    }

    public function getSubheading(): ?string
    {
        return 'This detailed verification step is deferred for a later phase unless activation later requires it.';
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
        return 'representative';
    }
}
