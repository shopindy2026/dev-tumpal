<?php

namespace App\Services;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Store;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class MerchantDeliveryOperationsService
{
    public const QUICK_VIEW_READY_TO_PACK = 'ready_to_pack';

    public const QUICK_VIEW_PACKED = 'packed';

    public const QUICK_VIEW_NEEDS_TRACKING = 'needs_tracking';

    public const QUICK_VIEW_SHIPPED = 'shipped';

    public const QUICK_VIEW_READY_TO_BOOK = 'ready_to_book';

    public const QUICK_VIEW_BOOKING_ISSUE = 'booking_issue';

    public const QUICK_VIEW_PICKUP_ISSUE = 'pickup_issue';

    public const QUICK_VIEW_LABEL_READY = 'label_ready';

    public const QUICK_VIEW_IN_TRANSIT = 'in_transit';

    public const QUICK_VIEW_DELIVERED = 'delivered';

    public const QUICK_VIEW_ALL = 'all';

    public function __construct(
        private readonly ExpirePaymentAttemptService $expirePaymentAttemptService,
        private readonly MerchantFulfillmentService $merchantFulfillmentService,
        private readonly EnterpriseShipmentEligibilityService $enterpriseEligibilityService,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Order>
     */
    public function paginateDeliveries(Store $store, array $filters = []): LengthAwarePaginator
    {
        $this->syncExpiredAttemptsForStore($store);

        return $this->deliveriesQuery($store, $filters)->paginate(15)->withQueryString();
    }

    /**
     * @return array<string, int>
     */
    public function quickViewCounts(Store $store): array
    {
        return [
            self::QUICK_VIEW_READY_TO_PACK => $this->countForQuickView($store, self::QUICK_VIEW_READY_TO_PACK),
            self::QUICK_VIEW_PACKED => $this->countForQuickView($store, self::QUICK_VIEW_PACKED),
            self::QUICK_VIEW_NEEDS_TRACKING => $this->countForQuickView($store, self::QUICK_VIEW_NEEDS_TRACKING),
            self::QUICK_VIEW_SHIPPED => $this->countForQuickView($store, self::QUICK_VIEW_SHIPPED),
            self::QUICK_VIEW_READY_TO_BOOK => $this->countForQuickView($store, self::QUICK_VIEW_READY_TO_BOOK),
            self::QUICK_VIEW_BOOKING_ISSUE => $this->countForQuickView($store, self::QUICK_VIEW_BOOKING_ISSUE),
            self::QUICK_VIEW_PICKUP_ISSUE => $this->countForQuickView($store, self::QUICK_VIEW_PICKUP_ISSUE),
            self::QUICK_VIEW_LABEL_READY => $this->countForQuickView($store, self::QUICK_VIEW_LABEL_READY),
            self::QUICK_VIEW_IN_TRANSIT => $this->countForQuickView($store, self::QUICK_VIEW_IN_TRANSIT),
            self::QUICK_VIEW_DELIVERED => $this->countForQuickView($store, self::QUICK_VIEW_DELIVERED),
            self::QUICK_VIEW_ALL => $this->countForQuickView($store, self::QUICK_VIEW_ALL),
        ];
    }

    /**
     * @return array{orders_count: int, ready_to_pack_count: int, packed_count: int, shipped_count: int}
     */
    public function statsForQuickView(Store $store, string $quickView): array
    {
        $aggregate = $this->baseQuery($store)
            ->reorder()
            ->tap(fn (Builder $query) => $this->applyQuickView($query, $quickView))
            ->selectRaw('COUNT(*) as orders_count')
            ->selectRaw("SUM(CASE WHEN fulfillment_status = 'unfulfilled' THEN 1 ELSE 0 END) as ready_to_pack_count")
            ->selectRaw("SUM(CASE WHEN fulfillment_status = 'packed' THEN 1 ELSE 0 END) as packed_count")
            ->selectRaw("SUM(CASE WHEN fulfillment_status = 'shipped' THEN 1 ELSE 0 END) as shipped_count")
            ->first();

        return [
            'orders_count' => (int) ($aggregate?->orders_count ?? 0),
            'ready_to_pack_count' => (int) ($aggregate?->ready_to_pack_count ?? 0),
            'packed_count' => (int) ($aggregate?->packed_count ?? 0),
            'shipped_count' => (int) ($aggregate?->shipped_count ?? 0),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Order $order): array
    {
        $order = $this->refreshOrder($order);

        return [
            'order' => $order,
            'fulfillmentSummary' => $this->merchantFulfillmentService->summary($order),
            'enterpriseDelivery' => $this->enterpriseDeliveryState($order),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function quickViewLabels(): array
    {
        return [
            self::QUICK_VIEW_ALL => __('All'),
            self::QUICK_VIEW_READY_TO_PACK => __('Ready to pack'),
            self::QUICK_VIEW_PACKED => __('Packed'),
            self::QUICK_VIEW_NEEDS_TRACKING => __('Needs tracking'),
            self::QUICK_VIEW_SHIPPED => __('Shipped'),
            self::QUICK_VIEW_READY_TO_BOOK => __('Ready to book'),
            self::QUICK_VIEW_BOOKING_ISSUE => __('Booking issue'),
            self::QUICK_VIEW_PICKUP_ISSUE => __('Pickup issue'),
            self::QUICK_VIEW_LABEL_READY => __('Label ready'),
            self::QUICK_VIEW_IN_TRANSIT => __('In transit'),
            self::QUICK_VIEW_DELIVERED => __('Delivered'),
        ];
    }

    /**
     * @param  iterable<int, Order>|list<int>  $orders
     * @return array{included: Collection<int, Order>, excluded: Collection<int, array{order: Order, reasons: list<string>}>, origin: string}
     */
    public function enterprisePickupPreview(Store $store, iterable $orders): array
    {
        $ids = collect($orders)->map(fn (mixed $order): int => (int) ($order instanceof Order ? $order->id : $order))->unique()->values();
        $records = Order::query()
            ->with(['items', 'shipment', 'shippingLine'])
            ->where('store_id', $store->id)
            ->whereIn('id', $ids)
            ->get();
        $included = collect();
        $excluded = collect();

        foreach ($records as $record) {
            $eligibility = $this->enterpriseEligibilityService->evaluate($record);

            if ($eligibility['eligible']) {
                $included->push($record);
            } else {
                $excluded->push(['order' => $record, 'reasons' => $eligibility['reasons']]);
            }
        }

        $missingIds = $ids->diff($records->modelKeys());
        foreach ($missingIds as $missingId) {
            $excluded->push([
                'order' => new Order(['order_number' => '#'.$missingId]),
                'reasons' => ['Order is unavailable for this store.'],
            ]);
        }

        $origin = (array) ($included->first()?->shippingLine?->origin_snapshot_json ?? []);

        return [
            'included' => $included,
            'excluded' => $excluded,
            'origin' => trim(implode(', ', array_filter([
                $origin['address_line_1'] ?? null,
                $origin['subdistrict_name'] ?? null,
                $origin['city_name'] ?? null,
            ]))) ?: 'Origin snapshot unavailable',
        ];
    }

    /** @return array<string, mixed> */
    private function enterpriseDeliveryState(Order $order): array
    {
        $managed = $order->shippingLine?->provider_code === 'rajaongkir_delivery';
        $eligibility = $managed
            ? $this->enterpriseEligibilityService->evaluate($order)
            : ['eligible' => false, 'reasons' => []];
        $shipment = $order->shipment;
        $latestLabel = $shipment?->labelDocuments?->first();
        $latestPickupItem = $shipment?->pickupRequestItems?->sortByDesc('id')->first();

        return [
            'managed' => $managed,
            'eligibility' => $eligibility,
            'latest_label' => $latestLabel,
            'latest_pickup_item' => $latestPickupItem,
            'latest_pickup' => $latestPickupItem?->pickupRequest,
            'latest_attempt' => $shipment?->providerAttempts?->sortByDesc('id')->first(),
            'ambiguous' => in_array($shipment?->booking_status, ['unknown', 'cancel_pending'], true)
                || $shipment?->pickup_status === 'unknown',
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Order>
     */
    public function deliveriesQuery(Store $store, array $filters = []): Builder
    {
        $query = $this->baseQuery($store);

        if (filled($filters['search'] ?? null)) {
            $keyword = trim((string) $filters['search']);
            $like = '%'.$keyword.'%';

            $query->where(function (Builder $builder) use ($like): void {
                $builder
                    ->where('order_number', 'like', $like)
                    ->orWhere('customer_email_snapshot', 'like', $like)
                    ->orWhere('customer_phone_snapshot', 'like', $like)
                    ->orWhereHas('customer', fn (Builder $customerQuery) => $customerQuery->where('name', 'like', $like))
                    ->orWhereHas('shippingAddress', fn (Builder $addressQuery) => $addressQuery->where('recipient_name', 'like', $like));
            });
        }

        if (filled($filters['date_from'] ?? null)) {
            $query->whereDate('created_at', '>=', (string) $filters['date_from']);
        }

        if (filled($filters['date_to'] ?? null)) {
            $query->whereDate('created_at', '<=', (string) $filters['date_to']);
        }

        $allowedFulfillmentStatuses = ['unfulfilled', 'packed', 'shipped'];

        if (in_array((string) ($filters['fulfillment_status'] ?? ''), $allowedFulfillmentStatuses, true)) {
            $query->where('fulfillment_status', (string) $filters['fulfillment_status']);
        }

        $this->applyQuickView($query, (string) ($filters['quick_view'] ?? self::QUICK_VIEW_ALL));

        return $query;
    }

    private function countForQuickView(Store $store, string $quickView): int
    {
        $query = $this->baseQuery($store);
        $this->applyQuickView($query, $quickView);

        return $query->count();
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
            'shipment',
            'shipment.trackingEvents',
            'shipment.providerAttempts',
            'shipment.pickupRequestItems.pickupRequest',
            'shipment.labelDocuments',
            'paymentIntent.paymentAttempts',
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
            'shipment',
            'shipment.trackingEvents',
            'shipment.labelDocuments',
            'shipment.providerAttempts',
            'shipment.pickupRequestItems.pickupRequest',
            'paymentIntent.paymentAttempts',
        ]);
    }

    private function baseQuery(Store $store): Builder
    {
        return Order::query()
            ->with([
                'customer',
                'shippingAddress',
                'shippingLine',
                'shipment.labelDocuments',
                'shipment.pickupRequestItems.pickupRequest',
            ])
            ->where('store_id', $store->id)
            ->where('status', 'open')
            ->whereIn('payment_status', [
                Order::PAYMENT_STATUS_PAID,
                Order::PAYMENT_STATUS_PARTIALLY_REFUNDED,
            ])
            ->whereHas('shippingLine')
            ->latest('created_at');
    }

    private function applyQuickView(Builder $query, string $quickView): void
    {
        match ($quickView) {
            self::QUICK_VIEW_READY_TO_PACK => $query
                ->where('status', 'open')
                ->whereIn('payment_status', [Order::PAYMENT_STATUS_PAID, Order::PAYMENT_STATUS_PARTIALLY_REFUNDED])
                ->where('fulfillment_status', 'unfulfilled'),
            self::QUICK_VIEW_PACKED => $query
                ->where('status', 'open')
                ->whereIn('payment_status', [Order::PAYMENT_STATUS_PAID, Order::PAYMENT_STATUS_PARTIALLY_REFUNDED])
                ->where('fulfillment_status', 'packed'),
            self::QUICK_VIEW_NEEDS_TRACKING => $query
                ->where('status', 'open')
                ->whereIn('payment_status', [Order::PAYMENT_STATUS_PAID, Order::PAYMENT_STATUS_PARTIALLY_REFUNDED])
                ->where('fulfillment_status', '!=', 'shipped')
                ->where(function (Builder $builder): void {
                    $builder
                        ->whereDoesntHave('shipment')
                        ->orWhereHas('shipment', fn (Builder $shipmentQuery) => $shipmentQuery->whereNull('tracking_number')->orWhere('tracking_number', ''));
                }),
            self::QUICK_VIEW_SHIPPED => $query->where('fulfillment_status', 'shipped'),
            self::QUICK_VIEW_READY_TO_BOOK => $query
                ->where('fulfillment_status', 'packed')
                ->whereHas('shippingLine', fn (Builder $builder) => $builder->where('provider_code', 'rajaongkir_delivery')->where('service_category', 'regular'))
                ->whereHas('shipment', fn (Builder $builder) => $builder
                    ->whereNull('awb_number')
                    ->whereNotIn('booking_status', ['booking', 'unknown'])
                    ->whereNotIn('pickup_status', ['waiting_for_booking', 'requesting', 'scheduled', 'unknown'])),
            self::QUICK_VIEW_BOOKING_ISSUE => $query->whereHas('shipment', fn (Builder $builder) => $builder->whereIn('booking_status', ['failed', 'unknown'])),
            self::QUICK_VIEW_PICKUP_ISSUE => $query->whereHas('shipment', fn (Builder $builder) => $builder->whereIn('pickup_status', ['failed', 'unknown'])),
            self::QUICK_VIEW_LABEL_READY => $query->whereHas('shipment.labelDocuments', fn (Builder $builder) => $builder->where('status', 'generated')),
            self::QUICK_VIEW_IN_TRANSIT => $query->whereHas('shipment', fn (Builder $builder) => $builder->whereIn('delivery_status', ['picked_up', 'in_transit', 'out_for_delivery'])),
            self::QUICK_VIEW_DELIVERED => $query->whereHas('shipment', fn (Builder $builder) => $builder->where('delivery_status', 'delivered')),
            default => null,
        };
    }
}
