<?php

namespace App\Http\Middleware;

use App\Services\StorefrontVisitorTrackingService;
use App\Support\CurrentStore;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackStorefrontVisitor
{
    public function __construct(
        private readonly CurrentStore $currentStore,
        private readonly StorefrontVisitorTrackingService $trackingService,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $store = $this->currentStore->get();

        if ($store === null) {
            return $next($request);
        }

        $visitor = $this->trackingService->resolve($request, $store);
        $request->attributes->set(StorefrontVisitorTrackingService::REQUEST_HASH_ATTRIBUTE, $visitor['hash']);

        $response = $next($request);

        if ($visitor['is_new']) {
            $response->headers->setCookie(cookie(
                StorefrontVisitorTrackingService::COOKIE_NAME,
                $visitor['token'],
                60 * 24 * 395,
                '/',
                null,
                app()->environment('production') || $request->isSecure(),
                true,
                false,
                'lax',
            ));
        }

        if ($this->shouldRecord($request, $response)) {
            try {
                $this->trackingService->recordVisit($store, $visitor['hash']);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $event = $request->attributes->get(StorefrontVisitorTrackingService::REQUEST_EVENT_ATTRIBUTE);

        if ($this->shouldRecordEvent($request, $response, $event)) {
            try {
                $this->trackingService->recordEvent(
                    $store,
                    $visitor['hash'],
                    (string) $event['type'],
                    isset($event['subject_id']) ? (int) $event['subject_id'] : null,
                );
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return $response;
    }

    private function shouldRecord(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET') || ! $response->isSuccessful()) {
            return false;
        }

        $userAgent = strtolower((string) $request->userAgent());

        return preg_match('/bot|crawler|spider|slurp|preview|headless/', $userAgent) !== 1;
    }

    private function shouldRecordEvent(Request $request, Response $response, mixed $event): bool
    {
        if (! is_array($event) || ! isset($event['type']) || $response->isServerError()) {
            return false;
        }

        $userAgent = strtolower((string) $request->userAgent());

        return preg_match('/bot|crawler|spider|slurp|preview|headless/', $userAgent) !== 1;
    }
}
