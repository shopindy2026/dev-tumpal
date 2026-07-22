<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;

class XenditSubmitVerificationService
{
    /**
     * @return array<string, mixed>
     */
    public function submit(PaymentProviderAccount $providerAccount): array
    {
        return [
            'provider_verification_method' => PaymentProviderAccount::VERIFICATION_METHOD_PLATFORM_MANAGED,
            'provider_next_action' => $providerAccount->isPaymentsEnabled()
                ? null
                : 'wait_for_platform_review',
            'provider_next_action_payload_json' => [
                'mode' => PaymentProviderAccount::VERIFICATION_METHOD_PLATFORM_MANAGED,
                'managed_by' => 'shopindy_platform',
                'provider' => 'xendit',
            ],
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
            'webhook_configured_at' => $providerAccount->webhook_configured_at ?? now(),
        ];
    }
}
