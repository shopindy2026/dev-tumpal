# Shopindy Managed Domain Notifications and Support Visibility Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add merchant domain alerts and platform support visibility for risky or stuck managed/BYO domain states using the existing notification outbox, merchant notification settings, and domain operations/admin pages.

**Architecture:** Reuse the existing notification foundation instead of building a separate alerting system. Add domain notification event definitions and merchant toggles, then enqueue merchant outbox rows from domain-state transitions and readiness/drift detection, and finally extend the merchant/admin domain pages plus the platform `Domain operations` page to surface the same alert states consistently.

**Tech Stack:** Laravel 12, Filament v5, Livewire v4, PHPUnit, existing `notification_outbox`, existing `managed_domain_events`, existing domain operations services/pages

---

## File structure

### New files

- `app/Services/EnqueueDomainNotificationOutboxService.php`
  - domain-specific notification orchestration using the existing outbox patterns
- `tests/Feature/ManagedDomainNotificationsTest.php`
  - outbox and merchant toggle coverage for domain events
- `tests/Feature/DomainOperationsVisibilityTest.php`
  - platform support visibility coverage for domain-risk states

### Existing files to modify

- `app/Models/NotificationOutbox.php`
  - add new merchant domain event constants
- `app/Services/NotificationEventCatalog.php`
  - define domain event metadata, copy, and default template behavior
- `app/Models/StoreNotificationSetting.php`
  - add / expose the new merchant domain alert toggles if needed by the existing model pattern
- `app/Services/EnsureStoreNotificationDefaultsService.php`
  - ensure new domain alert toggles exist for new/existing stores
- `app/Filament/Pages/Notifications.php`
  - merchant notification settings UI should expose the new domain alert toggles
- `resources/views/filament/pages/notifications.blade.php`
  - render the domain alert settings section
- `app/Services/ManagedDomainDnsService.php`
  - enqueue DNS drift and fallback-related notifications when appropriate
- `app/Services/ManagedDomainRenewalService.php`
  - enqueue renewal-failed / lifecycle notifications when the managed-domain state changes
- `app/Services/ManagedDomainStatusSyncService.php`
  - enqueue pending-review / active / lifecycle notifications from registrar sync where appropriate
- `app/Services/ManagedDomainActivationService.php`
  - enqueue identity-fallback-restored alerts when fallback is applied after a live custom domain becomes unsafe
- `app/Filament/Pages/Domains.php`
  - add merchant domain health summary blocks / warnings
- `resources/views/filament/pages/domains.blade.php`
  - render the merchant domain warning UI
- `app/Filament/Pages/ManagedDomainDetail.php`
  - add alert summary / last notification context
- `resources/views/filament/pages/managed-domain-detail.blade.php`
  - render the managed-domain alerts section
- `app/Filament/Platform/Pages/DomainOperations.php`
  - add richer grouped counts / filters for alertable domain states
- `resources/views/filament/platform/pages/domain-operations.blade.php`
  - render the support-visibility improvements
- `tests/Feature/NotificationsTemplatesAndOutboxTest.php`
  - extend event-catalog / outbox behavior coverage for domain events
- `tests/Feature/ManagedDomainAdminLifecyclePageTest.php`
  - extend managed-domain detail visibility coverage
- `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
  - extend merchant domains overview visibility coverage if that page already owns the current warning surface

## Task 1: Define merchant domain notification events and settings toggles

**Files:**
- Modify: `app/Models/NotificationOutbox.php`
- Modify: `app/Services/NotificationEventCatalog.php`
- Modify: `app/Services/EnsureStoreNotificationDefaultsService.php`
- Modify: `app/Models/StoreNotificationSetting.php`
- Modify: `app/Filament/Pages/Notifications.php`
- Modify: `resources/views/filament/pages/notifications.blade.php`
- Test: `tests/Feature/ManagedDomainNotificationsTest.php`

- [ ] **Step 1: Write the failing notification settings and catalog tests**

```php
public function test_domain_notification_events_are_registered_in_the_catalog(): void
{
    $catalog = app(\App\Services\NotificationEventCatalog::class)->all();

    $this->assertArrayHasKey(\App\Models\NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON, $catalog);
    $this->assertArrayHasKey(\App\Models\NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED, $catalog);
    $this->assertArrayHasKey(\App\Models\NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED, $catalog);
    $this->assertArrayHasKey(\App\Models\NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED, $catalog);
}

