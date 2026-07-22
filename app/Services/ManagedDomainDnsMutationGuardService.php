<?php

namespace App\Services;

use App\Models\ManagedDomain;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManagedDomainDnsMutationGuardService
{
    /**
     * @return list<string>
     */
    public function supportedTypes(): array
    {
        return ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV'];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{line:?int,name:string,type:string,value:string,priority:?int,weight:?int,port:?int,target:?string}
     */
    public function validate(array $input): array
    {
        $validator = Validator::make($input, [
            'line' => ['nullable', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:253', 'regex:/^(@|[A-Za-z0-9_*.-]+)$/'],
            'type' => ['required', 'string', 'in:'.implode(',', $this->supportedTypes())],
            'value' => ['nullable', 'string', 'max:1024'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'weight' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'port' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'target' => ['nullable', 'string', 'max:253'],
        ], [
            'name.regex' => 'Use @ for apex or a valid relative hostname such as www or mail.',
        ]);

        /** @var array{line:?int,name:string,type:string,value:?string,priority:?int,weight:?int,port:?int,target:?string} $validated */
        $validated = $validator->validated();

        $normalized = [
            'line' => $validated['line'] ?? null,
            'name' => $this->normalizeRelativeHost($validated['name']),
            'type' => strtoupper($validated['type']),
            'value' => trim((string) ($validated['value'] ?? '')),
            'priority' => $validated['priority'] ?? null,
            'weight' => $validated['weight'] ?? null,
            'port' => $validated['port'] ?? null,
            'target' => $this->normalizeOptionalHostname($validated['target'] ?? null),
        ];

        $this->validateTypeSpecificFields($normalized);

        return $normalized;
    }

    /**
     * @param  array{line:?int,name:string,type:string,value:string,priority:?int,weight:?int,port:?int,target:?string}  $record
     */
    public function requiresStorefrontAcknowledgement(ManagedDomain $managedDomain, array $record): bool
    {
        $name = $record['name'];
        $type = $record['type'];

        if ($name === '@' && in_array($type, ['A', 'AAAA'], true)) {
            return true;
        }

        return $name === 'www' && $type === 'CNAME';
    }

    /**
     * @param  array{line:?int,name:string,type:string,value:string,priority:?int,weight:?int,port:?int,target:?string}  $record
     * @return array<string, mixed>
     */
    public function providerValues(array $record): array
    {
        return match ($record['type']) {
            'A', 'AAAA' => ['ip_address' => $record['value']],
            'CNAME' => ['cname' => $record['value']],
            'MX' => [
                'exchange' => $record['value'],
                'preference' => $record['priority'],
            ],
            'TXT' => ['txtdata' => $record['value']],
            'SRV' => [
                'priority' => $record['priority'],
                'weight' => $record['weight'],
                'port' => $record['port'],
                'target' => $record['target'] ?? $record['value'],
            ],
            default => [],
        };
    }

    /**
     * @param  array{line:?int,name:string,type:string,value:string,priority:?int,weight:?int,port:?int,target:?string}  $record
     */
    public function displayValue(array $record): string
    {
        return match ($record['type']) {
            'MX' => trim((string) $record['priority'].' '.$record['value']),
            'SRV' => trim(implode(' ', array_filter([
                $record['priority'],
                $record['weight'],
                $record['port'],
                $record['target'] ?? $record['value'],
            ], static fn (mixed $value): bool => $value !== null && $value !== ''))),
            default => $record['value'],
        };
    }

    /**
     * @param  array{line:?int,name:string,type:string,value:string,priority:?int,weight:?int,port:?int,target:?string}  $record
     */
    private function validateTypeSpecificFields(array $record): void
    {
        $messages = [];

        match ($record['type']) {
            'A' => $this->validateIpAddress($record['value'], FILTER_FLAG_IPV4, 'value', $messages, 'Enter a valid IPv4 address.'),
            'AAAA' => $this->validateIpAddress($record['value'], FILTER_FLAG_IPV6, 'value', $messages, 'Enter a valid IPv6 address.'),
            'CNAME' => $this->validateHostname($record['value'], 'value', $messages, 'Enter a valid target hostname.'),
            'MX' => $this->validateMx($record, $messages),
            'TXT' => $this->validateTxt($record['value'], $messages),
            'SRV' => $this->validateSrv($record, $messages),
            default => null,
        };

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * @param  array<string, array<int, string>>  $messages
     */
    private function validateIpAddress(string $value, int $flag, string $field, array &$messages, string $message): void
    {
        if (filter_var($value, FILTER_VALIDATE_IP, $flag) === false) {
            $messages[$field] = [$message];
        }
    }

    /**
     * @param  array<string, array<int, string>>  $messages
     */
    private function validateHostname(string $value, string $field, array &$messages, string $message): void
    {
        if (! preg_match('/^(?=.{1,253}$)(?:(?!-)[A-Za-z0-9_*-]{1,63}(?<!-)\.)+[A-Za-z0-9-]{2,63}\.?$/', $value)) {
            $messages[$field] = [$message];
        }
    }

    /**
     * @param  array{line:?int,name:string,type:string,value:string,priority:?int,weight:?int,port:?int,target:?string}  $record
     * @param  array<string, array<int, string>>  $messages
     */
    private function validateMx(array $record, array &$messages): void
    {
        $this->validateHostname($record['value'], 'value', $messages, 'Enter a valid MX target hostname.');

        if ($record['priority'] === null) {
            $messages['priority'] = ['MX records require a priority.'];
        }
    }

    /**
     * @param  array<string, array<int, string>>  $messages
     */
    private function validateTxt(string $value, array &$messages): void
    {
        if ($value === '') {
            $messages['value'] = ['TXT records require a value.'];
        }
    }

    /**
     * @param  array{line:?int,name:string,type:string,value:string,priority:?int,weight:?int,port:?int,target:?string}  $record
     * @param  array<string, array<int, string>>  $messages
     */
    private function validateSrv(array $record, array &$messages): void
    {
        if ($record['priority'] === null) {
            $messages['priority'] = ['SRV records require a priority.'];
        }

        if ($record['weight'] === null) {
            $messages['weight'] = ['SRV records require a weight.'];
        }

        if ($record['port'] === null) {
            $messages['port'] = ['SRV records require a port.'];
        }

        $target = $record['target'] ?? $record['value'];

        if ($target === '') {
            $messages['target'] = ['SRV records require a target hostname.'];

            return;
        }

        $this->validateHostname($target, 'target', $messages, 'Enter a valid SRV target hostname.');
    }

    private function normalizeRelativeHost(string $host): string
    {
        $normalized = strtolower(trim($host));

        if ($normalized === '') {
            return '';
        }

        if ($normalized === '@') {
            return '@';
        }

        return trim($normalized, '.');
    }

    private function normalizeOptionalHostname(?string $hostname): ?string
    {
        if (! is_string($hostname)) {
            return null;
        }

        $normalized = trim(strtolower($hostname), '.');

        return $normalized !== '' ? $normalized : null;
    }
}
