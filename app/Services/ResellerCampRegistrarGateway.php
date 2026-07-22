<?php

namespace App\Services;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;

class ResellerCampRegistrarGateway implements RegistrarGateway
{
    public function __construct(
        private readonly ResellerCampApiClient $client,
        private readonly RegistrableDomainService $registrableDomainService,
        private readonly ManagedDomainPricingSettingsService $pricingSettingsService,
    ) {}

    /**
     * @return list<array{domain: string, status: string, available: bool, price: ?int, currency: ?string, raw: array<string, mixed>}>
     */
    public function searchCandidates(string $query): array
    {
        $normalizedQuery = trim(Str::lower($query));
        $parts = $this->registrableDomainService->splitRegistrableRootDomain($normalizedQuery);

        if ($parts !== null) {
            $response = $this->client->get('/domains/availability', [
                'domain' => $normalizedQuery,
            ]);

            return $this->normalizeCandidates(
                $this->client->ensureSuccessful($response, 'domain search'),
            );
        }

        $response = $this->client->get('/domains/suggestion', [
            'keyword' => $normalizedQuery,
            'tlds' => implode(',', $this->searchExtensions()),
            'limit' => (string) max(1, count($this->searchExtensions())),
        ]);

        return $this->normalizeCandidates(
            $this->client->ensureSuccessful($response, 'domain search'),
        );
    }

