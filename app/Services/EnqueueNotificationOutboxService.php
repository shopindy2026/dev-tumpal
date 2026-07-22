<?php

namespace App\Services;

use App\Jobs\ProcessNotificationOutboxJob;
use App\Models\NotificationOutbox;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Store;
use App\Models\SubscriptionInvoice;

class EnqueueNotificationOutboxService
{
    public function __construct(
        private readonly EnsureStoreNotificationDefaultsService $ensureStoreNotificationDefaultsService,
        private readonly ResolveNotificationTemplateService $resolveNotificationTemplateService,
        private readonly RenderNotificationTemplateService $renderNotificationTemplateService,
        private readonly NotificationEventCatalog $notificationEventCatalog,
        private readonly ValidateNotificationTemplateService $validateNotificationTemplateService,
        private readonly SystemSettingsService $systemSettingsService,
    ) {
    }

    public function orderCreated(Order $order, PaymentAttempt $paymentAttempt): int
    {
        return $this->enqueueForOrder($order, NotificationOutbox::EVENT_ORDER_CREATED, $paymentAttempt);
    }

    public function merchantOrderCreated(Order $order, PaymentAttempt $paymentAttempt): int
    {
        return $this->enqueueForOrder($order, NotificationOutbox::EVENT_MERCHANT_ORDER_CREATED, $paymentAttempt);
    }

    public function orderPaid(Order $order): int
    {
        return $this->enqueueForOrder($order, NotificationOutbox::EVENT_ORDER_PAID);
    }

    public function merchantOrderPaid(Order $order): int
    {
        return $this->enqueueForOrder($order, NotificationOutbox::EVENT_MERCHANT_ORDER_PAID);
    }

    public function orderExpired(Order $order, PaymentAttempt $paymentAttempt): int
    {
        return $this->enqueueForOrder($order, NotificationOutbox::EVENT_ORDER_EXPIRED, $paymentAttempt, variant: 'attempt:'.$paymentAttempt->id);
    }

    public function orderShipped(Order $order): int
    {
        $shipment = $order->shipment;

        if ($shipment?->courier_name === null || $shipment?->tracking_number === null) {
            return 0;
        }

        return $this->enqueueForOrder($order, NotificationOutbox::EVENT_ORDER_SHIPPED);
    }

    public function billingInvoiceCreated(SubscriptionInvoice $invoice): int
    {
        if (! ($this->systemSettingsService->billingReminderSchedule()['invoice_created_enabled'] ?? true)) {
            return 0;
        }

        return $this->enqueueForInvoice($invoice, NotificationOutbox::EVENT_BILLING_INVOICE_CREATED, 'invoice_created');
    }

    public function billingInvoiceReminder(SubscriptionInvoice $invoice, string $reminderType): int
    {
        if (! $this->billingReminderEnabled($reminderType)) {
            return 0;
        }

        return $this->enqueueForInvoice($invoice, NotificationOutbox::EVENT_BILLING_INVOICE_REMINDER, $reminderType);
    }

    private function enqueueForOrder(Order $order, string $eventKey, ?PaymentAttempt $paymentAttempt = null, ?string $variant = null): int
    {
        $order->loadMissing(['store', 'customer', 'shipment', 'shippingLine']);
        $store = $order->store;
        $audience = $this->notificationEventCatalog->audienceFor($eventKey);
        $language = (string) ($store->notificationSettings?->default_language
            ?? $this->ensureStoreNotificationDefaultsService->ensureForStore($store)->default_language
            ?? $this->systemSettingsService->defaultNotificationLanguage());
        $targets = $this->targetsForOrder($order, $audience);
        $variables = $this->variablesForOrder($order, $paymentAttempt);

        return $this->enqueue($store, $eventKey, $audience, $language, Order::class, (int) $order->id, $targets, $variables, $variant);
    }

