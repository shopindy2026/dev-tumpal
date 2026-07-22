<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Store;
use App\Models\Transaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MerchantOrderOperationsService
{
    public function __construct(
        private readonly ExpirePaymentAttemptService $expirePaymentAttemptService,
        private readonly MerchantFulfillmentService $merchantFulfillmentService,
        private readonly MerchantReturnsService $merchantReturnsService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Order>
     */
    public function paginateOrders(Store $store, array $filters = []): LengthAwarePaginator
    {
        $this->syncExpiredAttemptsForStore($store);

        $query = Order::query()
            ->with(['customer'])
            ->where('store_id', $store->id)
            ->latest('created_at');

        if (filled($filters['search'] ?? null)) {
            $keyword = trim((string) $filters['search']);
            $like = '%'.$keyword.'%';

            $query->where(function (Builder $builder) use ($like): void {
                $builder
                    ->where('order_number', 'like', $like)
                    ->orWhere('customer_email_snapshot', 'like', $like)
                    ->orWhere('customer_phone_snapshot', 'like', $like)
                    ->orWhereHas('customer', fn (Builder $customerQuery) => $customerQuery->where('name', 'like', $like));
            });
        }

        $paymentStatuses = [
            Order::PAYMENT_STATUS_UNPAID,
            Order::PAYMENT_STATUS_PENDING,
            Order::PAYMENT_STATUS_EXPIRED,
            Order::PAYMENT_STATUS_PAID,
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            Order::PAYMENT_STATUS_REFUNDED,
        ];

        if (in_array((string) ($filters['payment_status'] ?? ''), $paymentStatuses, true)) {
            $query->where('payment_status', (string) $filters['payment_status']);
        }

        if (in_array((string) ($filters['order_status'] ?? ''), ['open', 'cancelled', 'closed'], true)) {
            $query->where('status', (string) $filters['order_status']);
        }

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('created_at', '>=', (string) $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('created_at', '<=', (string) $filters['date_to']);
        }

        return $query->paginate(15)->withQueryString();
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Order $order): array
    {
        $order = $this->refreshOrder($order);
        $latestAttempt = $order->latestVisiblePaymentAttempt();
        $retryAvailability = $this->retryAvailability($order);

        return [
            'order' => $order,
            'latestAttempt' => $latestAttempt,
            'attemptHistory' => $this->attemptHistory($order),
            'retryAvailability' => $retryAvailability,
            'reservationSummary' => $this->reservationSummary($order, $latestAttempt, $retryAvailability),
            'financeSummary' => $this->financeSummary($order),
            'refundSummary' => $this->merchantReturnsService->orderRefundSummary($order),
            'shipment' => $order->shipment,
            'fulfillmentSummary' => $this->merchantFulfillmentService->summary($order),
        ];
    }

    /**
     * @return array{allowed: bool, reason: ?string, helper: string}
     */
    public function retryAvailability(Order $order): array
    {
        if ((string) $order->status !== 'open') {
            return [
                'allowed' => false,
                'reason' => 'This order is no longer open, so a new payment link cannot be generated.',
                'helper' => 'Only open orders can keep the same order and generate a fresh payment attempt.',
            ];
        }

        if ($order->paymentIntent === null) {
            return [
                'allowed' => false,
                'reason' => 'This order does not have a payable intent to retry.',
                'helper' => 'A new payment link can only be generated for orders that already have a payment intent.',
            ];
        }

        if ($order->transactions()->exists() || in_array((string) $order->payment_status, [
            Order::PAYMENT_STATUS_PAID,
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            Order::PAYMENT_STATUS_REFUNDED,
        ], true)) {
            return [
                'allowed' => false,
                'reason' => 'This order has already been paid, so a new payment link is not available.',
                'helper' => 'Payment history stays attached to this order, but retry is only for still-payable orders.',
            ];
        }

        $hasActivePendingAttempt = $order->paymentAttempts()
            ->where('payment_attempts.status', PaymentAttempt::STATUS_PENDING)
            ->exists();

        if (! $hasActivePendingAttempt) {
            foreach ($order->items as $item) {
                if ($item->variant_id === null) {
                    continue;
                }

                if ($item->variant === null) {
                    return [
                        'allowed' => false,
                        'reason' => 'A new payment link cannot be generated because one or more reserved items are no longer available.',
                        'helper' => 'Retry keeps the same order, but the original item data must still be available before the reservation can be reactivated.',
                    ];
                }

                $availableQuantity = max(0, (int) $item->variant->stock_on_hand - (int) $item->variant->reserved_quantity);

                if ($availableQuantity < (int) $item->quantity) {
                    return [
                        'allowed' => false,
                        'reason' => 'A new payment link cannot be generated because the reserved stock is no longer available.',
                        'helper' => 'Retry keeps the same order, but stock must still be available before the reservation can be reactivated.',
                    ];
                }
            }
        }

        return [
            'allowed' => true,
            'reason' => null,
            'helper' => 'Generating a new payment link keeps the same order and creates a new payment attempt. Older attempts stay as history.',
        ];
    }

    public function syncExpiredAttemptsForStore(Store $store): void
    {
        PaymentAttempt::query()
            ->with(['paymentIntent.order.items'])
            ->where('status', PaymentAttempt::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->whereHas('paymentIntent.order', fn (Builder $builder) => $builder->where('store_id', $store->id))
            ->get()
            ->each(fn (PaymentAttempt $attempt) => $this->expirePaymentAttemptService->expire($attempt));
    }

    private function refreshOrder(Order $order): Order
    {
        $order->loadMissing([
            'customer',
            'items.variant',
            'shippingAddress',
            'shippingLine',
            'shipment.labelDocuments',
            'returns',
            'paymentIntent.paymentAttempts',
            'transactions.paymentAttempt.paymentProviderAccount',
            'transactions.refunds',
        ]);

        $latestAttempt = $order->latestVisiblePaymentAttempt();

        if ($latestAttempt !== null) {
            $this->expirePaymentAttemptService->ensureExpiredIfPastDeadline($latestAttempt);
        }

        return $order->fresh([
            'customer',
            'items.variant',
            'shippingAddress',
            'shippingLine',
            'shipment.labelDocuments',
            'returns',
            'paymentIntent.paymentAttempts',
            'transactions.paymentAttempt.paymentProviderAccount',
            'transactions.refunds',
        ]);
    }

    /**
     * @return Collection<int, PaymentAttempt>
     */
    private function attemptHistory(Order $order): Collection
    {
        if ($order->paymentIntent === null) {
            return collect();
        }

        return $order->paymentIntent->paymentAttempts
            ->sortByDesc('attempt_number')
            ->values();
    }

    /**
     * @param  array{allowed: bool, reason: ?string, helper: string}  $retryAvailability
     * @return array{label: string, color: string, description: string}
     */
    private function reservationSummary(Order $order, ?PaymentAttempt $latestAttempt, array $retryAvailability): array
    {
        if ($retryAvailability['allowed'] === false && $retryAvailability['reason'] !== null && str_contains(strtolower($retryAvailability['reason']), 'stock')) {
            return [
                'label' => 'Needs attention',
                'color' => 'danger',
                'description' => $retryAvailability['reason'],
            ];
        }

        if ($order->transactions->isNotEmpty() || in_array((string) $order->payment_status, [
            Order::PAYMENT_STATUS_PAID,
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            Order::PAYMENT_STATUS_REFUNDED,
        ], true)) {
            return [
                'label' => 'Consumed',
                'color' => 'success',
                'description' => 'Stock was consumed when payment was confirmed.',
            ];
        }

        if ($latestAttempt?->status === PaymentAttempt::STATUS_PENDING) {
            return [
                'label' => 'Reserved',
                'color' => 'warning',
                'description' => 'Stock is reserved while payment is pending.',
            ];
        }

        if ($latestAttempt?->status === PaymentAttempt::STATUS_EXPIRED || (string) $order->payment_status === Order::PAYMENT_STATUS_EXPIRED) {
            return [
                'label' => 'Released',
                'color' => 'gray',
                'description' => 'The reservation was released after payment expired.',
            ];
        }

        return [
            'label' => 'Check payment state',
            'color' => 'gray',
            'description' => 'Reservation state follows the current payment lifecycle for this order.',
        ];
    }

    /**
     * @return array{transaction: ?Transaction, helper: string}
     */
    private function financeSummary(Order $order): array
    {
        /** @var Transaction|null $transaction */
        $transaction = $order->transactions->sortByDesc(fn (Transaction $transaction) => $transaction->paid_at ?? $transaction->created_at)->first();

        return [
            'transaction' => $transaction,
            'helper' => $transaction instanceof Transaction
                ? 'This summary links the order to its finalized payment record without duplicating the full finance ledger.'
            : 'A finalized transaction will appear here after payment is confirmed.',
        ];
    }
}
