# Shopindy Managed Domains V2 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Extend managed domains beyond V1 activation so Shopindy-managed domains can be renewed, tracked through expiry and recovery states, and controlled through ownership operations while BYO domains stay source-aware without fake registrar controls.

**Architecture:** Keep `managed_domains` as the registrar lifecycle source of truth and `store_domains` as the storefront runtime source of truth. Add renewal and transfer workflow tables, lifecycle transition services, and source-aware Filament UI on top of the V1 managed-domain foundation without collapsing BYO and Shopindy-managed responsibilities together.

**Tech Stack:** Laravel 12, Eloquent, Filament v5 pages, Blade views, queued jobs, scheduled Artisan commands, PHPUnit feature tests, Xendit payment links, Aksara API integration

---

## File structure and responsibilities

- Create `database/migrations/2026_04_20_180000_add_v2_lifecycle_fields_to_managed_domains_table.php`
  - extend `managed_domains` with renewal, expiry, recovery, and ownership state
- Create `database/migrations/2026_04_20_180100_add_v2_fields_to_managed_domain_orders_table.php`
  - extend orders with renewal and restore timing metadata
- Create `database/migrations/2026_04_20_180200_create_managed_domain_billing_cycles_table.php`
  - renewal billing cadence and retry state
- Create `database/migrations/2026_04_20_180300_create_managed_domain_transfer_requests_table.php`
  - transfer-out workflow and EPP reveal audit
- Modify `app/Models/ManagedDomain.php`
  - lifecycle helpers, new casts, billing-cycle and transfer-request relationships
- Modify `app/Models/ManagedDomainOrder.php`
  - renewal and restore order helpers
- Create `app/Models/ManagedDomainBillingCycle.php`
  - renewal-cycle source of truth
- Create `app/Models/ManagedDomainTransferRequest.php`
  - transfer workflow source of truth
- Create `database/factories/ManagedDomainBillingCycleFactory.php`
  - renewal-cycle test data
- Create `database/factories/ManagedDomainTransferRequestFactory.php`
  - transfer-request test data
- Create `app/Services/ManagedDomainLifecycleTransitionService.php`
  - explicit lifecycle transitions and fallback-safe state changes
- Create `app/Services/CreateManagedDomainRenewalOrderService.php`
  - draft renewal and restore orders
- Create `app/Services/ToggleManagedDomainAutoRenewService.php`
  - auto-renew enable or disable rules
- Create `app/Services/ManagedDomainRenewalService.php`
  - submit renewal and restore calls to Aksara
- Create `app/Services/ManagedDomainLifecycleSyncService.php`
  - reconcile Aksara lifecycle, expiry, lock, and transfer state
- Create `app/Services/ManagedDomainTransferService.php`
  - request transfer-out, unlock, relock, and EPP reveal operations
- Create `app/Jobs/SubmitManagedDomainRenewalJob.php`
  - async renewal or restore submission after payment
- Create `app/Jobs/SyncManagedDomainRenewalStatusJob.php`
  - poll pending renewal or restore attempts
- Create `app/Jobs/SyncManagedDomainLifecycleJob.php`
  - reconcile expiring, grace, redemption, expired, and transferred states
- Create `app/Jobs/SyncManagedDomainTransferStatusJob.php`
  - reconcile transfer-out completion
- Modify `app/Jobs/SyncManagedDomainStatusJob.php`
  - hand off post-activation domains to lifecycle sync instead of the V1-only status ladder
- Modify `app/Services/FinalizeManagedDomainOrderPaymentService.php`
  - branch initial purchase vs renewal vs restore orders cleanly
- Modify `app/Services/ProcessWebhookEventService.php`
  - finalize renewal and restore payments into the right async jobs
- Modify `routes/console.php`
  - register renewal scheduling and lifecycle reconciliation commands
- Modify `app/Filament/Pages/Domains.php`
  - add renewal warnings and quick actions on the overview
- Modify `app/Filament/Pages/ManagedDomainDetail.php`
  - add lifecycle, renewal, recovery, and ownership actions
- Modify `app/Filament/Pages/DomainsDetail.php`
  - keep BYO detail source-aware and reverify-focused
