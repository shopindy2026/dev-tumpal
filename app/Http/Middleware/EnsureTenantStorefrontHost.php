<?php

namespace App\Http\Middleware;

use App\Support\CentralAppHostResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantStorefrontHost
{
    public function __construct(
        private readonly CentralAppHostResolver $centralAppHostResolver,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        abort_if($this->centralAppHostResolver->isCentralHost($request), 404);

        return $next($request);
    }
}
