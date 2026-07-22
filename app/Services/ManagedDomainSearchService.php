<?php

namespace App\Services;

use App\Contracts\RegistrarGateway;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManagedDomainSearchService
{
    public function __construct(
        private readonly RegistrarGateway $registrarGateway,
    ) {}

    /**
     * @return list<array{domain: string, status: string, available: bool, price: ?int, currency: ?string, raw: array<string, mixed>}>
     */
    public function search(string $query): array
    {
        $normalizedQuery = $this->normalizeQueryOrFail($query);

        return $this->registrarGateway->searchCandidates($normalizedQuery);
    }

    private function normalizeQueryOrFail(string $query): string
    {
        $query = trim(Str::lower($query));

        if ($query === '') {
            throw ValidationException::withMessages([
                'domain' => 'Enter a valid domain such as brand.com.',
            ]);
        }

        $normalized = $this->normalizeSearchTerm($query);

        if (! $this->isValidSearchTerm($normalized)) {
            throw ValidationException::withMessages([
                'domain' => 'Enter a valid domain such as brand.com.',
            ]);
        }

        return $normalized;
    }

    private function normalizeSearchTerm(string $query): string
    {
        if (str_contains($query, '://')) {
            $parsedUrl = parse_url($query);
            $hostname = is_array($parsedUrl) ? (string) ($parsedUrl['host'] ?? '') : '';

            return trim($hostname, '.');
        }

        if (str_contains($query, '/') || str_contains($query, '?') || str_contains($query, '#')) {
            $parsedUrl = parse_url('https://'.$query);
            $hostname = is_array($parsedUrl) ? (string) ($parsedUrl['host'] ?? '') : '';

            return trim($hostname !== '' ? $hostname : $query, '.');
        }

        return trim($query, '.');
    }

    private function isValidSearchTerm(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        if (preg_match('/^https?:\/\//', $value) === 1) {
            return false;
        }

        return (bool) preg_match(
            '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*|[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)$/',
            $value,
        );
    }
}