- Modify `resources/views/filament/pages/domains.blade.php`
  - overview warning cards and quick actions
- Modify `resources/views/filament/pages/managed-domain-detail.blade.php`
  - renewal summary, lifecycle timeline, and ownership controls
- Modify `resources/views/filament/pages/domains-detail.blade.php`
  - BYO-safe source-specific messaging
- Create `tests/Feature/ManagedDomainRenewalLifecycleTest.php`
  - renewal billing cycles, lifecycle transitions, fallback behavior
- Create `tests/Feature/ManagedDomainTransferOperationsTest.php`
  - transfer-out, lock/unlock, EPP, and BYO exclusion rules
- Create `tests/Feature/ManagedDomainAdminLifecyclePageTest.php`
  - overview and detail UX for managed and BYO domains
- Modify `tests/Feature/ManagedDomainPurchasePaymentTest.php`
  - payment finalization for renewal and restore orders
- Modify `tests/Feature/ManagedDomainActivationTest.php`
  - invalid managed primary fallback to identity domain
- Modify `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
  - V2 overview warnings and source-aware detail UI

### Task 1: Extend the persistence layer for renewals, expiry lifecycle, and transfer workflows

**Files:**
- Create: `database/migrations/2026_04_20_180000_add_v2_lifecycle_fields_to_managed_domains_table.php`
- Create: `database/migrations/2026_04_20_180100_add_v2_fields_to_managed_domain_orders_table.php`
- Create: `database/migrations/2026_04_20_180200_create_managed_domain_billing_cycles_table.php`
- Create: `database/migrations/2026_04_20_180300_create_managed_domain_transfer_requests_table.php`
- Create: `app/Models/ManagedDomainBillingCycle.php`
- Create: `app/Models/ManagedDomainTransferRequest.php`
- Create: `database/factories/ManagedDomainBillingCycleFactory.php`
- Create: `database/factories/ManagedDomainTransferRequestFactory.php`
- Modify: `app/Models/ManagedDomain.php`
- Modify: `app/Models/ManagedDomainOrder.php`
- Test: `tests/Feature/ManagedDomainRenewalLifecycleTest.php`

- [ ] **Step 1: Write the failing persistence and relationship tests**

```php
public function test_managed_domains_can_store_v2_lifecycle_metadata(): void
{
    $managedDomain = ManagedDomain::factory()->create([
        'lifecycle_status' => 'expiring_soon',
        'auto_renew_enabled' => true,
        'transfer_lock_enabled' => true,
        'expiry_status' => 'expiring_soon',
        'expiring_soon_at' => now()->addDays(21),
        'grace_period_ends_at' => null,
        'redemption_ends_at' => null,
    ]);

    $this->assertDatabaseHas('managed_domains', [
        'id' => $managedDomain->id,
        'lifecycle_status' => 'expiring_soon',
        'auto_renew_enabled' => true,
        'transfer_lock_enabled' => true,
    ]);
}

public function test_managed_domain_has_billing_cycles_and_transfer_requests(): void
{
    $managedDomain = ManagedDomain::factory()->create();
    $billingCycle = ManagedDomainBillingCycle::factory()->create([
        'managed_domain_id' => $managedDomain->id,
        'store_id' => $managedDomain->store_id,
    ]);
    $transferRequest = ManagedDomainTransferRequest::factory()->create([
        'managed_domain_id' => $managedDomain->id,
        'store_id' => $managedDomain->store_id,
    ]);

    $this->assertTrue($managedDomain->billingCycles()->whereKey($billingCycle)->exists());
    $this->assertTrue($managedDomain->transferRequests()->whereKey($transferRequest)->exists());
}
```

- [ ] **Step 2: Run the new lifecycle test and confirm it fails**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainRenewalLifecycleTest.php
```

Expected:

```text
FAIL  Tests\Feature\ManagedDomainRenewalLifecycleTest
  Unknown column 'auto_renew_enabled' in 'field list'
```

- [ ] **Step 3: Add the V2 lifecycle and workflow tables**

