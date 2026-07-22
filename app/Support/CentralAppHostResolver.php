<?php

namespace App\Support;

use App\Models\StoreDomain;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CentralAppHostResolver
{
    /**
     * @return list<string>
     */
    public function hosts(): array
    {
        $configuredUrl = (string) config('app.url', 'http://localhost');
        $host = strtolower((string) (parse_url($configuredUrl, PHP_URL_HOST) ?: 'localhost'));
        $hosts = [$host, 'localhost', '127.0.0.1', '::1'];

        return array_values(array_unique($hosts));
    }

    public function isCentralHost(Request $request): bool
    {
        $host = strtolower($request->getHost());

        if (in_array($host, $this->hosts(), true)) {
            return true;
        }

        // In local/testing, allow non-tenant aliases such as shopindy.localhost
        // while still blocking real storefront tenant hosts.
        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        return ! StoreDomain::query()
            ->whereRaw('LOWER(hostname) = ?', [$host])
            ->exists()
            && ! $this->isProvisioningCompanionHost($host);
    }

    private function isProvisioningCompanionHost(string $host): bool
    {
        if (! Str::startsWith($host, 'www.')) {
            return false;
        }

        $apexHostname = Str::after($host, 'www.');

        return StoreDomain::query()
            ->whereRaw('LOWER(hostname) = ?', [$apexHostname])
            ->where('type', StoreDomain::TYPE_CUSTOM)
            ->where('is_apex', true)
            ->whereIn('status', [
                StoreDomain::STATUS_PENDING_DNS,
                StoreDomain::STATUS_PENDING_SSL,
            ])
            ->exists();
    }
}
