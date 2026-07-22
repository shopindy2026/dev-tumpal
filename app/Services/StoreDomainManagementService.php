<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreDomain;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreDomainManagementService
{
    public function __construct(
        private readonly ManagedDomainInfrastructureSettingsService $managedDomainInfrastructureSettingsService,
        private readonly ExternalDomainConnectionService $externalDomainConnectionService,
        private readonly RegistrableDomainService $registrableDomainService,
    ) {}

    public function addCustomDomain(Store $store, string $domainInput): StoreDomain
    {
        try {
            return $this->externalDomainConnectionService->add($store, $domainInput);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'domain' => $exception->errors()['domain'][0] ?? 'Enter a valid root domain such as yourbrand.com.',
            ]);
        }
    }

    public function retryVerification(StoreDomain $domain): StoreDomain
    {
        return $this->externalDomainConnectionService->verify($domain);
    }

    public function setPrimary(Store $store, StoreDomain $domain): void
    {
        if ((int) $domain->store_id !== (int) $store->id) {
            abort(404);
        }

        if ($domain->status !== StoreDomain::STATUS_ACTIVE) {
            throw ValidationException::withMessages([
                'domain' => 'Only active domains can become the primary storefront domain.',
            ]);
        }

        DB::transaction(function () use ($store, $domain): void {
            StoreDomain::query()->where('store_id', $store->id)->update(['is_primary' => false]);

            $domain->forceFill([
                'is_primary' => true,
            ])->save();
        });
    }

    public function remove(Store $store, StoreDomain $domain): void
    {
        if ((int) $domain->store_id !== (int) $store->id) {
            abort(404);
        }

        if ($domain->type === StoreDomain::TYPE_IDENTITY) {
            throw ValidationException::withMessages([
                'domain' => 'Your identity domain is permanent and cannot be removed.',
            ]);
        }

        DB::transaction(function () use ($store, $domain): void {
            $wasPrimary = $domain->is_primary;
            $domain->delete();

            if (! $wasPrimary) {
                return;
            }

            $identityDomain = StoreDomain::query()
                ->where('store_id', $store->id)
                ->where('type', StoreDomain::TYPE_IDENTITY)
                ->first();

            if ($identityDomain !== null) {
                $identityDomain->forceFill(['is_primary' => true])->save();
            }
        });
    }

    /**
     * @return array{title: string, description: string, records: array<int, array{type: string, host: string, value: string, ttl: string, note: string}>}
     */
    public function dnsInstructions(StoreDomain $domain): array
    {
        if ($this->managedDomainInfrastructureSettingsService->requiresRepair()) {
            return $this->supportInstructions();
        }

        $storefrontHostname = $this->managedDomainInfrastructureSettingsService->storefrontHostname();

        if ($storefrontHostname === '') {
            return $this->supportInstructions();
        }

        if (! $domain->is_apex) {
            $legacyHost = $this->registrableDomainService->hostRelativeToRegistrableRoot($domain->hostname);

            if ($legacyHost === null || $legacyHost === '@') {
                return $this->supportInstructions();
            }

            return [
                'title' => 'Legacy DNS setup',
                'description' => 'Update the existing host record exactly as shown, then retry verification.',
                'records' => [[
                    'type' => 'CNAME',
                    'host' => $legacyHost,
                    'value' => $storefrontHostname,
                    'ttl' => 'Auto',
                    'note' => 'Legacy non-apex domains should point this host to the shared Shopindy storefront hostname.',
                ]],
            ];
        }

        $records = [];

        foreach ($this->managedDomainInfrastructureSettingsService->apexIpv4Targets() as $ipAddress) {
            $records[] = [
                'type' => 'A',
                'host' => '@',
                'value' => $ipAddress,
                'ttl' => 'Auto',
                'note' => 'Point the apex/root domain to this Shopindy storefront IPv4 target.',
            ];
        }

        foreach ($this->managedDomainInfrastructureSettingsService->apexIpv6Targets() as $ipAddress) {
            $records[] = [
                'type' => 'AAAA',
                'host' => '@',
                'value' => $ipAddress,
                'ttl' => 'Auto',
                'note' => 'Optional IPv6 target for the apex/root domain if your DNS provider supports it.',
            ];
        }

        if ($records === []) {
            return $this->supportInstructions();
        }

        $records[] = [
            'type' => 'CNAME',
            'host' => 'www',
            'value' => $storefrontHostname,
            'ttl' => 'Auto',
            'note' => 'Point the www host to the shared Shopindy storefront hostname.',
        ];

        return [
            'title' => 'Required DNS setup',
            'description' => 'Set the apex and www records exactly as shown, then retry verification.',
            'records' => $records,
        ];
    }

    /**
     * @return array{title: string, description: string, records: array<int, array{type: string, host: string, value: string, ttl: string, note: string}>}
     */
    private function supportInstructions(): array
    {
        $supportContact = $this->supportContact();

        return [
            'title' => 'DNS setup unavailable',
            'description' => 'DNS targets are temporarily unavailable. Contact support before updating your DNS records.',
            'records' => [[
                'type' => 'Support',
                'host' => '-',
                'value' => $supportContact,
                'ttl' => '-',
                'note' => 'Shopindy domain infrastructure targets are missing or invalid. Contact support so we can confirm the correct DNS records for your store.',
            ]],
        ];
    }

    private function supportContact(): string
    {
        $configuredAddress = config('mail.from.address');

        if (! is_string($configuredAddress) || $configuredAddress === '' || $configuredAddress === 'hello@example.com') {
            return 'merchant-support@shopindy.test';
        }

        return $configuredAddress;
    }
}