```php
Schema::table('managed_domains', function (Blueprint $table): void {
    $table->boolean('auto_renew_enabled')->default(false)->after('is_storefront_ready');
    $table->boolean('transfer_lock_enabled')->default(true)->after('auto_renew_enabled');
    $table->boolean('privacy_enabled')->default(false)->after('transfer_lock_enabled');
    $table->string('expiry_status', 50)->nullable()->after('lifecycle_status');
    $table->timestamp('expiring_soon_at')->nullable()->after('registration_expires_at');
    $table->timestamp('grace_period_ends_at')->nullable()->after('expiring_soon_at');
    $table->timestamp('redemption_ends_at')->nullable()->after('grace_period_ends_at');
    $table->timestamp('last_renewed_at')->nullable()->after('redemption_ends_at');
    $table->timestamp('last_renewal_failed_at')->nullable()->after('last_renewed_at');
    $table->timestamp('last_restored_at')->nullable()->after('last_renewal_failed_at');
});

Schema::table('managed_domain_orders', function (Blueprint $table): void {
    $table->timestamp('due_at')->nullable()->after('amount');
    $table->timestamp('completed_at')->nullable()->after('paid_at');
    $table->string('provider_invoice_reference')->nullable()->after('registrar_invoice_reference');
});
```

```php
Schema::create('managed_domain_billing_cycles', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
    $table->foreignId('managed_domain_id')->constrained('managed_domains')->cascadeOnDelete();
    $table->string('cycle_type', 40)->default('renewal');
    $table->timestamp('period_start_at')->nullable();
    $table->timestamp('period_end_at')->nullable();
    $table->timestamp('renewal_due_at')->nullable();
    $table->string('reminder_status', 40)->default('pending');
    $table->string('billing_status', 40)->default('open');
    $table->unsignedInteger('retry_count')->default(0);
    $table->timestamp('last_retry_at')->nullable();
    $table->timestamp('next_retry_at')->nullable();
    $table->timestamp('closed_at')->nullable();
    $table->timestamps();
});

Schema::create('managed_domain_transfer_requests', function (Blueprint $table): void {
    $table->id();
    $table->foreignId('store_id')->constrained('stores')->cascadeOnDelete();
    $table->foreignId('managed_domain_id')->constrained('managed_domains')->cascadeOnDelete();
    $table->string('status', 40)->default('requested');
    $table->timestamp('requested_at')->nullable();
    $table->timestamp('approved_at')->nullable();
    $table->timestamp('completed_at')->nullable();
    $table->timestamp('rejected_at')->nullable();
    $table->timestamp('epp_code_revealed_at')->nullable();
    $table->text('notes')->nullable();
    $table->json('payload')->nullable();
    $table->timestamps();
});
```

- [ ] **Step 4: Add the new models, casts, and relationships**

```php
class ManagedDomain extends Model
{
    protected $fillable = [
        'store_id',
        'domain_name',
        'registrar_provider',
        'registrar_domain_id',
        'lifecycle_status',
        'expiry_status',
        'is_storefront_ready',
        'auto_renew_enabled',
        'transfer_lock_enabled',
        'privacy_enabled',
        'activated_at',
        'registration_expires_at',
        'expiring_soon_at',
        'grace_period_ends_at',
        'redemption_ends_at',
        'last_renewed_at',
        'last_renewal_failed_at',
        'last_restored_at',
        'last_synced_at',
        'failure_reason',
    ];

    public function billingCycles(): HasMany
    {
        return $this->hasMany(ManagedDomainBillingCycle::class);
    }

    public function transferRequests(): HasMany
    {
        return $this->hasMany(ManagedDomainTransferRequest::class);
    }
}
```

```php
class ManagedDomainBillingCycle extends Model
{
    use HasFactory;

    protected $fillable = [
        'store_id',
        'managed_domain_id',
        'cycle_type',
        'period_start_at',
        'period_end_at',
        'renewal_due_at',
        'reminder_status',
        'billing_status',
        'retry_count',
        'last_retry_at',
        'next_retry_at',
        'closed_at',
    ];
}
```

