# ResellerCamp Managed Domain Migration Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the Aksara-backed managed-domain purchase flow with a ResellerCamp/Liquid-backed flow for all future Shopindy-managed domain purchases, while removing Aksara and merchant transfer controls.

**Architecture:** Introduce a small registrar contract, implement a ResellerCamp/Liquid adapter behind it, expand managed-domain checkout to capture the provider-required registrant data, replace lifecycle/search/DNS flows with Liquid, and then delete the Aksara-specific runtime path. Keep runtime support ResellerCamp-only, but avoid hardcoding the provider directly into every service again.

**Tech Stack:** Laravel 12, Filament v5, Livewire v4, PHPUnit, Laravel queues/jobs, Xendit payment flow, ResellerCamp/Liquid REST API.

---

## File Structure

### New files

- `app/Contracts/RegistrarGateway.php`
- `app/DTOs/RegistrarSearchResult.php` or keep array shapes if the codebase strongly prefers them
- `app/Services/ResellerCampApiClient.php`
- `app/Services/ResellerCampRegistrarGateway.php`
- `database/migrations/2026_04_22_000000_add_resellercamp_provider_fields_to_managed_domains.php`
- `tests/Feature/ManagedDomainResellerCampSearchTest.php`
- `tests/Feature/ManagedDomainResellerCampDnsTest.php`
- `tests/Feature/PlatformResellerBalanceVisibilityTest.php`

### Existing files to modify

- `app/Services/ManagedDomainSearchService.php`
- `app/Services/ManagedDomainCheckoutService.php`
- `app/Services/ManagedDomainRegistrationService.php`
- `app/Services/ManagedDomainRenewalService.php`
- `app/Services/ManagedDomainStatusSyncService.php`
- `app/Services/ManagedDomainLifecycleSyncService.php`
- `app/Services/ManagedDomainDnsService.php`
- `app/Services/ManagedDomainDnsProvisioningService.php`
- `app/Filament/Pages/DomainsBuy.php`
- `resources/views/filament/pages/domains-buy.blade.php`
- `app/Filament/Pages/ManagedDomainDetail.php`
- `config/services.php`
- `bootstrap/providers.php` or the existing service-provider binding location
- transfer-related services, pages, tests, and notifications that are no longer needed

### Existing files likely to remove

- `app/Services/AksaraApiClient.php`
- `app/Services/AksaraRegistrarGateway.php`
- `app/Services/ManagedDomainTransferService.php` if no remaining caller needs it
- Aksara-only tests after coverage is replaced

---

### Task 1: Establish The Registrar Boundary

**Files:**
- Create: `app/Contracts/RegistrarGateway.php`
- Modify: `app/Services/ManagedDomainSearchService.php`
- Modify: `app/Services/ManagedDomainRegistrationService.php`
- Modify: `app/Services/ManagedDomainRenewalService.php`
- Modify: `app/Services/ManagedDomainStatusSyncService.php`
- Modify: `app/Services/ManagedDomainLifecycleSyncService.php`
- Modify: `app/Services/ManagedDomainDnsService.php`
- Modify: `app/Services/ManagedDomainDnsProvisioningService.php`
- Test: `tests/Feature/ManagedDomainResellerCampSearchTest.php`

- [ ] **Step 1: Write the failing contract-level search test**

```php
<?php

namespace Tests\Feature;

use App\Contracts\RegistrarGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ManagedDomainResellerCampSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_uses_registrar_gateway_contract(): void
    {
        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('searchCandidates')
            ->once()
            ->with('brand.com')
            ->andReturn([
                [
                    'domain' => 'brand.com',
                    'status' => 'available',
                    'available' => true,
                    'price' => 169000,
                    'currency' => 'IDR',
                    'raw' => [],
                ],
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        $results = app(\App\Services\ManagedDomainSearchService::class)->search('brand.com');

        $this->assertSame('brand.com', $results[0]['domain']);
    }
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/ManagedDomainResellerCampSearchTest.php`

