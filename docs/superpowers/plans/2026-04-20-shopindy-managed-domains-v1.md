# Shopindy Managed Domains V1 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Let merchants use their Shopindy identity domain, buy a domain from Shopindy through Aksara, or connect a BYO domain, with active storefront hostnames continuing to flow only through `store_domains`.

**Architecture:** Add a new managed-domain domain model for Shopindy-sold domains and keep `store_domains` as the storefront routing truth. Reuse the existing Xendit webhook/payment-link patterns for the initial purchase payment, then submit registrar registration asynchronously and only activate the hostname into `store_domains` once the domain is actually storefront-ready.

**Tech Stack:** Laravel 12, Eloquent, Filament v5 pages, Blade views, queued jobs, scheduled Artisan commands, PHPUnit feature tests, Xendit session payment links, Aksara API integration

---

## File structure and responsibilities

- Create `database/migrations/2026_04_20_120000_create_managed_domains_table.php`
  - registrar-owned domain lifecycle state for Shopindy-purchased domains
- Create `database/migrations/2026_04_20_120100_create_managed_domain_orders_table.php`
  - initial purchase order and commercial status
- Create `database/migrations/2026_04_20_120200_create_managed_domain_contacts_table.php`
  - registrant/contact snapshots per managed domain
- Create `database/migrations/2026_04_20_120300_create_managed_domain_documents_table.php`
  - KTP/company/supporting document storage and review status
- Create `database/migrations/2026_04_20_120400_create_managed_domain_events_table.php`
  - append-only registrar/payment/audit events
- Create `database/migrations/2026_04_20_120500_add_managed_domain_link_to_store_domains_table.php`
  - nullable `managed_domain_id` link from runtime storefront domains back to managed purchases
- Create `app/Models/ManagedDomain.php`
  - Eloquent model for Shopindy-managed domains
- Create `app/Models/ManagedDomainOrder.php`
  - Eloquent model for initial purchase orders
- Create `app/Models/ManagedDomainContact.php`
  - Eloquent model for registrant/admin contact snapshots
- Create `app/Models/ManagedDomainDocument.php`
  - Eloquent model for uploaded documents
- Create `app/Models/ManagedDomainEvent.php`
  - Eloquent model for audit/event history
- Create `database/factories/ManagedDomainFactory.php`
  - test factory for managed-domain lifecycle rows
- Create `database/factories/ManagedDomainOrderFactory.php`
  - test factory for initial purchase orders
- Modify `app/Models/StoreDomain.php`
  - add relation to `ManagedDomain`, source helpers, and domain-source labeling helpers
- Modify `app/Services/HandleSuggestionService.php`
  - read identity suffix from config instead of hardcoding `localhost`
- Modify `app/Services/CreateStoreService.php`
  - keep identity-domain creation but use the configurable suffix
- Modify `config/app.php`
  - add `identity_domain_suffix`
- Modify `config/services.php`
  - add `aksara` credentials and base URLs
- Create `app/Services/AksaraApiClient.php`
  - OAuth token acquisition and HTTP wrapper
- Create `app/Services/AksaraRegistrarGateway.php`
  - translate Shopindy registrar operations into Aksara requests
- Create `app/Services/ManagedDomainSearchService.php`
  - search availability and price candidates
- Create `app/Services/ManagedDomainCheckoutService.php`
  - draft/create `managed_domain_orders`, contact snapshots, and `managed_domains`
- Create `database/migrations/2026_04_20_120600_add_payment_link_fields_to_managed_domain_orders_table.php`
  - add payment-link metadata once the real purchase flow is introduced
- Create `app/Services/CreateManagedDomainOrderPaymentLinkService.php`
  - create Xendit payment link for the initial purchase
- Create `app/Services/FinalizeManagedDomainOrderPaymentService.php`
  - mark order paid and queue registrar submission after webhook confirmation
- Create `app/Services/ManagedDomainRegistrationService.php`
  - submit registration and document uploads to Aksara
- Create `app/Services/ManagedDomainStatusSyncService.php`
  - poll Aksara and reconcile lifecycle state
- Create `app/Services/ManagedDomainActivationService.php`
  - create/activate linked `store_domains` only when ready
- Create `app/Services/ExternalDomainConnectionService.php`
  - own BYO domain validation, DNS instruction truth, and verification
- Create `app/Jobs/SubmitManagedDomainRegistrationJob.php`
  - async registrar submission after payment
- Create `app/Jobs/SyncManagedDomainStatusJob.php`
  - poll Aksara for non-final managed domains
- Create `app/Jobs/VerifyExternalDomainJob.php`
  - retryable BYO verification job
- Modify `app/Services/StoreDomainManagementService.php`
  - delegate BYO flows to `ExternalDomainConnectionService`, keep DNS instructions in one place, and stop pretending custom-domain verification is the registrar flow
- Modify `app/Services/AddCustomDomainService.php`
  - treat this as BYO connection only
- Modify `app/Services/RetryStoreDomainVerificationService.php`
  - use real BYO verification status projection rather than the current fake local ladder
- Modify `app/Http/Controllers/Admin/DomainController.php`
  - keep controller routes for BYO domain add/retry/set-primary/remove
- Modify `app/Services/ProcessWebhookEventService.php`
  - resolve and finalize `managed_domain_orders` when Xendit webhooks arrive
- Modify `routes/console.php`
  - add a managed-domain sync command for polling
- Create `app/Filament/Pages/DomainsBuy.php`
  - search, select, contact capture, document upload, and payment start
- Create `app/Filament/Pages/ManagedDomainDetail.php`
  - pending purchase/provisioning/status page for Shopindy-managed domains
- Modify `app/Filament/Pages/Domains.php`
  - show identity domain, primary domain, domain health, and the three domain choices
