<?php

namespace App\Services;

class DnsRecordLookupService
{
    /**
     * @return list<string>
     */
    public function ipv4(string $hostname): array
    {
        return $this->records($hostname, DNS_A, 'ip');
    }

    /**
     * @return list<string>
     */
    public function ipv6(string $hostname): array
    {
        return $this->records($hostname, DNS_AAAA, 'ipv6');
    }

    /**
     * @return list<string>
     */
    public function cname(string $hostname): array
    {
        return $this->records($hostname, DNS_CNAME, 'target');
    }

    /**
     * @return list<string>
     */
    private function records(string $hostname, int $type, string $valueKey): array
    {
        $records = dns_get_record($hostname, $type);

        if (! is_array($records)) {
            return [];
        }

        $values = [];

        foreach ($records as $record) {
            if (! is_array($record) || ! isset($record[$valueKey]) || ! is_scalar($record[$valueKey])) {
                continue;
            }

            $value = strtolower(trim((string) $record[$valueKey], '.'));

            if ($value !== '') {
                $values[] = $value;
            }
        }

        return array_values(array_unique($values));
    }
}
