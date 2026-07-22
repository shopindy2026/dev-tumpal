<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CustomerCrmMetricsService
{
    public const VIP_TOTAL_SPENT_THRESHOLD = 1_000_000;

    public const VIP_PAID_ORDER_THRESHOLD = 5;

    /**
     * @return list<string>
     */
    public function paidPaymentStatuses(): array
    {
        return [
            Order::PAYMENT_STATUS_PAID,
            Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            Order::PAYMENT_STATUS_REFUNDED,
        ];
    }

    /**
     * @return array{
     *     customers_count: int,
     *     email_eligible_count: int,
     *     repeat_buyers_count: int,
     *     vip_customers_count: int,
     *     inactive_60_count: int
     * }
     */
    public function summaryForStore(Store|int $store): array
    {
        $storeId = $store instanceof Store ? $store->id : $store;
        $paidRows = Order::query()
            ->where('store_id', $storeId)
            ->whereIn('payment_status', $this->paidPaymentStatuses())
            ->selectRaw('customer_id, COUNT(*) as paid_orders_count')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_spent')
            ->selectRaw('MAX(created_at) as last_order_at')
            ->groupBy('customer_id')
            ->get();

        return [
            'customers_count' => Customer::query()
                ->where('store_id', $storeId)
                ->count(),
            'email_eligible_count' => Customer::query()
                ->where('store_id', $storeId)
                ->where('email_opt_in', true)
                ->whereNotNull('email')
                ->where('email', '!=', '')
                ->count(),
            'repeat_buyers_count' => $paidRows
                ->filter(fn (object $row): bool => (int) $row->paid_orders_count >= 2)
                ->count(),
            'vip_customers_count' => $paidRows
                ->filter(fn (object $row): bool => (int) $row->paid_orders_count >= self::VIP_PAID_ORDER_THRESHOLD
                    || (int) $row->total_spent >= self::VIP_TOTAL_SPENT_THRESHOLD)
                ->count(),
            'inactive_60_count' => $paidRows
                ->filter(fn (object $row): bool => $row->last_order_at !== null
                    && Carbon::parse((string) $row->last_order_at)->lte(now()->subDays(60)))
                ->count(),
        ];
    }

    /**
     * @return array{
     *     paid_orders_count: int,
     *     total_spent: int,
     *     average_order_value: int,
     *     first_order_at: ?Carbon,
     *     last_order_at: ?Carbon,
     *     days_since_last_order: ?int,
     *     last_discount_code: ?string
     * }
     */
    public function metricsForCustomer(Customer $customer): array
    {
        $aggregate = Order::query()
            ->where('store_id', $customer->store_id)
            ->where('customer_id', $customer->id)
            ->whereIn('payment_status', $this->paidPaymentStatuses())
            ->selectRaw('COUNT(*) as paid_orders_count')
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_spent')
            ->selectRaw('COALESCE(AVG(total_amount), 0) as average_order_value')
            ->selectRaw('MIN(created_at) as first_order_at')
            ->selectRaw('MAX(created_at) as last_order_at')
            ->first();

        $firstOrderAt = $aggregate?->first_order_at !== null
            ? Carbon::parse((string) $aggregate->first_order_at)
            : null;
        $lastOrderAt = $aggregate?->last_order_at !== null
            ? Carbon::parse((string) $aggregate->last_order_at)
            : null;

        return [
            'paid_orders_count' => (int) ($aggregate?->paid_orders_count ?? 0),
            'total_spent' => (int) ($aggregate?->total_spent ?? 0),
            'average_order_value' => (int) round((float) ($aggregate?->average_order_value ?? 0)),
            'first_order_at' => $firstOrderAt,
            'last_order_at' => $lastOrderAt,
            'days_since_last_order' => $lastOrderAt instanceof Carbon
                ? (int) $lastOrderAt->diffInDays(now())
                : null,
            'last_discount_code' => $this->lastDiscountCodeForCustomer($customer),
        ];
    }

    /**
     * @return Collection<int, Order>
     */
    public function recentPaidOrdersForCustomer(Customer $customer, int $limit = 5): Collection
    {
        return Order::query()
            ->where('store_id', $customer->store_id)
            ->where('customer_id', $customer->id)
            ->whereIn('payment_status', $this->paidPaymentStatuses())
            ->latest('created_at')
            ->limit($limit)
            ->get();
    }

    public function isVip(array $metrics): bool
    {
        return (int) ($metrics['paid_orders_count'] ?? 0) >= self::VIP_PAID_ORDER_THRESHOLD
            || (int) ($metrics['total_spent'] ?? 0) >= self::VIP_TOTAL_SPENT_THRESHOLD;
    }

    private function lastDiscountCodeForCustomer(Customer $customer): ?string
    {
        $code = Order::query()
            ->where('store_id', $customer->store_id)
            ->where('customer_id', $customer->id)
            ->whereIn('payment_status', $this->paidPaymentStatuses())
            ->whereNotNull('discount_code_snapshot')
            ->latest('created_at')
            ->value('discount_code_snapshot');

        return is_string($code) && trim($code) !== '' ? $code : null;
    }
}