- Modify `app/Filament/Pages/DomainsAdd.php`
  - repurpose as “Connect existing domain”
- Modify `app/Filament/Pages/DomainsDetail.php`
  - show source label and shared domain-state messaging
- Create `resources/views/filament/pages/domains-buy.blade.php`
  - merchant purchase flow UI
- Create `resources/views/filament/pages/managed-domain-detail.blade.php`
  - merchant managed-domain status UI
- Modify `resources/views/filament/pages/domains.blade.php`
  - overview and choice cards
- Modify `resources/views/filament/pages/domains-add.blade.php`
  - BYO copy and DNS setup messaging
- Modify `resources/views/filament/pages/domains-detail.blade.php`
  - source-aware detail messaging
- Modify `tests/Feature/MerchantOnboardingTest.php`
  - identity domain creation now uses configurable suffix
- Modify `tests/Feature/TenantDomainResolutionTest.php`
  - runtime domain resolution continues to work with linked managed domains
- Modify `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
  - merchant domains UI reflects the three-path overview and source/status labels
- Create `tests/Feature/ManagedDomainsV1CoreTest.php`
  - schema, relationships, identity/BYO/managed separation
- Create `tests/Feature/ManagedDomainAksaraSearchTest.php`
  - Aksara auth + search + checkout-draft behavior
- Create `tests/Feature/ManagedDomainPurchasePaymentTest.php`
  - payment-link creation and webhook finalization for managed-domain orders
- Create `tests/Feature/ManagedDomainActivationTest.php`
  - document upload, registrar sync, activation into `store_domains`, and BYO verification behavior

### Task 1: Add the managed-domain persistence layer without changing storefront routing truth

**Files:**
- Create: `database/migrations/2026_04_20_120000_create_managed_domains_table.php`
- Create: `database/migrations/2026_04_20_120100_create_managed_domain_orders_table.php`
- Create: `database/migrations/2026_04_20_120200_create_managed_domain_contacts_table.php`
- Create: `database/migrations/2026_04_20_120300_create_managed_domain_documents_table.php`
- Create: `database/migrations/2026_04_20_120400_create_managed_domain_events_table.php`
- Create: `database/migrations/2026_04_20_120500_add_managed_domain_link_to_store_domains_table.php`
- Create: `app/Models/ManagedDomain.php`
- Create: `app/Models/ManagedDomainOrder.php`
- Create: `app/Models/ManagedDomainContact.php`
- Create: `app/Models/ManagedDomainDocument.php`
- Create: `app/Models/ManagedDomainEvent.php`
- Create: `database/factories/ManagedDomainFactory.php`
- Create: `database/factories/ManagedDomainOrderFactory.php`
- Modify: `app/Models/StoreDomain.php`
- Test: `tests/Feature/ManagedDomainsV1CoreTest.php`

- [ ] **Step 1: Write the failing persistence and relationship tests**

```php
public function test_managed_domain_purchase_stays_out_of_store_domains_until_activation(): void
{
    $store = Store::factory()->create([
        'handle' => 'tokoku',
    ]);

    StoreDomain::query()->create([
        'store_id' => $store->id,
        'hostname' => 'tokoku.localhost',
        'type' => StoreDomain::TYPE_IDENTITY,
        'is_primary' => true,
        'status' => StoreDomain::STATUS_ACTIVE,
        'is_apex' => false,
    ]);

    $managedDomain = ManagedDomain::query()->create([
        'store_id' => $store->id,
        'domain_name' => 'brand.com',
        'registrar_provider' => 'aksara',
        'registrar_domain_id' => null,
        'lifecycle_status' => 'pending_payment',
        'is_storefront_ready' => false,
    ]);

    $this->assertDatabaseHas('managed_domains', [
        'id' => $managedDomain->id,
        'domain_name' => 'brand.com',
    ]);

    $this->assertDatabaseMissing('store_domains', [
        'hostname' => 'brand.com',
    ]);
}

public function test_store_domain_can_link_back_to_managed_domain_without_changing_identity_or_byo_behavior(): void
{
    $store = Store::factory()->create([
        'handle' => 'tokoku',
    ]);

    $managedDomain = ManagedDomain::query()->create([
        'store_id' => $store->id,
        'domain_name' => 'brand.com',
        'registrar_provider' => 'aksara',
        'registrar_domain_id' => 'aks-123',
        'lifecycle_status' => 'active',
        'is_storefront_ready' => true,
    ]);

    $storeDomain = StoreDomain::query()->create([
        'store_id' => $store->id,
        'hostname' => 'brand.com',
        'type' => StoreDomain::TYPE_CUSTOM,
        'managed_domain_id' => $managedDomain->id,
        'is_primary' => false,
        'status' => StoreDomain::STATUS_ACTIVE,
        'is_apex' => true,
    ]);

    $this->assertTrue($storeDomain->managedDomain()->exists());
    $this->assertSame('brand.com', $storeDomain->managedDomain?->domain_name);
}
```

- [ ] **Step 2: Run the new core test and confirm it fails**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainsV1CoreTest.php
```

Expected:

```text
FAIL  Tests\Feature\ManagedDomainsV1CoreTest
  Base table or view not found: managed_domains
```

- [ ] **Step 3: Create the tables, models, and `StoreDomain` link**

```php
Schema::create('managed_domains', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
    $table->string('domain_name')->unique();
    $table->string('registrar_provider', 50);
    $table->string('registrar_domain_id')->nullable()->index();
    $table->string('lifecycle_status', 50);
    $table->boolean('is_storefront_ready')->default(false);
    $table->timestamp('activated_at')->nullable();
    $table->timestamp('registration_expires_at')->nullable();
    $table->timestamp('last_synced_at')->nullable();
    $table->text('failure_reason')->nullable();
    $table->timestamps();
});
```