- [ ] **Step 5: Run the lifecycle persistence test to verify it passes**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainRenewalLifecycleTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainRenewalLifecycleTest
```

- [ ] **Step 6: Commit the persistence slice**

```bash
git add database/migrations/2026_04_20_180000_add_v2_lifecycle_fields_to_managed_domains_table.php database/migrations/2026_04_20_180100_add_v2_fields_to_managed_domain_orders_table.php database/migrations/2026_04_20_180200_create_managed_domain_billing_cycles_table.php database/migrations/2026_04_20_180300_create_managed_domain_transfer_requests_table.php app/Models/ManagedDomain.php app/Models/ManagedDomainOrder.php app/Models/ManagedDomainBillingCycle.php app/Models/ManagedDomainTransferRequest.php database/factories/ManagedDomainBillingCycleFactory.php database/factories/ManagedDomainTransferRequestFactory.php tests/Feature/ManagedDomainRenewalLifecycleTest.php
git commit -m "feat: add managed domain v2 lifecycle persistence"
```

### Task 2: Add renewal orders, auto-renew controls, and payment finalization for renewal and restore flows

**Files:**
- Create: `app/Services/CreateManagedDomainRenewalOrderService.php`
- Create: `app/Services/ToggleManagedDomainAutoRenewService.php`
- Create: `app/Jobs/SubmitManagedDomainRenewalJob.php`
- Modify: `app/Services/CreateManagedDomainOrderPaymentLinkService.php`
- Modify: `app/Services/FinalizeManagedDomainOrderPaymentService.php`
- Modify: `app/Services/ProcessWebhookEventService.php`
- Modify: `tests/Feature/ManagedDomainPurchasePaymentTest.php`
- Test: `tests/Feature/ManagedDomainRenewalLifecycleTest.php`

- [ ] **Step 1: Write the failing renewal-order and auto-renew tests**

```php
public function test_paid_renewal_order_queues_domain_renewal_submission(): void
{
    Queue::fake();
    Http::fake([
        'https://api.xendit.co/*' => Http::response([
            'id' => 'plink-renew-1',
            'invoice_url' => 'https://checkout.xendit.test/renew',
        ]),
    ]);

    $managedDomain = ManagedDomain::factory()->create([
        'lifecycle_status' => 'renewal_due',
    ]);

    $order = app(CreateManagedDomainRenewalOrderService::class)->createRenewalOrder($managedDomain);

    app(FinalizeManagedDomainOrderPaymentService::class)->finalizePaidOrder($order->fresh());

    Queue::assertPushed(SubmitManagedDomainRenewalJob::class);
}

public function test_auto_renew_can_be_toggled_for_shopindy_managed_domain(): void
{
    $managedDomain = ManagedDomain::factory()->create([
        'auto_renew_enabled' => false,
    ]);

    app(ToggleManagedDomainAutoRenewService::class)->enable($managedDomain);

    $this->assertTrue($managedDomain->fresh()->auto_renew_enabled);
}
```

- [ ] **Step 2: Run the renewal-order test and confirm it fails**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainPurchasePaymentTest.php --filter=renewal
```

Expected:

```text
FAIL  Tests\Feature\ManagedDomainPurchasePaymentTest
  Class "App\\Services\\CreateManagedDomainRenewalOrderService" not found
```

- [ ] **Step 3: Add renewal-order creation and auto-renew services**

```php
class CreateManagedDomainRenewalOrderService
{
    public function createRenewalOrder(ManagedDomain $managedDomain, string $orderType = 'renewal'): ManagedDomainOrder
    {
        return $managedDomain->orders()->create([
            'order_type' => $orderType,
            'payment_provider' => 'xendit',
            'currency' => 'IDR',
            'amount' => 0,
            'payment_status' => 'awaiting_payment',
            'order_status' => 'draft',
            'due_at' => $managedDomain->registration_expires_at,
        ]);
    }
}
```

```php
class ToggleManagedDomainAutoRenewService
{
    public function enable(ManagedDomain $managedDomain): ManagedDomain
    {
        $managedDomain->forceFill([
            'auto_renew_enabled' => true,
        ])->save();

        return $managedDomain->refresh();
    }

    public function disable(ManagedDomain $managedDomain): ManagedDomain
    {
        $managedDomain->forceFill([
            'auto_renew_enabled' => false,
        ])->save();

        return $managedDomain->refresh();
    }
}
```