    /**
     * @return list<array{domain: string, status: string, available: bool, price: ?int, currency: ?string, raw: array<string, mixed>}>
     */
    public function checkAvailability(string $domainName): array
    {
        $parts = $this->registrableDomainService->splitRegistrableRootDomain($domainName);

        if ($parts === null) {
            throw new RuntimeException('ResellerCamp domain availability checks require a valid registrable root domain.');
        }

        $response = $this->client->get('/domains/availability', [
            'domain' => $domainName,
        ]);

        return $this->normalizeCandidates(
            $this->client->ensureSuccessful($response, 'domain availability check'),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createCustomer(array $payload): string
    {
        $customerResponse = $this->client->post('/customers', $this->customerPayload($payload));
        $customerData = $this->client->ensureSuccessful($customerResponse, 'customer upsert');
        $customerId = trim((string) Arr::get($customerData, 'customer_id', Arr::get($customerData, 'id', '')));

        if ($customerId === '') {
            throw new RuntimeException('ResellerCamp customer upsert did not return a customer id.');
        }

        return $customerId;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createContact(string $customerId, array $payload): string
    {
        $contactResponse = $this->client->post('/contacts', $this->contactPayload($payload, $customerId));
        $contactData = $this->client->ensureSuccessful($contactResponse, 'contact upsert');
        $contactId = trim((string) Arr::get($contactData, 'contact_id', Arr::get($contactData, 'id', '')));

        if ($contactId === '') {
            throw new RuntimeException('ResellerCamp contact upsert did not return a contact id.');
        }

        return $contactId;
    }

    public function uploadDomainDocument(string $domainName, string $documentType, string $storagePath): array
    {
        $response = $this->client->post('/domains/documents', [
            'domain_name' => trim($domainName),
            'document_type' => trim($documentType),
            'storage_path' => trim($storagePath),
        ]);

        return $this->client->ensureSuccessful($response, 'domain document upload');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function registerDomain(array $payload): array
    {
        $response = $this->client->post('/domains/register', [
            'domain_name' => trim((string) Arr::get($payload, 'domain_name', '')),
            'customer_id' => trim((string) Arr::get($payload, 'customer_reference', Arr::get($payload, 'customer_id', ''))),
            'reg_contact_id' => trim((string) Arr::get($payload, 'contact_reference', Arr::get($payload, 'contact_id', ''))),
            'order_reference' => trim((string) Arr::get($payload, 'order_reference', '')),
        ]);

        return $this->client->ensureSuccessful($response, 'domain registration');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function renewDomain(array $payload): array
    {
        $domainId = trim((string) Arr::get($payload, 'domain_id', ''));

        if ($domainId === '') {
            throw new RuntimeException('ResellerCamp domain renewal requires a domain id.');
        }

        $response = $this->client->post('/domains/'.rawurlencode($domainId).'/renew', array_filter([
            'years' => 1,
            'invoice_option' => 'only_add',
            'customer_id' => trim((string) Arr::get($payload, 'customer_id', '')),
            'order_reference' => trim((string) Arr::get($payload, 'order_reference', '')),
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));

        return $this->client->ensureSuccessful($response, 'domain renewal');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function restoreDomain(array $payload): array
    {
        $domainId = trim((string) Arr::get($payload, 'domain_id', ''));

        if ($domainId === '') {
            throw new RuntimeException('ResellerCamp domain restore requires a domain id.');
        }

        $response = $this->client->post('/domains/'.rawurlencode($domainId).'/restore', array_filter([
            'years' => 1,
            'invoice_option' => 'only_add',
            'customer_id' => trim((string) Arr::get($payload, 'customer_id', '')),
            'order_reference' => trim((string) Arr::get($payload, 'order_reference', '')),
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));

        return $this->client->ensureSuccessful($response, 'domain restore');
    }

    /**
     * @return array<string, mixed>
     */
    public function getDomainInfo(?string $registrarDomainId, string $domainName): array
    {
        if (filled($registrarDomainId)) {
            $response = $this->client->get('/domains/'.rawurlencode((string) $registrarDomainId), [
                'domain_name' => trim($domainName),
            ]);
        } else {
            $response = $this->client->get('/domains/details-by-name', [
                'domain_name' => trim($domainName),
            ]);
        }

        return $this->normalizeResourcePayload(
            $this->client->ensureSuccessful($response, 'domain info'),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listDnsRecords(ManagedDomain $managedDomain): array
    {
        $response = $this->client->get('/domains/'.$this->domainId($managedDomain).'/dns/list', [
            'domain_name' => $managedDomain->domain_name,
        ]);

        $data = $this->normalizeResourcePayload(
            $this->client->ensureSuccessful($response, 'DNS record list'),
        );

        return $this->extractDnsRecords($data);
    }

    /**
     * @param  list<string>  $values
     */
    public function createDnsRecord(ManagedDomain $managedDomain, string $name, string $type, array $values): bool
    {
        $response = $this->client->post('/domains/'.$this->domainId($managedDomain).'/dns/create', array_filter([
            'domain_name' => $managedDomain->domain_name,
            'hostname' => $this->relativeHostname($managedDomain, $name),
            'type' => strtoupper(trim($type)),
            'values' => array_values($values),
            'customer_id' => $this->registrarCustomerId($managedDomain),
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));

        $data = $this->normalizeResourcePayload(
            $this->client->ensureSuccessful($response, 'DNS record create'),
        );

        return (bool) Arr::get($data, 'data', $data === true);
    }

    /**
     * @param  list<string>  $values
     */
    public function updateDnsRecord(ManagedDomain $managedDomain, int $line, string $name, string $type, array $values): bool
    {
        $response = $this->client->put('/domains/'.$this->domainId($managedDomain).'/dns/update', array_filter([
            'domain_name' => $managedDomain->domain_name,
            'line' => $line,
            'hostname' => $this->relativeHostname($managedDomain, $name),
            'type' => strtoupper(trim($type)),
            'values' => array_values($values),
            'customer_id' => $this->registrarCustomerId($managedDomain),
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));

        $data = $this->normalizeResourcePayload(
            $this->client->ensureSuccessful($response, 'DNS record update'),
        );

        return (bool) Arr::get($data, 'data', $data === true);
    }

    public function deleteDnsRecord(ManagedDomain $managedDomain, int $line): bool
    {
        $response = $this->client->delete('/domains/'.$this->domainId($managedDomain).'/dns/delete', array_filter([
            'domain_name' => $managedDomain->domain_name,
            'line' => $line,
            'customer_id' => $this->registrarCustomerId($managedDomain),
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));

        $data = $this->normalizeResourcePayload(
            $this->client->ensureSuccessful($response, 'DNS record delete'),
        );

        return (bool) Arr::get($data, 'data', $data === true);
    }

    /**
     * @param  list<string>  $values
     * @return array<string, mixed>
     */
    public function upsertDnsRecord(ManagedDomain $managedDomain, string $name, string $type, array $values): array
    {
        $response = $this->client->post('/domains/'.$this->domainId($managedDomain).'/dns/upsert', array_filter([
            'domain_name' => $managedDomain->domain_name,
            'hostname' => $this->relativeHostname($managedDomain, $name),
            'type' => strtoupper(trim($type)),
            'values' => array_values($values),
            'customer_id' => $this->registrarCustomerId($managedDomain),
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));

        return $this->client->ensureSuccessful($response, 'DNS record upsert');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function customerPayload(array $payload): array
    {
        $email = $this->normalizeNullableString(Arr::get($payload, 'email'));
        $name = $this->normalizeNullableString(Arr::get($payload, 'name'));
        $company = $this->normalizeNullableString(Arr::get($payload, 'company_name'));

        return array_filter([
            'email' => $email,
            'name' => $name,
            'password' => Str::random(32),
            'company' => $company ?? $name,
            'address_line_1' => $this->normalizeNullableString(Arr::get($payload, 'address_line_1')),
            'address_line_2' => $this->normalizeNullableString(Arr::get($payload, 'address_line_2')),
            'city' => $this->normalizeNullableString(Arr::get($payload, 'city')),
            'state' => $this->normalizeNullableString(Arr::get($payload, 'province')),
            'country_code' => $this->normalizeCountryCode(Arr::get($payload, 'country_code')),
            'zipcode' => $this->normalizeNullableString(Arr::get($payload, 'postal_code')),
            'tel_cc_no' => $this->normalizePhoneCountryCode($payload),
            'tel_no' => $this->normalizePhoneNumber($payload),
        ], static fn (mixed $value): bool => filled($value));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function contactPayload(array $payload, string $customerId): array
    {
        $name = $this->normalizeNullableString(Arr::get($payload, 'name'));
        $company = $this->normalizeNullableString(Arr::get($payload, 'company_name'));

        return array_filter([
            'customer_id' => $customerId,
            'name' => $name,
            'company' => $company ?? $name,
            'address_line_1' => $this->normalizeNullableString(Arr::get($payload, 'address_line_1')),
            'address_line_2' => $this->normalizeNullableString(Arr::get($payload, 'address_line_2')),
            'city' => $this->normalizeNullableString(Arr::get($payload, 'city')),
            'state' => $this->normalizeNullableString(Arr::get($payload, 'province')),
            'country_code' => $this->normalizeCountryCode(Arr::get($payload, 'country_code')),
            'zipcode' => $this->normalizeNullableString(Arr::get($payload, 'postal_code')),
            'tel_cc_no' => $this->normalizePhoneCountryCode($payload),
            'tel_no' => $this->normalizePhoneNumber($payload),
            'identity_document_type' => $this->normalizeNullableString(Arr::get($payload, 'identity_document_type')),
            'identity_document_number' => $this->normalizeNullableString(Arr::get($payload, 'identity_document_number')),
        ], static fn (mixed $value): bool => filled($value));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{domain: string, status: string, available: bool, price: ?int, currency: ?string, raw: array<string, mixed>}>
     */
    private function normalizeCandidates(array $payload): array
    {
        $rows = Arr::get($payload, 'data', $payload);

        if (! is_array($rows)) {
            return [];
        }

        $candidates = [];

        foreach ($this->candidateRows($rows) as $candidateRow) {
            $domain = $candidateRow['domain'];
            $row = $candidateRow['row'];

            $status = $this->normalizeCandidateStatus($row);
            $rowPrice = $this->normalizePrice(Arr::get($row, 'price'));
            $domainPrice = $rowPrice === null
                ? $this->priceForDomain($domain)
                : [
                    'price' => null,
                    'currency' => null,
                ];
            $price = $rowPrice ?? $domainPrice['price'];
            $currency = filled(Arr::get($row, 'currency'))
                ? (string) Arr::get($row, 'currency')
                : ($domainPrice['currency'] ?? ($price !== null ? $this->pricingSettingsService->currency() : null));

            $candidates[$domain] = [
                'domain' => $domain,
                'status' => $status,
                'available' => $status === 'available',
                'price' => $price,
                'currency' => $currency,
                'raw' => $row,
            ];
        }

        return array_values($candidates);
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<array{domain:string,row:array<string,mixed>}>
     */
    private function candidateRows(array $rows): array
    {
        if (Arr::isAssoc($rows) && Arr::hasAny($rows, ['domain', 'domain_name'])) {
            return $this->candidateRowsFromDirectRow($rows);
        }

        $candidateRows = [];

        foreach ($rows as $rowKey => $row) {
            if (! is_array($row)) {
                continue;
            }

            if (Arr::hasAny($row, ['domain', 'domain_name'])) {
                array_push($candidateRows, ...$this->candidateRowsFromDirectRow($row));

                continue;
            }

            if (is_string($rowKey)) {
                array_push($candidateRows, ...$this->candidateRowsFromKeyedMap($rowKey, $row));

                continue;
            }

            if (Arr::isAssoc($row)) {
                foreach ($row as $nestedKey => $nestedRow) {
                    if (! is_string($nestedKey)) {
                        continue;
                    }

                    array_push($candidateRows, ...$this->candidateRowsFromKeyedMap($nestedKey, $nestedRow));
                }
            }
        }

        return $candidateRows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array{domain:string,row:array<string,mixed>}>
     */
    private function candidateRowsFromDirectRow(array $row): array
    {
        $domain = trim((string) Arr::get($row, 'domain', Arr::get($row, 'domain_name', '')));

        if ($domain !== '' && ! str_contains($domain, '.')) {
            $domainExtension = trim((string) Arr::get($row, 'domain_extension', ''));

            if ($domainExtension !== '') {
                $domain = $domain.'.'.ltrim($domainExtension, '.');
            }
        }

        if ($domain === '') {
            return [];
        }

        return [[
            'domain' => $domain,
            'row' => $row,
        ]];
    }

    /**
     * @param  array<string, mixed>|mixed  $row
     * @return list<array{domain:string,row:array<string,mixed>}>
     */
    private function candidateRowsFromKeyedMap(string $key, mixed $row): array
    {
        $key = trim($key);

        if ($key === '') {
            return [];
        }

        if (str_contains($key, '.')) {
            return [[
                'domain' => $key,
                'row' => is_array($row) ? $row : ['status' => $row],
            ]];
        }

        if (! is_array($row) || ! Arr::isAssoc($row)) {
            return [];
        }

        $candidateRows = [];

        foreach ($row as $extension => $status) {
            if (! is_string($extension)) {
                continue;
            }

            $domain = $key.'.'.ltrim(trim($extension), '.');

            $candidateRows[] = [
                'domain' => $domain,
                'row' => is_array($status)
                    ? ['domain' => $domain, ...$status]
                    : [
                        'domain' => $domain,
                        'domain_name' => $key,
                        'domain_extension' => ltrim(trim($extension), '.'),
                        'status' => $status,
                    ],
            ];
        }

        return $candidateRows;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function normalizeCandidateStatus(array $row): string
    {
        $status = strtolower(trim((string) Arr::get($row, 'status', Arr::get($row, 'availability', 'unknown'))));

        if ($status === 'regthroughothers') {
            return 'taken';
        }

        if ($status === 'available' && Arr::get($row, 'available') === false) {
            return 'taken';
        }

        return $status;
    }

    /**
     * @return array{price:?int,currency:?string}
     */
    private function priceForDomain(string $domain): array
    {
        $parts = $this->registrableDomainService->splitRegistrableRootDomain($domain);

        if ($parts === null) {
            return [
                'price' => null,
                'currency' => null,
            ];
        }

        $resellerPrice = $this->resellerAccountPriceForExtension($parts['domain_extension']);

        if ($resellerPrice['price'] !== null) {
            return $resellerPrice;
        }

        $configuredPrice = $this->pricingSettingsService->renewalAmounts()[$parts['domain_extension']] ?? null;

        return [
            'price' => $configuredPrice,
            'currency' => $configuredPrice !== null ? $this->pricingSettingsService->currency() : null,
        ];
    }

    /**
     * @return array{price:?int,currency:?string}
     */
    private function resellerAccountPriceForExtension(string $extension): array
    {
        $extension = ltrim(strtolower(trim($extension)), '.');

        if ($extension === '') {
            return [
                'price' => null,
                'currency' => null,
            ];
        }

        $prices = $this->resellerAccountPrices();
        $row = $prices[$extension] ?? null;

        if (! is_array($row)) {
            foreach ($prices as $priceRow) {
                if (! is_array($priceRow)) {
                    continue;
                }

                if (ltrim(strtolower(trim((string) Arr::get($priceRow, 'tld_key', ''))), '.') === $extension) {
                    $row = $priceRow;

                    break;
                }
            }
        }

        if (! is_array($row)) {
            return [
                'price' => null,
                'currency' => null,
            ];
        }

        $currency = filled(Arr::get($row, 'currency')) ? (string) Arr::get($row, 'currency') : null;

        return [
            'price' => $this->normalizeAccountPrice(Arr::get($row, 'price_new'), $currency),
            'currency' => $currency,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resellerAccountPrices(): array
    {
        $cacheKey = 'resellercamp.account_prices.'.md5((string) config('services.resellercamp.base_url').'|'.(string) config('services.resellercamp.reseller_id'));

        try {
            /** @var array<string, mixed> $prices */
            $prices = Cache::remember(
                $cacheKey,
                now()->addMinutes(max(1, (int) config('services.resellercamp.price_cache_ttl_minutes', 60))),
                function (): array {
                    $payload = $this->client->ensureSuccessful(
                        $this->client->get('/account/prices'),
                        'account prices',
                    );

                    $rows = Arr::get($payload, 'data', $payload);

                    return is_array($rows) ? $rows : [];
                },
            );

            return $prices;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizeResourcePayload(array $payload): array
    {
        $data = Arr::get($payload, 'data', $payload);

        return is_array($data) ? $data : [];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extractDnsRecords(array $payload): array
    {
        if (array_is_list($payload)) {
            return array_values(array_filter($payload, static fn (mixed $record): bool => is_array($record)));
        }

        $records = Arr::get($payload, 'data');

        if (is_array($records) && array_is_list($records)) {
            return array_values(array_filter($records, static fn (mixed $record): bool => is_array($record)));
        }

        if (is_array($records)) {
            foreach (['record', 'records'] as $key) {
                if (Arr::has($records, $key) && is_array($records[$key])) {
                    return array_values(array_filter($records[$key], static fn (mixed $record): bool => is_array($record)));
                }
            }
        }

        if (Arr::has($payload, 'record') && is_array($payload['record'])) {
            return array_values(array_filter($payload['record'], static fn (mixed $record): bool => is_array($record)));
        }

        return [];
    }

    /**
     * @return list<string>
     */
    private function searchExtensions(): array
    {
        $extensions = config('services.resellercamp.search_extensions', []);

        if (! is_array($extensions)) {
            return ['com'];
        }

        $normalizedExtensions = array_values(array_filter(array_map(
            static fn (mixed $extension): string => ltrim(strtolower(trim((string) $extension)), '.'),
            $extensions,
        )));

        return $normalizedExtensions !== [] ? $normalizedExtensions : ['com'];
    }

    private function domainId(ManagedDomain $managedDomain): string
    {
        $domainId = trim((string) $managedDomain->registrar_domain_id);

        if ($domainId === '') {
            throw new RuntimeException('ResellerCamp DNS operations require a registrar domain id.');
        }

        return $domainId;
    }

    private function registrarCustomerId(ManagedDomain $managedDomain): ?string
    {
        $customerId = trim((string) $managedDomain->registrar_customer_id);

        return $customerId !== '' ? $customerId : null;
    }

    private function relativeHostname(ManagedDomain $managedDomain, string $name): string
    {
        $normalizedName = trim(strtolower($name), '.');

        if ($normalizedName === '' || $normalizedName === strtolower($managedDomain->domain_name)) {
            return '@';
        }

        $relativeHostname = $this->registrableDomainService->hostRelativeToRegistrableRoot($normalizedName);

        return $relativeHostname ?? $normalizedName;
    }

    private function normalizeNullableString(mixed $value): ?string
    {
        $stringValue = trim((string) $value);

        return $stringValue === '' ? null : $stringValue;
    }

    private function normalizeCountryCode(mixed $value): ?string
    {
        $countryCode = $this->normalizeNullableString($value);

        return $countryCode === null ? null : Str::upper($countryCode);
    }

    private function normalizePhoneCountryCode(array $payload): ?string
    {
        $metadata = Arr::get($payload, 'metadata');

        if (! is_array($metadata)) {
            return null;
        }

        return $this->normalizeNullableString(Arr::get($metadata, 'phone_country_code'));
    }

    private function normalizePhoneNumber(array $payload): ?string
    {
        $phone = preg_replace('/\D+/', '', (string) Arr::get($payload, 'phone', ''));

        return $phone === '' ? null : $phone;
    }

    private function normalizePrice(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\d+$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return null;
    }

    private function normalizeAccountPrice(mixed $value, ?string $currency): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }

        $price = (float) $value;

        if (strtoupper((string) $currency) === 'IDR') {
            $price *= max(1, (int) config('services.resellercamp.price_multiplier', 1000));
        }

        return (int) round($price);
    }
}