```php
Schema::create('managed_domain_orders', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
    $table->foreignId('managed_domain_id')->nullable()->constrained('managed_domains')->nullOnDelete();
    $table->string('domain_name');
    $table->string('order_type', 40)->default('initial_purchase');
    $table->string('currency', 3)->default('IDR');
    $table->unsignedBigInteger('amount');
    $table->string('payment_status', 40)->default('awaiting_payment');
    $table->string('order_status', 40)->default('draft');
    $table->string('payment_reference')->nullable()->index();
    $table->string('registrar_invoice_reference')->nullable();
    $table->timestamp('paid_at')->nullable();
    $table->timestamp('failed_at')->nullable();
    $table->text('failure_reason')->nullable();
    $table->timestamps();
});
```

```php
Schema::table('store_domains', function (Blueprint $table): void {
    $table->foreignId('managed_domain_id')
        ->nullable()
        ->after('store_id')
        ->constrained('managed_domains')
        ->nullOnDelete();

    $table->index(['store_id', 'managed_domain_id']);
});
```

```php
class StoreDomain extends Model
{
    public function managedDomain(): BelongsTo
    {
        return $this->belongsTo(ManagedDomain::class);
    }

    public function isIdentityDomain(): bool
    {
        return $this->type === self::TYPE_IDENTITY;
    }

    public function sourceLabel(): string
    {
        if ($this->isIdentityDomain()) {
            return 'Identity';
        }

        return $this->managed_domain_id !== null ? 'Shopindy managed' : 'BYO';
    }
}
```

```php
class ManagedDomainFactory extends Factory
{
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'domain_name' => fake()->unique()->domainName(),
            'registrar_provider' => 'aksara',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'draft',
            'is_storefront_ready' => false,
            'activated_at' => null,
            'registration_expires_at' => null,
            'last_synced_at' => null,
            'failure_reason' => null,
        ];
    }
}
```

```php
class ManagedDomainOrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'store_id' => Store::factory(),
            'managed_domain_id' => ManagedDomain::factory(),
            'domain_name' => fake()->unique()->domainName(),
            'order_type' => 'initial_purchase',
            'currency' => 'IDR',
            'amount' => 175000,
            'payment_status' => 'awaiting_payment',
            'order_status' => 'awaiting_payment',
        ];
    }
}
```

- [ ] **Step 4: Re-run the core test and confirm it passes**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainsV1CoreTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainsV1CoreTest
```

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_04_20_120000_create_managed_domains_table.php database/migrations/2026_04_20_120100_create_managed_domain_orders_table.php database/migrations/2026_04_20_120200_create_managed_domain_contacts_table.php database/migrations/2026_04_20_120300_create_managed_domain_documents_table.php database/migrations/2026_04_20_120400_create_managed_domain_events_table.php database/migrations/2026_04_20_120500_add_managed_domain_link_to_store_domains_table.php database/factories/ManagedDomainFactory.php database/factories/ManagedDomainOrderFactory.php app/Models/ManagedDomain.php app/Models/ManagedDomainOrder.php app/Models/ManagedDomainContact.php app/Models/ManagedDomainDocument.php app/Models/ManagedDomainEvent.php app/Models/StoreDomain.php tests/Feature/ManagedDomainsV1CoreTest.php
git commit -m "feat: add managed domain persistence layer"
```

### Task 2: Make the identity domain configurable and keep the identity/BYO/runtime rules stable

**Files:**
- Modify: `config/app.php`
- Modify: `app/Services/HandleSuggestionService.php`
- Modify: `app/Services/CreateStoreService.php`
- Modify: `tests/Feature/MerchantOnboardingTest.php`
- Modify: `tests/Feature/TenantDomainResolutionTest.php`

- [ ] **Step 1: Write the failing identity-domain configuration tests**

```php
public function test_create_store_uses_the_configured_identity_domain_suffix(): void
{
    config()->set('app.identity_domain_suffix', 'shopindy.test');

    $user = User::factory()->create();

    $this->actingAs($user)->post('/admin/create-store', [
        'store_name' => 'Tokoku',
        'store_handle' => 'tokoku',
    ])->assertRedirect('/admin/onboarding');

    $this->assertDatabaseHas('store_domains', [
        'hostname' => 'tokoku.shopindy.test',
        'type' => 'identity',
    ]);
}

public function test_unknown_hostname_is_still_not_treated_as_a_storefront_domain(): void
{
    config()->set('app.identity_domain_suffix', 'shopindy.test');

    $response = $this->get('http://unknown-shop.shopindy.test/');

    $response->assertNotFound();
}
```

- [ ] **Step 2: Run the onboarding and tenant tests and confirm failure**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/MerchantOnboardingTest.php tests/Feature/TenantDomainResolutionTest.php
```

Expected:

```text
FAIL  Tests\Feature\MerchantOnboardingTest
  Expected hostname toko-ku.shopindy.test but found toko-ku.localhost
```

- [ ] **Step 3: Move the suffix into config and update store creation**

```php
// config/app.php
'identity_domain_suffix' => env('IDENTITY_DOMAIN_SUFFIX', 'localhost'),
```

```php
class HandleSuggestionService
{
    private function identityDomainSuffix(): string
    {
        return (string) config('app.identity_domain_suffix', 'localhost');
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
        return sprintf('%s.%s', $this->normalize($handle), $this->identityDomainSuffix());
    }
}
```

```php
StoreDomain::query()->create([
    'store_id' => $store->id,
    'hostname' => $this->handleSuggestionService->identityHostname($normalizedHandle),
    'type' => StoreDomain::TYPE_IDENTITY,
    'is_primary' => true,
    'status' => StoreDomain::STATUS_ACTIVE,
    'is_apex' => false,
]);
```

- [ ] **Step 4: Re-run the onboarding and tenant tests and confirm they pass**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/MerchantOnboardingTest.php tests/Feature/TenantDomainResolutionTest.php
```

