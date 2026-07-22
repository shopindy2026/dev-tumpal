# Platform-Controlled Dynamic Split Rules Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Replace the fake/manual global Xendit split-rule env dependency with a platform-controlled package commission matrix and Shopindy-managed reusable Xendit split-rule registry, while keeping checkout/runtime truthful and hiding unready methods from customers.

**Architecture:** Subscription plans become the business source of truth for per-method commission percentages. A reusable Xendit split-rule registry maps method/rate definitions to provider `splitru_...` ids with explicit sync status. Runtime resolves the selected method's current package rate and only allows checkout methods backed by `ready` split rules, while payment and finance snapshots persist the exact commission truth used by each attempt.

**Tech Stack:** Laravel, Eloquent, Filament, Blade, PHPUnit feature tests, Xendit API

---

### Task 1: Add package commission matrix and split-rule registry schema

**Files:**
- Create: `database/migrations/2026_04_13_100000_create_subscription_plan_payment_method_rates_table.php`
- Create: `database/migrations/2026_04_13_101000_create_xendit_split_rules_table.php`
- Create: `app/Models/SubscriptionPlanPaymentMethodRate.php`
- Create: `app/Models/XenditSplitRule.php`
- Modify: `app/Models/SubscriptionPlan.php`
- Modify: `app/Models/PaymentAttempt.php`
- Modify: `app/Models/Transaction.php`
- Test: `tests/Feature/PlatformSystemSettingsTest.php`
- Test: `tests/Feature/PaymentCoreDomainTest.php`

- [ ] **Step 1: Write the failing schema/model tests**

Add assertions to `tests/Feature/PlatformSystemSettingsTest.php` and `tests/Feature/PaymentCoreDomainTest.php` covering:

```php
$this->assertDatabaseHas('subscription_plan_payment_method_rates', [
    'subscription_plan_id' => $plan->id,
    'method_code' => 'QRIS',
    'commission_percent' => '5.00',
]);

$this->assertDatabaseHas('xendit_split_rules', [
    'method_code' => 'QRIS',
    'commission_percent' => '5.00',
    'currency' => 'IDR',
    'sync_status' => 'pending_sync',
]);
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/PlatformSystemSettingsTest.php tests/Feature/PaymentCoreDomainTest.php --filter='split|commission|rate'`

Expected: FAIL with missing tables/models/columns.

- [ ] **Step 3: Add migrations and models**

Create the two tables with explicit unique constraints:

```php
$table->unique(['subscription_plan_id', 'method_code']);
```

and:

```php
$table->unique([
    'provider_name',
    'environment_key',
    'method_code',
    'commission_percent',
    'currency',
    'destination_mode',
], 'xendit_split_rules_registry_unique');
```

Add snapshot fields to active runtime records:

```php
$table->decimal('commission_percent', 5, 2)->nullable()->after('xendit_channel_code');
$table->string('xendit_split_rule_registry_key', 191)->nullable()->after('xendit_split_rule_id');
```

and transaction fields if missing equivalent truth:

```php
$table->decimal('commission_percent', 5, 2)->nullable()->after('gross_amount');
$table->string('payment_method_code', 120)->nullable()->after('commission_percent');
$table->string('provider_split_rule_id', 120)->nullable()->after('payment_method_code');
```

- [ ] **Step 4: Wire model relations minimally**

Add plan relations:

```php
public function paymentMethodRates(): HasMany
{
    return $this->hasMany(SubscriptionPlanPaymentMethodRate::class);
}
```

and registry constants:

```php
public const STATUS_READY = 'ready';
public const STATUS_PENDING_SYNC = 'pending_sync';
public const STATUS_SYNC_FAILED = 'sync_failed';
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test tests/Feature/PlatformSystemSettingsTest.php tests/Feature/PaymentCoreDomainTest.php --filter='split|commission|rate'`

Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add database/migrations app/Models tests/Feature/PlatformSystemSettingsTest.php tests/Feature/PaymentCoreDomainTest.php
git commit -m "feat: add package commission and split rule schema"
```

### Task 2: Centralize package commission truth and remove active env split-rule dependency

**Files:**
- Create: `app/Services/SubscriptionPlanPaymentMethodRateService.php`
- Create: `app/Services/XenditSplitRuleRegistryService.php`
- Modify: `app/Services/XenditOwnedPaymentMethodCatalogService.php`
- Modify: `app/Services/XenditOwnedPaymentRuntimeConfigService.php`
- Modify: `config/services.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
- Test: `tests/Feature/XenditAdapterIntegrationTest.php`

