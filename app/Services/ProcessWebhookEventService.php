<?php

namespace App\Services;

use App\Jobs\ProcessPaymentWebhookEventJob;
use App\Models\ManagedDomainOrder;
use App\Models\PaymentAttempt;
use App\Models\PayoutRequest;
use App\Models\SubscriptionInvoice;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class ProcessWebhookEventService
{
    public function __construct(
        private readonly FinalizeSuccessfulPaymentService $finalizeSuccessfulPaymentService,
        private readonly FinalizeSubscriptionInvoicePaymentService $finalizeSubscriptionInvoicePaymentService,
        private readonly FinalizeManagedDomainOrderPaymentService $finalizeManagedDomainOrderPaymentService,
        private readonly ExpirePaymentAttemptService $expirePaymentAttemptService,
        private readonly FinalizeRefundService $finalizeRefundService,
        private readonly ProcessPayoutService $processPayoutService,
        private readonly SyncPaymentProviderAccountLifecycleService $syncPaymentProviderAccountLifecycleService,
        private readonly XenditWebhookTranslator $xenditWebhookTranslator,
    ) {}

    public function receive(string $providerCode, Request $request): WebhookEvent
    {
        $payload = $request->all();

        if ($providerCode === EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
            $translated = $this->xenditWebhookTranslator->translateInboundPayload($payload);
            $eventType = $translated['event_type'];
            $eventKey = $translated['event_key'];
        } else {
            $eventType = (string) ($payload['event_type'] ?? $payload['type'] ?? 'unknown');
            $eventKey = (string) ($payload['event_key'] ?? $payload['id'] ?? hash('sha256', json_encode($payload)));
        }

        $webhookEvent = WebhookEvent::query()->firstOrCreate(
            [
                'provider_code' => $providerCode,
                'event_key' => $eventKey,
            ],
            [
                'event_type' => $eventType,
                'status' => WebhookEvent::STATUS_RECEIVED,
                'headers_json' => $request->headers->all(),
                'payload_json' => $payload,
                'failure_reason' => null,
                'received_at' => now(),
            ],
        );

        if ($webhookEvent->wasRecentlyCreated) {
            ProcessPaymentWebhookEventJob::dispatch($webhookEvent->id);
        }

        return $webhookEvent->fresh();
    }

    public function process(WebhookEvent $webhookEvent): WebhookEvent
    {
        try {
            return DB::transaction(function () use ($webhookEvent): WebhookEvent {
                /** @var WebhookEvent $event */
                $event = WebhookEvent::query()->whereKey($webhookEvent->id)->lockForUpdate()->firstOrFail();

                if (in_array($event->status, [WebhookEvent::STATUS_PROCESSED, WebhookEvent::STATUS_IGNORED], true)) {
                    return $event;
                }

                if ($event->provider_code === EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER) {
                    $event->forceFill([
                        'status' => WebhookEvent::STATUS_PROCESSING,
                        'failure_reason' => null,
                    ])->save();

                    $this->processXenditEvent($event);
                } else {
                    $event->forceFill([
                        'status' => WebhookEvent::STATUS_PROCESSING,
                        'failure_reason' => null,
                    ])->save();

                    $this->processLegacyEvent($event);
                }

                if ($event->status === WebhookEvent::STATUS_PROCESSING) {
                    $event->forceFill([
                        'status' => WebhookEvent::STATUS_PROCESSED,
                        'processed_at' => now(),
                    ])->save();
                }

                return $event;
            });
        } catch (\Throwable $throwable) {
            WebhookEvent::query()
                ->whereKey($webhookEvent->id)
                ->update([
                    'status' => WebhookEvent::STATUS_FAILED,
                    'failure_reason' => $throwable->getMessage(),
                    'processed_at' => now(),
                ]);

            throw $throwable;
        }
    }

    private function processXenditEvent(WebhookEvent $event): void
    {
        $eventType = (string) $event->event_type;

        if (str_starts_with($eventType, 'account.')) {
            $providerAccount = $this->xenditWebhookTranslator->resolvePaymentProviderAccount($event);

            if ($providerAccount === null) {
                $this->ignoreEvent($event, 'No payment provider account matched the Xendit account webhook payload.');

                return;
            }

            $this->syncPaymentProviderAccountLifecycleService->applyProviderPayload(
                $providerAccount,
                $event->payload_json ?? [],
                'xendit_account_webhook',
                'Owned payment-account lifecycle webhook processed.',
                keepOnboardingSubmitted: true,
            );

            return;
        }

        if (str_starts_with($eventType, 'refund.')) {
            $refund = $this->xenditWebhookTranslator->resolveRefund($event);

            if ($refund === null) {
                $this->ignoreEvent($event, 'No refund matched the Xendit webhook payload.');

                return;
            }

            match ($eventType) {
                'refund.pending' => $this->finalizeRefundService->finalize($refund, array_merge($event->payload_json ?? [], ['status' => 'pending'])),
                'refund.succeeded' => $this->finalizeRefundService->finalize($refund, $event->payload_json ?? []),
                'refund.failed' => $this->finalizeRefundService->finalize($refund, array_merge($event->payload_json ?? [], ['status' => 'failed'])),
                default => $this->ignoreEvent($event, 'Unhandled refund webhook event type.'),
            };

            return;
        }

        if (str_starts_with($eventType, 'payout.')) {
            $payoutRequest = $this->xenditWebhookTranslator->resolvePayoutRequest($event);

            if ($payoutRequest === null) {
                $this->ignoreEvent($event, 'No payout request matched the Xendit webhook payload.');

                return;
            }

            $this->validateXenditPayoutPayload($payoutRequest, $event->payload_json ?? []);
            $this->applyPayoutWebhook($payoutRequest, $eventType, $event->payload_json ?? []);

            return;
        }

        $paymentAttempt = $this->xenditWebhookTranslator->resolvePaymentAttempt($event);

        if ($paymentAttempt === null) {
            $subscriptionInvoice = $this->resolveSubscriptionInvoice($event);

            if ($subscriptionInvoice instanceof SubscriptionInvoice) {
                $this->applySubscriptionInvoiceWebhook($event, $subscriptionInvoice, $eventType, $event->payload_json ?? []);

                return;
            }

            $managedDomainOrder = $this->resolveManagedDomainOrder($event);

            if ($managedDomainOrder === null) {
                $this->ignoreEvent($event, 'No payment attempt or subscription invoice matched the Xendit webhook payload.');

                return;
            }

            $this->applyManagedDomainOrderWebhook($event, $managedDomainOrder, $eventType, $event->payload_json ?? []);

            return;
        }

        $this->validateXenditPaymentPayload($paymentAttempt, $event->payload_json ?? []);

        $normalized = $this->xenditWebhookTranslator->normalize($event->payload_json ?? []);
        $data = Arr::get($normalized, 'data', []);

        $paymentAttempt->forceFill([
            'provider_payment_request_id' => Arr::get($data, 'payment_request_id', $paymentAttempt->provider_payment_request_id),
            'xendit_session_id' => Arr::get($data, 'session_id') ?? $paymentAttempt->xendit_session_id,
            'xendit_latest_payment_id' => Arr::get($data, 'payment_id', $paymentAttempt->xendit_latest_payment_id),
            'xendit_channel_code' => Arr::get($data, 'channel_code', Arr::get($data, 'payment_channel', $paymentAttempt->xendit_channel_code)),
            'gross_paid_amount' => Arr::get($data, 'paid_amount', Arr::get($data, 'request_amount', $paymentAttempt->gross_paid_amount)),
            'raw_response_json' => array_merge($paymentAttempt->raw_response_json ?? [], [
                'latest_webhook_payload' => $event->payload_json ?? [],
            ]),
        ])->save();

        match ($eventType) {
            'payment.paid' => $this->finalizeSuccessfulPaymentService->finalize($paymentAttempt, [
                'provider_payment_request_id' => Arr::get($data, 'payment_request_id', $paymentAttempt->provider_payment_request_id),
                'xendit_session_id' => Arr::get($data, 'session_id') ?? $paymentAttempt->xendit_session_id,
                'xendit_latest_payment_id' => Arr::get($data, 'payment_id', $paymentAttempt->xendit_latest_payment_id),
                'xendit_channel_code' => Arr::get($data, 'channel_code', Arr::get($data, 'payment_channel', $paymentAttempt->xendit_channel_code)),
                'gross_paid_amount' => Arr::get($data, 'paid_amount', Arr::get($data, 'request_amount', $paymentAttempt->gross_paid_amount)),
                'processor_fee_amount' => Arr::get($data, 'processor_fee_amount', Arr::get($data, 'provider_fee_amount')),
                'paid_at' => Arr::get($data, 'updated') ?? Arr::get($normalized, 'created'),
                'settled_at' => Arr::get($data, 'settled_at'),
                'provider_payload' => $event->payload_json ?? [],
            ]),
            'payment.expired' => $this->expirePaymentAttemptService->expire($paymentAttempt),
            default => $this->ignoreEvent($event, 'Unhandled Xendit payment webhook event type.'),
        };
    }

    private function resolveSubscriptionInvoice(WebhookEvent $webhookEvent): ?SubscriptionInvoice
    {
        $payload = $webhookEvent->payload_json ?? [];
        $normalized = $this->xenditWebhookTranslator->normalize($payload);
        $providerPaymentRequestId = Arr::get($normalized, 'data.payment_request_id');
        $sessionId = Arr::get($normalized, 'data.payment_session_id')
            ?? Arr::get($normalized, 'data.session_id');
        $referenceId = Arr::get($normalized, 'data.reference_id');
        $metadataInvoiceId = Arr::get($normalized, 'data.metadata.subscription_invoice_id');
        $metadataStoreId = Arr::get($normalized, 'data.metadata.store_id');

        $invoice = null;

        if (filled($providerPaymentRequestId)) {
            $invoice = SubscriptionInvoice::query()
                ->where('payment_link_reference', (string) $providerPaymentRequestId)
                ->first();
        }

        if ($invoice instanceof SubscriptionInvoice) {
            return $invoice;
        }

        if (filled($sessionId)) {
            $invoice = SubscriptionInvoice::query()
                ->where(function ($query) use ($sessionId): void {
                    $query->where('payment_link_reference', (string) $sessionId)
                        ->orWhere('provider_payload_json->session_id', (string) $sessionId);
                })
                ->first();
        }

        if ($invoice instanceof SubscriptionInvoice) {
            return $invoice;
        }

        if (filled($metadataInvoiceId)) {
            $invoice = SubscriptionInvoice::query()
                ->whereKey((int) $metadataInvoiceId)
                ->when(filled($metadataStoreId), static fn ($query) => $query->where('store_id', (int) $metadataStoreId))
                ->first();
        }

        if ($invoice instanceof SubscriptionInvoice) {
            return $invoice;
        }

        if (! filled($referenceId)) {
            return null;
        }

        return SubscriptionInvoice::query()
            ->where('provider_payload_json->request_payload->reference_id', (string) $referenceId)
            ->first();
    }

    private function resolveManagedDomainOrder(WebhookEvent $webhookEvent): ?ManagedDomainOrder
    {
        $payload = $webhookEvent->payload_json ?? [];
        $normalized = $this->xenditWebhookTranslator->normalize($payload);
        $providerPaymentRequestId = Arr::get($normalized, 'data.payment_request_id');
        $referenceId = Arr::get($normalized, 'data.reference_id');
        $orderByPaymentRequestId = null;
        $orderByReferenceId = null;

        if (filled($providerPaymentRequestId)) {
            $orderByPaymentRequestId = ManagedDomainOrder::query()
                ->where('payment_link_reference', (string) $providerPaymentRequestId)
                ->first();
        }

        if (filled($referenceId)) {
            $orderByReferenceId = ManagedDomainOrder::query()
                ->where('provider_payload_json->request_payload->reference_id', (string) $referenceId)
                ->first();
        }

        if (
            $orderByPaymentRequestId instanceof ManagedDomainOrder
            && $orderByReferenceId instanceof ManagedDomainOrder
            && $orderByPaymentRequestId->id !== $orderByReferenceId->id
        ) {
            return null;
        }

        return $orderByPaymentRequestId
            ?? $orderByReferenceId;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applySubscriptionInvoiceWebhook(WebhookEvent $event, SubscriptionInvoice $invoice, string $eventType, array $payload): void
    {
        $normalized = $this->xenditWebhookTranslator->normalize($payload);
        $amount = Arr::get($normalized, 'data.request_amount', Arr::get($normalized, 'data.amount'));

        if ($amount !== null && (int) $amount !== (int) $invoice->total_amount) {
            throw new \RuntimeException('Webhook payment amount did not match the internal subscription invoice.');
        }

        match ($eventType) {
            'payment.paid' => $this->finalizeSubscriptionInvoicePaymentService->finalize($invoice, [
                'provider_payment_request_id' => Arr::get($normalized, 'data.payment_request_id', $invoice->payment_link_reference),
                'paid_at' => Arr::get($normalized, 'data.updated') ?? Arr::get($normalized, 'created'),
                'provider_payload' => $payload,
            ]),
            'payment.expired' => $invoice->forceFill([
                'status' => SubscriptionInvoice::STATUS_EXPIRED,
                'expired_at' => now(),
                'provider_payload_json' => array_merge($invoice->provider_payload_json ?? [], [
                    'latest_webhook_payload' => $payload,
                ]),
            ])->save(),
            default => $this->ignoreEvent($event, 'Unhandled Xendit subscription invoice webhook event type.'),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyManagedDomainOrderWebhook(WebhookEvent $event, ManagedDomainOrder $order, string $eventType, array $payload): void
    {
        $normalized = $this->xenditWebhookTranslator->normalize($payload);
        $amount = Arr::get($normalized, 'data.request_amount');

        if ($amount !== null && (int) $amount !== (int) $order->amount) {
            throw new \RuntimeException('Webhook payment amount did not match the internal managed domain order.');
        }

        match ($eventType) {
            'payment.paid' => $this->finalizeManagedDomainOrderPaymentService->finalize($order, [
                'provider_payment_request_id' => Arr::get($normalized, 'data.payment_request_id', $order->payment_link_reference),
                'paid_at' => Arr::get($normalized, 'data.updated') ?? Arr::get($normalized, 'created'),
                'provider_payload' => $payload,
            ]),
            'payment.expired' => $this->expireManagedDomainOrderPayment($event, $order, $payload),
            default => $this->ignoreEvent($event, 'Unhandled Xendit managed domain webhook event type.'),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function expireManagedDomainOrderPayment(WebhookEvent $event, ManagedDomainOrder $order, array $payload): void
    {
        /** @var ManagedDomainOrder $lockedOrder */
        $lockedOrder = ManagedDomainOrder::query()
            ->whereKey($order->id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($lockedOrder->payment_status === 'paid' || $lockedOrder->order_status === 'paid') {
            $this->ignoreEvent($event, 'Managed domain order was already paid before the expired webhook arrived.');

            return;
        }

        $lockedOrder->forceFill([
            'payment_status' => 'awaiting_payment',
            'order_status' => 'awaiting_payment',
            'payment_provider' => null,
            'payment_link_reference' => null,
            'payment_link_url' => null,
            'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                'session_id' => null,
                'payment_request_id' => null,
                'request_payload' => null,
                'response_payload' => null,
                'payment_expired_payload' => $payload,
            ]),
        ])->save();
    }

    private function processLegacyEvent(WebhookEvent $event): void
    {
        $payload = $event->payload_json ?? [];
        $paymentAttempt = $this->resolveLegacyPaymentAttempt($event->provider_code, $payload);

        if ($paymentAttempt === null) {
            $this->ignoreEvent($event, 'No payment attempt matched the webhook payload.');

            return;
        }

        match ((string) $event->event_type) {
            'payment.paid' => $this->finalizeSuccessfulPaymentService->finalize($paymentAttempt, $payload),
            'payment.expired' => $this->expirePaymentAttemptService->expire($paymentAttempt),
            default => $this->ignoreEvent($event, 'Unhandled webhook event type.'),
        };
    }

    private function resolveLegacyPaymentAttempt(string $providerCode, array $payload): ?PaymentAttempt
    {
        $providerPaymentRequestId = Arr::get($payload, 'provider_payment_request_id')
            ?? Arr::get($payload, 'data.provider_payment_request_id')
            ?? Arr::get($payload, 'payment_request_id');
        $providerReferenceId = Arr::get($payload, 'provider_reference_id')
            ?? Arr::get($payload, 'data.provider_reference_id')
            ?? Arr::get($payload, 'provider_invoice_id');

        return PaymentAttempt::query()
            ->where('provider_code', $providerCode)
            ->when(
                $providerPaymentRequestId !== null,
                static fn ($query) => $query->where('provider_payment_request_id', $providerPaymentRequestId),
                static fn ($query) => $query->where('provider_reference_id', $providerReferenceId),
            )
            ->first();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateXenditPaymentPayload(PaymentAttempt $paymentAttempt, array $payload): void
    {
        $normalized = $this->xenditWebhookTranslator->normalize($payload);
        $data = Arr::get($normalized, 'data', []);
        $amount = Arr::get($data, 'request_amount');

        if ($amount !== null && (int) $amount !== (int) $paymentAttempt->requested_amount) {
            throw new \RuntimeException('Webhook payment amount did not match the internal payment attempt.');
        }

        $businessId = Arr::get($data, 'user_id', Arr::get($data, 'business_id', Arr::get($normalized, 'raw.business_id')));

        if ($businessId !== null && (string) optional($paymentAttempt->paymentProviderAccount)->provider_account_id !== (string) $businessId) {
            throw new \RuntimeException('Webhook sub-account context did not match the payment provider account linked to the store.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyPayoutWebhook(PayoutRequest $payoutRequest, string $eventType, array $payload): void
    {
        $normalized = $this->xenditWebhookTranslator->normalize($payload);
        $data = Arr::get($normalized, 'data', []);

        $this->processPayoutService->applyProviderStatus(
            $payoutRequest,
            array_merge($payload, $data, [
                'provider_payout_id' => Arr::get($data, 'provider_payout_id', $payoutRequest->provider_payout_id),
                'xendit_for_user_id' => Arr::get($data, 'user_id', Arr::get($data, 'business_id', $payoutRequest->subAccountContext())),
                'reference_id' => Arr::get($data, 'reference_id', $payoutRequest->payout_number),
                'amount' => Arr::get($data, 'amount', $payoutRequest->amount),
                'status' => match ($eventType) {
                    'payout.succeeded' => 'SUCCEEDED',
                    'payout.failed' => 'FAILED',
                    default => Arr::get($data, 'status', data_get($payload, 'status')),
                },
            ]),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateXenditPayoutPayload(PayoutRequest $payoutRequest, array $payload): void
    {
        $normalized = $this->xenditWebhookTranslator->normalize($payload);
        $data = Arr::get($normalized, 'data', []);
        $amount = Arr::get($data, 'amount');

        if ($amount !== null && (int) $amount !== (int) $payoutRequest->amount) {
            throw new \RuntimeException('Webhook payout amount did not match the internal payout request.');
        }

        $userId = Arr::get($data, 'user_id')
            ?? Arr::get($data, 'business_id');

        if ($userId !== null && (string) $payoutRequest->subAccountContext() !== (string) $userId) {
            throw new \RuntimeException('Webhook payout user context did not match the payout request.');
        }
    }

    private function ignoreEvent(WebhookEvent $event, string $reason): void
    {
        $event->forceFill([
            'status' => WebhookEvent::STATUS_IGNORED,
            'failure_reason' => $reason,
            'processed_at' => now(),
        ])->save();
    }
}