Expected:

```text
PASS  Tests\Feature\MerchantOnboardingTest
PASS  Tests\Feature\TenantDomainResolutionTest
```

- [ ] **Step 5: Commit**

```bash
git add config/app.php app/Services/HandleSuggestionService.php app/Services/CreateStoreService.php tests/Feature/MerchantOnboardingTest.php tests/Feature/TenantDomainResolutionTest.php
git commit -m "feat: make identity domain suffix configurable"
```

### Task 3: Add the Aksara gateway plus draft search and checkout services

**Files:**
- Modify: `config/services.php`
- Create: `app/Services/AksaraApiClient.php`
- Create: `app/Services/AksaraRegistrarGateway.php`
- Create: `app/Services/ManagedDomainSearchService.php`
- Create: `app/Services/ManagedDomainCheckoutService.php`
- Test: `tests/Feature/ManagedDomainAksaraSearchTest.php`

- [ ] **Step 1: Write the failing Aksara search and checkout-draft tests**

```php
public function test_aksara_search_returns_available_and_unavailable_domain_candidates(): void
{
    config()->set('services.aksara.base_url', 'https://api.aksara.test');
    config()->set('services.aksara.client_id', 'client-id');
    config()->set('services.aksara.client_secret', 'client-secret');

    Http::fake([
        'https://api.aksara.test/oauth/token' => Http::response([
            'access_token' => 'aksara-token',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ]),
        'https://api.aksara.test/*' => Http::response([
            'data' => [
                ['domain' => 'brand.com', 'status' => 'available', 'price' => 175000],
                ['domain' => 'brand.id', 'status' => 'unavailable', 'price' => 250000],
            ],
        ]),
    ]);

    $results = app(ManagedDomainSearchService::class)->search('brand');

    $this->assertSame('brand.com', $results[0]['domain']);
    $this->assertSame('available', $results[0]['status']);
}

public function test_checkout_service_creates_pending_payment_order_and_managed_domain(): void
{
    $store = Store::factory()->create();

    $checkout = app(ManagedDomainCheckoutService::class)->startInitialPurchase(
        store: $store,
        domainName: 'brand.com',
        amount: 175000,
        currency: 'IDR',
        contact: [
            'full_name' => 'Shop Owner',
            'email' => 'owner@example.test',
            'phone' => '+628111111111',
            'country_code' => 'ID',
        ],
        documents: [],
    );

    $this->assertDatabaseHas('managed_domains', [
        'store_id' => $store->id,
        'domain_name' => 'brand.com',
        'lifecycle_status' => 'pending_payment',
    ]);

    $this->assertDatabaseHas('managed_domain_orders', [
        'id' => $checkout['order']->id,
        'order_status' => 'awaiting_payment',
        'amount' => 175000,
    ]);
}
```

- [ ] **Step 2: Run the targeted Aksara test and confirm failure**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainAksaraSearchTest.php
```

Expected:

```text
FAIL  Tests\Feature\ManagedDomainAksaraSearchTest
  Target class [ManagedDomainSearchService] does not exist
```

- [ ] **Step 3: Add the Aksara HTTP client, gateway, and checkout service**

```php
// config/services.php
'aksara' => [
    'base_url' => env('AKSARA_BASE_URL', 'https://api.aksaradata.id'),
    'sandbox_base_url' => env('AKSARA_SANDBOX_BASE_URL', 'https://sandbox-api.aksaradata.id'),
    'client_id' => env('AKSARA_CLIENT_ID'),
    'client_secret' => env('AKSARA_CLIENT_SECRET'),
    'environment' => env('AKSARA_ENVIRONMENT', 'sandbox'),
],
```

```php
final class AksaraApiClient
{
    public function token(): string
    {
        $response = Http::asForm()->post($this->oauthUrl(), [
            'grant_type' => 'client_credentials',
            'client_id' => config('services.aksara.client_id'),
            'client_secret' => config('services.aksara.client_secret'),
        ])->throw();

        return (string) data_get($response->json(), 'access_token');
    }
}
```

```php
final class ManagedDomainCheckoutService
{
    public function startInitialPurchase(Store $store, string $domainName, int $amount, string $currency, array $contact, array $documents): array
    {
        return DB::transaction(function () use ($store, $domainName, $amount, $currency, $contact, $documents): array {
            $managedDomain = ManagedDomain::query()->firstOrCreate(
                ['domain_name' => $domainName],
                [
                    'store_id' => $store->id,
                    'registrar_provider' => 'aksara',
                    'lifecycle_status' => 'pending_payment',
                    'is_storefront_ready' => false,
                ],
            );

            $order = ManagedDomainOrder::query()->create([
                'store_id' => $store->id,
                'managed_domain_id' => $managedDomain->id,
                'domain_name' => $domainName,
                'amount' => $amount,
                'currency' => $currency,
                'payment_status' => 'awaiting_payment',
                'order_status' => 'awaiting_payment',
            ]);

            $managedDomain->contacts()->create(array_merge($contact, [
                'contact_type' => 'registrant',
            ]));

            foreach ($documents as $document) {
                $managedDomain->documents()->create($document);
            }

            return compact('managedDomain', 'order');
        });
    }
}
```

- [ ] **Step 4: Re-run the targeted Aksara test and confirm it passes**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainAksaraSearchTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainAksaraSearchTest
```

- [ ] **Step 5: Commit**

```bash
git add config/services.php app/Services/AksaraApiClient.php app/Services/AksaraRegistrarGateway.php app/Services/ManagedDomainSearchService.php app/Services/ManagedDomainCheckoutService.php tests/Feature/ManagedDomainAksaraSearchTest.php
git commit -m "feat: add aksara search and managed domain checkout draft"
```

