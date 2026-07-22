<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;

class XenditOwnedPaymentTruthService
{
    public function __construct(
        private readonly XenditOwnedPaymentRuntimeConfigService $ownedPaymentRuntimeConfigService,
    ) {
    }

    public function masterDisplayName(): string
    {
        $masterName = trim((string) config('services.xendit.master_display_name', config('app.name', 'Shopindy')));

        return $masterName !== '' ? $masterName : 'Shopindy';
    }

    /**
     * @return array{masterName: string, headline: string, body: string}
     */
    public function displayNameTruth(): array
    {
        return [
            'masterName' => $this->masterDisplayName(),
            'headline' => 'Provider payment pages may show the platform Master Name.',
            'body' => 'Some provider or customer-facing payment surfaces may show the Shopindy platform/master legal name instead of your business name. This is normal for the Owned model and does not mean the payment is routed outside your store account.',
        ];
    }

    /**
     * @return list<array{label: string, enabled: bool, helper: string}>
     */
    public function paymentMethods(bool $enabled): array
    {
        $helper = $enabled
            ? 'Supported in Shopindy hosted checkout while your Owned payment account stays active.'
            : 'Supported by Shopindy for this Owned model, but live checkout still waits for payment-account activation.';

        return collect($this->ownedPaymentRuntimeConfigService->supportedPaymentMethodFamilies())
            ->map(fn (string $label): array => [
                'label' => $label,
                'enabled' => $enabled,
                'helper' => $helper,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  list<array{label: string, enabled: bool, helper: string}>  $paymentMethods
     * @return array{supported: string, enabled: string}
     */
    public function paymentMethodSummaries(array $paymentMethods): array
    {
        return [
            'supported' => collect($paymentMethods)
                ->pluck('label')
                ->implode(', '),
            'enabled' => collect($paymentMethods)
                ->where('enabled', true)
                ->pluck('label')
                ->implode(', '),
        ];
    }

    /**
     * @return array{subaccountType: string, subaccountId: ?string, businessName: ?string, businessEmail: ?string, verificationStatus: string, capabilitiesStatus: string, webhookMode: string}
     */
    public function paymentAccountTruth(?PaymentProviderAccount $providerAccount): array
    {
        return [
            'subaccountType' => 'Owned',
            'subaccountId' => $providerAccount?->provider_account_id,
            'businessName' => $providerAccount?->business_name,
            'businessEmail' => $providerAccount?->business_email,
            'verificationStatus' => $this->humanizeStatus($providerAccount?->verification_status ?? PaymentProviderAccount::VERIFICATION_NOT_STARTED),
            'capabilitiesStatus' => $this->humanizeStatus($providerAccount?->capabilities_status ?? PaymentProviderAccount::CAPABILITIES_PENDING),
            'webhookMode' => $this->humanizeStatus($providerAccount?->webhook_status ?? PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED),
        ];
    }

    private function humanizeStatus(string $status): string
    {
        return str($status)
            ->replace('_', ' ')
            ->title()
            ->value();
    }
}