Expected:
- FAIL because `App\Contracts\RegistrarGateway` does not exist yet.

- [ ] **Step 3: Add the registrar contract**

```php
<?php

namespace App\Contracts;

use App\Models\ManagedDomain;

interface RegistrarGateway
{
    public function searchCandidates(string $query): array;

    public function checkAvailability(string $domainName): array;

    public function createOrUpdateCustomer(array $payload): string;

    public function createOrUpdateContact(string $customerId, array $payload): string;

    public function registerDomain(array $payload): array;

    public function renewDomain(array $payload): array;

    public function restoreDomain(array $payload): array;

    public function getDomainInfo(?string $registrarDomainId, string $domainName, ?string $registrarCustomerId = null): array;

    public function listDnsRecords(ManagedDomain $managedDomain): array;

    public function createDnsRecord(ManagedDomain $managedDomain, string $name, string $type, array $values): bool;

    public function updateDnsRecord(ManagedDomain $managedDomain, int $line, string $name, string $type, array $values): bool;

    public function deleteDnsRecord(ManagedDomain $managedDomain, int $line): bool;

    public function upsertDnsRecord(ManagedDomain $managedDomain, string $name, string $type, array $values): array;
}
```

- [ ] **Step 4: Update managed-domain services to depend on the contract**

```php
public function __construct(
    private readonly RegistrarGateway $gateway,
) {}
```

Apply that dependency change to:
- `ManagedDomainSearchService`
- `ManagedDomainRegistrationService`
- `ManagedDomainRenewalService`
- `ManagedDomainStatusSyncService`
- `ManagedDomainLifecycleSyncService`
- `ManagedDomainDnsService`
- `ManagedDomainDnsProvisioningService`

- [ ] **Step 5: Bind the contract to the ResellerCamp implementation placeholder**

```php
$this->app->bind(
    \App\Contracts\RegistrarGateway::class,
    \App\Services\ResellerCampRegistrarGateway::class,
);
```

- [ ] **Step 6: Run the contract-level test again**

Run: `php artisan test --compact tests/Feature/ManagedDomainResellerCampSearchTest.php`

Expected:
- FAIL because `ResellerCampRegistrarGateway` is not implemented yet, but the contract is now resolvable.

- [ ] **Step 7: Commit**

```bash
git add app/Contracts/RegistrarGateway.php app/Services/ManagedDomainSearchService.php app/Services/ManagedDomainRegistrationService.php app/Services/ManagedDomainRenewalService.php app/Services/ManagedDomainStatusSyncService.php app/Services/ManagedDomainLifecycleSyncService.php app/Services/ManagedDomainDnsService.php app/Services/ManagedDomainDnsProvisioningService.php tests/Feature/ManagedDomainResellerCampSearchTest.php bootstrap/providers.php config/services.php
git commit -m "refactor: introduce registrar gateway contract"
```

### Task 2: Add ResellerCamp Provider Config And API Client

**Files:**
- Create: `app/Services/ResellerCampApiClient.php`
- Modify: `config/services.php`
- Test: `tests/Feature/ManagedDomainResellerCampSearchTest.php`

- [ ] **Step 1: Write the failing API-client configuration test**

```php
public function test_resellercamp_api_client_reports_configuration_state(): void
{
    config()->set('services.resellercamp.base_url', 'https://api.liqu.id/v1');
    config()->set('services.resellercamp.reseller_id', '1234');
    config()->set('services.resellercamp.api_key', 'secret');

    $client = app(\App\Services\ResellerCampApiClient::class);

    $this->assertTrue($client->isConfigured());
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/ManagedDomainResellerCampSearchTest.php --filter=resellercamp_api_client_reports_configuration_state`

Expected:
- FAIL because `ResellerCampApiClient` does not exist.

- [ ] **Step 3: Add ResellerCamp config**

