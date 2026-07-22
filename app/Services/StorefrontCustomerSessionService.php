<?php

namespace App\Services;

use App\Models\Customer;
use App\Support\CurrentStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StorefrontCustomerSessionService
{
    public function __construct(
        private readonly CurrentStore $currentStore,
    ) {
    }

    public function currentCustomer(Request $request): ?Customer
    {
        $store = $this->currentStore->get();
        $customer = Auth::guard('customer')->user();

        if (! $customer instanceof Customer) {
            return null;
        }

        if ($store === null || (int) $customer->store_id !== (int) $store->id) {
            Auth::guard('customer')->logout();
            $request->session()->regenerate();
            $request->session()->regenerateToken();

            return null;
        }

        return $customer;
    }
}
