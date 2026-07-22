<?php

namespace App\Services;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use RuntimeException;

class ManagedDomainDnsProvisioningService
{
    private const ACTIVATABLE_LIFECYCLE_STATUSES = [
        'active',
        'expiring_soon',
        'grace_period',
        'redemption_period',
    ];

    public function __construct(
        private readonly RegistrarGateway $gateway,
        private readonly ManagedDomainInfrastructureSettingsService $infrastructureSettingsService,
    ) {}

    public function provision(ManagedDomain $managedDomain): ?ManagedDomain
    {
        /** @var ManagedDomain $freshManagedDomain */
        $freshManagedDomain = ManagedDomain::query()
            ->whereKey($managedDomain->id)
            ->firstOrFail();

        if (! $this->shouldProvision($freshManagedDomain)) {
            return null;
        }

        $storefrontHostname = $this->infrastructureSettingsService->storefrontHostname();
        $apexIpv4Targets = $this->infrastructureSettingsService->apexIpv4Targets();
        $apexIpv6Targets = $this->infrastructureSettingsService->apexIpv6Targets();

        if ($storefrontHostname === '') {
            throw new RuntimeException('Managed domain DNS provisioning requires a storefront hostname.');
        }

        if ($apexIpv4Targets === [] && $apexIpv6Targets === []) {
            throw new RuntimeException('Managed domain DNS provisioning requires at least one apex IP target.');
        }

        if ($apexIpv4Targets !== []) {
            $this->gateway->upsertDnsRecord(
                managedDomain: $freshManagedDomain,
                name: $freshManagedDomain->domain_name,
                type: 'A',
                values: $apexIpv4Targets,
            );
        }

        if ($apexIpv6Targets !== []) {
            $this->gateway->upsertDnsRecord(
                managedDomain: $freshManagedDomain,
                name: $freshManagedDomain->domain_name,
                type: 'AAAA',
                values: $apexIpv6Targets,
            );
        }

        $this->gateway->upsertDnsRecord(
            managedDomain: $freshManagedDomain,
            name: 'www.'.$freshManagedDomain->domain_name,
            type: 'CNAME',
            values: [$storefrontHostname],
        );

        return $freshManagedDomain->fresh();
    }

    private function shouldProvision(ManagedDomain $managedDomain): bool
    {
        if (! filled($managedDomain->registrar_domain_id)) {
            return false;
        }

        if ($managedDomain->activated_at !== null || $managedDomain->is_storefront_ready) {
            return false;
        }

        if (! in_array($managedDomain->lifecycle_status, self::ACTIVATABLE_LIFECYCLE_STATUSES, true)) {
            return false;
        }

        return ! in_array($managedDomain->expiry_status, ['expired', 'transferred_out'], true);
    }
}