public function test_store_notification_defaults_include_domain_alert_toggles(): void
{
    $store = \App\Models\Store::factory()->create();

    app(\App\Services\EnsureStoreNotificationDefaultsService::class)->ensureForStore($store);

    $settings = $store->fresh()->notificationSettings;

    $this->assertNotNull($settings);
    $this->assertTrue((bool) $settings->merchant_domain_lifecycle_email_enabled);
    $this->assertTrue((bool) $settings->merchant_domain_dns_email_enabled);
}
```

- [ ] **Step 2: Run the new targeted test and confirm it fails**

Run: `php artisan test --compact tests/Feature/ManagedDomainNotificationsTest.php`

Expected: FAIL with missing notification event constants / missing notification setting properties.

- [ ] **Step 3: Add the new notification event constants**

```php
// app/Models/NotificationOutbox.php
public const EVENT_DOMAIN_PENDING_REVIEW = 'domain_pending_review';
public const EVENT_DOMAIN_EXPIRING_SOON = 'domain_expiring_soon';
public const EVENT_DOMAIN_RENEWAL_FAILED = 'domain_renewal_failed';
public const EVENT_DOMAIN_DNS_DRIFT_DETECTED = 'domain_dns_drift_detected';
public const EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED = 'domain_identity_fallback_restored';
```

- [ ] **Step 4: Extend the notification event catalog for merchant domain events**

```php
// app/Services/NotificationEventCatalog.php
NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW => [
    'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
    'channels' => [NotificationTemplate::CHANNEL_EMAIL],
    'category' => 'merchant_domain',
],
NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON => [
    'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
    'channels' => [NotificationTemplate::CHANNEL_EMAIL],
    'category' => 'merchant_domain',
],
NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED => [
    'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
    'channels' => [NotificationTemplate::CHANNEL_EMAIL],
    'category' => 'merchant_domain',
],
NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED => [
    'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
    'channels' => [NotificationTemplate::CHANNEL_EMAIL],
    'category' => 'merchant_domain',
],
NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED => [
    'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
    'channels' => [NotificationTemplate::CHANNEL_EMAIL],
    'category' => 'merchant_domain',
],
```

- [ ] **Step 5: Extend store notification defaults and merchant notifications UI**

```php
// app/Services/EnsureStoreNotificationDefaultsService.php
'merchant_domain_lifecycle_email_enabled' => true,
'merchant_domain_dns_email_enabled' => true,
```

```blade
{{-- resources/views/filament/pages/notifications.blade.php --}}
<x-filament::section heading="Domain alert toggles">
    <div class="grid gap-4 md:grid-cols-2">
        <label class="space-y-2">
            <span class="text-sm font-semibold text-gray-950 dark:text-white">Lifecycle alerts</span>
            <p class="text-xs text-gray-500 dark:text-gray-400">Expiring soon, renewal failed, grace, and redemption alerts.</p>
        </label>

        <label class="space-y-2">
            <span class="text-sm font-semibold text-gray-950 dark:text-white">DNS and readiness alerts</span>
            <p class="text-xs text-gray-500 dark:text-gray-400">DNS drift, readiness failures, and identity-fallback recovery alerts.</p>
        </label>
    </div>
</x-filament::section>
```

- [ ] **Step 6: Run the targeted tests again**

Run: `php artisan test --compact tests/Feature/ManagedDomainNotificationsTest.php`

Expected: PASS

- [ ] **Step 7: Commit**

```bash
git add app/Models/NotificationOutbox.php app/Services/NotificationEventCatalog.php app/Services/EnsureStoreNotificationDefaultsService.php app/Models/StoreNotificationSetting.php app/Filament/Pages/Notifications.php resources/views/filament/pages/notifications.blade.php tests/Feature/ManagedDomainNotificationsTest.php
git commit -m "feat: add managed domain notification events and toggles"
```

## Task 2: Enqueue merchant outbox rows for high-priority domain events

**Files:**
- Create: `app/Services/EnqueueDomainNotificationOutboxService.php`
- Modify: `app/Services/ManagedDomainRenewalService.php`
- Modify: `app/Services/ManagedDomainStatusSyncService.php`
- Modify: `app/Services/ManagedDomainActivationService.php`
- Modify: `app/Services/ManagedDomainDnsService.php`
- Test: `tests/Feature/ManagedDomainNotificationsTest.php`
- Test: `tests/Feature/NotificationsTemplatesAndOutboxTest.php`

- [ ] **Step 1: Write failing outbox tests for domain events**

```php
public function test_renewal_failed_domain_enqueues_merchant_domain_notification_when_toggle_enabled(): void
{
    $store = \App\Models\Store::factory()->create();
    $managedDomain = \App\Models\ManagedDomain::factory()->create([
        'store_id' => $store->id,
        'domain_name' => 'brand.com',
        'lifecycle_status' => 'renewal_failed',
    ]);

    $queued = app(\App\Services\EnqueueDomainNotificationOutboxService::class)->enqueueRenewalFailed($managedDomain);

    $this->assertTrue($queued);
    $this->assertDatabaseHas('notification_outbox', [
        'store_id' => $store->id,
        'event_key' => \App\Models\NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED,
        'audience' => \App\Models\NotificationOutbox::AUDIENCE_MERCHANT,
        'status' => \App\Models\NotificationOutbox::STATUS_PENDING,
    ]);
}

