<?php

namespace App\Services;

use App\Models\Store;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPrepayOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateSubscriptionPrepayOrderService
{
    public function __construct(
        private readonly MerchantBillingLifecycleService $merchantBillingLifecycleService,
        private readonly MerchantBillingService $merchantBillingService,
        private readonly CreateSubscriptionInvoicePaymentLinkService $createSubscriptionInvoicePaymentLinkService,
        private readonly EnqueueNotificationOutboxService $enqueueNotificationOutboxService,
        private readonly SystemSettingsService $systemSettingsService,
    ) {
    }

    public function create(Store $store, int $months): SubscriptionInvoice
    {
        if (! in_array($months, $this->systemSettingsService->allowedPrepayMonths(), true)) {
            throw ValidationException::withMessages([
                'months' => 'This prepay option is not available right now.',
            ]);
        }

        return DB::transaction(function () use ($store, $months): SubscriptionInvoice {
            $subscription = $this->merchantBillingLifecycleService->syncForStore($store);
            $preview = $this->merchantBillingService->prepayPreview($subscription, $months);

            $existing = SubscriptionPrepayOrder::query()
                ->with('subscriptionInvoice')
                ->where('store_subscription_id', $subscription->id)
                ->where('months_purchased', $months)
                ->where('status', SubscriptionPrepayOrder::STATUS_PENDING)
                ->where('starts_from_period', $preview['starts_from_period'])
                ->where('covers_until_period', $preview['covers_until_period'])
                ->latest('id')
                ->first();

            if ($existing?->subscriptionInvoice instanceof SubscriptionInvoice) {
                return $this->createSubscriptionInvoicePaymentLinkService->ensure($existing->subscriptionInvoice);
            }

            $invoice = SubscriptionInvoice::query()->create([
                'store_id' => $store->id,
                'store_subscription_id' => $subscription->id,
                'invoice_number' => 'SUBINV-'.Str::upper(Str::random(10)),
                'invoice_kind' => SubscriptionInvoice::KIND_PREPAY,
                'phase_snapshot' => $subscription->current_phase,
                'price_snapshot_json' => [
                    'months' => $months,
                    'discount_bps' => $preview['discount_bps'],
                    'starts_from_period' => $preview['starts_from_period']->toIso8601String(),
                    'covers_until_period' => $preview['covers_until_period']->toIso8601String(),
                ],
                'billing_period_starts_at' => $preview['starts_from_period'],
                'billing_period_ends_at' => $preview['covers_until_period'],
                'subtotal_amount' => (int) $preview['gross_amount'],
                'discount_amount' => (int) $preview['discount_amount'],
                'total_amount' => (int) $preview['net_amount'],
                'currency' => 'IDR',
                'status' => SubscriptionInvoice::STATUS_UNPAID,
                'payment_link_url' => null,
                'payment_link_reference' => null,
                'payment_provider' => null,
                'provider_payload_json' => null,
                'issued_at' => now(),
                'due_at' => now(),
                'paid_at' => null,
                'expired_at' => null,
                'voided_at' => null,
                'notes' => 'Subscription prepay invoice.',
            ]);

            SubscriptionPrepayOrder::query()->create([
                'store_id' => $store->id,
                'store_subscription_id' => $subscription->id,
                'subscription_invoice_id' => $invoice->id,
                'months_purchased' => $months,
                'gross_amount' => (int) $preview['gross_amount'],
                'discount_bps' => (int) $preview['discount_bps'],
                'discount_amount' => (int) $preview['discount_amount'],
                'net_amount' => (int) $preview['net_amount'],
                'starts_from_period' => $preview['starts_from_period'],
                'covers_until_period' => $preview['covers_until_period'],
                'status' => SubscriptionPrepayOrder::STATUS_PENDING,
                'paid_at' => null,
            ]);

            $invoice = $this->createSubscriptionInvoicePaymentLinkService->ensure($invoice);
            $this->enqueueNotificationOutboxService->billingInvoiceCreated($invoice);

            return $invoice;
        });
    }
}
