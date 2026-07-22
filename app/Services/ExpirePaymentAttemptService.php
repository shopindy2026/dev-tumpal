<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

class ExpirePaymentAttemptService
{
    public function __construct(
        private readonly ProjectOrderPaymentStatusService $projectOrderPaymentStatusService,
        private readonly EnqueueNotificationOutboxService $enqueueNotificationOutboxService,
        private readonly StockMovementRecorder $stockMovementRecorder,
    ) {}

    public function expire(PaymentAttempt $paymentAttempt): PaymentAttempt
    {
        return DB::transaction(function () use ($paymentAttempt): PaymentAttempt {
            /** @var PaymentAttempt $lockedAttempt */
            $lockedAttempt = PaymentAttempt::query()->whereKey($paymentAttempt->id)->lockForUpdate()->firstOrFail();

            if ($lockedAttempt->status !== PaymentAttempt::STATUS_PENDING) {
                return $lockedAttempt;
            }

            /** @var PaymentIntent $paymentIntent */
            $paymentIntent = PaymentIntent::query()->whereKey($lockedAttempt->payment_intent_id)->lockForUpdate()->firstOrFail();
            /** @var Order $order */
            $order = Order::query()->whereKey($paymentIntent->order_id)->lockForUpdate()->firstOrFail();

            $lockedAttempt->forceFill([
                'status' => PaymentAttempt::STATUS_EXPIRED,
                'expired_at' => now(),
            ])->save();

            $paymentIntent->forceFill([
                'status' => PaymentIntent::STATUS_EXPIRED,
                'expires_at' => $lockedAttempt->expired_at,
            ])->save();

            $this->releaseOrderReservation($order);
            $this->projectOrderPaymentStatusService->sync($order);
            $this->enqueueNotificationOutboxService->orderExpired($order, $lockedAttempt);

            return $lockedAttempt->fresh();
        });
    }

    public function ensureExpiredIfPastDeadline(PaymentAttempt $paymentAttempt): PaymentAttempt
    {
        if ($paymentAttempt->status === PaymentAttempt::STATUS_PENDING && $paymentAttempt->expires_at !== null && $paymentAttempt->expires_at->isPast()) {
            return $this->expire($paymentAttempt);
        }

        return $paymentAttempt;
    }

    private function releaseOrderReservation(Order $order): void
    {
        $order->loadMissing(['items.product']);

        foreach ($order->items as $item) {
            if ($item->variant_id === null) {
                continue;
            }

            $variant = ProductVariant::query()->whereKey($item->variant_id)->lockForUpdate()->first();

            if ($variant === null) {
                continue;
            }

            $product = $item->product ?? $variant->product;

            if ($product === null) {
                continue;
            }

            $stockBefore = (int) $variant->stock_on_hand;
            $reservedBefore = (int) $variant->reserved_quantity;

            $variant->forceFill([
                'reserved_quantity' => max(0, $reservedBefore - (int) $item->quantity),
            ])->save();

            $this->stockMovementRecorder->record(
                product: $product,
                variant: $variant,
                eventType: 'reservation_released',
                quantityDelta: 0,
                stockBefore: $stockBefore,
                stockAfter: (int) $variant->stock_on_hand,
                reservedBefore: $reservedBefore,
                reservedAfter: (int) $variant->reserved_quantity,
                actorUserId: null,
                referenceType: Order::class,
                referenceId: $order->id,
                metadata: [
                    'order_item_quantity' => (int) $item->quantity,
                ],
            );
        }
    }
}