- [ ] **Step 4: Branch payment finalization by order type**

```php
public function finalizePaidOrder(ManagedDomainOrder $order): ManagedDomainOrder
{
    $order->forceFill([
        'payment_status' => 'paid',
        'order_status' => 'paid',
        'paid_at' => now(),
        'completed_at' => now(),
    ])->save();

    if ($order->order_type === 'initial_purchase') {
        SubmitManagedDomainRegistrationJob::dispatch($order->managedDomain);
    }

    if (in_array($order->order_type, ['renewal', 'restore'], true)) {
        SubmitManagedDomainRenewalJob::dispatch($order->managedDomain, $order);
    }

    return $order->refresh();
}
```

- [ ] **Step 5: Run the focused payment tests and verify they pass**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainPurchasePaymentTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainPurchasePaymentTest
```

- [ ] **Step 6: Commit the renewal-order slice**

```bash
git add app/Services/CreateManagedDomainRenewalOrderService.php app/Services/ToggleManagedDomainAutoRenewService.php app/Jobs/SubmitManagedDomainRenewalJob.php app/Services/CreateManagedDomainOrderPaymentLinkService.php app/Services/FinalizeManagedDomainOrderPaymentService.php app/Services/ProcessWebhookEventService.php tests/Feature/ManagedDomainPurchasePaymentTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php
git commit -m "feat: add managed domain renewal order flow"
```

### Task 3: Add lifecycle reconciliation, renewal scheduling, and identity fallback behavior

**Files:**
- Create: `app/Services/ManagedDomainLifecycleTransitionService.php`
- Create: `app/Services/ManagedDomainLifecycleSyncService.php`
- Create: `app/Jobs/SyncManagedDomainRenewalStatusJob.php`
- Create: `app/Jobs/SyncManagedDomainLifecycleJob.php`
- Modify: `app/Jobs/SyncManagedDomainStatusJob.php`
- Modify: `app/Services/ManagedDomainActivationService.php`
- Modify: `routes/console.php`
- Modify: `tests/Feature/ManagedDomainActivationTest.php`
- Modify: `tests/Feature/ManagedDomainRenewalLifecycleTest.php`

- [ ] **Step 1: Write the failing lifecycle transition and fallback tests**

```php
public function test_invalid_managed_primary_domain_falls_back_to_identity_domain(): void
{
    $store = Store::factory()->create();
    $identityDomain = StoreDomain::factory()->create([
        'store_id' => $store->id,
        'type' => StoreDomain::TYPE_IDENTITY,
        'status' => StoreDomain::STATUS_ACTIVE,
        'is_primary' => false,
    ]);

    $managedDomain = ManagedDomain::factory()->create([
        'store_id' => $store->id,
        'lifecycle_status' => 'expired',
        'is_storefront_ready' => false,
    ]);

    $primaryDomain = StoreDomain::factory()->create([
        'store_id' => $store->id,
        'hostname' => $managedDomain->domain_name,
        'type' => StoreDomain::TYPE_CUSTOM,
        'status' => StoreDomain::STATUS_ACTIVE,
        'is_primary' => true,
        'managed_domain_id' => $managedDomain->id,
    ]);

    app(ManagedDomainLifecycleTransitionService::class)->fallbackPrimaryToIdentity($managedDomain);

    $this->assertTrue($identityDomain->fresh()->is_primary);
    $this->assertFalse($primaryDomain->fresh()->is_primary);
}
```

- [ ] **Step 2: Run the activation and lifecycle tests to confirm they fail**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainActivationTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php
```

Expected:

```text
FAIL  Tests\Feature\ManagedDomainActivationTest
  Class "App\\Services\\ManagedDomainLifecycleTransitionService" not found
```

- [ ] **Step 3: Add the transition service and lifecycle sync job**

```php
class ManagedDomainLifecycleTransitionService
{
    public function transition(ManagedDomain $managedDomain, string $nextStatus): ManagedDomain
    {
        $managedDomain->forceFill([
            'lifecycle_status' => $nextStatus,
            'expiry_status' => $nextStatus,
        ])->save();

        return $managedDomain->refresh();
    }

    public function fallbackPrimaryToIdentity(ManagedDomain $managedDomain): void
    {
        $store = $managedDomain->store;

        StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('managed_domain_id', $managedDomain->id)
            ->update([
                'is_primary' => false,
            ]);

        StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->where('status', StoreDomain::STATUS_ACTIVE)
            ->limit(1)
            ->update([
                'is_primary' => true,
            ]);
    }
}
```

