<?php

namespace App\Services;

class XenditOwnedPaymentRuntimeConfigService
{
    public function __construct(
        private readonly XenditOwnedPaymentMethodCatalogService $methodCatalogService,
    ) {
    }

    /**
     * @return list<array{key: string, label: string, field: string}>
     */
    public function supportedPaymentMethodFamiliesWithPreferenceFields(): array
    {
        return $this->methodCatalogService->supportedPaymentMethodFamiliesWithPreferenceFields();
    }

    /**
     * @return list<string>
     */
    public function supportedPaymentMethodFamilies(): array
    {
        return $this->methodCatalogService->supportedPaymentMethodFamilies();
    }

    /**
     * @return list<string>
     */
    public function sessionAllowedPaymentChannels(): array
    {
        return $this->normalizeChannels(config('services.xendit.owned_session_allowed_payment_channels', []));
    }

    /**
     * @return list<string>
     */
    public function supportedPaymentRequestChannels(): array
    {
        return $this->normalizeChannels(config('services.xendit.owned_payment_request_channels', []));
    }

    /**
     * @return list<string>
     */
    public function configuredOwnedPaymentMethodCodes(): array
    {
        return $this->normalizeChannels(config('services.xendit.owned_payment_method_codes', []));
    }

    public function assertPaymentRequestChannelSupported(string $channelCode): void
    {
        if (! in_array($channelCode, $this->supportedPaymentRequestChannels(), true)) {
            throw new \RuntimeException('This Owned payment-request channel is not enabled for the current Phase 2 runtime.');
        }
    }

    public function assertSessionChannelSupported(string $channelCode): void
    {
        if (! in_array($channelCode, $this->sessionAllowedPaymentChannels(), true)) {
            throw new \RuntimeException('This Owned session channel is not enabled for the current storefront runtime.');
        }
    }

    /**
     * @param  mixed  $channels
     * @return list<string>
     */
    private function normalizeChannels(mixed $channels): array
    {
        if (! is_array($channels)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $channel): string => is_string($channel) ? trim($channel) : '',
            $channels,
        )));
    }
}