- [ ] **Step 1: Write the failing service/config tests**

Add tests that prove:

```php
config()->set('services.xendit.split_rule_id', 'fake-env-id');

$this->assertSame(
    5.00,
    app(SubscriptionPlanPaymentMethodRateService::class)->commissionPercentForStoreAndMethod($store, 'QRIS')
);
```

and runtime no longer resolves split rules from `config('services.xendit.split_rule_id')`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/XenditAdapterIntegrationTest.php --filter='split_rule|commissionPercent|fake-env-id'`

Expected: FAIL because runtime still uses env split rule config.

- [ ] **Step 3: Implement package commission truth service**

Create:

```php
public function commissionPercentForStoreAndMethod(Store $store, string $methodCode): string
{
    $plan = $store->subscriptionPlan ?? app(EnsureStoreBillingDefaultsService::class)->ensureDefaultPlan();

    $rate = $plan->paymentMethodRates()->where('method_code', $methodCode)->first();

    if (! $rate) {
        throw new RuntimeException("No commission rate configured for [$methodCode].");
    }

    return number_format((float) $rate->commission_percent, 2, '.', '');
}
```

- [ ] **Step 4: Remove active runtime split-rule lookup from env**

Change `XenditOwnedPaymentRuntimeConfigService` so it no longer exposes `splitRuleId()` as the active runtime source. Keep only method/runtime capability config there.

In `config/services.php`, remove `split_rule_id` from active runtime use. A temporary compatibility comment is acceptable, but no active payment creation path may read it.

- [ ] **Step 5: Add registry-key helper**

In `XenditSplitRuleRegistryService` add:

```php
public function registryKey(string $methodCode, string $commissionPercent, string $currency = 'IDR', string $destinationMode = 'platform_master'): string
{
    return implode(':', [
        'xendit',
        app()->environment(),
        $methodCode,
        number_format((float) $commissionPercent, 2, '.', ''),
        $currency,
        $destinationMode,
    ]);
}
```

- [ ] **Step 6: Run tests to verify they pass**

Run: `php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/XenditAdapterIntegrationTest.php --filter='split_rule|commissionPercent|fake-env-id'`

Expected: PASS

- [ ] **Step 7: Commit**

```bash
git add app/Services app/Models config/services.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/XenditAdapterIntegrationTest.php
git commit -m "refactor: move split rule runtime off env config"
```

### Task 3: Seed and maintain per-plan full payment-method commission matrices

**Files:**
- Modify: `app/Services/EnsureStoreBillingDefaultsService.php`
- Modify: `app/Services/EnsureStorePaymentCoreDefaultsService.php`
- Create: `app/Services/SyncSubscriptionPlanPaymentMethodRatesService.php`
- Test: `tests/Feature/PlatformSystemSettingsTest.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

- [ ] **Step 1: Write the failing rate-materialization tests**

Add tests that prove every active subscription plan gets rows for every supported exact payment method, with initial `5.00` values:

```php
$catalogCodes = app(XenditOwnedPaymentMethodCatalogService::class)->methodCodes();

foreach ($catalogCodes as $code) {
    $this->assertDatabaseHas('subscription_plan_payment_method_rates', [
        'subscription_plan_id' => $plan->id,
        'method_code' => $code,
        'commission_percent' => '5.00',
    ]);
}
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/PlatformSystemSettingsTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php --filter='payment_method_rates|5.00'`

Expected: FAIL because plans do not yet materialize full rate matrices.

- [ ] **Step 3: Implement the sync service**

Create a service that ensures every plan has a full method matrix:

