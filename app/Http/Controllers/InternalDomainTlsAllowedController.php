<?php

namespace App\Http\Controllers;

use App\Models\StoreDomain;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class InternalDomainTlsAllowedController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $configuredToken = (string) config('services.caddy.ask_token');
        $providedToken = (string) $request->query('token', '');

        if ($configuredToken === '' || ! hash_equals($configuredToken, $providedToken)) {
            abort(403);
        }

        $hostname = strtolower((string) $request->query('domain', ''));

        if ($hostname === '' || ! filter_var($hostname, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            abort(403);
        }

        $isAllowed = $this->eligibleCustomDomainQuery($hostname)->exists()
            || $this->eligibleIdentityDomainQuery($hostname)->exists();

        if (! $isAllowed && str_starts_with($hostname, 'www.')) {
            $apexHostname = substr($hostname, 4);

            if ($apexHostname !== false && $apexHostname !== '') {
                $isAllowed = $this->eligibleCustomDomainQuery($apexHostname)
                    ->where('is_apex', true)
                    ->exists();
            }
        }

        abort_unless($isAllowed, 403);

        return response('', 200);
    }

    private function eligibleCustomDomainQuery(string $hostname)
    {
        return StoreDomain::query()
            ->whereRaw('LOWER(hostname) = ?', [$hostname])
            ->where('type', StoreDomain::TYPE_CUSTOM)
            ->whereNull('managed_domain_id')
            ->whereIn('status', [
                StoreDomain::STATUS_PENDING_DNS,
                StoreDomain::STATUS_PENDING_SSL,
                StoreDomain::STATUS_ACTIVE,
            ]);
    }

    private function eligibleIdentityDomainQuery(string $hostname)
    {
        $identitySuffix = strtolower(trim((string) config('app.identity_domain_suffix', ''), '.'));

        if ($identitySuffix === '' || ! Str::endsWith($hostname, '.'.$identitySuffix)) {
            return StoreDomain::query()->whereRaw('1 = 0');
        }

        return StoreDomain::query()
            ->whereRaw('LOWER(hostname) = ?', [$hostname])
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->where('status', StoreDomain::STATUS_ACTIVE);
    }
}
