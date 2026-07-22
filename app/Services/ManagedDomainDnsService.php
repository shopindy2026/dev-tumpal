<?php

namespace App\Services;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainEvent;
use App\Models\User;
use DomainException;
use Illuminate\Support\Arr;

class ManagedDomainDnsService
{
    public function __construct(
        private readonly ResellerCampApiClient $apiClient,
        private readonly RegistrarGateway $gateway,
        private readonly ManagedDomainStorefrontDnsDefaultsService $defaultsService,
        private readonly ManagedDomainDnsMutationGuardService $mutationGuardService,
        private readonly RegistrableDomainService $registrableDomainService,
        private readonly DomainOperationsService $domainOperationsService,
        private readonly EnqueueDomainNotificationOutboxService $enqueueDomainNotificationOutboxService,
    ) {}

    /**
     * @return array{
     *   available:bool,
     *   unavailable_reason:?string,
     *   records:list<array<string, mixed>>,
     *   storefront_defaults:list<array<string, mixed>>
     * }
     */
    public function editorContext(ManagedDomain $managedDomain): array
    {
        if ($managedDomain->registrar_provider !== 'resellercamp') {
            return [
                'available' => false,
                'unavailable_reason' => 'DNS editing is only available for ResellerCamp-managed domains.',
                'records' => [],
                'storefront_defaults' => [],
            ];
        }

        if (! $this->apiClient->isConfigured()) {
            return [
                'available' => false,
                'unavailable_reason' => 'ResellerCamp credentials are not configured yet.',
                'records' => [],
                'storefront_defaults' => $this->defaultsService->defaultsStatus($managedDomain, []),
            ];
        }

        try {
            $normalizedRecords = $this->normalizedRecords($managedDomain);
        } catch (\Throwable $throwable) {
            report($throwable);

            return [
                'available' => false,
                'unavailable_reason' => 'DNS records could not be loaded from ResellerCamp right now. Try again later or contact support.',
                'records' => [],
                'storefront_defaults' => $this->defaultsService->defaultsStatus($managedDomain, []),
            ];
        }

        return [
            'available' => true,
            'unavailable_reason' => null,
            'records' => $this->defaultsService->decorateRecords($managedDomain, $normalizedRecords),
            'storefront_defaults' => $this->defaultsService->defaultsStatus($managedDomain, $normalizedRecords),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function saveRecord(ManagedDomain $managedDomain, array $input, User $actor, bool $acknowledgeStorefrontRisk = false): void
    {
        $this->ensureEditorAvailable($managedDomain);

        $record = $this->mutationGuardService->validate($input);
        $fqdn = $this->normalizeFqdn($managedDomain, $record['name']);
        $recordWithFqdn = [
            ...$record,
            'fqdn' => $fqdn,
        ];

        if (
            $this->mutationGuardService->requiresStorefrontAcknowledgement($managedDomain, $record)
            && ! $acknowledgeStorefrontRisk
        ) {
            throw new DomainException('Storefront-critical DNS changes require explicit acknowledgement.');
        }

        $values = $this->mutationGuardService->providerValues($record);

        if ($record['line'] !== null) {
            $this->gateway->updateDnsRecord(
                managedDomain: $managedDomain,
                line: $record['line'],
                name: $fqdn,
                type: $record['type'],
                values: $values,
            );

            $this->recordEvent($managedDomain, 'dns_record_updated', $actor, [
                'line' => $record['line'],
                'host' => $record['name'],
                'type' => $record['type'],
                'value' => $this->mutationGuardService->displayValue($record),
            ]);
        } else {
            $this->gateway->createDnsRecord(
                managedDomain: $managedDomain,
                name: $fqdn,
                type: $record['type'],
                values: $values,
            );

            $this->recordEvent($managedDomain, 'dns_record_created', $actor, [
                'host' => $record['name'],
                'type' => $record['type'],
                'value' => $this->mutationGuardService->displayValue($record),
            ]);
        }

        if ($this->defaultsService->isStorefrontCritical($managedDomain, $recordWithFqdn)) {
            $this->queueReadinessRecheck($managedDomain, $actor, 'storefront_dns_mutation');
        }

        if ($this->shouldEnqueueStorefrontDriftNotification($managedDomain, $recordWithFqdn)) {
            $this->enqueueDomainNotificationOutboxService->dnsDriftDetected(
                $managedDomain,
                $this->storefrontDriftSummary($recordWithFqdn),
            );
        }
    }

    public function deleteRecord(
        ManagedDomain $managedDomain,
        int $line,
        User $actor,
        bool $acknowledgeStorefrontRisk = false,
    ): void {
        $this->ensureEditorAvailable($managedDomain);

        $record = $this->findRecordByLine($managedDomain, $line);

        if ($record === null) {
            throw new DomainException('That DNS record could not be found.');
        }

        if (
            $this->defaultsService->isStorefrontCritical($managedDomain, $record)
            && ! $acknowledgeStorefrontRisk
        ) {
            throw new DomainException('Storefront-critical DNS deletions require explicit acknowledgement.');
        }

        $this->gateway->deleteDnsRecord($managedDomain, $line);

        $this->recordEvent($managedDomain, 'dns_record_deleted', $actor, [
            'line' => $line,
            'host' => $record['host'],
            'type' => $record['type'],
            'value' => $record['value'],
        ]);

        if ($this->defaultsService->isStorefrontCritical($managedDomain, $record)) {
            $this->queueReadinessRecheck($managedDomain, $actor, 'storefront_dns_delete');
            $this->enqueueDomainNotificationOutboxService->dnsDriftDetected(
                $managedDomain,
                $this->storefrontDeletionSummary($record),
            );
        }
    }

    public function resetStorefrontDefaults(ManagedDomain $managedDomain, User $actor): void
    {
        $this->ensureEditorAvailable($managedDomain);

        $expectedDefaults = $this->defaultsService->expectedRecords($managedDomain);

        $groupedDefaults = [];

        foreach ($expectedDefaults as $expectedRecord) {
            $groupedDefaults[$expectedRecord['fqdn'].'|'.$expectedRecord['type']][] = $expectedRecord['value'];
        }

        foreach ($groupedDefaults as $key => $values) {
            [$fqdn, $type] = explode('|', $key, 2);

            $this->gateway->upsertDnsRecord(
                managedDomain: $managedDomain,
                name: $fqdn,
                type: $type,
                values: $values,
            );
        }

        $this->recordEvent($managedDomain, 'dns_storefront_defaults_reset', $actor, [
            'targeted_record_count' => count($expectedDefaults),
        ]);

        $this->queueReadinessRecheck($managedDomain, $actor, 'storefront_dns_reset');
    }

    /**
     * @return array{line:?int,name:string,type:string,value:string,priority:?int,weight:?int,port:?int,target:?string}|null
     */
    public function recordForForm(ManagedDomain $managedDomain, int $line): ?array
    {
        $this->ensureEditorAvailable($managedDomain);

        $record = $this->findRecordByLine($managedDomain, $line);

        if ($record === null) {
            return null;
        }

        return [
            'line' => (int) ($record['line'] ?? 0),
            'name' => (string) $record['host'],
            'type' => (string) $record['type'],
            'value' => (string) ($record['raw_value'] ?? ''),
            'priority' => isset($record['priority']) ? (int) $record['priority'] : null,
            'weight' => isset($record['weight']) ? (int) $record['weight'] : null,
            'port' => isset($record['port']) ? (int) $record['port'] : null,
            'target' => isset($record['target']) ? (string) $record['target'] : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizedRecords(ManagedDomain $managedDomain): array
    {
        return array_values(array_map(function (array $record): array {
            $fqdn = trim(strtolower((string) Arr::get($record, 'name', '')), '.');
            $type = strtoupper(trim((string) Arr::get($record, 'type', '')));
            $host = $this->registrableDomainService->hostRelativeToRegistrableRoot($fqdn) ?? $fqdn;
            $line = Arr::has($record, 'Line') ? (int) $record['Line'] : (Arr::has($record, 'line') ? (int) $record['line'] : null);
            $priority = Arr::has($record, 'preference') ? (int) $record['preference'] : (Arr::has($record, 'priority') ? (int) $record['priority'] : null);
            $weight = Arr::has($record, 'weight') ? (int) $record['weight'] : null;
            $port = Arr::has($record, 'port') ? (int) $record['port'] : null;
            $target = Arr::get($record, 'target');
            $rawValue = $this->extractRawValue($type, $record);

            return [
                'line' => $line,
                'fqdn' => $fqdn,
                'host' => $host,
                'type' => $type,
                'value' => $this->displayValueFromProvider($type, $rawValue, $priority, $weight, $port, $target),
                'raw_value' => $rawValue,
                'priority' => $priority,
                'weight' => $weight,
                'port' => $port,
                'target' => is_string($target) ? trim(strtolower($target), '.') : null,
            ];
        }, $this->gateway->listDnsRecords($managedDomain)));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findRecordByLine(ManagedDomain $managedDomain, int $line): ?array
    {
        foreach ($this->normalizedRecords($managedDomain) as $record) {
            if ((int) ($record['line'] ?? 0) === $line) {
                return $record;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function extractRawValue(string $type, array $record): string
    {
        return trim((string) match ($type) {
            'A', 'AAAA' => Arr::get($record, 'address', Arr::get($record, 'ip_address', '')),
            'CNAME' => Arr::get($record, 'cname', Arr::get($record, 'target', '')),
            'MX' => Arr::get($record, 'exchange', ''),
            'TXT' => Arr::get($record, 'txtdata', Arr::get($record, 'text', Arr::get($record, 'data', ''))),
            'SRV' => Arr::get($record, 'target', ''),
            default => '',
        });
    }

    private function displayValueFromProvider(
        string $type,
        string $rawValue,
        ?int $priority,
        ?int $weight,
        ?int $port,
        mixed $target,
    ): string {
        return match ($type) {
            'MX' => trim(($priority !== null ? $priority.' ' : '').$rawValue),
            'SRV' => trim(implode(' ', array_filter([
                $priority,
                $weight,
                $port,
                is_string($target) ? trim(strtolower($target), '.') : $rawValue,
            ], static fn (mixed $value): bool => $value !== null && $value !== ''))),
            default => $rawValue,
        };
    }

    private function normalizeFqdn(ManagedDomain $managedDomain, string $host): string
    {
        return $host === '@'
            ? $managedDomain->domain_name
            : $host.'.'.$managedDomain->domain_name;
    }

    private function ensureEditorAvailable(ManagedDomain $managedDomain): void
    {
        if ($managedDomain->registrar_provider !== 'resellercamp') {
            throw new DomainException('DNS editing is only available for ResellerCamp-managed domains.');
        }

        if (! $this->apiClient->isConfigured()) {
            throw new DomainException('ResellerCamp credentials are not configured yet.');
        }

        if ($this->registrableDomainService->splitRegistrableRootDomain($managedDomain->domain_name) === null) {
            throw new DomainException('This managed domain is not eligible for DNS editing.');
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordEvent(ManagedDomain $managedDomain, string $eventType, User $actor, array $payload): void
    {
        ManagedDomainEvent::query()->create([
            'managed_domain_id' => $managedDomain->id,
            'event_type' => $eventType,
            'event_source' => 'merchant',
            'status_before' => $managedDomain->lifecycle_status,
            'status_after' => $managedDomain->lifecycle_status,
            'payload' => [
                ...$this->sanitizeAuditPayload($payload),
                'actor_user_id' => $actor->id,
            ],
            'occurred_at' => now(),
        ]);
    }

    private function queueReadinessRecheck(ManagedDomain $managedDomain, User $actor, string $reason): void
    {
        if ($this->domainOperationsService->dispatchManagedReadinessCheck($managedDomain)) {
            $this->recordEvent($managedDomain, 'dns_recheck_requested', $actor, [
                'reason' => $reason,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function sanitizeAuditPayload(array $payload): array
    {
        $type = strtoupper((string) ($payload['type'] ?? ''));

        if ($type !== 'TXT') {
            return $payload;
        }

        $value = (string) ($payload['value'] ?? '');

        return [
            ...$payload,
            'value' => '[redacted]',
            'value_fingerprint' => $value !== '' ? substr(hash('sha256', $value), 0, 12) : null,
        ];
    }

    /**
     * @param  array{fqdn:string,type:string,value:string}  $record
     */
    private function shouldEnqueueStorefrontDriftNotification(ManagedDomain $managedDomain, array $record): bool
    {
        if (! $this->defaultsService->isStorefrontCritical($managedDomain, $record)) {
            return false;
        }

        foreach ($this->defaultsService->expectedRecords($managedDomain) as $expectedRecord) {
            if (
                strtolower(trim((string) $expectedRecord['fqdn'], '.')) === strtolower(trim($record['fqdn'], '.'))
                && strtoupper((string) $expectedRecord['type']) === strtoupper($record['type'])
                && strtolower(trim((string) $expectedRecord['value'])) === strtolower(trim($record['value']))
            ) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array{fqdn:string,type:string,value:string}  $record
     */
    private function storefrontDriftSummary(array $record): string
    {
        return sprintf(
            '%s record at %s now points to %s.',
            strtoupper($record['type']),
            $record['fqdn'],
            $record['value'],
        );
    }

    /**
     * @param  array{fqdn:string,type:string,value:string}  $record
     */
    private function storefrontDeletionSummary(array $record): string
    {
        return sprintf(
            '%s record at %s was deleted.',
            strtoupper($record['type']),
            $record['fqdn'],
        );
    }
}