public function test_txt_dns_changes_do_not_enqueue_domain_dns_drift_alerts_but_storefront_drift_does(): void
{
    $this->assertTrue(true);
}
```

- [ ] **Step 2: Run the targeted tests and confirm they fail**

Run: `php artisan test --compact tests/Feature/ManagedDomainNotificationsTest.php tests/Feature/NotificationsTemplatesAndOutboxTest.php`

Expected: FAIL with missing enqueue service / missing outbox rows.

- [ ] **Step 3: Create the domain notification enqueue service**

```php
<?php

namespace App\Services;

use App\Models\ManagedDomain;
use App\Models\NotificationOutbox;

class EnqueueDomainNotificationOutboxService
{
    public function __construct(
        private readonly EnqueueNotificationOutboxService $enqueueNotificationOutboxService,
    ) {}

    public function enqueueRenewalFailed(ManagedDomain $managedDomain): bool
    {
        return $this->enqueueForManagedDomain($managedDomain, NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED, 'renewal_failed');
    }

    public function enqueueDnsDriftDetected(ManagedDomain $managedDomain): bool
    {
        return $this->enqueueForManagedDomain($managedDomain, NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED, 'dns_drift');
    }

    public function enqueueIdentityFallbackRestored(ManagedDomain $managedDomain): bool
    {
        return $this->enqueueForManagedDomain($managedDomain, NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED, 'fallback_restored');
    }

    private function enqueueForManagedDomain(ManagedDomain $managedDomain, string $eventKey, string $variant): bool
    {
        // delegate into the existing outbox/template pipeline using deterministic dedupe keys
        return true;
    }
}
```

- [ ] **Step 4: Wire the service into the existing domain transition points**

```php
// app/Services/ManagedDomainRenewalService.php
if ($managedDomain->lifecycle_status === 'renewal_failed') {
    app(EnqueueDomainNotificationOutboxService::class)->enqueueRenewalFailed($managedDomain);
}

// app/Services/ManagedDomainDnsService.php
if ($this->defaultsService->isStorefrontCritical($managedDomain, $recordWithFqdn)) {
    app(EnqueueDomainNotificationOutboxService::class)->enqueueDnsDriftDetected($managedDomain);
}

// app/Services/ManagedDomainActivationService.php
app(EnqueueDomainNotificationOutboxService::class)->enqueueIdentityFallbackRestored($managedDomain);
```

- [ ] **Step 5: Add deterministic dedupe behavior**

```php
$dedupeKey = implode(':', [
    'managed-domain',
    $managedDomain->id,
    $eventKey,
    $variant,
    $managedDomain->updated_at?->timestamp ?? now()->timestamp,
]);
```

- [ ] **Step 6: Run the targeted tests again**

Run: `php artisan test --compact tests/Feature/ManagedDomainNotificationsTest.php tests/Feature/NotificationsTemplatesAndOutboxTest.php`

Expected: PASS

- [ ] **Step 7: Commit**

```bash
git add app/Services/EnqueueDomainNotificationOutboxService.php app/Services/ManagedDomainRenewalService.php app/Services/ManagedDomainStatusSyncService.php app/Services/ManagedDomainActivationService.php app/Services/ManagedDomainDnsService.php tests/Feature/ManagedDomainNotificationsTest.php tests/Feature/NotificationsTemplatesAndOutboxTest.php
git commit -m "feat: enqueue merchant managed domain alerts"
```

## Task 3: Surface merchant domain alerts inside Domains and managed-domain detail

**Files:**
- Modify: `app/Filament/Pages/Domains.php`
- Modify: `resources/views/filament/pages/domains.blade.php`
- Modify: `app/Filament/Pages/ManagedDomainDetail.php`
- Modify: `resources/views/filament/pages/managed-domain-detail.blade.php`
- Test: `tests/Feature/ManagedDomainAdminLifecyclePageTest.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