    private function enqueueForInvoice(SubscriptionInvoice $invoice, string $eventKey, string $variant): int
    {
        $invoice->loadMissing(['store', 'storeSubscription']);
        $store = $invoice->store;
        $audience = $this->notificationEventCatalog->audienceFor($eventKey);
        $language = (string) ($store->notificationSettings?->default_language
            ?? $this->ensureStoreNotificationDefaultsService->ensureForStore($store)->default_language
            ?? $this->systemSettingsService->defaultNotificationLanguage());
        $targets = $this->targetsForBilling($store);
        $variables = $this->variablesForInvoice($invoice);

        return $this->enqueue($store, $eventKey, $audience, $language, SubscriptionInvoice::class, (int) $invoice->id, $targets, $variables, $variant);
    }

    /**
     * @param  array<int, array{channel:string,recipient:string}>  $targets
     * @param  array<string, string>  $variables
     */
    private function enqueue(
        Store $store,
        string $eventKey,
        string $audience,
        string $language,
        string $targetType,
        int $targetId,
        array $targets,
        array $variables,
        ?string $variant = null,
    ): int {
        $this->ensureStoreNotificationDefaultsService->ensureForStore($store);

        $created = 0;

        foreach ($targets as $target) {
            $effective = $this->resolveNotificationTemplateService->effectiveTemplate($store, $eventKey, $target['channel'], $language);

            if (! $this->toggleEnabled($store, $audience, $target['channel']) || ! (bool) $effective['is_active']) {
                continue;
            }

            if (! filled($target['recipient'])) {
                continue;
            }

            $validationErrors = $this->validateNotificationTemplateService->validateForApply($eventKey, $target['channel'], [
                'subject' => $effective['subject'],
                'body' => $effective['body'],
            ]);

            if ($validationErrors !== []) {
                continue;
            }

            $body = $this->renderNotificationTemplateService->render((string) ($effective['body'] ?? ''), $variables);
            $subject = $effective['channel'] === NotificationOutbox::CHANNEL_EMAIL
                ? $this->renderNotificationTemplateService->render((string) ($effective['subject'] ?? ''), $variables)
                : null;

            $record = NotificationOutbox::query()->firstOrCreate(
                [
                    'dedupe_key' => $this->dedupeKey($store->id, $eventKey, $audience, $target['channel'], $targetType, $targetId, (string) $target['recipient'], $variant),
                ],
                [
                    'store_id' => $store->id,
                    'event_key' => $eventKey,
                    'audience' => $audience,
                    'channel' => $target['channel'],
                    'language' => $language,
                    'recipient' => (string) $target['recipient'],
                    'subject' => $subject,
                    'body' => $body,
                    'target_type' => $targetType,
                    'target_id' => $targetId,
                    'payload_json' => [
                        'variables' => $variables,
                        'variant' => $variant,
                    ],
                    'status' => NotificationOutbox::STATUS_PENDING,
                    'queued_at' => now(),
                    'attempt_count' => 0,
                ],
            );

            if ($record->wasRecentlyCreated) {
                $created++;
                ProcessNotificationOutboxJob::dispatch($record->id)->afterCommit();
            }
        }

        return $created;
    }

    private function toggleEnabled(Store $store, string $audience, string $channel): bool
    {
        $settings = $store->notificationSettings ?: $this->ensureStoreNotificationDefaultsService->ensureForStore($store);

        return match ([$audience, $channel]) {
            [NotificationOutbox::AUDIENCE_CUSTOMER, NotificationOutbox::CHANNEL_WHATSAPP] => (bool) $settings->customer_whatsapp_enabled,
            [NotificationOutbox::AUDIENCE_CUSTOMER, NotificationOutbox::CHANNEL_EMAIL] => (bool) $settings->customer_email_enabled,
            [NotificationOutbox::AUDIENCE_MERCHANT, NotificationOutbox::CHANNEL_WHATSAPP],
            [NotificationOutbox::AUDIENCE_BILLING, NotificationOutbox::CHANNEL_WHATSAPP] => (bool) $settings->merchant_whatsapp_enabled,
            [NotificationOutbox::AUDIENCE_MERCHANT, NotificationOutbox::CHANNEL_EMAIL],
            [NotificationOutbox::AUDIENCE_BILLING, NotificationOutbox::CHANNEL_EMAIL] => (bool) $settings->merchant_email_enabled,
            default => false,
        };
    }