```php
public function ensureForPlan(SubscriptionPlan $plan, string $defaultCommissionPercent = '5.00'): void
{
    foreach (app(XenditOwnedPaymentMethodCatalogService::class)->methodCodes() as $methodCode) {
        SubscriptionPlanPaymentMethodRate::query()->firstOrCreate(
            [
                'subscription_plan_id' => $plan->id,
                'method_code' => $methodCode,
            ],
            [
                'commission_percent' => $defaultCommissionPercent,
            ],
        );
    }
}
```

- [ ] **Step 4: Call the sync service from defaults/bootstrap flows**

After default plan creation or retrieval, ensure its method rates exist.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test tests/Feature/PlatformSystemSettingsTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php --filter='payment_method_rates|5.00'`

Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Services tests/Feature/PlatformSystemSettingsTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
git commit -m "feat: materialize full plan payment method rates"
```

### Task 4: Add split-rule sync service and persist provider registry state

**Files:**
- Create: `app/Services/XenditCreateSplitRuleService.php`
- Create: `app/Services/SyncXenditSplitRuleRegistryService.php`
- Modify: `app/Services/XenditApiClient.php`
- Test: `tests/Feature/XenditAdapterIntegrationTest.php`
- Test: `tests/Feature/PlatformSystemSettingsTest.php`

- [ ] **Step 1: Write the failing split-rule sync tests**

Add tests that prove:

```php
Http::fake([
    'https://api.xendit.test/split_rules' => Http::response([
        'id' => 'splitru_qris_3pct',
    ], 200),
]);

$row = app(SyncXenditSplitRuleRegistryService::class)->ensureReady('QRIS', '3.00');

$this->assertSame('ready', $row->sync_status);
$this->assertSame('splitru_qris_3pct', $row->provider_split_rule_id);
```

and failure path:

```php
$this->assertSame('sync_failed', $row->sync_status);
$this->assertNotNull($row->last_error_message);
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/XenditAdapterIntegrationTest.php tests/Feature/PlatformSystemSettingsTest.php --filter='splitru_|sync_failed|split_rules'`

Expected: FAIL because no split-rule sync service exists.

- [ ] **Step 3: Implement create-split-rule client**

Create `XenditCreateSplitRuleService` that posts:

```php
$payload = [
    'name' => sprintf('Shopindy %s %s%%', $methodCode, rtrim(rtrim($commissionPercent, '0'), '.')),
    'description' => sprintf('Shopindy %s commission for %s', $commissionPercent, $methodCode),
    'routes' => [[
        'percent_amount' => (float) $commissionPercent,
        'currency' => $currency,
        'destination_account_id' => null,
        'reference_id' => sprintf('shopindy:%s:%s:%s', $methodCode, $commissionPercent, $currency),
    ]],
];
```

against `/split_rules`.

- [ ] **Step 4: Implement registry sync service**

Create:

```php
public function ensureReady(string $methodCode, string $commissionPercent, string $currency = 'IDR', string $destinationMode = 'platform_master'): XenditSplitRule
{
    $row = XenditSplitRule::query()->firstOrCreate([...], [
        'sync_status' => XenditSplitRule::STATUS_PENDING_SYNC,
    ]);

    if ($row->sync_status === XenditSplitRule::STATUS_READY && filled($row->provider_split_rule_id)) {
        return $row;
    }

    try {
        $providerId = $this->createSplitRuleService->create(...);

        $row->forceFill([
            'provider_split_rule_id' => $providerId,
            'sync_status' => XenditSplitRule::STATUS_READY,
            'last_synced_at' => now(),
            'last_error_message' => null,
        ])->save();
    } catch (\Throwable $e) {
        $row->forceFill([
            'sync_status' => XenditSplitRule::STATUS_SYNC_FAILED,
            'last_error_message' => $e->getMessage(),
        ])->save();
    }

    return $row->fresh();
}
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test tests/Feature/XenditAdapterIntegrationTest.php tests/Feature/PlatformSystemSettingsTest.php --filter='splitru_|sync_failed|split_rules'`

Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Services tests/Feature/XenditAdapterIntegrationTest.php tests/Feature/PlatformSystemSettingsTest.php
git commit -m "feat: sync reusable xendit split rule registry"
```

### Task 5: Make platform package edits update rates and trigger split-rule sync

**Files:**
- Modify: `app/Services/SystemSettingsService.php` (only if existing package-edit path depends on it)
- Modify: subscription-plan management services/controllers/pages used by platform
- Create: `app/Services/UpdateSubscriptionPlanPaymentMethodRatesService.php`
- Modify: relevant Filament platform package page/view/controller files already used in repo
- Test: `tests/Feature/PlatformSystemSettingsTest.php`
- Test: `tests/Feature/PlatformAdminCoreOpsTest.php`

- [ ] **Step 1: Write the failing platform package-rate tests**

Add tests that prove platform can update a plan's per-method commission matrix and see sync status:

```php
$this->assertDatabaseHas('subscription_plan_payment_method_rates', [
    'subscription_plan_id' => $plan->id,
    'method_code' => 'QRIS',
    'commission_percent' => '3.00',
]);

