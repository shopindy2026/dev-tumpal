<?php

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Support\Enums\Size;

class PaymentOnboardingStatus extends BasePaymentOnboardingPage
{
    protected static ?string $slug = 'settings/payments/onboarding/status';

    protected string $view = 'filament.pages.payment-onboarding-status';

    public function getTitle(): string
    {
        return 'Onboarding status';
    }

    public function getSubheading(): ?string
    {
        return 'Review the current approval state of your payment account.';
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
        return 'verification';
    }
}
