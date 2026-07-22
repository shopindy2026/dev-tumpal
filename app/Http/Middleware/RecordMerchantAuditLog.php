<?php

namespace App\Http\Middleware;

use App\Services\Platform\PlatformAuditService;
use App\Support\AdminStoreResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordMerchantAuditLog
{
    public function __construct(
        private readonly AdminStoreResolver $adminStoreResolver,
        private readonly PlatformAuditService $platformAuditService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $response;
        }

        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        $this->platformAuditService->logMerchantRequest(
            $request,
            $this->adminStoreResolver->resolve($request->user()),
            $request->user(),
        );

        return $response;
    }
}