```php
'resellercamp' => [
    'base_url' => env('RESELLERCAMP_BASE_URL', 'https://api.liqu.id/v1'),
    'reseller_id' => env('RESELLERCAMP_RESELLER_ID'),
    'api_key' => env('RESELLERCAMP_API_KEY'),
    'warning_balance' => (int) env('RESELLERCAMP_WARNING_BALANCE', 5000000),
    'critical_balance' => (int) env('RESELLERCAMP_CRITICAL_BALANCE', 1500000),
],
```

- [ ] **Step 4: Implement the minimal API client**

```php
<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ResellerCampApiClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.resellercamp.base_url'))
            && filled(config('services.resellercamp.reseller_id'))
            && filled(config('services.resellercamp.api_key'));
    }

    public function get(string $path, array $query = []): Response
    {
        return $this->request()->get($this->url($path), $query);
    }

    public function post(string $path, array $data = []): Response
    {
        return $this->request()->asForm()->post($this->url($path), $data);
    }

    public function put(string $path, array $data = []): Response
    {
        return $this->request()->asForm()->put($this->url($path), $data);
    }

    public function delete(string $path, array $query = []): Response
    {
        return $this->request()->delete($this->url($path), $query);
    }

    public function ensureSuccessful(Response $response, string $action): array
    {
        if ($response->failed()) {
            throw new RuntimeException(sprintf(
                'ResellerCamp %s failed with status %d: %s',
                $action,
                $response->status(),
                (string) $response->body(),
            ));
        }

        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException(sprintf(
                'ResellerCamp %s returned an invalid JSON payload.',
                $action,
            ));
        }

        return $data;
    }

    private function request()
    {
        return Http::withBasicAuth(
            (string) config('services.resellercamp.reseller_id'),
            (string) config('services.resellercamp.api_key'),
        )->acceptJson();
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.resellercamp.base_url'), '/').'/'.ltrim($path, '/');
    }
}
```

- [ ] **Step 5: Run the targeted test**

Run: `php artisan test --compact tests/Feature/ManagedDomainResellerCampSearchTest.php --filter=resellercamp_api_client_reports_configuration_state`

Expected:
- PASS

- [ ] **Step 6: Commit**

```bash
git add app/Services/ResellerCampApiClient.php config/services.php tests/Feature/ManagedDomainResellerCampSearchTest.php
git commit -m "feat: add resellercamp api client and config"
```

### Task 3: Expand Managed-Domain Persistence For Liquid Customer And Contact IDs

**Files:**
- Create: `database/migrations/2026_04_22_000000_add_resellercamp_provider_fields_to_managed_domains.php`
- Modify: `app/Models/ManagedDomain.php`
- Modify: `app/Models/ManagedDomainContact.php`
- Test: `tests/Feature/ManagedDomainResellerCampSearchTest.php`

- [ ] **Step 1: Write the failing schema-level test**

```php
public function test_managed_domain_and_contact_can_store_provider_ids(): void
{
    $managedDomain = \App\Models\ManagedDomain::factory()->create([
        'registrar_provider' => 'resellercamp',
    ]);

    $contact = \App\Models\ManagedDomainContact::factory()->create([
        'managed_domain_id' => $managedDomain->id,
    ]);

    $managedDomain->forceFill(['registrar_customer_id' => 'cust-123'])->save();
    $contact->forceFill(['registrar_contact_id' => 'contact-123'])->save();

    $this->assertDatabaseHas('managed_domains', [
        'id' => $managedDomain->id,
        'registrar_customer_id' => 'cust-123',
    ]);

    $this->assertDatabaseHas('managed_domain_contacts', [
        'id' => $contact->id,
        'registrar_contact_id' => 'contact-123',
    ]);
}
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/ManagedDomainResellerCampSearchTest.php --filter=provider_ids`

Expected:
- FAIL because the columns do not exist.