### Task 4: Add initial purchase payment links and webhook finalization for managed-domain orders

**Files:**
- Create: `database/migrations/2026_04_20_120600_add_payment_link_fields_to_managed_domain_orders_table.php`
- Create: `app/Services/CreateManagedDomainOrderPaymentLinkService.php`
- Create: `app/Services/FinalizeManagedDomainOrderPaymentService.php`
- Modify: `app/Services/ProcessWebhookEventService.php`
- Test: `tests/Feature/ManagedDomainPurchasePaymentTest.php`

- [ ] **Step 1: Write the failing managed-domain payment tests**

```php
public function test_domain_purchase_payment_link_is_created_for_an_awaiting_payment_order(): void
{
    config()->set('services.xendit.base_url', 'https://api.xendit.test');

    Http::fake([
        'https://api.xendit.test/sessions' => Http::response([
            'id' => 'sess_domain_123',
            'payment_request_id' => 'pr_domain_123',
            'payment_link_url' => 'https://checkout.xendit.test/domain-order-123',
        ]),
    ]);

    $order = ManagedDomainOrder::factory()->create([
        'order_status' => 'awaiting_payment',
        'payment_status' => 'awaiting_payment',
        'amount' => 175000,
        'currency' => 'IDR',
    ]);

    $fresh = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);

    $this->assertSame('pr_domain_123', $fresh->payment_link_reference);
    $this->assertSame('https://checkout.xendit.test/domain-order-123', $fresh->payment_link_url);
}

public function test_xendit_paid_webhook_marks_the_managed_domain_order_paid_and_queues_registration(): void
{
    Queue::fake();

    $managedDomain = ManagedDomain::factory()->create([
        'lifecycle_status' => 'pending_payment',
    ]);

    $order = ManagedDomainOrder::factory()->create([
        'managed_domain_id' => $managedDomain->id,
        'amount' => 175000,
        'payment_link_reference' => 'pr_domain_123',
        'order_status' => 'submitted',
        'payment_status' => 'awaiting_payment',
    ]);

    $event = WebhookEvent::query()->create([
        'provider_code' => 'xendit',
        'event_key' => 'evt-domain-1',
        'event_type' => 'payment.paid',
        'status' => WebhookEvent::STATUS_RECEIVED,
        'payload_json' => [
            'data' => [
                'payment_request_id' => 'pr_domain_123',
                'reference_id' => 'managed-domain-order-'.$order->id,
                'request_amount' => 175000,
                'updated' => now()->toIso8601String(),
            ],
        ],
        'received_at' => now(),
    ]);

    app(ProcessWebhookEventService::class)->process($event);

    $this->assertDatabaseHas('managed_domain_orders', [
        'id' => $order->id,
        'payment_status' => 'paid',
    ]);

    Queue::assertPushed(SubmitManagedDomainRegistrationJob::class);
}
```

- [ ] **Step 2: Run the payment test and confirm failure**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainPurchasePaymentTest.php
```

Expected:

```text
FAIL  Tests\Feature\ManagedDomainPurchasePaymentTest
  Class CreateManagedDomainOrderPaymentLinkService does not exist
```

- [ ] **Step 3: Implement payment-link creation and webhook finalization**

```php
Schema::table('managed_domain_orders', function (Blueprint $table): void {
    $table->string('payment_provider', 40)->nullable()->after('order_type');
    $table->string('payment_link_reference')->nullable()->after('payment_reference')->index();
    $table->text('payment_link_url')->nullable()->after('payment_link_reference');
    $table->json('provider_payload_json')->nullable()->after('registrar_invoice_reference');
});
```

```php
final class CreateManagedDomainOrderPaymentLinkService
{
    public function ensure(ManagedDomainOrder $order): ManagedDomainOrder
    {
        if ($order->payment_link_url !== null && $order->payment_link_reference !== null) {
            return $order;
        }

        $payload = [
            'reference_id' => 'managed-domain-order-'.$order->id,
            'session_type' => 'PAY',
            'mode' => 'PAYMENT_LINK',
            'amount' => (int) $order->amount,
            'currency' => $order->currency,
            'description' => 'Domain purchase '.$order->domain_name,
            'success_return_url' => url('/admin/settings/domains/managed/'.$order->managed_domain_id),
            'cancel_return_url' => url('/admin/settings/domains/managed/'.$order->managed_domain_id),
            'metadata' => [
                'managed_domain_order_id' => $order->id,
                'managed_domain_id' => $order->managed_domain_id,
            ],
        ];

        $response = $this->xenditApiClient->post('/sessions', $payload, null, [
            'Idempotency-key' => 'managed-domain-order-'.$order->id,
        ]);

        $data = $this->xenditApiClient->ensureSuccessful($response, 'managed domain payment link creation');

        $order->forceFill([
            'payment_provider' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'payment_link_reference' => (string) ($data['payment_request_id'] ?? $data['id']),
            'payment_link_url' => (string) $data['payment_link_url'],
            'provider_payload_json' => [
                'request_payload' => $payload,
                'response_payload' => $data,
            ],
        ])->save();

        return $order->fresh();
    }
}
```

```php
final class FinalizeManagedDomainOrderPaymentService
{
    public function finalize(ManagedDomainOrder $order, array $providerPayload = []): ManagedDomainOrder
    {
        return DB::transaction(function () use ($order, $providerPayload): ManagedDomainOrder {
            $lockedOrder = ManagedDomainOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->payment_status === 'paid') {
                return $lockedOrder;
            }

            $lockedOrder->forceFill([
                'payment_status' => 'paid',
                'order_status' => 'paid',
                'paid_at' => now(),
                'provider_payload_json' => array_merge($lockedOrder->provider_payload_json ?? [], [
                    'payment_finalize_payload' => $providerPayload,
                ]),
            ])->save();

            $lockedOrder->managedDomain()->update([
                'lifecycle_status' => 'pending_registration',
            ]);

            SubmitManagedDomainRegistrationJob::dispatch($lockedOrder->id);

            return $lockedOrder->fresh();
        });
    }
}
```

```php
// in ProcessWebhookEventService
private function resolveManagedDomainOrder(WebhookEvent $event): ?ManagedDomainOrder
{
    $normalized = $this->xenditWebhookTranslator->normalize($event->payload_json ?? []);
    $paymentRequestId = Arr::get($normalized, 'data.payment_request_id');
    $referenceId = Arr::get($normalized, 'data.reference_id');

    return ManagedDomainOrder::query()
        ->when(
            filled($paymentRequestId),
            static fn ($query) => $query->where('payment_link_reference', (string) $paymentRequestId),
            static fn ($query) => $query->where('provider_payload_json->request_payload->reference_id', (string) $referenceId),
        )
        ->first();
}
```

- [ ] **Step 4: Re-run the payment test and confirm it passes**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainPurchasePaymentTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainPurchasePaymentTest
```

