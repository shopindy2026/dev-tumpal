<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionInvoice;
use Illuminate\Support\Carbon;

class EnqueueBillingReminderNotificationsService
{
    public function __construct(
        private readonly EnqueueNotificationOutboxService $enqueueNotificationOutboxService,
    ) {
    }

    public function enqueueForStore(Store $store, ?Carbon $now = null): int
    {
        $now ??= now();

        $subscription = $store->subscription()->first();

        if (! $subscription instanceof StoreSubscription) {
            return 0;
        }

        $invoice = $this->outstandingInvoice($subscription);

        if (! $invoice instanceof SubscriptionInvoice) {
            return 0;
        }

        $created = 0;

        $created += $this->enqueueInvoiceCreated($invoice);

        if ($this->shouldEnqueueDueSoonReminder($invoice, $now)) {
            $created += $this->enqueueReminder($invoice, 'due_soon');
        }

        if ($this->shouldEnqueuePastDueReminder($invoice, $now)) {
            $created += $this->enqueueReminder($invoice, 'past_due');
        }

        if ($this->shouldEnqueueFinalReminder($subscription, $invoice, $now)) {
            $created += $this->enqueueReminder($invoice, 'final');
        }

        return $created;
    }

    private function outstandingInvoice(StoreSubscription $subscription): ?SubscriptionInvoice
    {
        return SubscriptionInvoice::query()
            ->where('store_subscription_id', $subscription->id)
            ->whereIn('status', [SubscriptionInvoice::STATUS_UNPAID, SubscriptionInvoice::STATUS_PAST_DUE])
            ->orderByRaw('CASE WHEN invoice_kind = ? THEN 0 ELSE 1 END', [SubscriptionInvoice::KIND_RECURRING])
            ->orderBy('due_at')
            ->first();
    }

    private function enqueueInvoiceCreated(SubscriptionInvoice $invoice): int
    {
        return $this->enqueueNotificationOutboxService->billingInvoiceCreated($invoice);
    }

    private function enqueueReminder(SubscriptionInvoice $invoice, string $reminderType): int
    {
        return $this->enqueueNotificationOutboxService->billingInvoiceReminder($invoice, $reminderType);
    }

    private function shouldEnqueueDueSoonReminder(SubscriptionInvoice $invoice, Carbon $now): bool
    {
        if ($invoice->status !== SubscriptionInvoice::STATUS_UNPAID || ! $invoice->due_at instanceof Carbon) {
            return false;
        }

        return $invoice->due_at->copy()->startOfDay()->equalTo($now->copy()->addDay()->startOfDay());
    }

    private function shouldEnqueuePastDueReminder(SubscriptionInvoice $invoice, Carbon $now): bool
    {
        if (! $invoice->due_at instanceof Carbon) {
            return false;
        }

        return $invoice->status === SubscriptionInvoice::STATUS_PAST_DUE
            || ($invoice->isPayable() && $now->greaterThan($invoice->due_at));
    }

    private function shouldEnqueueFinalReminder(StoreSubscription $subscription, SubscriptionInvoice $invoice, Carbon $now): bool
    {
        if (! $subscription->grace_ends_at instanceof Carbon || ! $invoice->isPayable()) {
            return false;
        }

        return $subscription->grace_ends_at->copy()->subDay()->startOfDay()->equalTo($now->copy()->startOfDay());
    }
}
