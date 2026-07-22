<?php

namespace App\Services;

use App\Models\PaymentProviderAccount;
use App\Models\Store;
use Throwable;
use RuntimeException;

class CreateSubAccountService
{
    public function __construct(
        private readonly XenditCreateSubAccountService $xenditCreateSubAccountService,
        private readonly SyncPaymentProviderAccountLifecycleService $syncPaymentProviderAccountLifecycleService,
    ) {
    }

    public function ensureForStore(Store $store, string $providerCode): PaymentProviderAccount
    {
        $existing = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', $providerCode)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        if ($providerCode !== EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
            throw new RuntimeException('Unsupported payment provider: '.$providerCode);
        }

        return PaymentProviderAccount::query()->create([
            'store_id' => $store->id,
            'provider_code' => $providerCode,
            'provider_account_id' => $this->placeholderProviderAccountId($store, $providerCode),
            'business_name' => $store->name,
            'business_email' => $store->contact_email,
            'provider_account_type' => PaymentProviderAccount::ACCOUNT_TYPE_OWNED,
            'provider_verification_method' => PaymentProviderAccount::VERIFICATION_METHOD_PLATFORM_MANAGED,
            'provider_next_action' => 'complete_on_platform',
            'status' => PaymentProviderAccount::STATUS_PENDING_PROVIDER_ACCOUNT,
            'onboarding_status' => PaymentProviderAccount::ONBOARDING_NOT_STARTED,
            'provider_status' => PaymentProviderAccount::PROVIDER_UNKNOWN,
            'verification_status' => PaymentProviderAccount::VERIFICATION_NOT_STARTED,
            'capabilities_status' => PaymentProviderAccount::CAPABILITIES_PENDING,
            'payments_enabled' => false,
            'payouts_enabled' => false,
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
            'metadata_json' => [
                'placeholder' => true,
                'provisioning_state' => 'merchant_payment_onboarding_required',
            ],
        ]);
    }

    /**
     * @param  array{business_name?: string|null, email?: string|null}  $onboardingData
     */
    public function provisionForStore(Store $store, string $providerCode, array $onboardingData = []): PaymentProviderAccount
    {
        $existing = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', $providerCode)
            ->first();

        if ($providerCode !== EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
            throw new RuntimeException('Unsupported payment provider: '.$providerCode);
        }

        if ($existing !== null && $existing->hasRealProviderIdentity()) {
            return $existing;
        }

        try {
            $provisioned = $this->xenditCreateSubAccountService->create(
                $store,
                $onboardingData['business_name'] ?? null,
                $onboardingData['email'] ?? null,
            );
        } catch (Throwable $throwable) {
            if (! $this->shouldUseNonProductionFallback()) {
                throw $throwable;
            }

            report($throwable);

            $provisioned = $this->simulatedProvisioningPayload(
                $store,
                $onboardingData['business_name'] ?? null,
                $onboardingData['email'] ?? null,
                $throwable,
            );
        }

        $providerAccount = $existing ?? $this->ensureForStore($store, $providerCode);

        $providerAccount->forceFill([
            'provider_account_id' => $provisioned['provider_account_id'],
            'business_name' => $onboardingData['business_name'] ?? $providerAccount->business_name,
            'business_email' => $onboardingData['email'] ?? $providerAccount->business_email,
            'metadata_json' => $provisioned['metadata_json'],
        ])->save();

        return $this->syncPaymentProviderAccountLifecycleService->applyProviderPayload(
            $providerAccount->fresh(),
            $provisioned['provider_payload'],
            'provider_create_response',
            'Owned sub-account provisioning response received.',
            keepOnboardingSubmitted: true,
        );
    }

    private function placeholderProviderAccountId(Store $store, string $providerCode): string
    {
        return sprintf('pending-%s-store-%d', $providerCode, $store->id);
    }

    private function shouldUseNonProductionFallback(): bool
    {
        return app()->environment(['local', 'testing', 'development'])
            && (bool) config('services.xendit.non_production_fallback', false);
    }

    /**
     * @return array{provider_account_id: string, metadata_json: array<string, mixed>, provider_payload: array<string, mixed>}
     */
    private function simulatedProvisioningPayload(Store $store, ?string $businessName, ?string $email, Throwable $throwable): array
    {
        $normalizedBusinessName = trim((string) ($businessName ?: $store->name));
        $normalizedEmail = strtolower(trim((string) ($email ?: $store->contact_email ?: sprintf('payments+store-%d@example.invalid', $store->id))));
        $providerAccountId = sprintf('simulated-xendit-store-%d', $store->id);

        return [
            'provider_account_id' => $providerAccountId,
            'metadata_json' => [
                'submitted_business_name' => $normalizedBusinessName,
                'submitted_email' => $normalizedEmail,
                'simulation' => [
                    'active' => true,
                    'mode' => 'non_production_fallback',
                    'provider' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
                    'message' => 'Real owned-account provisioning was skipped because non-production fallback mode is active.',
                    'failure' => $throwable->getMessage(),
                ],
                'response' => [
                    'id' => $providerAccountId,
                    'status' => 'PENDING_REVIEW',
                    'type' => 'OWNED',
                    'simulated' => true,
                ],
            ],
            'provider_payload' => [
                'id' => $providerAccountId,
                'status' => 'PENDING_REVIEW',
                'type' => 'OWNED',
                'email' => $normalizedEmail,
                'public_profile' => [
                    'business_name' => $normalizedBusinessName,
                ],
                'simulated' => true,
                'simulation_reason' => 'non_production_fallback',
                'simulation_error' => $throwable->getMessage(),
            ],
        ];
    }
}