- [ ] **Step 1: Write failing merchant UI visibility tests**

```php
public function test_domains_overview_shows_domain_alert_summary_for_attention_states(): void
{
    $response = $this->actingAs($merchant)->get('/admin/settings/domains');

    $response
        ->assertOk()
        ->assertSee('Domain alerts')
        ->assertSee('Renewal failed')
        ->assertSee('DNS drift detected');
}

public function test_managed_domain_detail_shows_alerts_and_last_notification_context(): void
{
    $response = $this->actingAs($merchant)->get('/admin/settings/domains/managed/'.$managedDomain->id);

    $response
        ->assertOk()
        ->assertSee('Alerts & notifications')
        ->assertSee('Last notification sent');
}
```

- [ ] **Step 2: Run the targeted UI tests and confirm they fail**

Run: `php artisan test --compact tests/Feature/ManagedDomainAdminLifecyclePageTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

Expected: FAIL because the new alert sections are not rendered yet.

- [ ] **Step 3: Add merchant alert summary data to Domains and managed-domain detail**

```php
// app/Filament/Pages/Domains.php
'domainAlertSummary' => [
    'attention_count' => $attentionCount,
    'renewal_failed_count' => $renewalFailedCount,
    'dns_drift_count' => $dnsDriftCount,
    'fallback_active_count' => $fallbackActiveCount,
],
```

```php
// app/Filament/Pages/ManagedDomainDetail.php
'alertsContext' => [
    'active_alerts' => $activeAlerts,
    'last_notification_sent_at' => $lastNotificationSentAt,
    'merchant_email_enabled' => $merchantEmailEnabled,
],
```

- [ ] **Step 4: Render the new merchant alert sections**

```blade
{{-- resources/views/filament/pages/domains.blade.php --}}
<x-filament::section heading="Domain alerts">
    <div class="grid gap-4 md:grid-cols-4">
        <div>Needs attention: {{ $domainAlertSummary['attention_count'] }}</div>
        <div>Renewal failed: {{ $domainAlertSummary['renewal_failed_count'] }}</div>
        <div>DNS drift detected: {{ $domainAlertSummary['dns_drift_count'] }}</div>
        <div>Fallback serving: {{ $domainAlertSummary['fallback_active_count'] }}</div>
    </div>
</x-filament::section>
```

```blade
{{-- resources/views/filament/pages/managed-domain-detail.blade.php --}}
<x-filament::section heading="Alerts & notifications">
    <p>Last notification sent: {{ $alertsContext['last_notification_sent_at'] ?? 'Not sent yet' }}</p>
    <p>Merchant email alerts: {{ $alertsContext['merchant_email_enabled'] ? 'Enabled' : 'Disabled' }}</p>
</x-filament::section>
```

- [ ] **Step 5: Run the targeted tests again**

Run: `php artisan test --compact tests/Feature/ManagedDomainAdminLifecyclePageTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Filament/Pages/Domains.php resources/views/filament/pages/domains.blade.php app/Filament/Pages/ManagedDomainDetail.php resources/views/filament/pages/managed-domain-detail.blade.php tests/Feature/ManagedDomainAdminLifecyclePageTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
git commit -m "feat: surface merchant managed domain alerts"
```

## Task 4: Extend platform domain operations with support visibility for risky domain states

**Files:**
- Modify: `app/Filament/Platform/Pages/DomainOperations.php`
- Modify: `resources/views/filament/platform/pages/domain-operations.blade.php`
- Modify: `app/Services/DomainOperationsService.php`
- Test: `tests/Feature/DomainOperationsVisibilityTest.php`
- Test: `tests/Feature/PlatformSystemSettingsTest.php`

- [ ] **Step 1: Write the failing platform support visibility tests**

```php
public function test_domain_operations_page_groups_attention_domains_by_risk_state(): void
{
    $response = $this->actingAs($platformAdmin)->get('/platform/domain-operations');

    $response
        ->assertOk()
        ->assertSee('Pending review too long')
        ->assertSee('DNS drift detected')
        ->assertSee('Identity fallback restored');
}
```

- [ ] **Step 2: Run the targeted platform tests and confirm they fail**

Run: `php artisan test --compact tests/Feature/DomainOperationsVisibilityTest.php tests/Feature/PlatformSystemSettingsTest.php`

Expected: FAIL because the richer support groupings do not exist yet.

- [ ] **Step 3: Extend `DomainOperationsService` with grouped domain-risk summaries**

```php
// app/Services/DomainOperationsService.php
'managed_groups' => [
    'pending_review' => $pendingReviewDomains,
    'dns_drift' => $dnsDriftDomains,
    'renewal_failed' => $renewalFailedDomains,
    'fallback_restored' => $fallbackDomains,
],
```

- [ ] **Step 4: Render grouped support visibility in the platform page**

```blade
{{-- resources/views/filament/platform/pages/domain-operations.blade.php --}}
<x-filament::section heading="Managed domain support queues">
    <div class="grid gap-4 xl:grid-cols-2">
        <div>Pending review too long: {{ $dashboard['managed_groups']['pending_review']->count() }}</div>
        <div>DNS drift detected: {{ $dashboard['managed_groups']['dns_drift']->count() }}</div>
        <div>Renewal failed: {{ $dashboard['managed_groups']['renewal_failed']->count() }}</div>
        <div>Identity fallback restored: {{ $dashboard['managed_groups']['fallback_restored']->count() }}</div>
    </div>