$this->assertSee('Ready');
$this->assertSee('Pending sync');
$this->assertSee('Sync failed');
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/PlatformSystemSettingsTest.php tests/Feature/PlatformAdminCoreOpsTest.php --filter='commission matrix|Pending sync|Sync failed|Ready'`

Expected: FAIL because package UI/service does not yet manage method rates.

- [ ] **Step 3: Implement the update service**

Use a service shaped like:

```php
public function updateRates(SubscriptionPlan $plan, array $rates): void
{
    foreach ($rates as $methodCode => $commissionPercent) {
        SubscriptionPlanPaymentMethodRate::query()->updateOrCreate(
            [
                'subscription_plan_id' => $plan->id,
                'method_code' => $methodCode,
            ],
            [
                'commission_percent' => number_format((float) $commissionPercent, 2, '.', ''),
            ],
        );

        $this->syncXenditSplitRuleRegistryService->ensureReady($methodCode, number_format((float) $commissionPercent, 2, '.', ''));
    }
}
```

- [ ] **Step 4: Expose sync state in platform package UI**

Add method rows with:

```php
[
    'method_code' => 'QRIS',
    'label' => 'QRIS',
    'commission_percent' => '3.00',
    'sync_status' => 'ready',
    'provider_split_rule_id' => 'splitru_qris_3pct',
    'last_error_message' => null,
]
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test tests/Feature/PlatformSystemSettingsTest.php tests/Feature/PlatformAdminCoreOpsTest.php --filter='commission matrix|Pending sync|Sync failed|Ready'`

Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Services app/Filament app/Http tests/Feature/PlatformSystemSettingsTest.php tests/Feature/PlatformAdminCoreOpsTest.php
git commit -m "feat: let platform manage package payment commissions"
```

### Task 6: Hide non-ready methods from merchant/payment read models and checkout

**Files:**
- Modify: `app/Services/StorePaymentMethodSettingService.php`
- Modify: `app/Services/MerchantPaymentStatusService.php`
- Modify: `app/Http/Controllers/Storefront/CheckoutController.php`
- Modify: `resources/views/filament/pages/payments.blade.php`
- Modify: `resources/views/storefront/themes/minimal/pages/checkout.blade.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
- Test: `tests/Feature/StorefrontHybridPaymentFlowTest.php`

- [ ] **Step 1: Write the failing availability tests**

Add tests proving methods with `pending_sync` or `sync_failed` do not appear:

```php
$this->assertDontSee('QRIS');
$this->assertDontSee('BCA Virtual Account');
```

when their required split-rule rows are not ready, even if merchant enabled them.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/StorefrontHybridPaymentFlowTest.php --filter='pending_sync|sync_failed|ready'`

Expected: FAIL because checkout/admin still surface enabled methods without registry gating.

- [ ] **Step 3: Gate availability in shared method service**

Filter grouped methods using:

