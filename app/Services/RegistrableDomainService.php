<?php

namespace App\Services;

class RegistrableDomainService
{
    /**
     * @var list<string>
     */
    private const KNOWN_MULTI_LABEL_PUBLIC_SUFFIXES = [
        'ac.id',
        'biz.id',
        'co.id',
        'com.au',
        'my.id',
        'or.id',
        'ponpes.id',
        'sch.id',
        'web.id',
    ];

    public function isRegistrableRootDomain(string $hostname): bool
    {
        $registrableRootDomain = $this->registrableRootDomain($hostname);

        return $registrableRootDomain !== null && $registrableRootDomain === $hostname;
    }

    public function registrableRootDomain(string $hostname): ?string
    {
        $labels = $this->normalizedLabels($hostname);

        if ($labels === null) {
            return null;
        }

        $publicSuffixLabels = $this->publicSuffixLabelCount($labels);
        $registrableLabelCount = $publicSuffixLabels + 1;

        if (count($labels) < $registrableLabelCount) {
            return null;
        }

        return implode('.', array_slice($labels, -$registrableLabelCount));
    }

    public function hostRelativeToRegistrableRoot(string $hostname): ?string
    {
        $registrableRootDomain = $this->registrableRootDomain($hostname);

        if ($registrableRootDomain === null) {
            return null;
        }

        if ($registrableRootDomain === $hostname) {
            return '@';
        }

        $suffix = '.'.$registrableRootDomain;

        if (! str_ends_with($hostname, $suffix)) {
            return null;
        }

        return substr($hostname, 0, -strlen($suffix)) ?: null;
    }

    /**
     * @return array{domain_name:string,domain_extension:string}|null
     */
    public function splitRegistrableRootDomain(string $hostname): ?array
    {
        $registrableRootDomain = $this->registrableRootDomain($hostname);

        if ($registrableRootDomain === null) {
            return null;
        }

        $labels = $this->normalizedLabels($registrableRootDomain);

        if ($labels === null) {
            return null;
        }

        $publicSuffixLabels = $this->publicSuffixLabelCount($labels);
        $domainNameLabels = array_slice($labels, 0, count($labels) - $publicSuffixLabels);
        $publicSuffix = implode('.', array_slice($labels, -$publicSuffixLabels));

        if ($domainNameLabels === [] || $publicSuffix === '') {
            return null;
        }

        return [
            'domain_name' => implode('.', $domainNameLabels),
            'domain_extension' => $publicSuffix,
        ];
    }

    /**
     * @param  list<string>  $labels
     */
    private function publicSuffixLabelCount(array $labels): int
    {
        foreach (self::KNOWN_MULTI_LABEL_PUBLIC_SUFFIXES as $publicSuffix) {
            $suffixLabels = explode('.', $publicSuffix);

            if (count($labels) <= count($suffixLabels)) {
                continue;
            }

            if (array_slice($labels, -count($suffixLabels)) === $suffixLabels) {
                return count($suffixLabels);
            }
        }

        return 1;
    }

    /**
     * @return list<string>|null
     */
    private function normalizedLabels(string $hostname): ?array
    {
        $labels = explode('.', strtolower(trim($hostname, '.')));

        if (count($labels) < 2) {
            return null;
        }

        foreach ($labels as $label) {
            if (! preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)$/', $label)) {
                return null;
            }
        }

        return $labels;
    }
}