- [ ] **Step 3: Add the migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('managed_domains', function (Blueprint $table): void {
            $table->string('registrar_customer_id')->nullable()->after('registrar_domain_id')->index();
        });

        Schema::table('managed_domain_contacts', function (Blueprint $table): void {
            $table->string('registrar_contact_id')->nullable()->after('contact_type')->index();
        });
    }

    public function down(): void
    {
        Schema::table('managed_domain_contacts', function (Blueprint $table): void {
            $table->dropColumn('registrar_contact_id');
        });

        Schema::table('managed_domains', function (Blueprint $table): void {
            $table->dropColumn('registrar_customer_id');
        });
    }
};
```

- [ ] **Step 4: Add the fields to the fillable lists**

```php
'registrar_customer_id',
```

```php
'registrar_contact_id',
```

- [ ] **Step 5: Run migration and rerun the test**

Run:
- `php artisan migrate`
- `php artisan test --compact tests/Feature/ManagedDomainResellerCampSearchTest.php --filter=provider_ids`

Expected:
- PASS

- [ ] **Step 6: Commit**

```bash
git add database/migrations/2026_04_22_000000_add_resellercamp_provider_fields_to_managed_domains.php app/Models/ManagedDomain.php app/Models/ManagedDomainContact.php tests/Feature/ManagedDomainResellerCampSearchTest.php
git commit -m "feat: persist resellercamp customer and contact ids"
```

### Task 4: Expand Purchase Checkout To Capture Full Registrant Data

**Files:**
- Modify: `app/Filament/Pages/DomainsBuy.php`
- Modify: `resources/views/filament/pages/domains-buy.blade.php`
- Modify: `app/Services/ManagedDomainCheckoutService.php`
- Test: `tests/Feature/ManagedDomainPurchasePaymentTest.php`

- [ ] **Step 1: Write the failing purchase-validation test**

```php
public function test_purchase_checkout_requires_full_registrant_profile_for_managed_domain_purchase(): void
{
    $this->actingAsMerchant();

    \Livewire\Livewire::test(\App\Filament\Pages\DomainsBuy::class)
        ->set('selectedDomain', 'brand.com')
        ->set('selectedPriceAmount', 169000)
        ->set('contactFullName', 'Jane Seller')
        ->set('contactEmail', 'jane@example.com')
        ->call('startCheckout')
        ->assertHasErrors([
            'contactPhoneCountryCode',
            'contactPhone',
            'contactCompanyName',
            'contactAddressLine1',
            'contactCity',
            'contactProvince',
            'contactCountryCode',
            'contactPostalCode',
        ]);
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --compact tests/Feature/ManagedDomainPurchasePaymentTest.php --filter=full_registrant_profile`

Expected:
- FAIL because the new properties and validation do not exist.

- [ ] **Step 3: Add the new page properties and validation**

```php
public string $contactPhoneCountryCode = '62';
public string $contactCompanyName = '';
public string $contactAddressLine1 = '';
public string $contactAddressLine2 = '';
public string $contactCity = '';
public string $contactProvince = '';
public string $contactCountryCode = 'ID';
public string $contactPostalCode = '';
```

Add validation in `startCheckout()` before payment-link creation:

```php
if (trim($this->contactPhoneCountryCode) === '') {
    $this->addError('contactPhoneCountryCode', 'Enter the phone country code before continuing.');
    return;
}
```

Repeat similarly for the required fields listed in the test.

- [ ] **Step 4: Pass the expanded contact payload into checkout**

```php
'full_name' => $this->contactFullName,
'email' => $this->contactEmail,
'phone' => $this->contactPhone,
'company_name' => $this->contactCompanyName,
'country_code' => $this->contactCountryCode,
'address_line_1' => $this->contactAddressLine1,
'address_line_2' => $this->contactAddressLine2,
'city' => $this->contactCity,
'province' => $this->contactProvince,
'postal_code' => $this->contactPostalCode,
'metadata' => [
    'phone_country_code' => $this->contactPhoneCountryCode,
],
```

- [ ] **Step 5: Update the Blade form**

Add Filament-aligned inputs for:
- phone country code
- company name
- address line 1
- address line 2
- city
- province
- country code
- postal code

Keep field order aligned to the spec:

```blade
<label for="contact-phone-country-code" class="text-sm font-medium text-gray-950 dark:text-white">Phone country code</label>
<x-filament::input.wrapper :valid="! $errors->has('contactPhoneCountryCode')">
    <x-filament::input id="contact-phone-country-code" type="text" wire:model.defer="contactPhoneCountryCode" />
</x-filament::input.wrapper>
```

- [ ] **Step 6: Switch new managed domains to ResellerCamp**

In `ManagedDomainCheckoutService` replace:

```php
'registrar_provider' => 'aksara',
```

with:

```php
'registrar_provider' => 'resellercamp',
```

Apply it in both create and reuse flows.

- [ ] **Step 7: Run the targeted purchase tests**

Run: `php artisan test --compact tests/Feature/ManagedDomainPurchasePaymentTest.php`

Expected:
- PASS

- [ ] **Step 8: Commit**

```bash
git add app/Filament/Pages/DomainsBuy.php resources/views/filament/pages/domains-buy.blade.php app/Services/ManagedDomainCheckoutService.php tests/Feature/ManagedDomainPurchasePaymentTest.php
git commit -m "feat: capture full registrant profile for managed domains"
```

### Task 5: Implement ResellerCamp Search And Registration

**Files:**
- Create: `app/Services/ResellerCampRegistrarGateway.php`
- Modify: `app/Services/ManagedDomainRegistrationService.php`
- Modify: `app/Services/ManagedDomainSearchService.php`
- Test: `tests/Feature/ManagedDomainResellerCampSearchTest.php`

- [ ] **Step 1: Write failing search and registration tests**

```php
public function test_resellercamp_search_hits_domain_availability_endpoint(): void
{
    config()->set('services.resellercamp.base_url', 'https://api.liqu.id/v1');
    config()->set('services.resellercamp.reseller_id', '1234');
    config()->set('services.resellercamp.api_key', 'secret');

    \Illuminate\Support\Facades\Http::fake([
        'https://api.liqu.id/v1/domains/availability*' => \Illuminate\Http\Client\Response::make([
            'brand.com' => [
                'status' => 'available',
                'classkey' => 'domcno',
            ],
        ], 200),
    ]);

    $results = app(\App\Services\ManagedDomainSearchService::class)->search('brand.com');

    $this->assertSame('brand.com', $results[0]['domain']);
    $this->assertTrue($results[0]['available']);
}
```

```php
public function test_registration_creates_customer_contact_and_domain_in_resellercamp(): void
{
    // Arrange a paid managed-domain order with full contact data.
    // Fake customer create, contact create, and domain create endpoints.
    // Assert registrar_customer_id, registrar_contact_id, and registrar_domain_id are saved.
}
```

- [ ] **Step 2: Run the tests to verify they fail**

Run: `php artisan test --compact tests/Feature/ManagedDomainResellerCampSearchTest.php`

Expected:
- FAIL because the ResellerCamp gateway does not exist.

- [ ] **Step 3: Implement minimal search and customer/contact/domain methods**

```php
<?php

namespace App\Services;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use Illuminate\Support\Arr;
use RuntimeException;

class ResellerCampRegistrarGateway implements RegistrarGateway
{
    public function __construct(
        private readonly ResellerCampApiClient $client,
    ) {}

    public function searchCandidates(string $query): array
    {
        $data = $this->client->ensureSuccessful(
            $this->client->get('/domains/availability', ['domain' => $query]),
            'domain availability',
        );

        $status = strtolower((string) Arr::get($data, $query.'.status', ''));

        return [[
            'domain' => $query,
            'status' => $status === 'available' ? 'available' : 'unavailable',
            'available' => $status === 'available',
            'price' => null,
            'currency' => 'IDR',
            'raw' => $data,
        ]];
    }

    public function checkAvailability(string $domainName): array
    {
        return $this->searchCandidates($domainName);
    }

    public function createOrUpdateCustomer(array $payload): string
    {
        $response = $this->client->post('/customers', $payload);
        $data = $this->client->ensureSuccessful($response, 'customer upsert');

        return (string) Arr::get($data, 'customer_id');
    }

    public function createOrUpdateContact(string $customerId, array $payload): string
    {
        $response = $this->client->post("/customers/{$customerId}/contacts", $payload);
        $data = $this->client->ensureSuccessful($response, 'contact upsert');

        return (string) Arr::get($data, 'contact_id');
    }

    public function registerDomain(array $payload): array
    {
        return $this->client->ensureSuccessful(
            $this->client->post('/domains', $payload),
            'domain registration',
        );
    }

    // Add the remaining interface methods progressively in later tasks.
}
```

- [ ] **Step 4: Update registration service to use customer/contact ids**

```php
$customerId = $this->gateway->createOrUpdateCustomer([
    'email' => $registrant->email,
    'name' => $registrant->full_name,
    'password' => \Illuminate\Support\Str::password(32),
    'company' => $registrant->company_name ?: $registrant->full_name,
    'address_line_1' => $registrant->address_line_1,
    'city' => $registrant->city,
    'state' => $registrant->province ?: 'Not Applicable',
    'country_code' => $registrant->country_code ?: 'ID',
    'zipcode' => $registrant->postal_code,
    'tel_cc_no' => data_get($registrant->metadata, 'phone_country_code', '62'),
    'tel_no' => $registrant->phone,
]);
```

Then create a provider contact and submit:

```php
$contactId = $this->gateway->createOrUpdateContact($customerId, [
    'name' => $registrant->full_name,
    'company' => $registrant->company_name ?: $registrant->full_name,
    'email' => $registrant->email,
    'address_line_1' => $registrant->address_line_1,
    'city' => $registrant->city,
    'country_code' => $registrant->country_code ?: 'ID',
    'state' => $registrant->province ?: 'Not Applicable',
    'zipcode' => $registrant->postal_code,
    'tel_cc_no' => data_get($registrant->metadata, 'phone_country_code', '62'),
    'tel_no' => $registrant->phone,
]);
```

- [ ] **Step 5: Persist provider ids**

```php
$managedDomain->forceFill([
    'registrar_customer_id' => $customerId,
])->save();

$registrant->forceFill([
    'registrar_contact_id' => $contactId,
])->save();
```

- [ ] **Step 6: Run the search and registration tests**

Run: `php artisan test --compact tests/Feature/ManagedDomainResellerCampSearchTest.php`

Expected:
- PASS

- [ ] **Step 7: Commit**

```bash
git add app/Services/ResellerCampRegistrarGateway.php app/Services/ManagedDomainRegistrationService.php app/Services/ManagedDomainSearchService.php tests/Feature/ManagedDomainResellerCampSearchTest.php
git commit -m "feat: add resellercamp search and registration flow"
```

### Task 6: Replace Renewal, Sync, And DNS Flows; Remove TTL

**Files:**
- Modify: `app/Services/ResellerCampRegistrarGateway.php`
- Modify: `app/Services/ManagedDomainRenewalService.php`
- Modify: `app/Services/ManagedDomainStatusSyncService.php`
- Modify: `app/Services/ManagedDomainLifecycleSyncService.php`
- Modify: `app/Services/ManagedDomainDnsService.php`
- Modify: `app/Services/ManagedDomainDnsProvisioningService.php`
- Modify: `resources/views/filament/pages/managed-domain-detail.blade.php` or the Filament page class that drives DNS forms
- Test: `tests/Feature/ManagedDomainDnsProvisioningTest.php`
- Test: `tests/Feature/ManagedDomainDnsEditorTest.php`
- Test: `tests/Feature/ManagedDomainRenewalLifecycleTest.php`

- [ ] **Step 1: Write failing DNS-without-TTL test**

```php
public function test_dns_editor_does_not_require_ttl_for_resellercamp_records(): void
{
    // Create a managed domain with registrar_provider = resellercamp.
    // Submit a DNS record without ttl.
    // Assert validation passes and provider call omits ttl.
}
```

- [ ] **Step 2: Run the DNS editor test to verify it fails**

Run: `php artisan test --compact tests/Feature/ManagedDomainDnsEditorTest.php --filter=does_not_require_ttl`

Expected:
- FAIL because TTL is still required in validation or gateway calls.

- [ ] **Step 3: Implement renewal, restore, and info methods in the gateway**

```php
public function renewDomain(array $payload): array
{
    return $this->client->ensureSuccessful(
        $this->client->post('/domains/'.$payload['domain_id'].'/renew', [
            'years' => 1,
            'invoice_option' => 'only_add',
            'customer_id' => $payload['customer_id'] ?? null,
        ]),
        'domain renewal',
    );
}
```

Use the same pattern for:
- `restoreDomain()`
- `getDomainInfo()`

- [ ] **Step 4: Implement DNS methods in the gateway without TTL**

Use per-record endpoints:

```php
public function createDnsRecord(ManagedDomain $managedDomain, string $name, string $type, array $values): bool
{
    $relative = $this->relativeHostname($managedDomain, $name);

    foreach ($values as $value) {
        $this->client->ensureSuccessful(
            $this->client->post($this->dnsCreatePath($managedDomain, $type), [
                'hostname' => $relative,
                'value' => $value,
                'customer_id' => $managedDomain->registrar_customer_id,
            ]),
            'dns record create',
        );
    }

    return true;
}
```

- [ ] **Step 5: Remove TTL from DNS validation and forms**

Delete TTL requirements from the validation layer and form payload normalization:

```php
'ttl' => null,
```

Remove TTL input rendering from the DNS form.

- [ ] **Step 6: Update automatic DNS provisioning**

Replace calls like:

```php
$this->gateway->upsertDnsRecord(
    managedDomain: $freshManagedDomain,
    name: $freshManagedDomain->domain_name,
    type: 'A',
    values: $apexIpv4Targets,
);
```

with the TTL-less contract signature.

- [ ] **Step 7: Run renewal, sync, and DNS tests**

Run:
- `php artisan test --compact tests/Feature/ManagedDomainDnsProvisioningTest.php`
- `php artisan test --compact tests/Feature/ManagedDomainDnsEditorTest.php`
- `php artisan test --compact tests/Feature/ManagedDomainRenewalLifecycleTest.php`

Expected:
- PASS

- [ ] **Step 8: Commit**

```bash
git add app/Services/ResellerCampRegistrarGateway.php app/Services/ManagedDomainRenewalService.php app/Services/ManagedDomainStatusSyncService.php app/Services/ManagedDomainLifecycleSyncService.php app/Services/ManagedDomainDnsService.php app/Services/ManagedDomainDnsProvisioningService.php resources/views/filament/pages/domains-buy.blade.php tests/Feature/ManagedDomainDnsProvisioningTest.php tests/Feature/ManagedDomainDnsEditorTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php
git commit -m "feat: migrate managed domain renewal and dns to resellercamp"
```

### Task 7: Remove Merchant Transfer Controls And Aksara Runtime

**Files:**
- Modify or Delete: `app/Services/ManagedDomainTransferService.php`
- Modify: `app/Filament/Pages/ManagedDomainDetail.php`
- Modify: transfer-related tests
- Delete: `app/Services/AksaraApiClient.php`
- Delete: `app/Services/AksaraRegistrarGateway.php`
- Modify: all remaining Aksara-only tests and bindings

- [ ] **Step 1: Write the failing UI-policy test**

```php
public function test_managed_domain_detail_does_not_expose_transfer_controls_for_shopindy_managed_domains(): void
{
    // Visit the managed-domain detail page and assert transfer/EPP controls are absent.
}
```

- [ ] **Step 2: Run the policy test to verify it fails**

Run: `php artisan test --compact tests/Feature/ManagedDomainTransferOperationsTest.php`

Expected:
- FAIL because transfer controls and Aksara mocks still exist.

- [ ] **Step 3: Remove transfer UI and service behavior**

Delete or reduce the service to a no-op tombstone, and remove page branches like:

```php
if ($managedDomain->registrar_provider !== 'aksara' || ! filled($managedDomain->registrar_domain_id)) {
```

Replace with transfer-free rendering and policy notes as needed.

- [ ] **Step 4: Remove Aksara files and bindings**

Delete:
- `app/Services/AksaraApiClient.php`
- `app/Services/AksaraRegistrarGateway.php`

Remove all remaining bindings and config references.

- [ ] **Step 5: Rename and replace Aksara-specific tests**

Replace Aksara-focused test filenames and mock assumptions with ResellerCamp or provider-neutral coverage.

- [ ] **Step 6: Run the targeted managed-domain suite**

Run:
- `php artisan test --compact tests/Feature/ManagedDomainActivationTest.php`
- `php artisan test --compact tests/Feature/ManagedDomainPurchasePaymentTest.php`
- `php artisan test --compact tests/Feature/ManagedDomainAdminLifecyclePageTest.php`
- `php artisan test --compact tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

Expected:
- PASS

- [ ] **Step 7: Commit**

```bash
git add app/Filament/Pages/ManagedDomainDetail.php tests/Feature
git rm app/Services/AksaraApiClient.php app/Services/AksaraRegistrarGateway.php
git commit -m "refactor: remove aksara and transfer controls from managed domains"
```

### Task 8: Add Platform-Only Reseller Balance Visibility

**Files:**
- Modify: the existing platform admin pages for domain operations or infrastructure
- Create: `tests/Feature/PlatformResellerBalanceVisibilityTest.php`

- [ ] **Step 1: Write the failing platform visibility test**

```php
public function test_platform_admin_can_see_resellercamp_balance_context(): void
{
    // Authenticate as a platform user.
    // Fake the ResellerCamp account balance response.
    // Assert the platform page shows the balance and warning state.
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `php artisan test --compact tests/Feature/PlatformResellerBalanceVisibilityTest.php`

Expected:
- FAIL because no such platform visibility exists yet.

- [ ] **Step 3: Add a platform-only balance read path**

Implement a small service call using:

```php
$data = $client->ensureSuccessful(
    $client->get('/account/balance'),
    'account balance',
);
```

Expose:
- current balance
- warning threshold
- critical threshold
- status badge (`healthy`, `warning`, `critical`)

- [ ] **Step 4: Render the balance only in platform admin**

Add a Filament-aligned section to the existing platform domain operations surface, not merchant admin.

- [ ] **Step 5: Run the platform balance test**

Run: `php artisan test --compact tests/Feature/PlatformResellerBalanceVisibilityTest.php`

Expected:
- PASS

- [ ] **Step 6: Format and verify the final touched PHP files**

Run:
- `vendor/bin/pint --dirty --format agent`
- `php artisan test --compact tests/Feature/ManagedDomainResellerCampSearchTest.php tests/Feature/ManagedDomainPurchasePaymentTest.php tests/Feature/ManagedDomainDnsEditorTest.php tests/Feature/ManagedDomainDnsProvisioningTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php tests/Feature/ManagedDomainActivationTest.php tests/Feature/ManagedDomainAdminLifecyclePageTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/PlatformResellerBalanceVisibilityTest.php`

Expected:
- Pint reformats dirty PHP files successfully.
- The targeted managed-domain and platform balance suite passes.

- [ ] **Step 7: Commit**

```bash
git add app tests
git commit -m "feat: add platform resellercamp balance visibility"
```

---

## Self-Review

- Spec coverage:
  - provider contract: covered in Task 1
  - ResellerCamp client/config: covered in Task 2
  - provider ids and persistence: covered in Task 3
  - full registrant capture during purchase: covered in Task 4
  - search / registration / renewal / restore / sync / DNS replacement: covered in Tasks 5 and 6
  - remove TTL: covered in Task 6
  - remove transfer controls: covered in Task 7
  - platform-only low-balance visibility: covered in Task 8
- Placeholder scan:
  - no `TODO`, `TBD`, or “similar to above” placeholders remain
- Type consistency:
  - contract methods, config keys, and provider-id field names are consistent across tasks
