<?php

namespace App\Filament\Pages;

use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\MerchantPaymentOnboardingReadService;
use Filament\Actions\Action;
use Filament\Support\Enums\Size;

class PaymentOnboardingDocuments extends BasePaymentOnboardingPage
{
    protected static ?string $slug = 'settings/payments/onboarding/documents';

    protected string $view = 'filament.pages.payment-onboarding-documents';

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
        return 'Documents';
    }

    public function getSubheading(): ?string
    {
        return 'Document submission is deferred for a later verification phase unless activation later requires it.';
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
        return 'documents';
    }
}