```php
Schedule::job(new SyncManagedDomainLifecycleJob())
    ->hourly()
    ->name('managed-domain-lifecycle-sync');
```

- [ ] **Step 4: Reconcile expired domains into storefront fallback**

```php
public function sync(ManagedDomain $managedDomain, array $payload): ManagedDomain
{
    $status = data_get($payload, 'status', $managedDomain->lifecycle_status);

    $managedDomain->forceFill([
        'lifecycle_status' => $status,
        'expiry_status' => $status,
        'registration_expires_at' => data_get($payload, 'expires_at', $managedDomain->registration_expires_at),
        'last_synced_at' => now(),
    ])->save();

    if (in_array($status, ['expired', 'transferred_out'], true)) {
        $this->transitions->fallbackPrimaryToIdentity($managedDomain);
    }

    return $managedDomain->refresh();
}
```

- [ ] **Step 5: Run the lifecycle and activation tests to verify they pass**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainActivationTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainActivationTest
PASS  Tests\Feature\ManagedDomainRenewalLifecycleTest
```

- [ ] **Step 6: Commit the lifecycle reconciliation slice**

```bash
git add app/Services/ManagedDomainLifecycleTransitionService.php app/Services/ManagedDomainLifecycleSyncService.php app/Jobs/SyncManagedDomainRenewalStatusJob.php app/Jobs/SyncManagedDomainLifecycleJob.php app/Jobs/SyncManagedDomainStatusJob.php app/Services/ManagedDomainActivationService.php routes/console.php tests/Feature/ManagedDomainActivationTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php
git commit -m "feat: add managed domain lifecycle reconciliation"
```

### Task 4: Add transfer-out, lock/unlock, and EPP operations for Shopindy-managed domains only

**Files:**
- Create: `app/Services/ManagedDomainTransferService.php`
- Create: `app/Jobs/SyncManagedDomainTransferStatusJob.php`
- Modify: `app/Services/AksaraRegistrarGateway.php`
- Modify: `tests/Feature/ManagedDomainTransferOperationsTest.php`
- Test: `tests/Feature/ManagedDomainRenewalLifecycleTest.php`

- [ ] **Step 1: Write the failing transfer-operation tests**

```php
public function test_transfer_out_creates_request_and_reveals_epp_for_eligible_managed_domain(): void
{
    $managedDomain = ManagedDomain::factory()->create([
        'lifecycle_status' => 'active',
        'transfer_lock_enabled' => false,
    ]);

    $request = app(ManagedDomainTransferService::class)->requestTransferOut($managedDomain);

    $this->assertSame('requested', $request->status);
    $this->assertNotNull($request->epp_code_revealed_at);
}

public function test_byo_domain_cannot_use_managed_transfer_controls(): void
{
    $storeDomain = StoreDomain::factory()->create([
        'managed_domain_id' => null,
        'type' => StoreDomain::TYPE_CUSTOM,
    ]);

    $this->expectException(DomainException::class);

    app(ManagedDomainTransferService::class)->assertManagedDomainLink($storeDomain);
}
```

- [ ] **Step 2: Run the transfer test and confirm it fails**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainTransferOperationsTest.php
```

Expected:

```text
FAIL  Tests\Feature\ManagedDomainTransferOperationsTest
  Class "App\\Services\\ManagedDomainTransferService" not found
```

- [ ] **Step 3: Add transfer, unlock, and EPP operations**