- [ ] **Step 5: Commit**

```bash
git add database/migrations/2026_04_20_120600_add_payment_link_fields_to_managed_domain_orders_table.php app/Services/CreateManagedDomainOrderPaymentLinkService.php app/Services/FinalizeManagedDomainOrderPaymentService.php app/Services/ProcessWebhookEventService.php tests/Feature/ManagedDomainPurchasePaymentTest.php
git commit -m "feat: add managed domain purchase payment flow"
```

### Task 5: Submit registrations, upload documents, poll Aksara, and activate domains into `store_domains`

**Files:**
- Create: `app/Services/ManagedDomainRegistrationService.php`
- Create: `app/Services/ManagedDomainStatusSyncService.php`
- Create: `app/Services/ManagedDomainActivationService.php`
- Create: `app/Services/ExternalDomainConnectionService.php`
- Create: `app/Jobs/SubmitManagedDomainRegistrationJob.php`
- Create: `app/Jobs/SyncManagedDomainStatusJob.php`
- Create: `app/Jobs/VerifyExternalDomainJob.php`
- Modify: `app/Services/StoreDomainManagementService.php`
- Modify: `app/Services/AddCustomDomainService.php`
- Modify: `app/Services/RetryStoreDomainVerificationService.php`
- Modify: `routes/console.php`
- Test: `tests/Feature/ManagedDomainActivationTest.php`

- [ ] **Step 1: Write the failing activation tests**

```php
public function test_paid_managed_domain_is_activated_into_store_domains_only_after_aksara_reports_ready(): void
{
    Http::fake([
        'https://api.aksara.test/*' => Http::sequence()
            ->push(['data' => ['status' => 'pending_review']])
            ->push(['data' => ['status' => 'active']]),
    ]);

    $store = Store::factory()->create(['handle' => 'tokoku']);
    $managedDomain = ManagedDomain::factory()->create([
        'store_id' => $store->id,
        'domain_name' => 'brand.com',
        'registrar_provider' => 'aksara',
        'registrar_domain_id' => 'aks-123',
        'lifecycle_status' => 'pending_review',
        'is_storefront_ready' => false,
    ]);

    app(ManagedDomainStatusSyncService::class)->sync($managedDomain);

    $this->assertDatabaseMissing('store_domains', [
        'hostname' => 'brand.com',
    ]);

    app(ManagedDomainStatusSyncService::class)->sync($managedDomain->fresh());

    $this->assertDatabaseHas('store_domains', [
        'hostname' => 'brand.com',
        'managed_domain_id' => $managedDomain->id,
        'status' => StoreDomain::STATUS_ACTIVE,
    ]);
}

public function test_byo_domain_retry_verification_uses_real_verification_result_and_does_not_create_managed_domain_rows(): void
{
    $store = Store::factory()->create(['handle' => 'tokoku']);
    $domain = StoreDomain::query()->create([
        'store_id' => $store->id,
        'hostname' => 'shop.brand.com',
        'type' => StoreDomain::TYPE_CUSTOM,
        'managed_domain_id' => null,
        'is_primary' => false,
        'status' => StoreDomain::STATUS_PENDING_DNS,
        'is_apex' => false,
    ]);

    app(ExternalDomainConnectionService::class)->markVerified($domain);

    $this->assertDatabaseHas('store_domains', [
        'id' => $domain->id,
        'status' => StoreDomain::STATUS_ACTIVE,
    ]);

    $this->assertDatabaseCount('managed_domains', 0);
}
```

- [ ] **Step 2: Run the activation test and confirm failure**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainActivationTest.php
```

Expected:

```text
FAIL  Tests\Feature\ManagedDomainActivationTest
  Target class [ManagedDomainStatusSyncService] does not exist
