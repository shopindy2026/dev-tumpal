<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreDomain;

class HandleSuggestionService
{
    public function __construct(
        private ?StoreHandlePolicy $storeHandlePolicy = null,
    ) {}

    public function normalize(string $value): string
    {
        return $this->policy()->normalize($value);
    }

    private function identityDomainSuffix(): string
    {
        $suffix = trim((string) config('app.identity_domain_suffix', 'localhost'));

        return $suffix === '' ? 'localhost' : $suffix;
    }

    public function previewUrl(string $handle): string
    {
        $normalized = $this->normalize($handle);

        if ($normalized === '') {
            return 'https://{handle}.'.$this->identityDomainSuffix();
        }

        return sprintf('https://%s.%s', $normalized, $this->identityDomainSuffix());
    }

    public function identityHostname(string $handle): string
    {
        $normalized = $this->normalize($handle);

        return sprintf('%s.%s', $normalized, $this->identityDomainSuffix());
    }

    public function isAvailable(string $handle): bool
    {
        $normalized = $this->normalize($handle);

        if ($normalized === '' || $this->policy()->isReserved($normalized)) {
            return false;
        }

        return ! Store::query()->where('handle', $normalized)->exists()
            && ! StoreDomain::query()->where('hostname', $this->identityHostname($normalized))->exists();
    }

    /**
     * @return array<int, string>
     */
    public function suggest(string $handle, int $limit = 5): array
    {
        $base = $this->normalize($handle);

        if ($base === '' || $this->policy()->isReserved($base)) {
            $base = 'toko';
        }

        $candidates = [
            $base.'-id',
            $base.'-shop',
            $base.'-official',
            $base.'-store',
            $base.'123',
        ];

        $suggestions = [];

        foreach ($candidates as $candidate) {
            if (count($suggestions) >= $limit) {
                break;
            }

            $suggestions[] = $this->firstAvailableCandidate($candidate, $suggestions);
        }

        return $suggestions;
    }

    /**
     * @param  array<int, string>  $existing
     */
    private function firstAvailableCandidate(string $candidate, array $existing): string
    {
        $option = $candidate;
        $suffix = 2;

        while (in_array($option, $existing, true) || ! $this->isAvailable($option)) {
            $option = $candidate.$suffix;
            $suffix++;
        }

        return $option;
    }

    private function policy(): StoreHandlePolicy
    {
        return $this->storeHandlePolicy ??= app(StoreHandlePolicy::class);
    }
}
