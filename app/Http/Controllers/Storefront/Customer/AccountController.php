<?php

namespace App\Http\Controllers\Storefront\Customer;

use App\Http\Controllers\Storefront\StorefrontController;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Support\Facades\Auth;
use Inertia\Response as InertiaResponse;

class AccountController extends StorefrontController
{
    public function show(): InertiaResponse
    {
        $customer = Auth::guard('customer')->user();
        abort_if(! $customer instanceof Customer, 403);

        $orders = $this->ordersQuery($customer->id)->take(5)->get();

        return $this->storefrontInertia('AccountDashboard', [
            'account' => [
                'pageTitle' => 'My account',
                'pageSubtitle' => 'View your recent orders and account details.',
                'customer' => $this->accountCustomerPayload($customer),
                'orders' => $orders->map(fn (Order $order): array => $this->orderSummaryPayload($order))->values()->all(),
                'showViewAllOrders' => $this->ordersQuery($customer->id)->count() > 5,
                'routes' => $this->accountRoutes(),
            ],
        ]);
    }

    public function orders(): InertiaResponse
    {
        $customer = Auth::guard('customer')->user();
        abort_if(! $customer instanceof Customer, 403);

        $orders = $this->ordersQuery($customer->id)->paginate(10);

        return $this->storefrontInertia('AccountOrders', [
            'account' => [
                'pageTitle' => 'My account',
                'pageSubtitle' => 'View your recent orders and account details.',
                'customer' => $this->accountCustomerPayload($customer),
                'orders' => collect($orders->items())->map(fn (Order $order): array => $this->orderSummaryPayload($order))->values()->all(),
                'pagination' => [
                    'currentPage' => $orders->currentPage(),
                    'lastPage' => $orders->lastPage(),
                    'previousPageUrl' => $orders->previousPageUrl(),
                    'nextPageUrl' => $orders->nextPageUrl(),
                ],
                'routes' => $this->accountRoutes(),
            ],
        ]);
    }

    private function ordersQuery(int $customerId)
    {
        return Order::query()
            ->with(['shipment'])
            ->where('store_id', $this->currentStore()->id)
            ->where('customer_id', $customerId)
            ->latest('created_at');
    }

    /**
     * @return array<string, string>
     */
    private function accountRoutes(): array
    {
        return [
            'dashboard' => route('storefront.account.dashboard'),
            'orders' => route('storefront.account.orders'),
            'trackOrder' => route('storefront.orders.track'),
            'logout' => route('storefront.account.logout'),
        ];
    }
}