```php
$registry = $this->xenditSplitRuleRegistryService->findReady(
    $method['code'],
    $this->subscriptionPlanPaymentMethodRateService->commissionPercentForStoreAndMethod($store, $method['code']),
);

if (! $registry) {
    return null;
}
```

- [ ] **Step 4: Update merchant/admin truth copy**

Keep merchant control wording, but only show methods that are currently usable under package + provider sync truth.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/StorefrontHybridPaymentFlowTest.php --filter='pending_sync|sync_failed|ready'`

Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Services app/Http resources/views tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/StorefrontHybridPaymentFlowTest.php
git commit -m "feat: hide non-ready payment methods from checkout"
```

### Task 7: Resolve split rules from package rates in payment runtime

**Files:**
- Modify: `app/Services/CheckoutSubmitService.php`
- Modify: `app/Services/CreatePaymentAttemptService.php`
- Modify: `app/Services/XenditCreatePaymentService.php`
- Modify: `app/Services/XenditCreatePaymentRequestService.php`
- Modify: `app/Services/RetryOrderPaymentService.php`
- Modify: `app/Services/StorefrontPaymentRuntimeResolverService.php`
- Test: `tests/Feature/PaymentCoreDomainTest.php`
- Test: `tests/Feature/XenditAdapterIntegrationTest.php`

- [ ] **Step 1: Write the failing runtime tests**

Add tests that prove:

```php
$this->assertSame('3.00', $attempt->commission_percent);
$this->assertSame('splitru_qris_3pct', $attempt->xendit_split_rule_id);
```

and retry uses latest rate:

```php
$this->assertSame('3.00', $retriedAttempt->commission_percent);
```

after the plan rate was changed from `5.00` to `3.00`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/PaymentCoreDomainTest.php tests/Feature/XenditAdapterIntegrationTest.php --filter='commission_percent|splitru_qris_3pct|retry'`

Expected: FAIL because runtime still expects old split-rule source.

- [ ] **Step 3: Resolve ready split rule in checkout/runtime**

Inject the services and compute:

```php
$commissionPercent = $this->subscriptionPlanPaymentMethodRateService
    ->commissionPercentForStoreAndMethod($order->store, $channelCode);

$splitRule = $this->xenditSplitRuleRegistryService
    ->requireReady($channelCode, $commissionPercent, $paymentIntent->currency);
```

Use:

```php
'with-split-rule' => $splitRule->provider_split_rule_id,
```

instead of env config.

- [ ] **Step 4: Persist new attempt snapshot truth**

Make sure `CreatePaymentAttemptService` stores:

```php
'commission_percent' => $providerPayment['commission_percent'] ?? null,
'xendit_split_rule_id' => $providerPayment['xendit_split_rule_id'] ?? null,
'xendit_split_rule_registry_key' => $providerPayment['xendit_split_rule_registry_key'] ?? null,
```

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test tests/Feature/PaymentCoreDomainTest.php tests/Feature/XenditAdapterIntegrationTest.php --filter='commission_percent|splitru_qris_3pct|retry'`

Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Services app/Models tests/Feature/PaymentCoreDomainTest.php tests/Feature/XenditAdapterIntegrationTest.php
git commit -m "feat: resolve payment split rules from package rates"
```

### Task 8: Align finance finalization and platform/merchant surfaces to dynamic commission truth

**Files:**
- Modify: `app/Services/FeeCalculationService.php`
- Modify: `app/Services/FinalizeSuccessfulPaymentService.php`
- Modify: `app/Services/MerchantFinanceService.php`
- Modify: `app/Services/PlatformCoreOpsService.php`
- Modify: `resources/views/filament/pages/order-detail.blade.php`
- Modify: `resources/views/filament/pages/finance-ledger.blade.php`
- Modify: `resources/views/filament/pages/wallet.blade.php`
- Modify: `resources/views/filament/platform/pages/store-profile.blade.php`
- Test: `tests/Feature/MerchantFinanceOperationsTest.php`
- Test: `tests/Feature/PlatformAdminCoreOpsTest.php`

- [ ] **Step 1: Write the failing finance tests**

Add tests that prove a `3.00%` QRIS payment produces:

```php
$this->assertSame(97000, $transaction->merchant_entitlement_amount);
$this->assertSame(3000, $transaction->platform_gross_fee_amount);
$this->assertSame('3.00', $transaction->commission_percent);
```

for a `100000` gross payment.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test tests/Feature/MerchantFinanceOperationsTest.php tests/Feature/PlatformAdminCoreOpsTest.php --filter='3.00|97000|3000|commission_percent'`