```

- [ ] **Step 3: Implement registrar submission, polling, activation, and BYO verification**

```php
final class ManagedDomainRegistrationService
{
    public function submit(ManagedDomainOrder $order): ManagedDomain
    {
        $managedDomain = $order->managedDomain()->with(['contacts', 'documents'])->firstOrFail();

        $registrant = $managedDomain->contacts()->where('contact_type', 'registrant')->firstOrFail();
        $contactReference = $this->gateway->createOrUpdateContact([
            'name' => $registrant->full_name,
            'email' => $registrant->email,
            'phone' => $registrant->phone,
            'company_name' => $registrant->company_name,
            'country_code' => $registrant->country_code,
        ]);

        foreach ($managedDomain->documents as $document) {
            $this->gateway->uploadDomainDocument(
                domainName: $managedDomain->domain_name,
                documentType: $document->document_type,
                storagePath: $document->storage_path,
            );
        }

        $result = $this->gateway->registerDomain([
            'domain_name' => $managedDomain->domain_name,
            'contact_reference' => $contactReference,
            'order_reference' => 'managed-domain-order-'.$order->id,
        ]);

        $managedDomain->forceFill([
            'registrar_domain_id' => (string) $result['domain_id'],
            'lifecycle_status' => 'pending_review',
            'last_synced_at' => now(),
        ])->save();

        return $managedDomain->fresh();
    }
}
```

```php
final class ManagedDomainActivationService
{
    public function activate(ManagedDomain $managedDomain): StoreDomain
    {
        return StoreDomain::query()->updateOrCreate(
            ['managed_domain_id' => $managedDomain->id],
            [
                'store_id' => $managedDomain->store_id,
                'hostname' => $managedDomain->domain_name,
                'type' => StoreDomain::TYPE_CUSTOM,
                'is_primary' => false,
                'status' => StoreDomain::STATUS_ACTIVE,
                'is_apex' => substr_count($managedDomain->domain_name, '.') === 1,
            ],
        );
    }
}
```

```php
final class ExternalDomainConnectionService
{
    public function markVerified(StoreDomain $domain): StoreDomain
    {
        $domain->forceFill([
            'status' => StoreDomain::STATUS_ACTIVE,
        ])->save();

        return $domain->fresh();
    }
}
```

```php
// routes/console.php
Artisan::command('domains:sync-managed-statuses', function (ManagedDomainStatusSyncService $service): void {
    $count = $service->syncPending();

    $this->info(sprintf('Synced %d managed domains.', $count));
})->purpose('Poll Aksara for managed-domain lifecycle updates.');
```

- [ ] **Step 4: Re-run the activation test and confirm it passes**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainActivationTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainActivationTest
```

- [ ] **Step 5: Commit**

```bash
git add app/Services/ManagedDomainRegistrationService.php app/Services/ManagedDomainStatusSyncService.php app/Services/ManagedDomainActivationService.php app/Services/ExternalDomainConnectionService.php app/Jobs/SubmitManagedDomainRegistrationJob.php app/Jobs/SyncManagedDomainStatusJob.php app/Jobs/VerifyExternalDomainJob.php app/Services/StoreDomainManagementService.php app/Services/AddCustomDomainService.php app/Services/RetryStoreDomainVerificationService.php routes/console.php tests/Feature/ManagedDomainActivationTest.php
git commit -m "feat: add managed domain activation and byo verification"
```

### Task 6: Upgrade the Filament domains UX to the three-path overview plus purchase and status pages

**Files:**
- Create: `app/Filament/Pages/DomainsBuy.php`
- Create: `app/Filament/Pages/ManagedDomainDetail.php`
- Create: `resources/views/filament/pages/domains-buy.blade.php`
- Create: `resources/views/filament/pages/managed-domain-detail.blade.php`
- Modify: `app/Filament/Pages/Domains.php`
- Modify: `app/Filament/Pages/DomainsAdd.php`
- Modify: `app/Filament/Pages/DomainsDetail.php`
- Modify: `resources/views/filament/pages/domains.blade.php`
- Modify: `resources/views/filament/pages/domains-add.blade.php`
- Modify: `resources/views/filament/pages/domains-detail.blade.php`
- Modify: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

- [ ] **Step 1: Write the failing merchant domains UI tests**

```php
public function test_domains_overview_shows_identity_primary_and_three_domain_choices(): void
{
    $merchant = User::factory()->create();
    $store = $this->createStoreForUser($merchant, 'tokoku');

    $this->actingAs($merchant)
        ->get('/admin/settings/domains')
        ->assertOk()
        ->assertSee('How do you want customers to reach your store?')
        ->assertSee('Store identity domain')
        ->assertSee('Use your Shopindy identity domain')
        ->assertSee('Buy a domain from Shopindy')
        ->assertSee('Connect a domain you already own');
}

public function test_domains_overview_labels_shopindy_managed_byo_and_identity_sources(): void
{
    $merchant = User::factory()->create();
    $store = $this->createStoreForUser($merchant, 'tokoku');

    $managed = ManagedDomain::query()->create([
        'store_id' => $store->id,
        'domain_name' => 'brand.com',
        'registrar_provider' => 'aksara',
        'registrar_domain_id' => 'aks-123',
        'lifecycle_status' => 'active',
        'is_storefront_ready' => true,
    ]);

    StoreDomain::query()->create([
        'store_id' => $store->id,
        'hostname' => 'brand.com',
        'managed_domain_id' => $managed->id,
        'type' => StoreDomain::TYPE_CUSTOM,
        'is_primary' => false,
        'status' => StoreDomain::STATUS_ACTIVE,
        'is_apex' => true,
    ]);

    StoreDomain::query()->create([
        'store_id' => $store->id,
        'hostname' => 'shop.brand.com',
        'managed_domain_id' => null,
        'type' => StoreDomain::TYPE_CUSTOM,
        'is_primary' => false,
        'status' => StoreDomain::STATUS_ACTIVE,
        'is_apex' => false,
    ]);

    $this->actingAs($merchant)
        ->get('/admin/settings/domains')
        ->assertOk()
        ->assertSee('Identity domain')
        ->assertSee('Purchased through Shopindy')
        ->assertSee('Connected external domain');
}
```

- [ ] **Step 2: Run the domains UI test and confirm failure**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/MerchantPaymentsSettingsDomainsTest.php --filter=domains
```

Expected:

```text
FAIL  Tests\Feature\MerchantPaymentsSettingsDomainsTest
  Failed asserting that the response contains "Buy a domain from Shopindy"
