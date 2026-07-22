<?php

namespace App\Services;

use App\Models\StoreSubscription;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPrepayOrder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class FinalizeSubscriptionInvoicePaymentService
{
    public function __construct(
        private readonly MerchantBillingLifecycleService $merchantBillingLifecycleService,
    ) {
    }

    public function finalize(SubscriptionInvoice $invoice, array $providerPayload = []): SubscriptionInvoice
    {
        return DB::transaction(function () use ($invoice, $providerPayload): SubscriptionInvoice {
            /** @var SubscriptionInvoice $lockedInvoice */
            $lockedInvoice = SubscriptionInvoice::query()
                ->with(['storeSubscription.subscriptionPlan', 'prepayOrder'])
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedInvoice->status === SubscriptionInvoice::STATUS_PAID) {
                return $lockedInvoice;
            }

            /** @var StoreSubscription $subscription */
            $subscription = StoreSubscription::query()
                ->whereKey($lockedInvoice->store_subscription_id)
                ->lockForUpdate()
                ->firstOrFail();

            $paidAt = $this->paidAt($providerPayload);

            $lockedInvoice->forceFill([
                'status' => SubscriptionInvoice::STATUS_PAID,
                'paid_at' => $paidAt,
                'payment_link_reference' => Arr::get($providerPayload, 'provider_payment_request_id', $lockedInvoice->payment_link_reference),
                'provider_payload_json' => array_merge($lockedInvoice->provider_payload_json ?? [], [
                    'payment_finalize_payload' => $providerPayload,
                ]),
            ])->save();

            if ($lockedInvoice->invoice_kind === SubscriptionInvoice::KIND_PREPAY && $lockedInvoice->prepayOrder instanceof SubscriptionPrepayOrder) {
                $lockedInvoice->prepayOrder->forceFill([
                    'status' => SubscriptionPrepayOrder::STATUS_PAID,
                    'paid_at' => $paidAt,
                ])->save();

                $this->merchantBillingLifecycleService->applyPrepaidCoverage($subscription, $lockedInvoice->prepayOrder->covers_until_period->copy());
                $this->merchantBillingLifecycleService->voidCoveredRecurringInvoices(
                    $subscription,
                    $lockedInvoice->prepayOrder->starts_from_period->copy(),
                    $lockedInvoice->prepayOrder->covers_until_period->copy(),
                );
            } else {
                $this->merchantBillingLifecycleService->markRecurringInvoicePaid($subscription, $lockedInvoice);
            }

            $this->merchantBillingLifecycleService->sync($subscription);

            return $lockedInvoice->fresh(['storeSubscription.subscriptionPlan', 'prepayOrder']);
        });
    }

    private function paidAt(array $providerPayload): Carbon
    {
        $paidAt = Arr::get($providerPayload, 'paid_at')
            ?? Arr::get($providerPayload, 'provider_payload.data.updated')
            ?? Arr::get($providerPayload, 'provider_payload.updated');

        return filled($paidAt) ? Carbon::parse((string) $paidAt) : now();
    }
}
