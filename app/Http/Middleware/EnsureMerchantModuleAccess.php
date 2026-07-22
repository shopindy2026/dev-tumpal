<?php

namespace App\Http\Middleware;

use App\Services\MerchantAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMerchantModuleAccess
{
    public function __construct(
        private readonly MerchantAccessService $merchantAccessService,
    ) {
    }

    public function handle(Request $request, Closure $next, string ...$modules): Response
    {
        $membership = $this->merchantAccessService->currentMembership($request->user());

        abort_unless(
            collect($modules)
                ->filter(fn (string $module): bool => $module !== '')
                ->contains(fn (string $module): bool => $this->merchantAccessService->canAccessModule($membership, $module)),
            404,
        );

        return $next($request);
    }
}