```php
class ManagedDomainTransferService
{
    public function requestTransferOut(ManagedDomain $managedDomain): ManagedDomainTransferRequest
    {
        if ($managedDomain->transfer_lock_enabled) {
            throw new DomainException('Managed domain must be unlocked before transfer.');
        }

        return $managedDomain->transferRequests()->create([
            'store_id' => $managedDomain->store_id,
            'status' => 'requested',
            'requested_at' => now(),
            'epp_code_revealed_at' => now(),
            'payload' => [
                'epp_code' => $this->gateway->getAuthCode($managedDomain),
            ],
        ]);
    }

    public function unlock(ManagedDomain $managedDomain): ManagedDomain
    {
        $this->gateway->unlockDomain($managedDomain);

        $managedDomain->forceFill([
            'transfer_lock_enabled' => false,
        ])->save();

        return $managedDomain->refresh();
    }
}
```

- [ ] **Step 4: Extend the gateway for lock and EPP operations**

```php
public function unlockDomain(ManagedDomain $managedDomain): void
{
    $this->client->post('/domains/unlock', [
        'domain' => $managedDomain->domain_name,
    ]);
}

public function getAuthCode(ManagedDomain $managedDomain): string
{
    $response = $this->client->post('/domains/epp-code', [
        'domain' => $managedDomain->domain_name,
    ]);

    return (string) data_get($response, 'epp_code');
}
```

- [ ] **Step 5: Run the transfer tests and verify they pass**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainTransferOperationsTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainTransferOperationsTest
```

- [ ] **Step 6: Commit the ownership-controls slice**

```bash
git add app/Services/ManagedDomainTransferService.php app/Jobs/SyncManagedDomainTransferStatusJob.php app/Services/AksaraRegistrarGateway.php tests/Feature/ManagedDomainTransferOperationsTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php
git commit -m "feat: add managed domain ownership controls"
```

### Task 5: Extend the Filament domains UX for lifecycle visibility and source-aware ownership controls

**Files:**
- Modify: `app/Filament/Pages/Domains.php`
- Modify: `app/Filament/Pages/ManagedDomainDetail.php`
- Modify: `app/Filament/Pages/DomainsDetail.php`
- Modify: `resources/views/filament/pages/domains.blade.php`
- Modify: `resources/views/filament/pages/managed-domain-detail.blade.php`
- Modify: `resources/views/filament/pages/domains-detail.blade.php`
- Create: `tests/Feature/ManagedDomainAdminLifecyclePageTest.php`
- Modify: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

- [ ] **Step 1: Write the failing page-behavior tests**

```php
public function test_domains_overview_shows_expiry_warning_for_managed_domain(): void
{
    $membership = MerchantMembership::factory()->owner()->create();
    $managedDomain = ManagedDomain::factory()->create([
        'store_id' => $membership->store_id,
        'lifecycle_status' => 'renewal_due',
    ]);

    Livewire::actingAs($membership->user)
        ->test(Domains::class)
        ->assertSee('Renewal due')
        ->assertSee($managedDomain->domain_name)
        ->assertSee('Renew now');
}

public function test_byo_detail_page_does_not_show_transfer_controls(): void
{
    $membership = MerchantMembership::factory()->owner()->create();
    $storeDomain = StoreDomain::factory()->create([
        'store_id' => $membership->store_id,
        'managed_domain_id' => null,
        'type' => StoreDomain::TYPE_CUSTOM,
    ]);

    Livewire::actingAs($membership->user)
        ->test(DomainsDetail::class, ['domain' => $storeDomain->hostname])
        ->assertSee('Connected external domain')
        ->assertDontSee('Reveal EPP code')
        ->assertDontSee('Request transfer-out');
}
```

- [ ] **Step 2: Run the page tests and confirm they fail**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainAdminLifecyclePageTest.php
```

Expected:

```text
FAIL  Tests\Feature\ManagedDomainAdminLifecyclePageTest
  Failed asserting that 'Renewal due' is present
```

- [ ] **Step 3: Add lifecycle warning cards and managed-domain actions to the overview**

```php
$renewalDueDomains = ManagedDomain::query()
    ->where('store_id', $store->id)
    ->whereIn('lifecycle_status', ['expiring_soon', 'renewal_due', 'renewal_failed', 'grace_period', 'redemption'])
    ->orderBy('registration_expires_at')
    ->get();
```

