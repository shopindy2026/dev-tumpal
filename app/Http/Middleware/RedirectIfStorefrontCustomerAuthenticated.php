<?php

namespace App\Http\Middleware;

use App\Models\Customer;
use App\Services\StorefrontCustomerSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfStorefrontCustomerAuthenticated
{
    public function __construct(
        private readonly StorefrontCustomerSessionService $storefrontCustomerSessionService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $customer = $this->storefrontCustomerSessionService->currentCustomer($request);

        if ($customer instanceof Customer) {
            return redirect()->route('storefront.account.dashboard');
        }

        return $next($request);
    }
}
