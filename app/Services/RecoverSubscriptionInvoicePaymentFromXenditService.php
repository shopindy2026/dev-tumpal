<?php

namespace App\Services;

use App\Models\SubscriptionInvoice;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use RuntimeException;

class RecoverSubscriptionInvoicePaymentFromXenditService
{
    public function __construct(
        private readonly XenditApiClient $xenditApiClient,
        private readonly FinalizeSubscriptionInvoicePaymentService $finalizeSubscriptionInvoicePaymentService,
    ) {}

    public function recover(
        SubscriptionInvoice $invoice,
        ?int $actorUserId = null,
        string $source = 'platform_store_profile_xendit_status',
    ): SubscriptionInvoice {
        if (! $invoice->isPayable()) {
            throw new RuntimeException('This billing invoice is no longer payable.');
        }

        if (! $this->isLinkedToXendit($invoice)) {
            throw new RuntimeException('This billing invoice is not linked to Xendit.');
        }

        $sessionPayload = null;
        $paymentRequestPayload = null;
        $sessionId = $this->sessionId($invoice);
        $paymentRequestId = $this->paymentRequestId($invoice);

        if (filled($sessionId)) {
            $sessionPayload = $this->getSessionPayload($sessionId);
            $this->assertProviderPayloadMatchesInvoice($invoice, $sessionPayload);

            $paymentRequestId = (string) (
                Arr::get($sessionPayload, 'payment_request_id')
                ?: $paymentRequestId
            );
        }

        if (filled($paymentRequestId)) {
            $paymentRequestPayload = $this->getPaymentRequestPayload($paymentRequestId);
            $this->assertProviderPayloadMatchesInvoice($invoice, $paymentRequestPayload);

            if (! $this->isSuccessfulPaymentRequest($paymentRequestPayload)) {
                throw new RuntimeException('Xendit does not show this billing invoice payment as succeeded yet.');
            }
        } elseif ($sessionPayload === null || ! $this->isSuccessfulSession($sessionPayload)) {
            throw new RuntimeException('Xendit does not show this billing invoice session as completed yet.');
        }

        $providerPaymentReference = filled($paymentRequestId)
            ? $paymentRequestId
            : (string) $sessionId;

        return $this->finalizeSubscriptionInvoicePaymentService->finalize($invoice, [
            'provider_payment_request_id' => $providerPaymentReference,
            'paid_at' => $this->paidAt($paymentRequestPayload, $sessionPayload),
            'provider_payload' => [
                'automatic_recovery' => true,
                'source' => $source,
                'confirmed_by_user_id' => $actorUserId,
                'session_id' => $sessionId,
                'payment_request_id' => $paymentRequestId ?: null,
                'session_status_payload' => $sessionPayload,
                'payment_request_status_payload' => $paymentRequestPayload,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function getSessionPayload(string $sessionId): array
    {
        $response = $this->xenditApiClient->get('/sessions/'.$sessionId);

        return $this->xenditApiClient->ensureSuccessful($response, 'subscription invoice session status lookup');
    }

    /**
     * @return array<string, mixed>
     */
    private function getPaymentRequestPayload(string $paymentRequestId): array
    {
        $response = $this->xenditApiClient->get(
            '/v3/payment_requests/'.$paymentRequestId,
            null,
            [],
            [
                'api-version' => (string) config('services.xendit.payment_request_api_version', '2024-11-11'),
            ],
        );

        return $this->xenditApiClient->ensureSuccessful($response, 'subscription invoice payment request status lookup');
    }

    private function sessionId(SubscriptionInvoice $invoice): ?string
    {
        $reference = (string) $invoice->payment_link_reference;

        return Arr::get($invoice->provider_payload_json ?? [], 'session_id')
            ?: Arr::get($invoice->provider_payload_json ?? [], 'response_payload.payment_session_id')
            ?: (Str::startsWith($reference, 'ps-') ? $reference : null);
    }

    private function paymentRequestId(SubscriptionInvoice $invoice): ?string
    {
        $reference = (string) $invoice->payment_link_reference;

        return Arr::get($invoice->provider_payload_json ?? [], 'payment_request_id')
            ?: Arr::get($invoice->provider_payload_json ?? [], 'response_payload.payment_request_id')
            ?: (Str::startsWith($reference, 'pr-') ? $reference : null);
    }

    private function isLinkedToXendit(SubscriptionInvoice $invoice): bool
    {
        if ($invoice->payment_provider === EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
            return true;
        }

        if (filled($invoice->payment_provider)) {
            return false;
        }

        $reference = (string) $invoice->payment_link_reference;
        $paymentLinkUrl = (string) $invoice->payment_link_url;

        return Str::startsWith($reference, ['ps-', 'pr-'])
            || Str::contains($paymentLinkUrl, ['xendit.', 'xen.to'])
            || filled($this->sessionId($invoice))
            || filled($this->paymentRequestId($invoice));
    }

    /**
     * @param  array<string, mixed>  $providerPayload
     */
    private function assertProviderPayloadMatchesInvoice(SubscriptionInvoice $invoice, array $providerPayload): void
    {
        $referenceId = Arr::get($providerPayload, 'reference_id');

        if (filled($referenceId) && $referenceId !== 'subscription-invoice-'.$invoice->id) {
            throw new RuntimeException('Xendit returned a payment reference that does not match this billing invoice.');
        }

        $metadataInvoiceId = Arr::get($providerPayload, 'metadata.subscription_invoice_id');

        if (filled($metadataInvoiceId) && (string) $metadataInvoiceId !== (string) $invoice->id) {
            throw new RuntimeException('Xendit returned metadata for a different billing invoice.');
        }

        $providerAmount = Arr::get($providerPayload, 'request_amount', Arr::get($providerPayload, 'amount'));

        if (is_numeric($providerAmount) && abs((float) $providerAmount - (float) $invoice->total_amount) >= 1) {
            throw new RuntimeException('Xendit returned a payment amount that does not match this billing invoice.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isSuccessfulSession(array $payload): bool
    {
        return in_array(Str::upper((string) Arr::get($payload, 'status')), ['COMPLETED', 'SUCCEEDED', 'PAID'], true);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isSuccessfulPaymentRequest(array $payload): bool
    {
        return in_array(Str::upper((string) Arr::get($payload, 'status')), ['SUCCEEDED', 'COMPLETED', 'PAID'], true);
    }

    /**
     * @param  array<string, mixed>|null  $paymentRequestPayload
     * @param  array<string, mixed>|null  $sessionPayload
     */
    private function paidAt(?array $paymentRequestPayload, ?array $sessionPayload): string
    {
        return (string) (
            Arr::get($paymentRequestPayload ?? [], 'updated')
            ?: Arr::get($paymentRequestPayload ?? [], 'created')
            ?: Arr::get($sessionPayload ?? [], 'updated')
            ?: Arr::get($sessionPayload ?? [], 'created')
            ?: now()->toIso8601String()
        );
    }
}
