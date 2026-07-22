<?php

namespace App\Services;

use App\Jobs\VerifyExternalDomainReadinessJob;
use App\Models\Store;
use App\Models\StoreDomain;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExternalDomainConnectionService
{
    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
        private readonly RegistrableDomainService $registrableDomainService,
        private readonly ExternalDomainReadinessService $externalDomainReadinessService,
    ) {}

    /**
     * @throws ValidationException
     */
    public function add(Store $store, string $hostname): StoreDomain
    {
        $normalizedHostname = $this->normalizeHostname($hostname);
        $limit = $this->systemSettingsService->maxCustomDomainsPerStore();

        if (! preg_match('/^(?=.{1,253}$)(?!-)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $normalizedHostname)) {
            throw ValidationException::withMessages([
                'domain' => 'Enter a valid root domain such as yourbrand.com.',
            ]);
        }

        if (! $this->registrableDomainService->isRegistrableRootDomain($normalizedHostname)) {
            throw ValidationException::withMessages([
                'domain' => 'Enter a valid root domain such as yourbrand.com.',
            ]);
        }

        if ($store->domains()->where('type', StoreDomain::TYPE_CUSTOM)->count() >= $limit) {
            throw ValidationException::withMessages([
                'domain' => 'You can connect up to '.$limit.' custom domains per store.',
            ]);
        }

        if ($store->domains()->where('hostname', $normalizedHostname)->exists()) {
            throw ValidationException::withMessages([
                'domain' => 'This domain is already connected to your store.',
            ]);
        }

        $existingDomain = StoreDomain::query()
            ->where('hostname', $normalizedHostname)
            ->first();

        if ($existingDomain instanceof StoreDomain && $this->releaseStaleExternalDomainClaim($existingDomain)) {
            $existingDomain = null;
        }

        if ($existingDomain instanceof StoreDomain) {
            throw ValidationException::withMessages([
                'domain' => 'This domain is already connected to another store.',
            ]);
        }

        /** @var StoreDomain $domain */
        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $normalizedHostname,
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        VerifyExternalDomainReadinessJob::dispatch($domain->id)->afterCommit();

        return $domain;
    }

    public function verify(StoreDomain $domain): StoreDomain
    {
        if ($domain->type === StoreDomain::TYPE_IDENTITY || $domain->managed_domain_id !== null) {
            return $domain;
        }

        return $this->externalDomainReadinessService->verify($domain);
    }

    private function normalizeHostname(string $hostname): string
    {
        return Str::of($hostname)
            ->trim()
            ->lower()
            ->replaceMatches('#^https?://#', '')
            ->replaceMatches('#/.*$#', '')
            ->trim('.')
            ->value();
    }

    private function releaseStaleExternalDomainClaim(StoreDomain $domain): bool
    {
        if ($domain->managed_domain_id !== null || $domain->type !== StoreDomain::TYPE_CUSTOM) {
            return false;
        }

        if ($domain->is_primary || ! in_array($domain->status, [StoreDomain::STATUS_PENDING_DNS, StoreDomain::STATUS_FAILED], true)) {
            return false;
        }

        $cutoff = now()->subMinutes(max(1, (int) config('services.domain_claims.pending_ttl_minutes', 120)));

        if ($domain->created_at === null || $domain->created_at->gt($cutoff)) {
            return false;
        }

        $domain->delete();

        return true;
    }
}
