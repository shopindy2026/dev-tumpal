<?php

namespace App\Http\Middleware;

use App\Services\StorefrontCustomerSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStorefrontCustomerSessionMatchesCurrentStore
{
    public function __construct(
        private readonly StorefrontCustomerSessionService $storefrontCustomerSessionService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->storefrontCustomerSessionService->currentCustomer($request);

        return $next($request);
    }
}
