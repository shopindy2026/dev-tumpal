<?php

namespace App\Services;

use App\Models\ManagedDomain;
use Illuminate\Support\Collection;

class ManagedDomainStorefrontDnsDefaultsService
{
    public function __construct(
        private readonly ManagedDomainInfrastructureSettingsService $infrastructureSettingsService,
        private readonly RegistrableDomainService $registrableDomainService,
    ) {}

    /**
     * @return list<array{host:string,fqdn:string,type:string,value:string,note:string}>
     */
    public function expectedRecords(ManagedDomain $managedDomain): array
    {
        $expectedRecords = [];

        foreach ($this->infrastructureSettingsService->apexIpv4Targets() as $ipAddress) {
            $expectedRecords[] = [
                'host' => '@',
                'fqdn' => $managedDomain->domain_name,
                'type' => 'A',
                'value' => $ipAddress,
                'note' => 'Shopindy apex storefront target.',
            ];
        }

        foreach ($this->infrastructureSettingsService->apexIpv6Targets() as $ipAddress) {
            $expectedRecords[] = [
                'host' => '@',
                'fqdn' => $managedDomain->domain_name,
                'type' => 'AAAA',
                'value' => $ipAddress,
                'note' => 'Shopindy apex storefront target.',
            ];
        }

        $storefrontHostname = $this->infrastructureSettingsService->storefrontHostname();

        if ($storefrontHostname !== '') {
            $expectedRecords[] = [
                'host' => 'www',
                'fqdn' => 'www.'.$managedDomain->domain_name,
                'type' => 'CNAME',
                'value' => $storefrontHostname,
                'note' => 'Shopindy www storefront target.',
            ];
        }

        return $expectedRecords;
    }

    /**
     * @param  list<array<string, mixed>>  $records
     * @return list<array<string, mixed>>
     */
    public function decorateRecords(ManagedDomain $managedDomain, array $records): array
    {
        $expectedIndex = $this->expectedIndex($managedDomain);

        return array_map(function (array $record) use ($expectedIndex): array {
            $recordKey = $this->recordKey(
                (string) ($record['fqdn'] ?? ''),
                (string) ($record['type'] ?? ''),
                (string) ($record['raw_value'] ?? '')
            );
            $criticalKey = $this->criticalKey(
                (string) ($record['fqdn'] ?? ''),
                (string) ($record['type'] ?? '')
            );
            $matchesDefault = isset($expectedIndex[$recordKey]);
            $isCritical = $criticalKey !== null && $expectedIndex->has($criticalKey);

            return [
                ...$record,
                'is_storefront_default' => $matchesDefault,
                'is_storefront_critical' => $isCritical,
                'is_drifted_from_default' => $isCritical && ! $matchesDefault,
                'source_label' => $matchesDefault ? 'Shopindy storefront default' : 'Custom record',
            ];
        }, $records);
    }

    /**
     * @param  list<array<string, mixed>>  $records
     * @return list<array{host:string,fqdn:string,type:string,value:string,note:string,is_satisfied:bool,is_drifted:bool}>
     */
    public function defaultsStatus(ManagedDomain $managedDomain, array $records): array
    {
        $recordsByExactKey = collect($records)
            ->mapWithKeys(fn (array $record): array => [
                $this->recordKey(
                    (string) ($record['fqdn'] ?? ''),
                    (string) ($record['type'] ?? ''),
                    (string) ($record['raw_value'] ?? '')
                ) => true,
            ]);

        $recordsByCriticalKey = collect($records)
            ->mapWithKeys(function (array $record): array {
                $criticalKey = $this->criticalKey(
                    (string) ($record['fqdn'] ?? ''),
                    (string) ($record['type'] ?? '')
                );

                if ($criticalKey === null) {
                    return [];
                }

                return [$criticalKey => true];
            });

        return array_map(function (array $expectedRecord) use ($recordsByCriticalKey, $recordsByExactKey): array {
            $criticalKey = $this->criticalKey($expectedRecord['fqdn'], $expectedRecord['type']);
            $exactKey = $this->recordKey($expectedRecord['fqdn'], $expectedRecord['type'], $expectedRecord['value']);

            return [
                ...$expectedRecord,
                'is_satisfied' => $recordsByExactKey->has($exactKey),
                'is_drifted' => $criticalKey !== null
                    && $recordsByCriticalKey->has($criticalKey)
                    && ! $recordsByExactKey->has($exactKey),
            ];
        }, $this->expectedRecords($managedDomain));
    }

    /**
     * @param  array<string, mixed>  $record
     */
    public function isStorefrontCritical(ManagedDomain $managedDomain, array $record): bool
    {
        $fqdn = trim(strtolower((string) ($record['fqdn'] ?? '')), '.');
        $type = strtoupper(trim((string) ($record['type'] ?? '')));

        if ($fqdn === '' || $type === '') {
            return false;
        }

        if ($fqdn === strtolower($managedDomain->domain_name) && in_array($type, ['A', 'AAAA'], true)) {
            return true;
        }

        return $fqdn === strtolower('www.'.$managedDomain->domain_name) && $type === 'CNAME';
    }

    /**
     * @return Collection<string, array{host:string,fqdn:string,type:string,value:string,note:string}>
     */
    private function expectedIndex(ManagedDomain $managedDomain): Collection
    {
        return collect($this->expectedRecords($managedDomain))
            ->mapWithKeys(function (array $record): array {
                $recordKey = $this->recordKey($record['fqdn'], $record['type'], $record['value']);
                $criticalKey = $this->criticalKey($record['fqdn'], $record['type']);

                return array_filter([
                    $recordKey => $record,
                    $criticalKey => $record,
                ]);
            });
    }

    private function recordKey(string $fqdn, string $type, string $value): string
    {
        return strtolower(trim($fqdn, '.')).'|'.strtoupper($type).'|'.strtolower(trim($value));
    }

    private function criticalKey(string $fqdn, string $type): ?string
    {
        $normalizedFqdn = trim(strtolower($fqdn), '.');
        $normalizedType = strtoupper(trim($type));

        if ($normalizedFqdn === '' || $normalizedType === '') {
            return null;
        }

        if (! in_array($normalizedType, ['A', 'AAAA', 'CNAME'], true)) {
            return null;
        }

        return $normalizedFqdn.'|'.$normalizedType;
    }
}
