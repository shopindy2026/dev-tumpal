<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Platform\PlatformAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManagedDomainPricingSettingsService
{
    public function __construct(
        private readonly PlatformAuditService $platformAuditService,
    ) {}

    /**
     * @return array{currency:string,restore_multiplier:int,renewal_amounts_json:string,restore_amounts_json:string}
     */
    public function editableSettings(): array
    {
        return [
            'currency' => $this->currency(),
            'restore_multiplier' => $this->restoreMultiplier(),
            'renewal_amounts_json' => $this->encodePricingMap($this->renewalAmounts()),
            'restore_amounts_json' => $this->encodePricingMap($this->restoreAmounts()),
        ];
    }

    /**
     * @return array{changed:bool,values:array{currency:string,restore_multiplier:int,renewal_amounts_json:string,restore_amounts_json:string},changes:list<array{key:string,label:string,old:mixed,new:mixed}>}
     */
    public function updateSettings(array $payload, User $actor): array
    {
        $current = $this->editableSettings();
        $validator = Validator::make($payload, [
            'currency' => ['required', 'string', 'size:3'],
            'restore_multiplier' => ['required', 'integer', 'min:1', 'max:20'],
            'renewal_amounts_json' => ['required', 'string'],
            'restore_amounts_json' => ['required', 'string'],
        ], [
            'currency.size' => 'Currency must be a 3-letter code.',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var array{currency:string,restore_multiplier:int|string,renewal_amounts_json:string,restore_amounts_json:string} $validated */
        $validated = $validator->validated();

        $normalized = [
            'currency' => strtoupper(trim($validated['currency'])),
            'restore_multiplier' => (int) $validated['restore_multiplier'],
            'renewal_amounts_json' => $this->encodePricingMap($this->decodePricingMap($validated['renewal_amounts_json'], 'renewal_amounts_json')),
            'restore_amounts_json' => $this->encodePricingMap($this->decodePricingMap($validated['restore_amounts_json'], 'restore_amounts_json')),
        ];

        $changes = $this->changeSummary($current, $normalized);

        if ($changes === []) {
            return [
                'changed' => false,
                'values' => $current,
                'changes' => [],
            ];
        }

        $changedKeys = array_column($changes, 'key');

        DB::transaction(function () use ($normalized, $actor, $changedKeys): void {
            $this->upsertRow('managed_domains.currency', 'managed_domains', 'string', $normalized['currency'], $actor);
            $this->upsertRow('managed_domains.restore_multiplier', 'managed_domains', 'integer', (string) $normalized['restore_multiplier'], $actor);
            $this->upsertRow('managed_domains.renewal_amounts', 'managed_domains', 'json', $normalized['renewal_amounts_json'], $actor);
            $this->upsertRow('managed_domains.restore_amounts', 'managed_domains', 'json', $normalized['restore_amounts_json'], $actor);

            $this->platformAuditService->logCmsMutation(
                $actor,
                'platform.managed_domain_pricing.updated',
                'SystemSetting',
                'managed_domains',
                [
                    'changed_keys' => $changedKeys,
                ],
            );
        });

        return [
            'changed' => true,
            'values' => $this->editableSettings(),
            'changes' => $changes,
        ];
    }

    public function currency(): string
    {
        return (string) $this->value('managed_domains.currency', 'IDR');
    }

    public function restoreMultiplier(): int
    {
        return (int) $this->value('managed_domains.restore_multiplier', 6);
    }

    /**
     * @return array<string, int>
     */
    public function renewalAmounts(): array
    {
        return $this->pricingMap('managed_domains.renewal_amounts');
    }

    /**
     * @return array<string, int>
     */
    public function restoreAmounts(): array
    {
        return $this->pricingMap('managed_domains.restore_amounts');
    }

    /**
     * @return array<string, int>
     */
    private function pricingMap(string $key): array
    {
        $stored = $this->value($key, []);

        if (! is_array($stored)) {
            return [];
        }

        $normalized = [];

        foreach ($stored as $tld => $amount) {
            if (! is_string($tld) || ! is_numeric($amount)) {
                continue;
            }

            $normalized[strtolower(trim($tld))] = (int) $amount;
        }

        ksort($normalized);

        return $normalized;
    }

    /**
     * @param  array<string, int>  $pricingMap
     */
    private function encodePricingMap(array $pricingMap): string
    {
        if ($pricingMap === []) {
            return "{}\n";
        }

        return (string) json_encode($pricingMap, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
    }

    /**
     * @return array<string, int>
     */
    private function decodePricingMap(string $json, string $field): array
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw ValidationException::withMessages([
                $field => 'Enter a valid JSON object keyed by TLD, for example {"com": 185000, "id": 225000}.',
            ]);
        }

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                $field => 'Pricing must be a JSON object keyed by TLD.',
            ]);
        }

        if ($decoded !== [] && array_is_list($decoded)) {
            throw ValidationException::withMessages([
                $field => 'Pricing must be a JSON object keyed by TLD.',
            ]);
        }

        $normalized = [];

        foreach ($decoded as $tld => $amount) {
            $normalizedTld = strtolower(trim((string) $tld));

            if ($normalizedTld === '' || ! preg_match('/^[a-z0-9.-]+$/', $normalizedTld)) {
                throw ValidationException::withMessages([
                    $field => 'Each pricing key must be a valid TLD such as com, id, co.id, or my.id.',
                ]);
            }

            if (! is_numeric($amount) || (int) $amount <= 0) {
                throw ValidationException::withMessages([
                    $field => 'Each pricing amount must be a positive integer in minor currency units.',
                ]);
            }

            $normalized[$normalizedTld] = (int) $amount;
        }

        ksort($normalized);

        return $normalized;
    }

    /**
     * @param  array{currency:string,restore_multiplier:int,renewal_amounts_json:string,restore_amounts_json:string}  $current
     * @param  array{currency:string,restore_multiplier:int,renewal_amounts_json:string,restore_amounts_json:string}  $normalized
     * @return list<array{key:string,label:string,old:mixed,new:mixed}>
     */
    private function changeSummary(array $current, array $normalized): array
    {
        $changes = [];

        foreach ([
            'currency' => 'Currency',
            'restore_multiplier' => 'Restore multiplier',
            'renewal_amounts_json' => 'Renewal pricing matrix',
            'restore_amounts_json' => 'Restore pricing matrix',
        ] as $key => $label) {
            if ($current[$key] === $normalized[$key]) {
                continue;
            }

            $changes[] = [
                'key' => 'managed_domains.'.$key,
                'label' => $label,
                'old' => $current[$key],
                'new' => $normalized[$key],
            ];
        }

        return $changes;
    }

    private function upsertRow(string $key, string $group, string $valueType, ?string $value, User $actor): void
    {
        /** @var SystemSetting|null $row */
        $row = SystemSetting::query()->where('key', $key)->first();

        if ($row instanceof SystemSetting) {
            $row->forceFill([
                'group' => $group,
                'value_type' => $valueType,
                'value' => $value,
                'updated_by' => $actor->id,
            ])->save();

            return;
        }

        SystemSetting::query()->create([
            'key' => $key,
            'group' => $group,
            'value_type' => $valueType,
            'value' => $value,
            'updated_by' => $actor->id,
        ]);
    }

    private function value(string $key, mixed $default): mixed
    {
        /** @var SystemSetting|null $row */
        $row = SystemSetting::query()->where('key', $key)->first();

        if (! $row instanceof SystemSetting) {
            return $default;
        }

        return match ($row->value_type) {
            'integer' => (int) $row->value,
            'json' => json_decode((string) $row->value, true, 512, JSON_THROW_ON_ERROR),
            default => $row->value,
        };
    }
}
