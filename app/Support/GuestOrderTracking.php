<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Store;

class GuestOrderTracking
{
    public function remember(Store $store, Order $order): void
    {
        $trackedOrders = session()->get($this->sessionKey($store), []);
        $trackedOrders[$order->order_number] = true;
        session()->put($this->sessionKey($store), $trackedOrders);
    }

    public function canAccess(Store $store, string $orderNumber): bool
    {
        return (bool) data_get(session()->get($this->sessionKey($store), []), $orderNumber, false);
    }

    private function sessionKey(Store $store): string
    {
        return 'guest_tracked_orders.store_'.$store->id;
    }
}
