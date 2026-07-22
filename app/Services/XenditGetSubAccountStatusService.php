<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;
use Throwable;

class XenditGetSubAccountStatusService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function get(PaymentProviderAccount $providerAccount): array
    {
        if (! $providerAccount->hasRealProviderIdentity()) {
            throw new \RuntimeException('Payment provider account does not have a real provider identity yet.');
        }

        try {
            $response = $this->xenditApiClient->get('/v2/accounts/'.$providerAccount->provider_account_id);

            return $this->xenditApiClient->ensureSuccessful($response, 'sub-account status lookup');
        } catch (Throwable $throwable) {
            if (! $this->shouldUseNonProductionFallback()) {
                throw $throwable;
            }

            report($throwable);

            return $this->simulatedStatusPayload($providerAccount, $throwable);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function simulatedStatusPayload(PaymentProviderAccount $providerAccount, Throwable $throwable): array
    {
        $overridePayload = data_get($providerAccount->metadata_json, 'simulation.status_payload');

        if (is_array($overridePayload) && $overridePayload !== []) {
            return array_merge($overridePayload, [
                'simulated' => true,
                'simulation_reason' => 'non_production_fallback',
                'simulation_error' => $throwable->getMessage(),
            ]);
        }

        return [
            'id' => $providerAccount->provider_account_id,
            'status' => data_get($providerAccount->provider_status_payload_json, 'status', 'PENDING_REVIEW'),
            'account_info' => [
                'payments_enabled' => (bool) $providerAccount->payments_enabled,
                'payouts_enabled' => (bool) $providerAccount->payouts_enabled,
            ],
            'simulated' => true,
            'simulation_reason' => 'non_production_fallback',
            'simulation_error' => $throwable->getMessage(),
        ];
    }

    private function shouldUseNonProductionFallback(): bool
    {
        return app()->environment(['local', 'testing', 'development'])
            && (bool) config('services.xendit.non_production_fallback', false);
    }
}
