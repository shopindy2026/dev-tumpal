<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasStore
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if ($user->storeUsers()->exists()) {
            return $next($request);
        }

        if ($request->routeIs('admin.create-store')
            || $request->routeIs('admin.create-store.store')
            || $request->routeIs('admin.create-store.check-handle')) {
            return $next($request);
        }

        return redirect()->route('admin.create-store');
    }
}
