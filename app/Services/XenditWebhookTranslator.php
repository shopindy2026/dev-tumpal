<?php

namespace App\Services;

use App\Models\PaymentAttempt;
use App\Models\PaymentProviderAccount;
use App\Models\PayoutRequest;
use App\Models\Refund;
use App\Models\WebhookEvent;
use Illuminate\Support\Arr;

class XenditWebhookTranslator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{event_type: string, event_key: string, payload: array<string, mixed>}
     */
    public function translateInboundPayload(array $payload): array
    {
        $normalized = $this->normalize($payload);

        return [
            'event_type' => $this->internalEventType($normalized),
            'event_key' => $this->eventKey($payload, $normalized),
            'payload' => $normalized,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function normalize(array $payload): array
    {
        if (isset($payload['event_type'])) {
            $metadata = Arr::get($payload, 'metadata', Arr::get($payload, 'data.metadata', []));

            return [
                'event' => $payload['event_type'],
                'created' => Arr::get($payload, 'created', now()->toIso8601String()),
                'data' => [
                    'status' => Arr::get($payload, 'status'),
                    'payment_request_id' => Arr::get($payload, 'provider_payment_request_id', Arr::get($payload, 'payment_request_id')),
                    'payment_id' => Arr::get($payload, 'payment_id', Arr::get($payload, 'provider_reference_id')),
                    'session_id' => Arr::get($payload, 'payment_session_id', Arr::get($payload, 'session_id', Arr::get($payload, 'data.payment_session_id', Arr::get($payload, 'data.session_id')))),
                    'reference_id' => Arr::get($payload, 'reference_id'),
                    'amount' => Arr::get($payload, 'amount'),
                    'request_amount' => Arr::get($payload, 'requested_amount', Arr::get($payload, 'request_amount')),
                    'paid_amount' => Arr::get($payload, 'paid_amount'),
                    'processor_fee_amount' => Arr::get($payload, 'processor_fee_amount', Arr::get($payload, 'provider_fee_amount')),
                    'business_id' => Arr::get($payload, 'business_id'),
                    'user_id' => Arr::get($payload, 'xendit_for_user_id', Arr::get($payload, 'user_id')),
                    'channel_code' => Arr::get($payload, 'channel_code', Arr::get($payload, 'payment_channel')),
                    'failure_code' => Arr::get($payload, 'failure_code'),
                    'failure_message' => Arr::get($payload, 'failure_message', Arr::get($payload, 'message')),
                    'provider_refund_id' => Arr::get($payload, 'provider_refund_id'),
                    'provider_payout_id' => Arr::get($payload, 'provider_payout_id', Arr::get($payload, 'id')),
                    'metadata' => is_array($metadata) ? $metadata : [],
                ],
                'raw' => $payload,
            ];
        }

        if (isset($payload['event'], $payload['data']) && is_array($payload['data'])) {
            return [
                'event' => $payload['event'],
                'created' => Arr::get($payload, 'created', now()->toIso8601String()),
                'data' => $payload['data'],
                'raw' => $payload,
            ];
        }

        foreach (['paymentCapture', 'paymentAuthorization', 'paymentFailure', 'paymentRefund', 'payout'] as $envelopeKey) {
            $value = Arr::get($payload, $envelopeKey.'.value');

            if (is_array($value) && isset($value['event'])) {
                return [
                    'event' => $value['event'],
                    'created' => Arr::get($value, 'created', now()->toIso8601String()),
                    'data' => Arr::get($value, 'data', []),
                    'raw' => $payload,
                ];
            }
        }

        return [
            'event' => 'unknown',
            'created' => now()->toIso8601String(),
            'data' => [],
            'raw' => $payload,
        ];
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    public function internalEventType(array $normalized): string
    {
        $event = (string) ($normalized['event'] ?? 'unknown');
        $status = strtoupper((string) Arr::get($normalized, 'data.status', ''));
        $failureCode = strtoupper((string) Arr::get($normalized, 'data.failure_code', ''));

        return match (true) {
            str_starts_with($event, 'account.') => $event,
            $event === 'payment.paid' => 'payment.paid',
            $event === 'payment.expired' => 'payment.expired',
            $event === 'payment_session.completed' => 'payment.paid',
            $event === 'payment_session.expired' => 'payment.expired',
            $event === 'payment.capture' && $status === 'SUCCEEDED' => 'payment.paid',
            $event === 'payment.capture' && $status === 'EXPIRED' => 'payment.expired',
            $event === 'payment.failure' && ($status === 'EXPIRED' || $failureCode === 'PAYMENT_REQUEST_EXPIRED') => 'payment.expired',
            str_starts_with($event, 'refund.') && $status === 'SUCCEEDED' => 'refund.succeeded',
            str_starts_with($event, 'refund.') && in_array($status, ['FAILED', 'CANCELLED', 'REJECTED'], true) => 'refund.failed',
            str_starts_with($event, 'refund.') && in_array($status, ['PENDING', 'REQUESTED', 'APPROVED', 'PROCESSING'], true) => 'refund.pending',
            str_starts_with($event, 'payout.') && $status === 'SUCCEEDED' => 'payout.succeeded',
            str_starts_with($event, 'payout.') && $status === 'FAILED' => 'payout.failed',
            default => $event,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $normalized
     */
    public function eventKey(array $payload, array $normalized): string
    {
        if (filled($payload['event_key'] ?? null)) {
            return (string) $payload['event_key'];
        }

        $base = implode('|', array_filter([
            (string) ($normalized['event'] ?? 'unknown'),
            (string) Arr::get($normalized, 'data.payment_request_id'),
            (string) Arr::get($normalized, 'data.payment_id'),
            (string) Arr::get($normalized, 'data.session_id'),
            (string) Arr::get($normalized, 'data.provider_refund_id'),
            (string) Arr::get($normalized, 'data.provider_payout_id'),
            (string) Arr::get($normalized, 'data.reference_id'),
            (string) Arr::get($normalized, 'data.metadata.payment_attempt_id'),
            (string) Arr::get($normalized, 'data.metadata.refund_id'),
            (string) Arr::get($normalized, 'data.metadata.payout_request_id'),
            (string) Arr::get($normalized, 'data.user_id'),
            (string) Arr::get($normalized, 'data.id'),
            (string) Arr::get($normalized, 'raw.business_id'),
            (string) Arr::get($normalized, 'data.status'),
            (string) ($normalized['created'] ?? ''),
        ]));

        return hash('sha256', $base !== '' ? $base : json_encode($payload));
    }

    public function resolvePaymentAttempt(WebhookEvent $webhookEvent): ?PaymentAttempt
    {
        $payload = $webhookEvent->payload_json ?? [];
        $normalized = $this->normalize($payload);
        $providerPaymentId = Arr::get($normalized, 'data.payment_id');
        $internalPaymentAttemptId = Arr::get($normalized, 'data.metadata.payment_attempt_id')
            ?? Arr::get($normalized, 'raw.metadata.payment_attempt_id');
        $merchantReferenceId = Arr::get($normalized, 'data.reference_id');
        $providerPaymentRequestId = Arr::get($normalized, 'data.payment_request_id');
        $sessionId = Arr::get($normalized, 'data.session_id');
        $subAccountContext = $this->subAccountContext($normalized);

        $attempt = null;

        if (filled($providerPaymentId)) {
            $attempt = PaymentAttempt::query()
                ->with('paymentProviderAccount')
                ->where('provider_code', 'xendit')
                ->where('xendit_latest_payment_id', (string) $providerPaymentId)
                ->first();
        }

        if ($attempt === null && filled($internalPaymentAttemptId)) {
            $attempt = PaymentAttempt::query()
                ->with('paymentProviderAccount')
                ->where('provider_code', 'xendit')
                ->whereKey((int) $internalPaymentAttemptId)
                ->first();
        }

        if ($attempt === null && filled($merchantReferenceId)) {
            $attempt = PaymentAttempt::query()
                ->with('paymentProviderAccount')
                ->where('provider_code', 'xendit')
                ->where('request_payload_json->reference_id', (string) $merchantReferenceId)
                ->first();
        }

        if ($attempt === null && filled($providerPaymentRequestId)) {
            $attempt = PaymentAttempt::query()
                ->with('paymentProviderAccount')
                ->where('provider_code', 'xendit')
                ->where('provider_payment_request_id', (string) $providerPaymentRequestId)
                ->first();
        }

        if ($attempt === null && filled($sessionId)) {
            $attempt = PaymentAttempt::query()
                ->with('paymentProviderAccount')
                ->where('provider_code', 'xendit')
                ->where(function ($query) use ($sessionId): void {
                    $query->where('xendit_session_id', (string) $sessionId)
                        ->orWhere(function ($nested) use ($sessionId): void {
                            $nested->where('payment_method_code', PaymentAttempt::METHOD_XENDIT_PAYMENT_LINK)
                                ->where('provider_reference_id', (string) $sessionId);
                        });
                })
                ->first();
        }

        if ($attempt === null) {
            return null;
        }

        if (filled($subAccountContext) && (string) optional($attempt->paymentProviderAccount)->provider_account_id !== (string) $subAccountContext) {
            return null;
        }

        return $attempt;
    }

    public function resolveRefund(WebhookEvent $webhookEvent): ?Refund
    {
        $payload = $webhookEvent->payload_json ?? [];
        $normalized = $this->normalize($payload);
        $providerRefundId = Arr::get($normalized, 'data.provider_refund_id')
            ?? Arr::get($normalized, 'data.id');
        $internalRefundId = Arr::get($normalized, 'data.metadata.refund_id')
            ?? Arr::get($normalized, 'raw.metadata.refund_id');
        $referenceId = Arr::get($normalized, 'data.reference_id');
        $paymentRequestId = Arr::get($normalized, 'data.payment_request_id');
        $subAccountContext = $this->subAccountContext($normalized);

        $refund = null;

        if (filled($providerRefundId)) {
            $refund = Refund::query()
                ->where('provider_code', 'xendit')
                ->where('provider_refund_id', (string) $providerRefundId)
                ->first();
        }

        if ($refund === null && filled($internalRefundId)) {
            $refund = Refund::query()
                ->where('provider_code', 'xendit')
                ->whereKey((int) $internalRefundId)
                ->first();
        }

        if ($refund === null && filled($referenceId)) {
            $refund = Refund::query()
                ->where('provider_code', 'xendit')
                ->where(function ($query) use ($referenceId): void {
                    $query->where('refund_number', (string) $referenceId)
                        ->orWhere('request_payload_json->reference_id', (string) $referenceId);
                })
                ->latest('id')
                ->first();
        }

        if ($refund === null && filled($paymentRequestId)) {
            $refund = Refund::query()
                ->where('provider_code', 'xendit')
                ->where('xendit_payment_request_id', (string) $paymentRequestId)
                ->latest('id')
                ->first();
        }

        if ($refund === null) {
            return null;
        }

        if (filled($subAccountContext) && (string) $refund->xendit_for_user_id !== (string) $subAccountContext) {
            return null;
        }

        return $refund;
    }

    public function resolvePaymentProviderAccount(WebhookEvent $webhookEvent): ?PaymentProviderAccount
    {
        $payload = $webhookEvent->payload_json ?? [];
        $normalized = $this->normalize($payload);

        $providerAccountId = Arr::get($normalized, 'data.user_id')
            ?? Arr::get($normalized, 'raw.business_id')
            ?? Arr::get($normalized, 'data.id');

        if (! filled($providerAccountId)) {
            return null;
        }

        return PaymentProviderAccount::query()
            ->where('provider_code', 'xendit')
            ->where('provider_account_id', (string) $providerAccountId)
            ->first();
    }

    public function resolvePayoutRequest(WebhookEvent $webhookEvent): ?PayoutRequest
    {
        $payload = $webhookEvent->payload_json ?? [];
        $normalized = $this->normalize($payload);
        $providerPayoutId = Arr::get($normalized, 'data.provider_payout_id')
            ?? Arr::get($normalized, 'data.id');
        $referenceId = Arr::get($normalized, 'data.reference_id');
        $payoutRequestId = Arr::get($normalized, 'data.metadata.payout_request_id')
            ?? Arr::get($normalized, 'raw.metadata.payout_request_id');
        $userId = Arr::get($normalized, 'data.user_id')
            ?? Arr::get($normalized, 'data.business_id')
            ?? Arr::get($normalized, 'raw.business_id');

        $query = PayoutRequest::query()
            ->where('provider_code', 'xendit');

        if (filled($providerPayoutId)) {
            $query->where('provider_payout_id', (string) $providerPayoutId);
        } elseif (filled($payoutRequestId)) {
            $query->whereKey((int) $payoutRequestId);
        } elseif (filled($referenceId)) {
            $query->where(function ($builder) use ($referenceId): void {
                $builder->where('payout_number', (string) $referenceId)
                    ->orWhere('request_payload_json->reference_id', (string) $referenceId);
            });
        } else {
            return null;
        }

        /** @var PayoutRequest|null $payoutRequest */
        $payoutRequest = $query->latest('id')->first();

        if ($payoutRequest === null) {
            return null;
        }

        if (filled($userId) && (string) $payoutRequest->subAccountContext() !== (string) $userId) {
            return null;
        }

        return $payoutRequest;
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    private function subAccountContext(array $normalized): ?string
    {
        $context = Arr::get($normalized, 'data.user_id')
            ?? Arr::get($normalized, 'data.business_id')
            ?? Arr::get($normalized, 'raw.business_id');

        return filled($context) ? (string) $context : null;
    }
}
