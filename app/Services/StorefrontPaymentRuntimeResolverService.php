<?php

namespace App\Services;

use App\Models\PaymentAttempt;

class StorefrontPaymentRuntimeResolverService
{
    public function __construct(
        private readonly XenditOwnedPaymentMethodCatalogService $catalogService,
    ) {
    }

    /**
     * @return array{runtime_flow: string, channel_code: string}
     */
    public function resolve(string $methodCode): array
    {
        $method = $this->catalogService->method($methodCode);

        if ($method === null) {
            throw new \RuntimeException(sprintf('Unknown storefront payment method [%s].', $methodCode));
        }

        return match ($method['runtime_class']) {
            'local_render' => [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => $methodCode,
            ],
            'redirect' => [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => $methodCode,
            ],
            default => throw new \RuntimeException(sprintf(
                'Unsupported storefront payment runtime class [%s] for method [%s].',
                $method['runtime_class'],
                $methodCode,
            )),
        };
    }
}
