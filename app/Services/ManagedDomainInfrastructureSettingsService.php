<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManagedDomainInfrastructureSettingsService
{
    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
        private readonly PlatformAuditService $platformAuditService,
    ) {}

    /**
     * @return array{storefront_hostname:string,apex_ipv4_targets_json:string,apex_ipv6_targets_json:string,default_primary_host:string}
     */
    public function editableSettings(): array
    {
        return $this->loadSnapshot()['values'];
    }

    public function stateHash(): string
    {
        return $this->loadSnapshot()['state_hash'];
    }

    /**
     * @return array{values:array{storefront_hostname:string,apex_ipv4_targets_json:string,apex_ipv6_targets_json:string,default_primary_host:string},state_hash:string}
     */
    public function loadSnapshot(): array
    {
        return $this->snapshotFromRows($this->settingRows());
    }

    /**
     * @param  array{storefront_hostname:string,apex_ipv4_targets_json:string,apex_ipv6_targets_json:string,default_primary_host:string}  $settings
     */
    private function stateHashFromSettings(array $settings): string
    {
        return hash('sha256', (string) json_encode($settings, JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param  array{storefront_hostname:mixed,apex_ipv4_targets_json:mixed,apex_ipv6_targets_json:mixed,default_primary_host:mixed}  $payload
     * @return array{changed:bool,values:array{storefront_hostname:string,apex_ipv4_targets_json:string,apex_ipv6_targets_json:string,default_primary_host:string},changes:list<array{key:string,label:string,old:mixed,new:mixed}>}
     */
    public function updateSettings(array $payload, User $actor): array
    {
        $validator = Validator::make($payload, [
            'storefront_hostname' => ['required', 'string', 'max:253', 'regex:/^(?=.{1,253}$)(?:(?!-)[A-Za-z0-9-]{1,63}(?<!-)\.)+[A-Za-z0-9-]{2,63}$/'],
            'apex_ipv4_targets_json' => ['required', 'string'],
            'apex_ipv6_targets_json' => ['required', 'string'],
            'default_primary_host' => ['required', 'in:apex'],
            'state_hash' => ['required', 'string'],
        ], [
            'storefront_hostname.regex' => 'Enter a valid hostname such as stores.shopindy.com.',
            'default_primary_host.in' => 'Primary host is locked to apex.',
            'state_hash.required' => 'Reload the page before saving.',
        ]);

        $messages = $validator->errors()->toArray();
        $ipv4Targets = [];
        $ipv6Targets = [];

        if (is_string($payload['apex_ipv4_targets_json'] ?? null)) {
            try {
                $ipv4Targets = $this->decodeTargets((string) $payload['apex_ipv4_targets_json'], 'apex_ipv4_targets_json', 'ipv4');
            } catch (ValidationException $exception) {
                $this->mergeValidationMessages($messages, $exception->errors());
            }
        }

        if (is_string($payload['apex_ipv6_targets_json'] ?? null)) {
            try {
                $ipv6Targets = $this->decodeTargets((string) $payload['apex_ipv6_targets_json'], 'apex_ipv6_targets_json', 'ipv6');
            } catch (ValidationException $exception) {
                $this->mergeValidationMessages($messages, $exception->errors());
            }
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }

        /** @var array{storefront_hostname:string,apex_ipv4_targets_json:string,apex_ipv6_targets_json:string,default_primary_host:string} $validated */
        $validated = $validator->validated();

        $this->ensureBootstrapLockRowExists();

        return DB::transaction(function () use ($actor, $validated, $ipv4Targets, $ipv6Targets): array {
            $lockedRows = $this->settingRows(true);
            $current = $this->editableSettingsFromRows($lockedRows);

            if (! hash_equals($this->stateHashFromSettings($current), (string) $validated['state_hash'])) {
                throw ValidationException::withMessages([
                    'state_hash' => 'This page was updated by another admin. Reload and try again.',
                ]);
            }

            $normalized = [
                'storefront_hostname' => strtolower(trim($validated['storefront_hostname'])),
                'apex_ipv4_targets_json' => $this->encodeTargets($ipv4Targets),
                'apex_ipv6_targets_json' => $this->encodeTargets($ipv6Targets),
                'default_primary_host' => 'apex',
            ];

            $changes = $this->changeSummary($current, $normalized);
            $needsRepair = $this->requiresRepairFromRows($lockedRows);

            if ($changes === [] && ! $needsRepair) {
                return [
                    'changed' => false,
                    'values' => $current,
                    'changes' => [],
                ];
            }

            $this->systemSettingsService->set('domain_infra.storefront_hostname', $normalized['storefront_hostname'], $actor, 'domain_infra', 'string');
            $this->systemSettingsService->set('domain_infra.apex_ipv4_targets', $ipv4Targets, $actor, 'domain_infra', 'json');
            $this->systemSettingsService->set('domain_infra.apex_ipv6_targets', $ipv6Targets, $actor, 'domain_infra', 'json');
            $this->systemSettingsService->set('domain_infra.default_primary_host', 'apex', $actor, 'domain_infra', 'string');

            $this->platformAuditService->logCmsMutation(
                $actor,
                'platform.domain_infrastructure.updated',
                'SystemSetting',
                'domain_infra',
                [
                    'after' => [
                        'storefront_hostname' => $normalized['storefront_hostname'],
                        'apex_ipv4_targets' => $ipv4Targets,
                        'apex_ipv6_targets' => $ipv6Targets,
                        'default_primary_host' => 'apex',
                    ],
                ],
            );

            return [
                'changed' => true,
                'values' => $this->editableSettings(),
                'changes' => $changes,
            ];
        });
    }

    public function storefrontHostname(): string
    {
        $state = $this->hostnameState();

        return $state['trusted'] ? $state['value'] : '';
    }

    public function storedStorefrontHostname(): ?string
    {
        $state = $this->hostnameState();

        return $state['value'] !== '' ? $state['value'] : null;
    }

    /**
     * @return list<string>
     */
    public function apexIpv4Targets(): array
    {
        return $this->apexTargetsState('domain_infra.apex_ipv4_targets', 'ipv4')['value'];
    }

    /**
     * @return list<string>
     */
    public function apexIpv6Targets(): array
    {
        return $this->apexTargetsState('domain_infra.apex_ipv6_targets', 'ipv6')['value'];
    }

    public function defaultPrimaryHost(): string
    {
        return $this->normalizedPrimaryHost($this->storedDefaultPrimaryHost());
    }

    public function storedDefaultPrimaryHost(): ?string
    {
        $state = $this->defaultPrimaryHostState();

        if ($state['value'] === '') {
            return null;
        }

        return $state['value'];
    }

    private function rawSettingRow(string $key): ?SystemSetting
    {
        return $this->settingRows()->get($key);
    }

    private function ensureBootstrapLockRowExists(): void
    {
        SystemSetting::query()->insertOrIgnore([[
            'key' => $this->bootstrapLockKey(),
            'group' => 'domain_infra',
            'value_type' => 'string',
            'value' => 'locked',
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]]);
    }

    private function bootstrapLockKey(): string
    {
        return 'domain_infra.__lock';
    }

    /**
     * @param  list<string>  $targets
     */
    private function encodeTargets(array $targets): string
    {
        return (string) json_encode($targets, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    }

    private function normalizedPrimaryHost(?string $value): string
    {
        return in_array($value, ['apex'], true) ? $value : 'apex';
    }

    /**
     * @param  array<string, array<int, string>>  $messages
     * @param  array<string, array<int, string>>  $additionalMessages
     */
    private function mergeValidationMessages(array &$messages, array $additionalMessages): void
    {
        foreach ($additionalMessages as $field => $fieldMessages) {
            foreach ($fieldMessages as $message) {
                $messages[$field] ??= [];
                $messages[$field][] = $message;
            }
        }
    }

    /**
     * @return list<string>
     */
    private function decodeTargets(string $json, string $field, string $ipVersion): array
    {
        try {
            /** @var mixed $decoded */
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages([
                $field => 'Enter a valid JSON array.',
            ]);
        }

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            throw ValidationException::withMessages([
                $field => 'Enter a valid JSON array.',
            ]);
        }

        $normalized = [];

        foreach ($decoded as $item) {
            if (! is_scalar($item)) {
                throw ValidationException::withMessages([
                    $field => 'Each target must be a valid IP address.',
                ]);
            }

            $normalized[] = strtolower(trim((string) $item));
        }

        $validator = Validator::make([
            'targets' => $normalized,
        ], [
            'targets' => ['array'],
            'targets.*' => [$ipVersion],
        ], [
            'targets.*.ipv4' => 'Each target must be a valid IPv4 address.',
            'targets.*.ipv6' => 'Each target must be a valid IPv6 address.',
        ]);

        if ($validator->fails()) {
            throw ValidationException::withMessages([
                $field => $ipVersion === 'ipv4'
                    ? 'Each IPv4 target must be a valid IPv4 address.'
                    : 'Each IPv6 target must be a valid IPv6 address.',
            ]);
        }

        return array_values($normalized);
    }

    /**
     * @return array{value:string,trusted:bool}
     */
    private function hostnameState(): array
    {
        $row = $this->rawSettingRow('domain_infra.storefront_hostname');

        if (! $row instanceof SystemSetting || ! is_string($row->value)) {
            return ['value' => '', 'trusted' => false];
        }

        $normalized = strtolower(trim($row->value));

        if ($normalized === '') {
            return ['value' => '', 'trusted' => false];
        }

        if (! preg_match('/^(?=.{1,253}$)(?:(?!-)[A-Za-z0-9-]{1,63}(?<!-)\.)+[A-Za-z0-9-]{2,63}$/', $normalized)) {
            return ['value' => $normalized, 'trusted' => false];
        }

        return ['value' => $normalized, 'trusted' => true];
    }

    /**
     * @return array{value:list<string>,trusted:bool}
     */
    private function apexTargetsState(string $key, string $ipVersion): array
    {
        $row = $this->rawSettingRow($key);

        if (! $row instanceof SystemSetting || ! is_string($row->value)) {
            return ['value' => [], 'trusted' => false];
        }

        try {
            /** @var mixed $decoded */
            $decoded = json_decode($row->value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['value' => [], 'trusted' => false];
        }

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            return ['value' => [], 'trusted' => false];
        }

        $normalized = [];
        $trusted = true;

        foreach ($decoded as $item) {
            if (! is_scalar($item)) {
                $trusted = false;

                continue;
            }

            $normalizedTarget = strtolower(trim((string) $item));

            if ($normalizedTarget === '') {
                $trusted = false;

                continue;
            }

            $isValid = $ipVersion === 'ipv4'
                ? filter_var($normalizedTarget, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
                : filter_var($normalizedTarget, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;

            if (! $isValid) {
                $trusted = false;

                continue;
            }

            $normalized[] = $normalizedTarget;
        }

        return [
            'value' => array_values($normalized),
            'trusted' => $trusted,
        ];
    }

    /**
     * @return array{value:string,trusted:bool}
     */
    private function defaultPrimaryHostState(): array
    {
        $row = $this->rawSettingRow('domain_infra.default_primary_host');

        if (! $row instanceof SystemSetting || ! is_string($row->value)) {
            return ['value' => '', 'trusted' => false];
        }

        $normalized = strtolower(trim($row->value));

        if ($normalized !== 'apex') {
            return ['value' => $normalized, 'trusted' => false];
        }

        return ['value' => $normalized, 'trusted' => true];
    }

    public function requiresRepair(): bool
    {
        return $this->requiresRepairFromRows($this->settingRows());
    }

    private function requiresRepairFromRows(Collection $rows): bool
    {
        return ! $this->hostnameStateFromRow($rows->get('domain_infra.storefront_hostname'))['trusted']
            || ! $this->apexTargetsStateFromRow($rows->get('domain_infra.apex_ipv4_targets'), 'ipv4')['trusted']
            || ! $this->apexTargetsStateFromRow($rows->get('domain_infra.apex_ipv6_targets'), 'ipv6')['trusted']
            || ! $this->defaultPrimaryHostStateFromRow($rows->get('domain_infra.default_primary_host'))['trusted'];
    }

    /**
     * @return Collection<string, SystemSetting>
     */
    private function settingRows(bool $lock = false): Collection
    {
        $keys = [
            'domain_infra.storefront_hostname',
            'domain_infra.apex_ipv4_targets',
            'domain_infra.apex_ipv6_targets',
            'domain_infra.default_primary_host',
        ];

        if ($lock) {
            $keys[] = $this->bootstrapLockKey();
        }

        $query = SystemSetting::query()->whereIn('key', $keys);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get()->keyBy('key');
    }

    /**
     * @param  Collection<string, SystemSetting>  $rows
     * @return array{storefront_hostname:string,apex_ipv4_targets_json:string,apex_ipv6_targets_json:string,default_primary_host:string}
     */
    private function editableSettingsFromRows(Collection $rows): array
    {
        return [
            'storefront_hostname' => $this->hostnameStateFromRow($rows->get('domain_infra.storefront_hostname'))['trusted']
                ? $this->hostnameStateFromRow($rows->get('domain_infra.storefront_hostname'))['value']
                : '',
            'apex_ipv4_targets_json' => $this->encodeTargets($this->apexTargetsStateFromRow($rows->get('domain_infra.apex_ipv4_targets'), 'ipv4')['value']),
            'apex_ipv6_targets_json' => $this->encodeTargets($this->apexTargetsStateFromRow($rows->get('domain_infra.apex_ipv6_targets'), 'ipv6')['value']),
            'default_primary_host' => $this->defaultPrimaryHostStateFromRow($rows->get('domain_infra.default_primary_host'))['trusted']
                ? $this->defaultPrimaryHostStateFromRow($rows->get('domain_infra.default_primary_host'))['value']
                : 'apex',
        ];
    }

    /**
     * @param  Collection<string, SystemSetting>  $rows
     * @return array{values:array{storefront_hostname:string,apex_ipv4_targets_json:string,apex_ipv6_targets_json:string,default_primary_host:string},state_hash:string}
     */
    private function snapshotFromRows(Collection $rows): array
    {
        $values = $this->editableSettingsFromRows($rows);

        return [
            'values' => $values,
            'state_hash' => $this->stateHashFromSettings($values),
        ];
    }

    /**
     * @return array{value:string,trusted:bool}
     */
    private function hostnameStateFromRow(mixed $row): array
    {
        if (! $row instanceof SystemSetting || ! is_string($row->value)) {
            return ['value' => '', 'trusted' => false];
        }

        $normalized = strtolower(trim($row->value));

        if ($normalized === '') {
            return ['value' => '', 'trusted' => false];
        }

        if (! preg_match('/^(?=.{1,253}$)(?:(?!-)[A-Za-z0-9-]{1,63}(?<!-)\.)+[A-Za-z0-9-]{2,63}$/', $normalized)) {
            return ['value' => $normalized, 'trusted' => false];
        }

        return ['value' => $normalized, 'trusted' => true];
    }

    /**
     * @return array{value:list<string>,trusted:bool}
     */
    private function apexTargetsStateFromRow(mixed $row, string $ipVersion): array
    {
        if (! $row instanceof SystemSetting || ! is_string($row->value)) {
            return ['value' => [], 'trusted' => false];
        }

        try {
            /** @var mixed $decoded */
            $decoded = json_decode($row->value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return ['value' => [], 'trusted' => false];
        }

        if (! is_array($decoded) || ! array_is_list($decoded)) {
            return ['value' => [], 'trusted' => false];
        }

        $normalized = [];
        $trusted = true;

        foreach ($decoded as $item) {
            if (! is_scalar($item)) {
                $trusted = false;

                continue;
            }

            $normalizedTarget = strtolower(trim((string) $item));

            if ($normalizedTarget === '') {
                $trusted = false;

                continue;
            }

            $isValid = $ipVersion === 'ipv4'
                ? filter_var($normalizedTarget, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
                : filter_var($normalizedTarget, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;

            if (! $isValid) {
                $trusted = false;

                continue;
            }

            $normalized[] = $normalizedTarget;
        }

        return [
            'value' => array_values($normalized),
            'trusted' => $trusted,
        ];
    }

    /**
     * @return array{value:string,trusted:bool}
     */
    private function defaultPrimaryHostStateFromRow(mixed $row): array
    {
        if (! $row instanceof SystemSetting || ! is_string($row->value)) {
            return ['value' => '', 'trusted' => false];
        }

        $normalized = strtolower(trim($row->value));

        if ($normalized !== 'apex') {
            return ['value' => $normalized, 'trusted' => false];
        }

        return ['value' => $normalized, 'trusted' => true];
    }

    /**
     * @param  array{storefront_hostname:string,apex_ipv4_targets_json:string,apex_ipv6_targets_json:string,default_primary_host:string}  $current
     * @param  array{storefront_hostname:string,apex_ipv4_targets_json:string,apex_ipv6_targets_json:string,default_primary_host:string}  $normalized
     * @return list<array{key:string,label:string,old:mixed,new:mixed}>
     */
    private function changeSummary(array $current, array $normalized): array
    {
        $summary = [];

        foreach ([
            'storefront_hostname' => 'Storefront hostname',
            'apex_ipv4_targets_json' => 'Apex IPv4 targets',
            'apex_ipv6_targets_json' => 'Apex IPv6 targets',
            'default_primary_host' => 'Primary host',
        ] as $key => $label) {
            if ($current[$key] === $normalized[$key]) {
                continue;
            }

            $summary[] = [
                'key' => 'domain_infra.'.$key,
                'label' => $label,
                'old' => $current[$key],
                'new' => $normalized[$key],
            ];
        }

        return $summary;
    }
}
