<?php

namespace App\Services;

use App\Models\ManagedDomainOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateManagedDomainOrderPaymentLinkService
{
    private const LOCAL_FAKE_PROVIDER_CODE = 'local_fake';

    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
    ) {}

    public function ensure(ManagedDomainOrder $order): ManagedDomainOrder
    {
        /** @var array{order: ManagedDomainOrder, payload: array<string, mixed>|null} $prepared */
        $prepared = DB::transaction(function () use ($order): array {
            /** @var ManagedDomainOrder $lockedOrder */
            $lockedOrder = ManagedDomainOrder::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertPayableOrder($lockedOrder);

            if ($this->canReuseExistingLink($lockedOrder)) {
                return [
                    'order' => $lockedOrder->fresh(),
                    'payload' => null,
                ];
            }

            $payload = $this->requestPayload($lockedOrder);
            $activeReferenceId = $this->activeReferenceId($lockedOrder);

            if ($this->isLocalFakeMode()) {
                $lockedOrder->forceFill([
                    'payment_provider' => self::LOCAL_FAKE_PROVIDER_CODE,
                    'payment_link_reference' => 'local-'.(string) $payload['reference_id'],
                    'payment_link_url' => url('/admin/settings/domains/managed/'.(string) $lockedOrder->managed_domain_id).'?local_fake_payment=1',
                    'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                        'active_reference_id' => $payload['reference_id'],
                        'mode' => self::LOCAL_FAKE_PROVIDER_CODE,
                        'request_payload' => $payload,
                        'message' => 'Local fake managed-domain payment mode is enabled. Real provider payment link creation was skipped.',
                    ]),
                ])->save();

                return [
                    'order' => $lockedOrder->fresh(),
                    'payload' => null,
                ];
            }

            $lockedOrder->forceFill([
                'payment_provider' => $this->expectedProviderCode(),
                'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                    'active_reference_id' => $activeReferenceId,
                    'request_payload' => $payload,
                ]),
            ])->save();

            return [
                'order' => $lockedOrder->fresh(),
                'payload' => $payload,
            ];
        });

        if ($prepared['payload'] === null) {
            return $prepared['order'];
        }

        $payload = $prepared['payload'];
        $response = $this->xenditApiClient->post('/sessions', $payload, null, [
            'Idempotency-key' => (string) $payload['reference_id'],
        ]);

        $data = $this->xenditApiClient->ensureSuccessful($response, 'managed domain payment link creation');
        $paymentLinkUrl = (string) ($data['payment_link_url'] ?? '');
        $paymentRequestId = (string) ($data['payment_request_id'] ?? $data['id'] ?? '');

        if ($paymentLinkUrl === '' || $paymentRequestId === '') {
            throw new \RuntimeException('Xendit managed domain session response was missing a payment link or reference id.');
        }

        return DB::transaction(function () use ($prepared, $payload, $data, $paymentLinkUrl, $paymentRequestId): ManagedDomainOrder {
            /** @var ManagedDomainOrder $lockedOrder */
            $lockedOrder = ManagedDomainOrder::query()
                ->whereKey($prepared['order']->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertPayableOrder($lockedOrder);

            if ($this->canReuseExistingLink($lockedOrder)) {
                return $lockedOrder->fresh();
            }

            if ((string) data_get($lockedOrder->provider_payload_json, 'request_payload.reference_id') !== (string) $payload['reference_id']) {
                return $lockedOrder->fresh();
            }

            $lockedOrder->forceFill([
                'payment_provider' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
                'payment_link_reference' => $paymentRequestId,
                'payment_link_url' => $paymentLinkUrl,
                'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                    'active_reference_id' => $payload['reference_id'],
                    'session_id' => $data['id'] ?? null,
                    'payment_request_id' => $data['payment_request_id'] ?? null,
                    'request_payload' => $payload,
                    'response_payload' => $data,
                ]),
            ])->save();

            return $lockedOrder->fresh();
        });
    }

    private function isLocalFakeMode(): bool
    {
        return app()->environment(['local', 'testing', 'development'])
            && config('payments.provider_mode', 'xendit') === self::LOCAL_FAKE_PROVIDER_CODE;
    }

    private function assertPayableOrder(ManagedDomainOrder $order): void
    {
        if ($order->managed_domain_id === null) {
            throw new \RuntimeException('Managed domain orders must be linked to a managed domain before payment-link creation.');
        }

        if ($order->payment_status !== 'awaiting_payment' || $order->order_status !== 'awaiting_payment') {
            throw new \RuntimeException('Only awaiting-payment managed domain orders can create a payment link.');
        }
    }

    private function canReuseExistingLink(ManagedDomainOrder $order): bool
    {
        if (
            $order->payment_status !== 'awaiting_payment'
            || $order->order_status !== 'awaiting_payment'
            || $order->payment_provider !== $this->expectedProviderCode()
            || $order->payment_link_url === null
            || $order->payment_link_reference === null
        ) {
            return false;
        }

        $requestPayload = data_get($order->provider_payload_json, 'request_payload', []);

        if (! is_array($requestPayload)) {
            return false;
        }

        return (int) ($requestPayload['amount'] ?? 0) === (int) $order->amount
            && (string) ($requestPayload['currency'] ?? '') === (string) $order->currency
            && (string) data_get($order->provider_payload_json, 'active_reference_id') === (string) ($requestPayload['reference_id'] ?? '')
            && str_starts_with((string) ($requestPayload['reference_id'] ?? ''), 'managed-domain-order-'.$order->id.'-');
    }

    private function expectedProviderCode(): string
    {
        return $this->isLocalFakeMode()
            ? self::LOCAL_FAKE_PROVIDER_CODE
            : EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER;
    }

    private function activeReferenceId(ManagedDomainOrder $order): ?string
    {
        $activeReferenceId = (string) data_get($order->provider_payload_json, 'active_reference_id', '');

        if ($activeReferenceId !== '') {
            return $activeReferenceId;
        }

        if ($order->payment_link_reference === null || $order->payment_link_url === null) {
            return null;
        }

        $requestReferenceId = (string) data_get($order->provider_payload_json, 'request_payload.reference_id', '');

        return $requestReferenceId !== ''
            ? $requestReferenceId
            : null;
    }

    /**
     * @return array{
     *     reference_id: string,
     *     session_type: string,
     *     mode: string,
     *     amount: int,
     *     currency: string,
     *     country: string,
     *     description: string,
     *     success_return_url: string,
     *     cancel_return_url: string,
     *     metadata: array{
     *         managed_domain_order_id: int,
     *         managed_domain_id: int|null,
     *         domain_name: string
     *     }
     * }
     */
    private function requestPayload(ManagedDomainOrder $order): array
    {
        return [
            'reference_id' => $this->referenceId($order),
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => (int) $order->amount,
            'currency' => $order->currency,
            'country' => (string) config('services.xendit.country', 'ID'),
            'description' => $this->description($order),
            'success_return_url' => url('/admin/settings/domains/managed/'.$order->managed_domain_id),
            'cancel_return_url' => url('/admin/settings/domains/managed/'.$order->managed_domain_id),
            'metadata' => [
                'managed_domain_order_id' => $order->id,
                'managed_domain_id' => $order->managed_domain_id,
                'domain_name' => $order->domain_name,
            ],
        ];
    }

    private function referenceId(ManagedDomainOrder $order): string
    {
        $existingRequestPayload = data_get($order->provider_payload_json, 'request_payload', []);
        $existingReferenceId = is_array($existingRequestPayload) ? (string) ($existingRequestPayload['reference_id'] ?? '') : '';

        if (
            $order->payment_provider === $this->expectedProviderCode()
            && is_array($existingRequestPayload)
            && (int) ($existingRequestPayload['amount'] ?? 0) === (int) $order->amount
            && (string) ($existingRequestPayload['currency'] ?? '') === (string) $order->currency
            && str_starts_with($existingReferenceId, 'managed-domain-order-'.$order->id.'-')
        ) {
            return $existingReferenceId;
        }

        return 'managed-domain-order-'.$order->id.'-'.Str::uuid()->toString();
    }

    private function description(ManagedDomainOrder $order): string
    {
        return match ($order->order_type) {
            'renewal' => 'Domain renewal '.$order->domain_name,
            'restore' => 'Domain restore '.$order->domain_name,
            default => 'Domain purchase '.$order->domain_name,
        };
    }
}