```

- [ ] **Step 3: Implement the overview, buy page, and detail-page updates**

```php
class Domains extends Page
{
    protected function getViewData(): array
    {
        $domains = $this->store?->domains()->orderByDesc('is_primary')->orderBy('type')->orderBy('hostname')->get() ?? collect();

        return [
            'store' => $this->store,
            'domains' => $domains,
            'identityDomain' => $domains->firstWhere('type', StoreDomain::TYPE_IDENTITY),
            'primaryDomain' => $domains->firstWhere('is_primary', true),
            'managedDomains' => $this->store?->managedDomains()->latest()->get() ?? collect(),
        ];
    }
}
```

```blade
<x-filament::section heading="How do you want customers to reach your store?">
    <div class="grid gap-4 md:grid-cols-3">
        <article>Use your Shopindy identity domain</article>
        <article>Buy a domain from Shopindy</article>
        <article>Connect a domain you already own</article>
    </div>
</x-filament::section>
```

```php
class DomainsBuy extends Page implements HasForms
{
    public array $data = [
        'query' => '',
        'selected_domain' => null,
        'contact' => [],
        'documents' => [],
    ];

    public function search(): void
    {
        $this->results = app(ManagedDomainSearchService::class)->search((string) data_get($this->data, 'query'));
    }

    public function startCheckout(): void
    {
        $checkout = app(ManagedDomainCheckoutService::class)->startInitialPurchase(
            store: $this->store,
            domainName: (string) data_get($this->data, 'selected_domain'),
            amount: (int) data_get($this->data, 'selected_price_amount'),
            currency: 'IDR',
            contact: data_get($this->data, 'contact', []),
            documents: data_get($this->data, 'documents', []),
        );

        $order = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($checkout['order']);

        $this->redirect(url('/admin/settings/domains/managed/'.$checkout['managedDomain']->id.'?pay='.urlencode((string) $order->payment_link_url)), navigate: true);
    }
}
```

- [ ] **Step 4: Re-run the domains UI test and confirm it passes**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/MerchantPaymentsSettingsDomainsTest.php --filter=domains
```

Expected:

```text
PASS  Tests\Feature\MerchantPaymentsSettingsDomainsTest
```

- [ ] **Step 5: Commit**

```bash
git add app/Filament/Pages/DomainsBuy.php app/Filament/Pages/ManagedDomainDetail.php app/Filament/Pages/Domains.php app/Filament/Pages/DomainsAdd.php app/Filament/Pages/DomainsDetail.php resources/views/filament/pages/domains-buy.blade.php resources/views/filament/pages/managed-domain-detail.blade.php resources/views/filament/pages/domains.blade.php resources/views/filament/pages/domains-add.blade.php resources/views/filament/pages/domains-detail.blade.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
git commit -m "feat: add managed domain merchant admin pages"
```

### Task 7: Run formatting plus focused end-to-end regression coverage

**Files:**
- Modify: `tests/Feature/MerchantOnboardingTest.php`
- Modify: `tests/Feature/TenantDomainResolutionTest.php`
- Modify: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
- Modify: `tests/Feature/ManagedDomainsV1CoreTest.php`
- Modify: `tests/Feature/ManagedDomainAksaraSearchTest.php`
- Modify: `tests/Feature/ManagedDomainPurchasePaymentTest.php`
- Modify: `tests/Feature/ManagedDomainActivationTest.php`

- [ ] **Step 1: Run Pint on all dirty PHP files**

Run:

```bash
vendor/bin/sail bin pint --dirty --format agent
```

Expected:

```text
✓✓✓
```

- [ ] **Step 2: Run the focused managed-domain regression suite**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainsV1CoreTest.php tests/Feature/ManagedDomainAksaraSearchTest.php tests/Feature/ManagedDomainPurchasePaymentTest.php tests/Feature/ManagedDomainActivationTest.php tests/Feature/MerchantOnboardingTest.php tests/Feature/TenantDomainResolutionTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainsV1CoreTest
PASS  Tests\Feature\ManagedDomainAksaraSearchTest
PASS  Tests\Feature\ManagedDomainPurchasePaymentTest
PASS  Tests\Feature\ManagedDomainActivationTest
PASS  Tests\Feature\MerchantOnboardingTest
PASS  Tests\Feature\TenantDomainResolutionTest
PASS  Tests\Feature\MerchantPaymentsSettingsDomainsTest
```

- [ ] **Step 3: Commit the final V1 slice**

```bash
git add app config database/migrations resources/views/filament/pages routes/console.php tests/Feature
git commit -m "feat: ship managed domains v1"
```

## Self-review

- Spec coverage check:
  - three merchant entry paths are covered in Tasks 1, 2, 5, and 6
  - `managed_domains` versus `store_domains` separation is covered in Task 1
  - Aksara search and checkout are covered in Task 3
  - initial payment inside Shopindy is covered in Task 4
  - async registration, polling, and activation are covered in Task 5
  - Filament merchant UI is covered in Task 6
  - regression protection is covered in Task 7

- Placeholder scan:
  - no `TODO`, `TBD`, or “implement later” placeholders remain in task steps

- Type consistency:
  - `managed_domain_id` stays the link key from `store_domains` to `managed_domains`
  - order statuses stay on `managed_domain_orders`
  - lifecycle statuses stay on `managed_domains`

## Execution Handoff

Plan complete and saved to `docs/superpowers/plans/2026-04-20-shopindy-managed-domains-v1.md`. Two execution options:

**1. Subagent-Driven (recommended)** - I dispatch a fresh subagent per task, review between tasks, fast iteration

**2. Inline Execution** - Execute tasks in this session using executing-plans, batch execution with checkpoints

**Which approach?**
