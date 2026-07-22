<?php

namespace App\Services;

use App\Models\Store;
use App\Models\SubscriptionInvoice;

class MerchantBillingSchedulerService
{
    public function __construct(
        private readonly MerchantBillingLifecycleService $merchantBillingLifecycleService,
        private readonly CreateSubscriptionInvoicePaymentLinkService $createSubscriptionInvoicePaymentLinkService,
        private readonly EnqueueBillingReminderNotificationsService $enqueueBillingReminderNotificationsService,
        private readonly EnqueueNotificationOutboxService $enqueueNotificationOutboxService,
    ) {
    }

    /**
     * @return array{stores_processed:int, invoices_linked:int}
     */
    public function generateRecurringInvoices(): array
    {
        $storesProcessed = 0;
        $invoicesLinked = 0;

        Store::query()
            ->orderBy('id')
            ->chunkById(100, function ($stores) use (&$storesProcessed, &$invoicesLinked): void {
                foreach ($stores as $store) {
                    $storesProcessed++;

                    try {
                        $subscription = $this->merchantBillingLifecycleService->syncForStore($store);
                        $invoice = SubscriptionInvoice::query()
                            ->where('store_subscription_id', $subscription->id)
                            ->where('invoice_kind', SubscriptionInvoice::KIND_RECURRING)
                            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
                            ->oldest('billing_period_starts_at')
                            ->first();

                        if ($invoice instanceof SubscriptionInvoice && ($invoice->payment_link_url === null || $invoice->payment_link_reference === null)) {
                            $beforeReference = $invoice->payment_link_reference;
                            $invoice = $this->createSubscriptionInvoicePaymentLinkService->ensure($invoice);

                            if ($beforeReference !== $invoice->payment_link_reference) {
                                $invoicesLinked++;
                            }
                        }

                        if ($invoice instanceof SubscriptionInvoice && $invoice->isPayable() && $invoice->payment_link_url !== null) {
                            $this->enqueueNotificationOutboxService->billingInvoiceCreated($invoice);
                        }
                    } catch (\Throwable $throwable) {
                        report($throwable);
                    }
                }
            });

        return [
            'stores_processed' => $storesProcessed,
            'invoices_linked' => $invoicesLinked,
        ];
    }

    /**
     * @return array{stores_processed:int}
     */
    public function recalculateLifecycle(): array
    {
        $storesProcessed = 0;

        Store::query()
            ->orderBy('id')
            ->chunkById(100, function ($stores) use (&$storesProcessed): void {
                foreach ($stores as $store) {
                    $storesProcessed++;

                    try {
                        $this->merchantBillingLifecycleService->syncForStore($store);
                    } catch (\Throwable $throwable) {
                        report($throwable);
                    }
                }
            });

        return [
            'stores_processed' => $storesProcessed,
        ];
    }

    /**
     * @return array{stores_processed:int, reminders_enqueued:int}
     */
    public function enqueueReminders(): array
    {
        $storesProcessed = 0;
        $remindersEnqueued = 0;

        Store::query()
            ->orderBy('id')
            ->chunkById(100, function ($stores) use (&$storesProcessed, &$remindersEnqueued): void {
                foreach ($stores as $store) {
                    $storesProcessed++;

                    try {
                        $remindersEnqueued += $this->enqueueBillingReminderNotificationsService->enqueueForStore($store);
                    } catch (\Throwable $throwable) {
                        report($throwable);
                    }
                }
            });

        return [
            'stores_processed' => $storesProcessed,
            'reminders_enqueued' => $remindersEnqueued,
        ];
    }
}
