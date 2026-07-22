<?php

namespace App\Http\Middleware;

use App\Services\Platform\PlatformAuditService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordPlatformAuditLog
{
    public function __construct(
        private readonly PlatformAuditService $platformAuditService,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ((bool) $request->attributes->get('platform_audit_logged', false)) {
            return $response;
        }

        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $response;
        }

        if ($response->getStatusCode() >= 400) {
            return $response;
        }

        $this->platformAuditService->logPlatformRequest($request, $request->user());

        return $response;
    }
}
