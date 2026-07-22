<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class PreventSensitivePageCaching
{
    /** @var list<string> */
    private const SENSITIVE_ROUTE_PATTERNS = [
        'merchant.*',
        'admin.*',
        'filament.admin.*',
        'filament.platform.*',
        'storefront.account.*',
        'storefront.cart.*',
        'storefront.checkout.*',
        'storefront.orders.track',
        'storefront.orders.track.*',
        'storefront.orders.status',
        'storefront.orders.retry-payment',
    ];

    /** @var list<string> */
    private const SENSITIVE_PATH_PATTERNS = [
        'merchant',
        'merchant/*',
        'admin',
        'admin/*',
        'platform',
        'platform/*',
        'account',
        'account/*',
        'cart',
        'cart/*',
        'checkout',
        'checkout/*',
        'track-order',
        'orders/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->isSensitive($request)) {
            $response->headers->set('Cache-Control', 'no-store, private, max-age=0, must-revalidate');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        return $response;
    }

    private function isSensitive(Request $request): bool
    {
        if (! $request->isMethodSafe()) {
            return true;
        }

        $routeName = $request->route()?->getName();

        if (is_string($routeName) && Str::is(self::SENSITIVE_ROUTE_PATTERNS, $routeName)) {
            return true;
        }

        return $request->is(self::SENSITIVE_PATH_PATTERNS);
    }
}