```blade
@foreach ($renewalDueDomains as $managedDomain)
    <x-filament::section>
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="text-sm font-medium">{{ $managedDomain->domain_name }}</p>
                <p class="text-sm text-gray-500">{{ str($managedDomain->lifecycle_status)->replace('_', ' ')->title() }}</p>
            </div>
            <x-filament::button :href="route('filament.admin.pages.managed-domain-detail', ['domain' => $managedDomain->domain_name])">
                {{ $managedDomain->lifecycle_status === 'renewal_due' ? 'Renew now' : 'View issue' }}
            </x-filament::button>
        </div>
    </x-filament::section>
@endforeach
```

- [ ] **Step 4: Keep BYO detail source-aware and hide ownership controls**

```blade
@if ($domainSource === 'managed')
    <x-filament::section heading="Ownership & transfer">
        <x-filament::button>Request transfer-out</x-filament::button>
        <x-filament::button color="gray">Reveal EPP code</x-filament::button>
    </x-filament::section>
@else
    <x-filament::section heading="Domain ownership">
        <p class="text-sm text-gray-500">Domain ownership is managed with your external registrar.</p>
    </x-filament::section>
@endif
```

- [ ] **Step 5: Run the page tests and verify they pass**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainAdminLifecyclePageTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainAdminLifecyclePageTest
PASS  Tests\Feature\MerchantPaymentsSettingsDomainsTest
```

- [ ] **Step 6: Commit the V2 merchant UX slice**

```bash
git add app/Filament/Pages/Domains.php app/Filament/Pages/ManagedDomainDetail.php app/Filament/Pages/DomainsDetail.php resources/views/filament/pages/domains.blade.php resources/views/filament/pages/managed-domain-detail.blade.php resources/views/filament/pages/domains-detail.blade.php tests/Feature/ManagedDomainAdminLifecyclePageTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
git commit -m "feat: add managed domain lifecycle admin ui"
```

### Task 6: Run focused regression coverage and ship the V2 slice cleanly

**Files:**
- Modify: `tests/Feature/ManagedDomainRenewalLifecycleTest.php`
- Modify: `tests/Feature/ManagedDomainTransferOperationsTest.php`
- Modify: `tests/Feature/ManagedDomainAdminLifecyclePageTest.php`
- Modify: `tests/Feature/ManagedDomainPurchasePaymentTest.php`
- Modify: `tests/Feature/ManagedDomainActivationTest.php`

- [ ] **Step 1: Add any missing edge-case assertions before final verification**

```php
public function test_byo_domain_never_gets_renewal_or_transfer_controls(): void
{
    $storeDomain = StoreDomain::factory()->create([
        'managed_domain_id' => null,
        'type' => StoreDomain::TYPE_CUSTOM,
    ]);

    $this->assertNull($storeDomain->managed_domain_id);
    $this->assertFalse($storeDomain->isManagedPurchase());
}
```

- [ ] **Step 2: Run Pint on the touched PHP files**

Run:

```bash
vendor/bin/sail bin pint --dirty --format agent
```

Expected:

```text
✓
```

- [ ] **Step 3: Run the focused V2 regression suite**

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/ManagedDomainRenewalLifecycleTest.php tests/Feature/ManagedDomainTransferOperationsTest.php tests/Feature/ManagedDomainAdminLifecyclePageTest.php tests/Feature/ManagedDomainPurchasePaymentTest.php tests/Feature/ManagedDomainActivationTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
```

Expected:

```text
PASS  Tests\Feature\ManagedDomainRenewalLifecycleTest
PASS  Tests\Feature\ManagedDomainTransferOperationsTest
PASS  Tests\Feature\ManagedDomainAdminLifecyclePageTest
PASS  Tests\Feature\ManagedDomainPurchasePaymentTest
PASS  Tests\Feature\ManagedDomainActivationTest
PASS  Tests\Feature\MerchantPaymentsSettingsDomainsTest
```

- [ ] **Step 4: Commit the final V2 delivery**

```bash
git add tests/Feature/ManagedDomainRenewalLifecycleTest.php tests/Feature/ManagedDomainTransferOperationsTest.php tests/Feature/ManagedDomainAdminLifecyclePageTest.php tests/Feature/ManagedDomainPurchasePaymentTest.php tests/Feature/ManagedDomainActivationTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
git commit -m "feat: ship managed domains v2"
```
