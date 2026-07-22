<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Refund;
use App\Models\ReturnItem;
use App\Models\Store;
use App\Models\Transaction;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MerchantReturnsService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, OrderReturn>
     */
    public function paginateReturns(Store $store, array $filters = []): LengthAwarePaginator
    {
        $query = OrderReturn::query()
            ->with(['order.customer', 'items', 'refunds'])
            ->where('store_id', $store->id)
            ->latest('created_at');

        if (filled($filters['search'] ?? null)) {
            $keyword = trim((string) $filters['search']);
            $like = '%'.$keyword.'%';

            $query->where(function (Builder $builder) use ($like): void {
                $builder
                    ->where('return_number', 'like', $like)
                    ->orWhereHas('order', fn (Builder $orderQuery) => $orderQuery->where('order_number', 'like', $like));
            });
        }

        if (filled($filters['order_search'] ?? null)) {
            $orderKeyword = trim((string) $filters['order_search']);
            $orderLike = '%'.$orderKeyword.'%';

            $query->whereHas('order', fn (Builder $orderQuery) => $orderQuery->where('order_number', 'like', $orderLike));
        }

        if (in_array((string) ($filters['status'] ?? ''), [
            OrderReturn::STATUS_OPEN,
            OrderReturn::STATUS_PROCESSING,
            OrderReturn::STATUS_COMPLETED,
            OrderReturn::STATUS_CANCELED,
        ], true)) {
            $query->where('status', (string) $filters['status']);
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
     * @return array{order: Order, eligibleItems: Collection<int, array<string, mixed>>, latestTransaction: ?Transaction, refundContext: array<string, mixed>}
     */
    public function createReturnContext(Order $order): array
    {
        $order->loadMissing(['items.variant', 'shippingAddress', 'transactions.refunds', 'transactions.paymentAttempt.paymentProviderAccount']);

        $alreadyReturnedByItem = $this->returnedQuantitiesForOrder($order);

        $eligibleItems = $order->items->map(function ($item) use ($alreadyReturnedByItem): array {
            $alreadyReturned = (int) ($alreadyReturnedByItem[$item->id] ?? 0);
            $remaining = max(0, (int) $item->quantity - $alreadyReturned);

            return [
                'order_item' => $item,
                'already_returned_quantity' => $alreadyReturned,
                'remaining_returnable_quantity' => $remaining,
                'is_returnable' => $remaining > 0,
            ];
        })->values();

        $latestTransaction = $this->latestTransaction($order);

        return [
            'order' => $order,
            'eligibleItems' => $eligibleItems,
            'latestTransaction' => $latestTransaction,
            'refundContext' => $this->refundContext($order, $latestTransaction),
        ];
    }

    /**
     * @return array{order: Order, returnRecord: OrderReturn, refundSummary: array<string, mixed>, orderRefundContext: array<string, mixed>}
     */
    public function returnDetail(OrderReturn $returnRecord): array
    {
        $returnRecord->loadMissing([
            'order.customer',
            'order.shippingAddress',
            'order.transactions.refunds',
            'order.transactions.paymentAttempt.paymentProviderAccount',
            'items.orderItem.variant',
            'refunds',
        ]);

        return [
            'order' => $returnRecord->order,
            'returnRecord' => $returnRecord,
            'refundSummary' => $this->refundSummaryForReturn($returnRecord),
            'orderRefundContext' => $this->refundContext($returnRecord->order, $this->latestTransaction($returnRecord->order), $returnRecord),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function refundContext(Order $order, ?Transaction $transaction = null, ?OrderReturn $returnRecord = null): array
    {
        $transaction ??= $this->latestTransaction($order);
        $refunds = $transaction?->refunds()->latest('requested_at')->get() ?? collect();
        $latestRefund = $refunds->first();
        $committedAmount = (int) $refunds
            ->whereIn('status', [Refund::STATUS_REQUESTED, Refund::STATUS_APPROVED, Refund::STATUS_PROCESSING, Refund::STATUS_SUCCEEDED])
            ->sum('requested_amount');
        $refundedAmount = (int) $refunds->where('status', Refund::STATUS_SUCCEEDED)->sum('succeeded_amount');
        $remainingRefundableAmount = max(0, (int) ($transaction?->gross_amount ?? 0) - $committedAmount);
        $automaticSupported = $transaction instanceof Transaction
            ? app(CreateRefundService::class)->supportsAutomaticRefund($transaction)
            : false;

        return [
            'transaction' => $transaction,
            'linkedReturn' => $returnRecord,
            'refunds' => $refunds,
            'latestRefund' => $latestRefund,
            'committed_amount' => $committedAmount,
            'refunded_amount' => $refundedAmount,
            'remaining_refundable_amount' => $remainingRefundableAmount,
            'automatic_supported' => $automaticSupported,
            'manual_supported' => $transaction instanceof Transaction,
            'automatic_mode_label' => 'Provider refund',
            'manual_mode_label' => 'Manual refund',
            'automatic_helper' => 'The system refunds the original payment request and waits for provider confirmation before showing it as completed.',
            'manual_helper' => 'You will refund the customer outside the system and record it here.',
            'status_label' => $latestRefund instanceof Refund ? $latestRefund->merchantStatusLabel() : 'No refund',
            'status_color' => $latestRefund instanceof Refund ? $latestRefund->merchantStatusColor() : 'gray',
            'latest_refund_amount' => $latestRefund instanceof Refund ? $latestRefund->displayAmount() : 0,
            'latest_refund_mode' => $latestRefund instanceof Refund ? $latestRefund->modeLabel() : null,
            'latest_payment_request_id' => $latestRefund instanceof Refund ? $latestRefund->paymentRequestId() : ($transaction?->provider_payment_request_id),
            'latest_refund_completed_at' => $latestRefund?->completedAt(),
            'latest_failure_code' => $latestRefund?->failure_code,
            'latest_failure_message' => $latestRefund?->failure_message,
            'mode_truth' => $automaticSupported
                ? 'Provider refunds use the original payment request and can stay pending until Xendit confirms the final result. Manual recording remains available if you refunded the customer outside the system.'
                : 'Automatic refund is not available for this payment path. Use manual refund recording when you refund the customer outside the system.',
            'helper' => $latestRefund instanceof Refund
                ? $this->refundHelper($latestRefund)
                : 'No refund has been requested yet.',
            'commercial_truth' => 'Refund reversals follow the applied commission truth for the original paid transaction. The merchant reversal is based on entitled funds, and processor-fee side effects are absorbed by Shopindy.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function orderRefundSummary(Order $order): array
    {
        $order->loadMissing(['transactions.refunds', 'transactions.paymentAttempt.paymentProviderAccount', 'returns']);

        $transaction = $this->latestTransaction($order);
        $refundContext = $this->refundContext($order, $transaction);
        $latestReturn = $order->returns()->latest('created_at')->first();

        return [
            ...$refundContext,
            'latestReturn' => $latestReturn,
            'related_link' => $latestReturn instanceof OrderReturn
                ? '/admin/returns/'.$latestReturn->id
                : (($refundContext['latestRefund'] ?? null) instanceof Refund ? '/admin/finance/ledger?keyword='.urlencode($refundContext['latestRefund']->refund_number) : null),
            'related_link_label' => (($latestReturn instanceof OrderReturn) || (($refundContext['latestRefund'] ?? null) instanceof Refund))
                ? 'View related return / refund'
                : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function refundSummaryForReturn(OrderReturn $returnRecord): array
    {
        $refunds = $returnRecord->refunds->sortByDesc('requested_at')->values();
        /** @var Refund|null $latestRefund */
        $latestRefund = $refunds->first();

        return [
            'refunds' => $refunds,
            'latestRefund' => $latestRefund,
            'status_label' => $latestRefund instanceof Refund ? $latestRefund->merchantStatusLabel() : 'No refund',
            'status_color' => $latestRefund instanceof Refund ? $latestRefund->merchantStatusColor() : 'gray',
            'refunded_amount' => (int) $refunds->where('status', Refund::STATUS_SUCCEEDED)->sum('succeeded_amount'),
            'latest_refund_amount' => $latestRefund instanceof Refund ? $latestRefund->displayAmount() : 0,
            'latest_refund_mode' => $latestRefund instanceof Refund ? $latestRefund->modeLabel() : null,
            'latest_payment_request_id' => $latestRefund instanceof Refund ? $latestRefund->paymentRequestId() : null,
            'latest_refund_completed_at' => $latestRefund?->completedAt(),
            'latest_failure_code' => $latestRefund?->failure_code,
            'latest_failure_message' => $latestRefund?->failure_message,
            'helper' => $latestRefund instanceof Refund
                ? $this->refundHelper($latestRefund)
                : 'No refund has been requested yet.',
        ];
    }

    /**
     * @return array<int, int>
     */
    private function returnedQuantitiesForOrder(Order $order): array
    {
        return ReturnItem::query()
            ->selectRaw('return_items.order_item_id, COALESCE(SUM(return_items.quantity), 0) as returned_quantity')
            ->join('returns', 'returns.id', '=', 'return_items.return_id')
            ->where('returns.order_id', $order->id)
            ->where('returns.status', '!=', OrderReturn::STATUS_CANCELED)
            ->groupBy('return_items.order_item_id')
            ->pluck('returned_quantity', 'return_items.order_item_id')
            ->map(fn ($value): int => (int) $value)
            ->all();
    }

    private function latestTransaction(Order $order): ?Transaction
    {
        /** @var Transaction|null $transaction */
        $transaction = $order->transactions
            ->sortByDesc(fn (Transaction $transaction) => $transaction->paid_at ?? $transaction->created_at)
            ->first();

        return $transaction;
    }

    private function refundHelper(Refund $refund): string
    {
        return match ((string) $refund->status) {
            Refund::STATUS_REQUESTED, Refund::STATUS_APPROVED, Refund::STATUS_PROCESSING => 'Refund has been requested and is still pending provider confirmation.',
            Refund::STATUS_FAILED, Refund::STATUS_REJECTED => $refund->failure_message
                ? 'Refund failed: '.$refund->failure_message
                : 'Refund failed and can be reviewed or retried later.',
            default => 'Refund has been completed and the merchant entitlement reversal has been recorded.',
        };
    }
}