    /**
     * @return array<int, array{channel:string,recipient:string}>
     */
    private function targetsForOrder(Order $order, string $audience): array
    {
        if ($audience === NotificationOutbox::AUDIENCE_CUSTOMER) {
            $customer = $order->customer;
            $targets = [];

            if ($order->customer_phone_snapshot !== null && (! $customer || (bool) $customer->whatsapp_opt_in)) {
                $targets[] = ['channel' => NotificationOutbox::CHANNEL_WHATSAPP, 'recipient' => (string) $order->customer_phone_snapshot];
            }

            if ($order->customer_email_snapshot !== null && (! $customer || (bool) $customer->email_opt_in)) {
                $targets[] = ['channel' => NotificationOutbox::CHANNEL_EMAIL, 'recipient' => (string) $order->customer_email_snapshot];
            }

            return $targets;
        }

        return [
            ['channel' => NotificationOutbox::CHANNEL_WHATSAPP, 'recipient' => (string) ($order->store->contact_phone ?? '')],
            ['channel' => NotificationOutbox::CHANNEL_EMAIL, 'recipient' => (string) ($order->store->contact_email ?? '')],
        ];
    }

    /**
     * @return array<int, array{channel:string,recipient:string}>
     */
    private function targetsForBilling(Store $store): array
    {
        return [
            ['channel' => NotificationOutbox::CHANNEL_WHATSAPP, 'recipient' => (string) ($store->contact_phone ?? '')],
            ['channel' => NotificationOutbox::CHANNEL_EMAIL, 'recipient' => (string) ($store->contact_email ?? '')],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function variablesForOrder(Order $order, ?PaymentAttempt $paymentAttempt = null): array
    {
        $paymentAttempt ??= $order->latestVisiblePaymentAttempt();
        $shipment = $order->shipment;
        $shippingLine = $order->shippingLine;

        return [
            'store_name' => (string) $order->store->name,
            'customer_name' => (string) ($order->customer?->name ?? 'Customer'),
            'order_number' => (string) $order->order_number,
            'payment_link' => (string) ($paymentAttempt?->provider_checkout_url ?? route('storefront.orders.status', ['orderNumber' => $order->order_number])),
            'expiry_time' => $paymentAttempt?->expires_at?->format('d M Y H:i') ?? '-',
            'order_status' => $order->orderStatusLabel(),
            'payment_status' => $order->paymentStatusLabel(),
            'courier' => (string) ($shipment?->courier_name ?? $shippingLine?->courier_name ?? '-'),
            'tracking_number' => (string) ($shipment?->tracking_number ?? '-'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function variablesForInvoice(SubscriptionInvoice $invoice): array
    {
        return [
            'store_name' => (string) $invoice->store->name,
            'invoice_number' => (string) $invoice->invoice_number,
            'billing_phase' => ucfirst((string) $invoice->phase_snapshot),
            'due_date' => $invoice->due_at?->format('d M Y') ?? '-',
            'amount' => 'IDR '.number_format((int) $invoice->total_amount, 0, ',', '.'),
            'payment_link' => (string) ($invoice->payment_link_url ?? url('/admin/billing/invoices/'.$invoice->id)),
        ];
    }

    private function dedupeKey(int $storeId, string $eventKey, string $audience, string $channel, string $targetType, int $targetId, string $recipient, ?string $variant = null): string
    {
        return implode(':', array_filter([
            'notification',
            $storeId,
            $eventKey,
            $audience,
            $channel,
            class_basename($targetType),
            $targetId,
            md5($recipient),
            $variant,
        ], fn (?string $value): bool => filled($value)));
    }

    private function billingReminderEnabled(string $reminderType): bool
    {
        $schedule = $this->systemSettingsService->billingReminderSchedule();

        return match ($reminderType) {
            'due_soon' => (bool) ($schedule['due_date_enabled'] ?? true),
            'past_due' => (bool) ($schedule['overdue_enabled'] ?? true),
            'final' => (bool) ($schedule['final_enabled'] ?? true),
            default => true,
        };
    }
}
