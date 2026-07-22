<?php

namespace App\Services\Platform;

use App\Models\Order;
use App\Models\Store;

class PlatformSearchService
{
    public function __construct(
        private readonly PlatformStoreOpsService $platformStoreOpsService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function search(array $filters = []): array
    {
        $query = trim((string) ($filters['query'] ?? ''));

        if ($query === '') {
            return [
                'query' => '',
                'stores' => collect(),
                'orders' => collect(),
                'counts' => ['stores' => 0, 'orders' => 0, 'total' => 0],
            ];
        }

        $stores = Store::query()
            ->with(['domains', 'storeUsers.user'])
            ->where(function ($nested) use ($query): void {
                $nested->where('name', 'like', '%'.$query.'%')
                    ->orWhere('handle', 'like', '%'.$query.'%')
                    ->orWhere('contact_email', 'like', '%'.$query.'%')
                    ->orWhereHas('domains', fn ($domainQuery) => $domainQuery->where('hostname', 'like', '%'.$query.'%'))
                    ->orWhereHas('storeUsers.user', fn ($userQuery) => $userQuery->where('email', 'like', '%'.$query.'%'));
            })
            ->limit(15)
            ->get()
            ->map(fn (Store $store): array => $this->platformStoreOpsService->storeSnapshot($store))
            ->filter(fn (array $row): bool => $this->matchesStoreFilters($row, $filters))
            ->values();

        $orders = Order::query()
            ->with('store')
            ->where('order_number', 'like', '%'.$query.'%')
            ->latest()
            ->limit(15)
            ->get()
            ->filter(function (Order $order) use ($filters): bool {
                $storeSnapshot = $this->platformStoreOpsService->storeSnapshot($order->store);

                return $this->matchesStoreFilters($storeSnapshot, $filters);
            })
            ->values();

        if (($filters['result_type'] ?? 'all') === 'stores') {
            $orders = collect();
        }

        if (($filters['result_type'] ?? 'all') === 'orders') {
            $stores = collect();
        }

        return [
            'query' => $query,
            'stores' => $stores,
            'orders' => $orders,
            'counts' => [
                'stores' => $stores->count(),
                'orders' => $orders->count(),
                'total' => $stores->count() + $orders->count(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $filters
     */
    private function matchesStoreFilters(array $row, array $filters): bool
    {
        if (($filters['store_status'] ?? 'all') !== 'all' && data_get($row, 'store.status') !== $filters['store_status']) {
            return false;
        }

        if (($filters['payments_status'] ?? 'all') !== 'all') {
            $key = (string) data_get($row, 'payments.key', 'not_connected');
            $matches = match ((string) $filters['payments_status']) {
                'not_connected' => in_array($key, ['not_connected', 'draft'], true),
                'pending' => in_array($key, ['pending_review', 'pending_verification', 'needs_action', 'suspended'], true),
                'active' => $key === 'active',
                'rejected' => $key === 'rejected',
                default => true,
            };

            if (! $matches) {
                return false;
            }
        }

        if (($filters['billing_state'] ?? 'all') !== 'all' && data_get($row, 'billing.state_key') !== $filters['billing_state']) {
            return false;
        }

        return true;
    }
}