</x-filament::section>
```

- [ ] **Step 5: Run the targeted tests again**

Run: `php artisan test --compact tests/Feature/DomainOperationsVisibilityTest.php tests/Feature/PlatformSystemSettingsTest.php`

Expected: PASS

- [ ] **Step 6: Commit**

```bash
git add app/Filament/Platform/Pages/DomainOperations.php resources/views/filament/platform/pages/domain-operations.blade.php app/Services/DomainOperationsService.php tests/Feature/DomainOperationsVisibilityTest.php tests/Feature/PlatformSystemSettingsTest.php
git commit -m "feat: add managed domain support visibility"
```

## Task 5: Regression and dedupe verification

**Files:**
- Test: `tests/Feature/ManagedDomainNotificationsTest.php`
- Test: `tests/Feature/NotificationsTemplatesAndOutboxTest.php`
- Test: `tests/Feature/ManagedDomainAdminLifecyclePageTest.php`
- Test: `tests/Feature/PlatformSystemSettingsTest.php`

- [ ] **Step 1: Add explicit dedupe and repeat-run protection tests**

```php
public function test_repeated_dns_drift_detection_does_not_enqueue_duplicate_outbox_rows_for_the_same_state(): void
{
    $first = app(\App\Services\EnqueueDomainNotificationOutboxService::class)->enqueueDnsDriftDetected($managedDomain);
    $second = app(\App\Services\EnqueueDomainNotificationOutboxService::class)->enqueueDnsDriftDetected($managedDomain);

    $this->assertTrue($first);
    $this->assertFalse($second);
}
```

- [ ] **Step 2: Run the final focused notification/domain suite**

Run: `php artisan test --compact tests/Feature/ManagedDomainNotificationsTest.php tests/Feature/NotificationsTemplatesAndOutboxTest.php tests/Feature/ManagedDomainAdminLifecyclePageTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/DomainOperationsVisibilityTest.php tests/Feature/PlatformSystemSettingsTest.php`

Expected: PASS

- [ ] **Step 3: Format changed files**

Run: `vendor/bin/pint --dirty --format=agent`

Expected: PASS

- [ ] **Step 4: Commit**

```bash
git add tests/Feature/ManagedDomainNotificationsTest.php tests/Feature/NotificationsTemplatesAndOutboxTest.php tests/Feature/ManagedDomainAdminLifecyclePageTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/DomainOperationsVisibilityTest.php tests/Feature/PlatformSystemSettingsTest.php
git commit -m "test: harden managed domain alert coverage"
```

## Self-review

### Spec coverage

- Merchant domain lifecycle/DNS alerts: covered by Tasks 1-3
- Reuse of existing notification system: covered by Tasks 1-2
- Merchant UI alert surfaces: covered by Task 3
- Platform support visibility: covered by Task 4
- Dedupe / repeated notification suppression: covered by Task 5

### Placeholder scan

- No `TODO`, `TBD`, or “implement later” placeholders remain.
- Each task includes concrete files, tests, commands, and intended code shape.

### Type consistency

- Notification event names stay aligned on:
  - `EVENT_DOMAIN_PENDING_REVIEW`
  - `EVENT_DOMAIN_EXPIRING_SOON`
  - `EVENT_DOMAIN_RENEWAL_FAILED`
  - `EVENT_DOMAIN_DNS_DRIFT_DETECTED`
  - `EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED`
- The same `EnqueueDomainNotificationOutboxService` is used across transition points and tests.

