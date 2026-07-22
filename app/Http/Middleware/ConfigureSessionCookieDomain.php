<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ConfigureSessionCookieDomain
{
    public function handle(Request $request, Closure $next): Response
    {
        $cookieName = $this->validCookieName(config('session.cookie'));

        config([
            'session.domain' => null,
        ]);

        $this->assertProductionRequirements($cookieName);
        $this->assertCookiePrefixRequirements($cookieName);

        return $next($request);
    }

    private function validCookieName(mixed $cookieName): string
    {
        $cookieName = is_string($cookieName) ? trim($cookieName) : '';

        if ($cookieName === '' || preg_match('/[\x00-\x20\x7f()<>@,;:\\"\/\[\]?={}]/', $cookieName) === 1) {
            throw new \RuntimeException('The configured Shopindy session cookie name is invalid.');
        }

        return $cookieName;
    }

    private function assertCookiePrefixRequirements(string $cookieName): void
    {
        if (! str_starts_with($cookieName, '__Host-')) {
            return;
        }

        if (config('session.secure') !== true || config('session.path') !== '/') {
            throw new \RuntimeException(
                '__Host- Shopindy session cookies require SESSION_SECURE_COOKIE=true and SESSION_PATH=/.',
            );
        }
    }

    private function assertProductionRequirements(string $cookieName): void
    {
        if (! app()->isProduction()) {
            return;
        }

        $failures = [];

        if (! str_starts_with($cookieName, '__Host-')) {
            $failures[] = 'SESSION_COOKIE must use the __Host- prefix';
        }

        if (config('session.secure') !== true) {
            $failures[] = 'SESSION_SECURE_COOKIE must be true';
        }

        if (config('session.http_only') !== true) {
            $failures[] = 'SESSION_HTTP_ONLY must be true';
        }

        if (config('session.path') !== '/') {
            $failures[] = 'SESSION_PATH must be /';
        }

        if (strtolower((string) config('session.same_site')) !== 'lax') {
            $failures[] = 'SESSION_SAME_SITE must be lax';
        }

        if (config('session.partitioned') !== false) {
            $failures[] = 'SESSION_PARTITIONED_COOKIE must be false';
        }

        if (config('session.encrypt') !== true) {
            $failures[] = 'SESSION_ENCRYPT must be true';
        }

        if ($failures !== []) {
            throw new \RuntimeException(
                'Unsafe production session configuration: '.implode('; ', $failures).'.',
            );
        }
    }
}
