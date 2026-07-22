<?php

namespace App\Services;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainContact;
use App\Models\ManagedDomainDocument;
use App\Models\ManagedDomainOrder;
use App\Models\Store;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManagedDomainCheckoutService
{
    public function __construct(
        private readonly RegistrarGateway $registrarGateway,
    ) {}

    /**
     * @param  array{
     *     full_name: string,
     *     email?: ?string,
     *     phone?: ?string,
     *     company_name?: ?string,
     *     country_code?: ?string,
     *     address_line_1?: ?string,
     *     address_line_2?: ?string,
     *     city?: ?string,
     *     province?: ?string,
     *     postal_code?: ?string,
     *     identity_document_type?: ?string,
     *     identity_document_number?: ?string,
     *     metadata?: array<string, mixed>
     * } $contact
     * @param  array<int, array{
     *     document_type: string,
     *     storage_path: string,
     *     review_status?: string,
     *     review_notes?: ?string,
     *     uploaded_at?: Carbon|string|null,
     *     managed_domain_contact_id?: int|null
     * }> $documents
     * @return array{
     *     managedDomain: ManagedDomain,
     *     order: ManagedDomainOrder,
     *     contact: ManagedDomainContact,
     *     documents: array<int, ManagedDomainDocument>
     * }
     */
    public function startInitialPurchase(
        Store $store,
        string $domainName,
        int $amount,
        string $currency,
        array $contact,
        array $documents,
    ): array {
        $normalizedDomainName = $this->normalizeDomainNameOrFail($domainName);
        $normalizedCurrency = $this->normalizeCurrencyOrFail($currency);
        $normalizedContact = $this->normalizeContactOrFail($contact);
        $normalizedDocuments = $this->normalizeDocumentsOrFail($documents);
        $authoritativeAmount = $this->authoritativeAmountOrFail($normalizedDomainName, $normalizedCurrency);

        try {
            return $this->performInitialPurchase(
                $store,
                $normalizedDomainName,
                $authoritativeAmount,
                $normalizedCurrency,
                $normalizedContact,
                $normalizedDocuments,
            );
        } catch (QueryException $exception) {
            if (! $this->isManagedDomainUniqueConstraintViolation($exception)) {
                throw $exception;
            }

            $existingManagedDomain = $this->findExistingManagedDomainForCollision($normalizedDomainName);

            if ($existingManagedDomain !== null && (int) $existingManagedDomain->store_id !== (int) $store->id) {
                if ($this->releaseStaleManagedDomainClaim($existingManagedDomain)) {
                    return $this->performInitialPurchase(
                        $store,
                        $normalizedDomainName,
                        $authoritativeAmount,
                        $normalizedCurrency,
                        $normalizedContact,
                        $normalizedDocuments,
                    );
                }

                throw ValidationException::withMessages([
                    'domain_name' => 'This domain is already being prepared for a different store.',
                ]);
            }

            if ($existingManagedDomain === null) {
                throw ValidationException::withMessages([
                    'domain_name' => 'This domain is already being prepared. Please refresh and try again.',
                ]);
            }

            return $this->performInitialPurchase(
                $store,
                $normalizedDomainName,
                $authoritativeAmount,
                $normalizedCurrency,
                $normalizedContact,
                $normalizedDocuments,
            );
        }
    }

    /**
     * @param  array<string, mixed>  $contact
     * @param  array<int, array<string, mixed>>  $documents
     * @return array{
     *     managedDomain: ManagedDomain,
     *     order: ManagedDomainOrder,
     *     contact: ManagedDomainContact,
     *     documents: array<int, ManagedDomainDocument>
     * }
     */
    protected function performInitialPurchase(
        Store $store,
        string $normalizedDomainName,
        int $amount,
        string $currency,
        array $contact,
        array $documents,
    ): array {
        return DB::transaction(function () use ($store, $normalizedDomainName, $amount, $currency, $contact, $documents): array {
            $managedDomain = ManagedDomain::query()
                ->where('domain_name', $normalizedDomainName)
                ->lockForUpdate()
                ->first();

            if ($managedDomain !== null && (int) $managedDomain->store_id !== (int) $store->id) {
                if ($this->releaseStaleManagedDomainClaim($managedDomain)) {
                    $managedDomain = null;
                }
            }

            if ($managedDomain !== null && (int) $managedDomain->store_id !== (int) $store->id) {
                throw ValidationException::withMessages([
                    'domain_name' => 'This domain is already being prepared for a different store.',
                ]);
            }

            if ($managedDomain !== null && ! $this->isReusableManagedDomain($managedDomain)) {
                throw ValidationException::withMessages([
                    'domain_name' => 'This domain is already active or in progress and cannot be restarted from checkout.',
                ]);
            }

            if ($managedDomain === null) {
                $managedDomain = ManagedDomain::query()->create([
                    'store_id' => $store->id,
                    'domain_name' => $normalizedDomainName,
                    'registrar_provider' => 'resellercamp',
                    'registrar_domain_id' => null,
                    'lifecycle_status' => 'pending_payment',
                    'is_storefront_ready' => false,
                    'activated_at' => null,
                    'registration_expires_at' => null,
                    'last_synced_at' => null,
                    'failure_reason' => null,
                ]);
            } else {
                $managedDomain->forceFill([
                    'lifecycle_status' => 'pending_payment',
                    'is_storefront_ready' => false,
                    'registrar_domain_id' => null,
                    'activated_at' => null,
                    'registration_expires_at' => null,
                    'last_synced_at' => null,
                    'failure_reason' => null,
                ])->save();
            }

            $order = $this->upsertAuthoritativeDraftOrder(
                $managedDomain,
                $amount,
                $currency,
            );
            $this->cleanupDuplicateDraftOrders($managedDomain, $order);

            $contactRecord = $this->upsertRegistrantContact($managedDomain, $contact);
            $createdDocuments = $this->replaceDraftDocuments($managedDomain, $documents, $contactRecord);
            $this->cleanupDuplicateRegistrantContacts(
                $managedDomain,
                $contactRecord,
                true,
            );

            return [
                'managedDomain' => $managedDomain->fresh(),
                'order' => $order->fresh(),
                'contact' => $contactRecord->fresh(),
                'documents' => array_map(
                    static fn (ManagedDomainDocument $document): ManagedDomainDocument => $document->fresh(),
                    $createdDocuments,
                ),
            ];
        });
    }

    private function normalizeDomainNameOrFail(string $domainName): string
    {
        $normalized = $this->normalizeDomainInput($domainName);

        if (! $this->isValidDomainName($normalized)) {
            throw ValidationException::withMessages([
                'domain_name' => 'Enter a valid domain such as brand.com.',
            ]);
        }

        return $normalized;
    }

    private function authoritativeAmountOrFail(string $domainName, string $currency): int
    {
        $candidate = collect($this->registrarGateway->checkAvailability($domainName))
            ->first(fn (array $row): bool => strtolower((string) ($row['domain'] ?? '')) === $domainName);

        if (! is_array($candidate)) {
            throw ValidationException::withMessages([
                'selectedDomain' => 'This domain could not be verified. Search again and reselect it.',
            ]);
        }

        if (($candidate['available'] ?? false) !== true) {
            throw ValidationException::withMessages([
                'selectedDomain' => 'This domain is no longer available. Search again and choose another domain.',
            ]);
        }

        $candidateCurrency = strtoupper(trim((string) ($candidate['currency'] ?? '')));

        if ($candidateCurrency !== $currency) {
            throw ValidationException::withMessages([
                'selectedPriceAmount' => 'The selected domain is not priced in '.$currency.'. Search again and reselect it.',
            ]);
        }

        $price = (int) ($candidate['price'] ?? 0);

        if ($price <= 0) {
            throw ValidationException::withMessages([
                'selectedPriceAmount' => 'The selected domain is missing its purchase price. Search again and reselect it.',
            ]);
        }

        return $price;
    }

    /**
     * @param  array<string, mixed>  $contact
     * @return array<string, mixed>
     */
    private function contactPayload(array $contact): array
    {
        return [
            'full_name' => trim((string) Arr::get($contact, 'full_name', '')),
            'email' => $this->normalizeNullableString(Arr::get($contact, 'email'), true),
            'phone' => $this->normalizeNullableString(Arr::get($contact, 'phone')),
            'company_name' => $this->normalizeNullableString(Arr::get($contact, 'company_name')),
            'country_code' => $this->normalizeNullableString(Arr::get($contact, 'country_code'), true),
            'address_line_1' => $this->normalizeNullableString(Arr::get($contact, 'address_line_1')),
            'address_line_2' => $this->normalizeNullableString(Arr::get($contact, 'address_line_2')),
            'city' => $this->normalizeNullableString(Arr::get($contact, 'city')),
            'province' => $this->normalizeNullableString(Arr::get($contact, 'province')),
            'postal_code' => $this->normalizeNullableString(Arr::get($contact, 'postal_code')),
            'identity_document_type' => $this->normalizeNullableString(Arr::get($contact, 'identity_document_type')),
            'identity_document_number' => $this->normalizeNullableString(Arr::get($contact, 'identity_document_number')),
            'metadata' => Arr::get($contact, 'metadata'),
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    private function documentPayload(array $document): array
    {
        return [
            'document_type' => trim((string) Arr::get($document, 'document_type', '')),
            'storage_path' => trim((string) Arr::get($document, 'storage_path', '')),
            'review_status' => trim((string) Arr::get($document, 'review_status', 'pending')) ?: 'pending',
            'review_notes' => $this->normalizeNullableString(Arr::get($document, 'review_notes')),
            'uploaded_at' => Arr::get($document, 'uploaded_at', now()),
        ];
    }

    private function normalizeNullableString(mixed $value, bool $lowercase = false): ?string
    {
        $stringValue = trim((string) $value);

        if ($lowercase) {
            $stringValue = Str::lower($stringValue);
        }

        return $stringValue === '' ? null : $stringValue;
    }

    private function normalizeDomainInput(string $value): string
    {
        $value = trim(Str::lower($value));

        if ($value === '') {
            return '';
        }

        if (! str_contains($value, '://')) {
            $value = 'https://'.$value;
        }

        $parsedUrl = parse_url($value);
        $hostname = is_array($parsedUrl) ? (string) ($parsedUrl['host'] ?? '') : '';

        return trim($hostname !== '' ? $hostname : $value, '.');
    }

    private function normalizeCurrencyOrFail(string $currency): string
    {
        $normalizedCurrency = strtoupper(trim($currency));

        if ($normalizedCurrency === '' || preg_match('/^[A-Z]{3}$/', $normalizedCurrency) !== 1) {
            throw ValidationException::withMessages([
                'currency' => 'Enter a valid 3-letter currency code.',
            ]);
        }

        return $normalizedCurrency;
    }

    /**
     * @param  array<string, mixed>  $contact
     * @return array<string, mixed>
     */
    private function normalizeContactOrFail(array $contact): array
    {
        $normalizedContact = $this->contactPayload($contact);

        if ($normalizedContact['full_name'] === '') {
            throw ValidationException::withMessages([
                'full_name' => 'Enter the registrant name.',
            ]);
        }

        return $normalizedContact;
    }

    /**
     * @param  array<int, array<string, mixed>>  $documents
     * @return array<int, array<string, mixed>>
     */
    private function normalizeDocumentsOrFail(array $documents): array
    {
        $normalizedDocuments = [];

        foreach ($documents as $index => $document) {
            $normalizedDocument = $this->documentPayload($document);

            if ($normalizedDocument['document_type'] === '') {
                throw ValidationException::withMessages([
                    "documents.$index.document_type" => 'Enter a document type.',
                ]);
            }

            if ($normalizedDocument['storage_path'] === '') {
                throw ValidationException::withMessages([
                    "documents.$index.storage_path" => 'Enter a document storage path.',
                ]);
            }

            $normalizedDocuments[] = $normalizedDocument;
        }

        return $normalizedDocuments;
    }

    private function upsertAuthoritativeDraftOrder(
        ManagedDomain $managedDomain,
        int $amount,
        string $currency,
    ): ManagedDomainOrder {
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Enter a purchase amount greater than zero.',
            ]);
        }

        $order = $managedDomain->orders()
            ->where('order_type', 'initial_purchase')
            ->where('payment_status', 'awaiting_payment')
            ->where('order_status', 'awaiting_payment')
            ->latest('id')
            ->lockForUpdate()
            ->first();

        if ($order === null) {
            return $managedDomain->orders()->create([
                'order_type' => 'initial_purchase',
                'currency' => $currency,
                'amount' => $amount,
                'payment_status' => 'awaiting_payment',
                'order_status' => 'awaiting_payment',
                'payment_reference' => null,
                'registrar_invoice_reference' => null,
                'paid_at' => null,
                'failed_at' => null,
                'failure_reason' => null,
            ]);
        }

        $order->forceFill([
            'currency' => $currency,
            'amount' => $amount,
            'payment_status' => 'awaiting_payment',
            'order_status' => 'awaiting_payment',
            'payment_reference' => null,
            'registrar_invoice_reference' => null,
            'paid_at' => null,
            'failed_at' => null,
            'failure_reason' => null,
        ])->save();

        return $order;
    }

    private function cleanupDuplicateDraftOrders(
        ManagedDomain $managedDomain,
        ManagedDomainOrder $order,
    ): void {
        $managedDomain->orders()
            ->where('order_type', 'initial_purchase')
            ->where('payment_status', 'awaiting_payment')
            ->where('order_status', 'awaiting_payment')
            ->whereKeyNot($order->getKey())
            ->delete();
    }

    /**
     * @param  array<string, mixed>  $contact
     */
    private function upsertRegistrantContact(ManagedDomain $managedDomain, array $contact): ManagedDomainContact
    {
        $contactRecord = $managedDomain->contacts()
            ->where('contact_type', 'registrant')
            ->latest('id')
            ->first();

        if ($contactRecord === null) {
            return $managedDomain->contacts()->create(array_merge(
                $contact,
                [
                    'contact_type' => 'registrant',
                ],
            ));
        }

        $contactRecord->forceFill(array_merge(
            $contact,
            [
                'contact_type' => 'registrant',
            ],
        ))->save();

        return $contactRecord;
    }

    /**
     * @param  array<int, array<string, mixed>>  $documents
     * @return array<int, ManagedDomainDocument>
     */
    private function replaceDraftDocuments(
        ManagedDomain $managedDomain,
        array $documents,
        ManagedDomainContact $contactRecord,
    ): array {
        if ($documents === []) {
            $managedDomain->documents()->update([
                'managed_domain_contact_id' => $contactRecord->id,
            ]);

            return $managedDomain->documents()
                ->orderBy('id')
                ->get()
                ->all();
        }

        $managedDomain->documents()->delete();

        $createdDocuments = [];

        foreach ($documents as $document) {
            $createdDocuments[] = $managedDomain->documents()->create(array_merge(
                $this->documentPayload($document),
                [
                    'managed_domain_contact_id' => $contactRecord->id,
                ],
            ));
        }

        return $createdDocuments;
    }

    private function cleanupDuplicateRegistrantContacts(
        ManagedDomain $managedDomain,
        ManagedDomainContact $contactRecord,
        bool $documentsWereReplaced,
    ): void {
        if (! $documentsWereReplaced) {
            return;
        }

        $managedDomain->contacts()
            ->where('contact_type', 'registrant')
            ->whereKeyNot($contactRecord->getKey())
            ->delete();
    }

    private function isReusableManagedDomain(ManagedDomain $managedDomain): bool
    {
        return in_array($managedDomain->lifecycle_status, [
            'draft',
            'pending_payment',
            'failed',
        ], true);
    }

    private function releaseStaleManagedDomainClaim(ManagedDomain $managedDomain): bool
    {
        if (! $this->isStaleReleasableManagedDomain($managedDomain)) {
            return false;
        }

        $managedDomain->documents()->delete();
        $managedDomain->contacts()->delete();
        $managedDomain->orders()->delete();
        $managedDomain->events()->delete();
        $managedDomain->billingCycles()->delete();
        $managedDomain->delete();

        return true;
    }

    private function isStaleReleasableManagedDomain(ManagedDomain $managedDomain): bool
    {
        if (! in_array($managedDomain->lifecycle_status, ['draft', 'pending_payment'], true)) {
            return false;
        }

        if (filled($managedDomain->registrar_domain_id)) {
            return false;
        }

        if ($managedDomain->created_at === null || $managedDomain->created_at->gt($this->pendingClaimCutoff())) {
            return false;
        }

        return ! $managedDomain->orders()
            ->where(function ($query): void {
                $query->where('payment_status', 'paid')
                    ->orWhereIn('order_status', ['paid', 'submitting', 'completed']);
            })
            ->exists();
    }

    private function pendingClaimCutoff(): Carbon
    {
        return now()->subMinutes(max(1, (int) config('services.domain_claims.pending_ttl_minutes', 120)));
    }

    private function isValidDomainName(string $domainName): bool
    {
        return (bool) preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domainName);
    }

    private function isManagedDomainUniqueConstraintViolation(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        foreach ([
            'managed_domains.domain_name',
            'managed_domains_domain_name_unique',
            'duplicate entry',
            'unique constraint failed: managed_domains.domain_name',
        ] as $needle) {
            if (str_contains($message, $needle)) {
                return true;
            }
        }

        return false;
    }

    protected function findExistingManagedDomainForCollision(string $domainName): ?ManagedDomain
    {
        return ManagedDomain::query()
            ->where('domain_name', $domainName)
            ->first();
    }
}
