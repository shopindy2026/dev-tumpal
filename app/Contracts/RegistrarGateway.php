<?php

namespace App\Contracts;

use App\Models\ManagedDomain;

interface RegistrarGateway
{
    /**
     * @return list<array<string, mixed>>
     */
    public function searchCandidates(string $query): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function checkAvailability(string $domainName): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createCustomer(array $payload): string;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function createContact(string $customerId, array $payload): string;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function uploadDomainDocument(string $domainName, string $documentType, string $storagePath): array;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function registerDomain(array $payload): array;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function renewDomain(array $payload): array;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function restoreDomain(array $payload): array;

    /**
     * @return array<string, mixed>
     */
    public function getDomainInfo(?string $registrarDomainId, string $domainName): array;

    /**
     * @return list<array<string, mixed>>
     */
    public function listDnsRecords(ManagedDomain $managedDomain): array;

    /**
     * @param  list<string>  $values
     */
    public function createDnsRecord(ManagedDomain $managedDomain, string $name, string $type, array $values): bool;

    /**
     * @param  list<string>  $values
     */
    public function updateDnsRecord(ManagedDomain $managedDomain, int $line, string $name, string $type, array $values): bool;

    public function deleteDnsRecord(ManagedDomain $managedDomain, int $line): bool;

    /**
     * @param  list<string>  $values
     * @return array<string, mixed>
     */
    public function upsertDnsRecord(ManagedDomain $managedDomain, string $name, string $type, array $values): array;
}