Expected: FAIL because finance still assumes the old fixed model.

- [ ] **Step 3: Implement dynamic commission calculations**

Update fee calculation to use snapped attempt/transaction `commission_percent`:

```php
$platformGrossFeeAmount = (int) floor($grossAmount * ((float) $commissionPercent / 100));
$merchantEntitlementAmount = $grossAmount - $platformGrossFeeAmount;
```

Persist the snapped commission percent and derived values during finalization.

- [ ] **Step 4: Update merchant/platform read models**

Surface:

- selected payment method
- applied commission percent
- merchant entitlement
- platform fee
- processor fee
- platform net

without referring to a fixed `95%` promise anymore.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test tests/Feature/MerchantFinanceOperationsTest.php tests/Feature/PlatformAdminCoreOpsTest.php --filter='3.00|97000|3000|commission_percent'`

Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Services resources/views tests/Feature/MerchantFinanceOperationsTest.php tests/Feature/PlatformAdminCoreOpsTest.php
git commit -m "feat: align finance truth to dynamic package commissions"
```

### Task 9: Run final targeted regressions and remove runtime dependency on fake env split rule

**Files:**
- Modify: `config/services.php`
- Modify: directly affected tests
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
- Test: `tests/Feature/PlatformSystemSettingsTest.php`
- Test: `tests/Feature/PlatformAdminCoreOpsTest.php`
- Test: `tests/Feature/PaymentCoreDomainTest.php`
- Test: `tests/Feature/XenditAdapterIntegrationTest.php`
- Test: `tests/Feature/StorefrontHybridPaymentFlowTest.php`
- Test: `tests/Feature/MerchantFinanceOperationsTest.php`

- [ ] **Step 1: Write/remove the final env-dependency assertions**

Replace any remaining test setup that depends on:

```php
config()->set('services.xendit.split_rule_id', 'split-rule-owned-merchant-master-5pct');
```

with registry-backed setup.

- [ ] **Step 2: Run the directly affected red/green tests**

Run: `php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/PlatformSystemSettingsTest.php tests/Feature/PlatformAdminCoreOpsTest.php tests/Feature/PaymentCoreDomainTest.php tests/Feature/XenditAdapterIntegrationTest.php tests/Feature/StorefrontHybridPaymentFlowTest.php tests/Feature/MerchantFinanceOperationsTest.php`

Expected: PASS

- [ ] **Step 3: Clear and rebuild view cache**

Run:

```bash
php artisan view:clear
php artisan view:cache
```

Expected: both commands succeed.

- [ ] **Step 4: Run the final verification batch**

Run:

```bash
php artisan test tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/PlatformSystemSettingsTest.php tests/Feature/PlatformAdminCoreOpsTest.php tests/Feature/PaymentCoreDomainTest.php tests/Feature/XenditAdapterIntegrationTest.php tests/Feature/StorefrontHybridPaymentFlowTest.php tests/Feature/MerchantFinanceOperationsTest.php tests/Feature/CustomerAccountGuestTrackingTest.php
```

Expected: PASS with zero failures.

- [ ] **Step 5: Commit**

```bash
git add config/services.php tests/Feature
git commit -m "test: remove fake split rule env dependency"
```

## Self-Review

- Spec coverage: covered schema, runtime, package-owned rates, split-rule sync, checkout hiding, retry/current-rate behavior, finance truth, and final regression pass.
- Placeholder scan: no `TODO`, `TBD`, or implicit “handle later” steps remain in the plan.
- Type consistency: plan uses `commission_percent`, `provider_split_rule_id`, `sync_status`, `pending_sync`, `sync_failed`, and `ready` consistently across schema, services, UI, and tests.

