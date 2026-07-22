<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class ManagedDomainReadinessService
{
    private readonly DnsRecordLookupService $dnsRecordLookupService;

    private readonly ManagedDomainInfrastructureSettingsService $infrastructureSettingsService;

    public function __construct(
        ?DnsRecordLookupService $dnsRecordLookupService = null,
        ?ManagedDomainInfrastructureSettingsService $infrastructureSettingsService = null,
    ) {
        $this->dnsRecordLookupService = $dnsRecordLookupService ?? app(DnsRecordLookupService::class);
        $this->infrastructureSettingsService = $infrastructureSettingsService ?? app(ManagedDomainInfrastructureSettingsService::class);
    }

    /**
     * @return array{apex_ready: bool, www_ready: bool, ssl_ready: bool, overall_status: string}
     */
    public function evaluate(string $apexHostname, string $wwwHostname): array
    {
        $expectedHosts = [
            strtolower($apexHostname),
            strtolower($wwwHostname),
        ];

        $apexDnsReady = $this->apexDnsReady($apexHostname);
        $wwwDnsReady = $this->wwwDnsReady($wwwHostname);

        if ($apexHostname === $wwwHostname) {
            $apexDnsReady = $wwwDnsReady;
        }

        $apexReady = $apexDnsReady && $this->checkHttps($apexHostname, $expectedHosts);
        $wwwReady = $wwwDnsReady && $this->checkHttps($wwwHostname, $expectedHosts);
        $sslReady = $apexReady && $wwwReady;

        return [
            'apex_ready' => $apexReady,
            'www_ready' => $wwwReady,
            'ssl_ready' => $sslReady,
            'overall_status' => match (true) {
                $sslReady => 'ready',
                $apexDnsReady || $wwwDnsReady => 'pending_ssl',
                default => 'pending_dns',
            },
        ];
    }

    private function apexDnsReady(string $hostname): bool
    {
        if ($this->infrastructureSettingsService->requiresRepair()) {
            return false;
        }

        $expectedIpv4 = $this->infrastructureSettingsService->apexIpv4Targets();
        $expectedIpv6 = $this->infrastructureSettingsService->apexIpv6Targets();

        if ($expectedIpv4 === [] && $expectedIpv6 === []) {
            return false;
        }

        $actualIpv4 = $this->dnsRecordLookupService->ipv4($hostname);
        $actualIpv6 = $this->dnsRecordLookupService->ipv6($hostname);

        return $this->containsAll($actualIpv4, $expectedIpv4)
            && $this->containsAll($actualIpv6, $expectedIpv6);
    }

    private function wwwDnsReady(string $hostname): bool
    {
        if ($this->infrastructureSettingsService->requiresRepair()) {
            return false;
        }

        $storefrontHostname = strtolower(trim($this->infrastructureSettingsService->storefrontHostname(), '.'));

        if ($storefrontHostname === '') {
            return false;
        }

        return in_array($storefrontHostname, $this->dnsRecordLookupService->cname($hostname), true);
    }

    /**
     * @param  list<string>  $actual
     * @param  list<string>  $expected
     */
    private function containsAll(array $actual, array $expected): bool
    {
        foreach ($expected as $expectedValue) {
            if (! in_array(strtolower(trim($expectedValue, '.')), $actual, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $expectedHosts
     */
    private function checkHttps(string $hostname, array $expectedHosts): bool
    {
        try {
            $response = Http::connectTimeout(5)
                ->timeout(5)
                ->withoutRedirecting()
                ->get('https://'.$hostname);

            return $response->successful()
                || ($response->status() >= 300
                    && $response->status() < 400
                    && $this->isExpectedCanonicalRedirect($response->header('Location'), $expectedHosts));
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  list<string>  $expectedHosts
     */
    private function isExpectedCanonicalRedirect(?string $location, array $expectedHosts): bool
    {
        if (! is_string($location) || $location === '') {
            return false;
        }

        $scheme = parse_url($location, PHP_URL_SCHEME);
        $host = parse_url($location, PHP_URL_HOST);

        if (! is_string($scheme) || strtolower($scheme) !== 'https') {
            return false;
        }

        if (! is_string($host) || $host === '') {
            return false;
        }

        return in_array(strtolower($host), $expectedHosts, true);
    }
}
