<?php

namespace App\Http\Middleware;

use App\Models\StoreDomain;
use App\Support\CurrentStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectToPrimaryDomain
{
    public function __construct(
        private readonly CurrentStore $currentStore,
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin') || $request->is('admin/*')) {
            return $next($request);
        }

        $store = $this->currentStore->get();

        if ($store === null) {
            return $next($request);
        }

        $currentDomain = $request->attributes->get('currentStoreDomain');

        if ($currentDomain instanceof StoreDomain
            && $currentDomain->type === StoreDomain::TYPE_CUSTOM
            && $currentDomain->status === StoreDomain::STATUS_PENDING_SSL) {
            return $next($request);
        }

        $primaryHost = $store->domains()
            ->where('is_primary', true)
            ->where('status', 'active')
            ->value('hostname');

        if ($primaryHost === null) {
            return $next($request);
        }

        if (strtolower($primaryHost) === strtolower($request->getHost())) {
            return $next($request);
        }

        $target = sprintf(
            '%s://%s%s',
            $request->getScheme(),
            $primaryHost,
            $request->getRequestUri(),
        );

        return redirect()->to($target, 301);
    }
}
