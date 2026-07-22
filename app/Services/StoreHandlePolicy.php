<?php

namespace App\Services;

use Illuminate\Support\Str;

class StoreHandlePolicy
{
    /** @var array<string, true>|null */
    private ?array $reservedLookup = null;

    public function normalize(string $value): string
    {
        return Str::of($value)
            ->lower()
            ->trim()
            ->replaceMatches('/[\s_]+/', '-')
            ->replaceMatches('/[^a-z0-9-]/', '')
            ->replaceMatches('/-+/', '-')
            ->trim('-')
            ->value();
    }

    public function isReserved(string $handle): bool
    {
        $normalized = $this->normalize($handle);

        if ($normalized === '') {
            return false;
        }

        if (isset($this->reservedHandles()[$normalized])) {
            return true;
        }

        foreach (config('reserved_store_handles.protected_brand_segments', []) as $segment) {
            $normalizedSegment = $this->normalize((string) $segment);

            if ($normalizedSegment !== '' && preg_match(
                '/(?:^|-)'.preg_quote($normalizedSegment, '/').'(?:-|$)/',
                $normalized,
            ) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, true> */
    private function reservedHandles(): array
    {
        if ($this->reservedLookup !== null) {
            return $this->reservedLookup;
        }

        $this->reservedLookup = [];

        foreach (config('reserved_store_handles.exact', []) as $handle) {
            $normalized = $this->normalize((string) $handle);

            if ($normalized !== '') {
                $this->reservedLookup[$normalized] = true;
            }
        }

        return $this->reservedLookup;
    }
}
