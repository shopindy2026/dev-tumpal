<?php

namespace App\Http\Middleware;

use App\Models\StoreDomain;
use App\Support\CurrentStore;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ResolveStoreFromHost
{
    public function __construct(
        private readonly CurrentStore $currentStore,
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->shouldBypassTenantResolution($request)) {
            return $next($request);
        }

        $host = strtolower($request->getHost());

        $domain = $this->resolveDomain($host);

        if ($domain === null || $domain->store === null) {
            abort(404);
        }

        $this->currentStore->set($domain->store);
        $request->attributes->set('currentStoreDomain', $domain);

        return $next($request);
    }

    private function shouldBypassTenantResolution(Request $request): bool
    {
        return $request->is('admin') || $request->is('admin/*');
    }

    private function resolveDomain(string $host): ?StoreDomain
    {
        /** @var StoreDomain|null $domain */
        $domain = StoreDomain::query()
            ->where('hostname', $host)
            ->with('store')
            ->first();

        if ($domain instanceof StoreDomain) {
            return $domain;
        }

        if (! Str::startsWith($host, 'www.')) {
            return null;
        }

        $apexHostname = Str::after($host, 'www.');

        /** @var StoreDomain|null $domain */
        $domain = StoreDomain::query()
            ->where('hostname', $apexHostname)
            ->where('type', StoreDomain::TYPE_CUSTOM)
            ->where('is_apex', true)
            ->whereIn('status', [
                StoreDomain::STATUS_PENDING_DNS,
                StoreDomain::STATUS_PENDING_SSL,
            ])
            ->with('store')
            ->first();

        return $domain;
    }
}
