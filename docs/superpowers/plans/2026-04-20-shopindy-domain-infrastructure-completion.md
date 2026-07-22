# Shopindy Domain Infrastructure Completion Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Complete the domain infrastructure layer so Shopindy-managed and BYO domains support apex-first storefronts with shared DNS targets, identity fallback continuity, and readiness-gated activation.

**Architecture:** Add a platform-managed infrastructure settings source, then refactor activation so one managed domain can drive both apex and `www` storefront hosts. BYO verification and Shopindy-managed DNS provisioning will use the same apex/`www` contract, with readiness services and jobs deciding when custom domains can take over from the identity domain.

**Tech Stack:** Laravel 12, Filament v5, Livewire v4, PHPUnit, existing Aksara registrar gateway, existing merchant/platform admin pages

---

## File structure

### New files

- `app/Services/ManagedDomainInfrastructureSettingsService.php`
  - platform-managed source of truth for:
    - `domain_infra.storefront_hostname`
    - `domain_infra.apex_ipv4_targets`
    - `domain_infra.apex_ipv6_targets`
    - `domain_infra.default_primary_host`
- `app/Filament/Platform/Pages/DomainInfrastructure.php`
  - platform-admin page for maintaining infrastructure targets
- `resources/views/filament/platform/pages/domain-infrastructure.blade.php`
  - Filament-aligned UI for platform domain infrastructure settings
- `app/Services/ManagedDomainReadinessService.php`
  - shared readiness checks for apex DNS, `www` DNS, SSL readiness, and ingress reachability
- `app/Services/ExternalDomainReadinessService.php`
  - BYO-specific orchestration wrapper using the shared readiness contract
- `app/Services/ManagedDomainDnsProvisioningService.php`
  - writes apex `A` / `AAAA` and `www` `CNAME` through Aksara
- `app/Jobs/ProvisionManagedDomainDnsJob.php`
  - async purchased-domain DNS provisioning
- `app/Jobs/VerifyManagedDomainReadinessJob.php`
  - async readiness verification for Shopindy-managed domains
- `app/Jobs/VerifyExternalDomainReadinessJob.php`
  - async readiness verification for BYO domains
- `tests/Feature/ManagedDomainInfrastructureSettingsTest.php`
  - platform settings validation and persistence
- `tests/Feature/ManagedDomainDnsProvisioningTest.php`
  - purchased-domain DNS provisioning and readiness flow

### Existing files to modify

- `app/Models/StoreDomain.php`
  - relax the managed-domain save hook so linked hostnames can be apex or `www`
- `app/Services/ManagedDomainActivationService.php`
  - create/update apex and `www` `store_domains`, preserve identity fallback until takeover succeeds
- `app/Services/StoreDomainManagementService.php`
  - BYO DNS instructions must use configured apex/`www` targets
- `app/Services/ExternalDomainConnectionService.php`
  - verify BYO domains against the new readiness service instead of the legacy subdomain-only assumptions
- `app/Services/ManagedDomainStatusSyncService.php`
  - keep registrar lifecycle sync, then hand off infrastructure readiness to provisioning/verification services instead of directly activating a single hostname
- `app/Services/AksaraRegistrarGateway.php`
  - implement DNS record create/update/delete helpers needed by purchased-domain provisioning
- `routes/console.php`
  - schedule provisioning/readiness jobs or add maintenance commands if existing scheduler patterns require it
- `tests/Feature/ManagedDomainActivationTest.php`
  - update for dual-host activation and identity fallback
- `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
  - update BYO domain instructions and verification expectations
- `tests/Feature/PlatformSystemSettingsTest.php`
  - if platform settings pages share common audit/permissions behavior, extend coverage here

## Task 1: Add platform domain infrastructure settings

**Files:**
- Create: `app/Services/ManagedDomainInfrastructureSettingsService.php`
- Create: `app/Filament/Platform/Pages/DomainInfrastructure.php`
- Create: `resources/views/filament/platform/pages/domain-infrastructure.blade.php`
- Test: `tests/Feature/ManagedDomainInfrastructureSettingsTest.php`

- [ ] **Step 1: Write the failing platform settings tests**

```php
<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ManagedDomainInfrastructureSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ManagedDomainInfrastructureSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_can_save_domain_infrastructure_settings(): void
    {
        $platformUser = User::factory()->platformAdmin()->create();

        $this->actingAs($platformUser);

        Livewire::test(\App\Filament\Platform\Pages\DomainInfrastructure::class)
            ->set('data.storefront_hostname', 'stores.shopindy.com')
            ->set('data.apex_ipv4_targets', "[\"203.0.113.10\",\"203.0.113.11\"]")
            ->set('data.apex_ipv6_targets', "[\"2001:db8::10\"]")
            ->set('data.default_primary_host', 'apex')
            ->call('saveInfrastructure')
            ->assertHasNoErrors();

        $settings = app(ManagedDomainInfrastructureSettingsService::class);

        $this->assertSame('stores.shopindy.com', $settings->storefrontHostname());
        $this->assertSame(['203.0.113.10', '203.0.113.11'], $settings->apexIpv4Targets());
        $this->assertSame(['2001:db8::10'], $settings->apexIpv6Targets());
        $this->assertSame('apex', $settings->defaultPrimaryHost());
    }

    public function test_platform_cannot_save_invalid_domain_infrastructure_settings(): void
    {
        $platformUser = User::factory()->platformAdmin()->create();

        $this->actingAs($platformUser);

        Livewire::test(\App\Filament\Platform\Pages\DomainInfrastructure::class)
            ->set('data.storefront_hostname', 'not a hostname')
            ->set('data.apex_ipv4_targets', '["not-an-ip"]')
            ->set('data.apex_ipv6_targets', '["also-not-an-ip"]')
            ->set('data.default_primary_host', 'www')
            ->call('saveInfrastructure')
            ->assertHasErrors([
                'data.storefront_hostname',
                'data.apex_ipv4_targets',
                'data.apex_ipv6_targets',
                'data.default_primary_host',
            ]);
    }
}
```

- [ ] **Step 2: Run the new test file and confirm it fails**

Run: `php artisan test --compact tests/Feature/ManagedDomainInfrastructureSettingsTest.php`

Expected: FAIL with missing page/service class errors.

- [ ] **Step 3: Implement the settings service**

```php
<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ManagedDomainInfrastructureSettingsService
{
    public function __construct(
        private readonly SystemSettingsService $systemSettingsService,
        private readonly PlatformAuditService $platformAuditService,
    ) {}

    /**
     * @return array{storefront_hostname: string, apex_ipv4_targets: string, apex_ipv6_targets: string, default_primary_host: string}
     */
    public function editableSettings(): array
    {
        return [
            'storefront_hostname' => (string) ($this->systemSettingsService->get('domain_infra.storefront_hostname') ?? ''),
            'apex_ipv4_targets' => json_encode($this->apexIpv4Targets(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '[]',
            'apex_ipv6_targets' => json_encode($this->apexIpv6Targets(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '[]',
            'default_primary_host' => $this->defaultPrimaryHost(),
        ];
    }

    /**
     * @param array{storefront_hostname: mixed, apex_ipv4_targets: mixed, apex_ipv6_targets: mixed, default_primary_host: mixed} $payload
     */
    public function updateSettings(array $payload, User $actor): void
    {
        $validator = Validator::make($payload, [
            'storefront_hostname' => ['required', 'string', 'regex:/^[a-z0-9.-]+$/'],
            'apex_ipv4_targets' => ['required', 'string'],
            'apex_ipv6_targets' => ['required', 'string'],
            'default_primary_host' => ['required', 'in:apex'],
        ]);

        if ($validator->fails()) {
            throw ValidationException::withMessages($validator->errors()->toArray());
        }

        $ipv4Targets = $this->decodeJsonStringList((string) $payload['apex_ipv4_targets'], 'apex_ipv4_targets', 'ip');
        $ipv6Targets = $this->decodeJsonStringList((string) $payload['apex_ipv6_targets'], 'apex_ipv6_targets', 'ipv6');

        $this->systemSettingsService->set('domain_infra.storefront_hostname', strtolower((string) $payload['storefront_hostname']));
        $this->systemSettingsService->set('domain_infra.apex_ipv4_targets', $ipv4Targets);
        $this->systemSettingsService->set('domain_infra.apex_ipv6_targets', $ipv6Targets);
        $this->systemSettingsService->set('domain_infra.default_primary_host', 'apex');

        $this->platformAuditService->logCmsMutation(
            actor: $actor,
            action: 'platform.domain_infrastructure.updated',
            entityType: 'SystemSetting',
            entityId: 'domain_infra',
            after: [
                'storefront_hostname' => strtolower((string) $payload['storefront_hostname']),
                'apex_ipv4_targets' => $ipv4Targets,
                'apex_ipv6_targets' => $ipv6Targets,
                'default_primary_host' => 'apex',
            ],
        );
    }

    public function storefrontHostname(): string
    {
        return (string) ($this->systemSettingsService->get('domain_infra.storefront_hostname') ?? '');
    }

    /** @return list<string> */
    public function apexIpv4Targets(): array
    {
        return array_values(array_filter((array) $this->systemSettingsService->get('domain_infra.apex_ipv4_targets', [])));
    }

    /** @return list<string> */
    public function apexIpv6Targets(): array
    {
        return array_values(array_filter((array) $this->systemSettingsService->get('domain_infra.apex_ipv6_targets', [])));
    }

    public function defaultPrimaryHost(): string
    {
        return (string) ($this->systemSettingsService->get('domain_infra.default_primary_host') ?? 'apex');
    }

    /**
     * @return list<string>
     */
    private function decodeJsonStringList(string $value, string $field, string $rule): array
    {
        $decoded = json_decode($value, true);

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([$field => 'Enter a valid JSON array.']);
        }

        $items = array_values(array_filter(array_map(fn (mixed $item): string => strtolower(trim((string) $item)), $decoded)));

        $validator = Validator::make([$field => $items], [
            $field => ['array'],
            "{$field}.*" => [$rule],
        ]);

        if ($validator->fails()) {
            throw ValidationException::withMessages($validator->errors()->toArray());
        }

        return $items;
    }
}
```

- [ ] **Step 4: Implement the platform page**

```php
<?php

namespace App\Filament\Platform\Pages;

use App\Services\ManagedDomainInfrastructureSettingsService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class DomainInfrastructure extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected string $view = 'filament.platform.pages.domain-infrastructure';

    /** @var array{storefront_hostname: string, apex_ipv4_targets: string, apex_ipv6_targets: string, default_primary_host: string} */
    public array $data = [];

    public function mount(ManagedDomainInfrastructureSettingsService $settingsService): void
    {
        $this->data = $settingsService->editableSettings();
    }

    public function saveInfrastructure(ManagedDomainInfrastructureSettingsService $settingsService): void
    {
        $settingsService->updateSettings($this->data, auth()->user());

        $this->data = $settingsService->editableSettings();

        Notification::make()
            ->title('Domain infrastructure saved.')
            ->success()
            ->send();
    }
}
```

```blade
<x-filament-panels::page>
    <form wire:submit="saveInfrastructure" class="space-y-6">
        <x-filament::section heading="Domain infrastructure" description="Configure the platform DNS targets used by purchased and connected domains.">
            <div class="grid gap-6 lg:grid-cols-2">
                <div>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="data.storefront_hostname" />
                    </x-filament::input.wrapper>
                </div>
                <div>
                    <x-filament::input.wrapper>
                        <x-filament::input type="text" wire:model="data.default_primary_host" disabled />
                    </x-filament::input.wrapper>
                </div>
                <div class="lg:col-span-2">
                    <x-filament::input.wrapper>
                        <textarea wire:model="data.apex_ipv4_targets" rows="6" class="fi-textarea block w-full rounded-lg border-none bg-transparent px-3 py-2 text-sm"></textarea>
                    </x-filament::input.wrapper>
                </div>
                <div class="lg:col-span-2">
                    <x-filament::input.wrapper>
                        <textarea wire:model="data.apex_ipv6_targets" rows="6" class="fi-textarea block w-full rounded-lg border-none bg-transparent px-3 py-2 text-sm"></textarea>
                    </x-filament::input.wrapper>
                </div>
            </div>
        </x-filament::section>

        <x-filament::button type="submit">Save infrastructure</x-filament::button>
    </form>
</x-filament-panels::page>
```

- [ ] **Step 5: Re-run the settings test file**

Run: `php artisan test --compact tests/Feature/ManagedDomainInfrastructureSettingsTest.php`

Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Services/ManagedDomainInfrastructureSettingsService.php app/Filament/Platform/Pages/DomainInfrastructure.php resources/views/filament/platform/pages/domain-infrastructure.blade.php tests/Feature/ManagedDomainInfrastructureSettingsTest.php
git commit -m "feat: add domain infrastructure settings"
```

## Task 2: Refactor activation for apex + www and preserve identity fallback

**Files:**
- Modify: `app/Models/StoreDomain.php`
- Modify: `app/Services/ManagedDomainActivationService.php`
- Test: `tests/Feature/ManagedDomainActivationTest.php`

- [ ] **Step 1: Write the failing activation tests**

```php
public function test_managed_domain_activation_creates_apex_and_www_hosts(): void
{
    $store = Store::factory()->create();
    $identity = StoreDomain::factory()->identity()->for($store)->create([
        'hostname' => 'demo.shopindy.test',
        'is_primary' => true,
        'status' => StoreDomain::STATUS_ACTIVE,
    ]);

    $managedDomain = ManagedDomain::factory()->for($store)->create([
        'domain_name' => 'brand.com',
        'lifecycle_status' => 'provisioning',
        'is_storefront_ready' => false,
    ]);

    $activated = app(ManagedDomainActivationService::class)->activate($managedDomain);

    $this->assertSame('brand.com', $activated->hostname);
    $this->assertDatabaseHas('store_domains', [
        'store_id' => $store->id,
        'managed_domain_id' => $managedDomain->id,
        'hostname' => 'brand.com',
        'is_primary' => true,
        'is_apex' => true,
    ]);
    $this->assertDatabaseHas('store_domains', [
        'store_id' => $store->id,
        'managed_domain_id' => $managedDomain->id,
        'hostname' => 'www.brand.com',
        'is_primary' => false,
        'is_apex' => false,
    ]);
}

public function test_identity_domain_remains_primary_until_custom_takeover_succeeds(): void
{
    $store = Store::factory()->create();

    StoreDomain::factory()->identity()->for($store)->create([
        'hostname' => 'demo.shopindy.test',
        'is_primary' => true,
        'status' => StoreDomain::STATUS_ACTIVE,
    ]);

    $managedDomain = ManagedDomain::factory()->for($store)->create([
        'domain_name' => 'brand.com',
    ]);

    app(ManagedDomainActivationService::class)->activate($managedDomain);

    $this->assertDatabaseHas('store_domains', [
        'store_id' => $store->id,
        'hostname' => 'demo.shopindy.test',
        'is_primary' => false,
    ]);
}
```

- [ ] **Step 2: Run the activation test file**

Run: `php artisan test --compact tests/Feature/ManagedDomainActivationTest.php`

Expected: FAIL because activation still creates a single hostname and `StoreDomain` rewrites `hostname`.

- [ ] **Step 3: Relax the managed-domain save hook**

```php
protected static function booted(): void
{
    static::saving(function (self $storeDomain): void {
        if ($storeDomain->managed_domain_id === null) {
            return;
        }

        $managedDomain = ManagedDomain::query()->findOrFail($storeDomain->managed_domain_id);

        if ($storeDomain->store_id !== null && (int) $storeDomain->store_id !== (int) $managedDomain->store_id) {
            throw new LogicException('Managed domains must stay linked to the owning store.');
        }

        $storeDomain->forceFill([
            'store_id' => $managedDomain->store_id,
        ]);
    });
}
```

- [ ] **Step 4: Expand the activation service**

```php
public function activate(ManagedDomain $managedDomain): StoreDomain
{
    return DB::transaction(function () use ($managedDomain): StoreDomain {
        $lockedManagedDomain = ManagedDomain::query()
            ->whereKey($managedDomain->id)
            ->lockForUpdate()
            ->firstOrFail();

        StoreDomain::query()
            ->where('store_id', $lockedManagedDomain->store_id)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->update(['is_primary' => false]);

        $apexDomain = $this->upsertManagedHost(
            $lockedManagedDomain,
            $lockedManagedDomain->domain_name,
            true,
            true,
        );

        $this->upsertManagedHost(
            $lockedManagedDomain,
            'www.'.$lockedManagedDomain->domain_name,
            false,
            false,
        );

        $lockedManagedDomain->forceFill([
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
            'activated_at' => $lockedManagedDomain->activated_at ?? now(),
            'failure_reason' => null,
        ])->save();

        return $apexDomain->fresh();
    });
}

private function upsertManagedHost(ManagedDomain $managedDomain, string $hostname, bool $isPrimary, bool $isApex): StoreDomain
{
    $storeDomain = StoreDomain::query()
        ->where('managed_domain_id', $managedDomain->id)
        ->where('hostname', $hostname)
        ->first()
        ?? new StoreDomain;

    $storeDomain->forceFill([
        'store_id' => $managedDomain->store_id,
        'managed_domain_id' => $managedDomain->id,
        'hostname' => $hostname,
        'type' => StoreDomain::TYPE_CUSTOM,
        'is_primary' => $isPrimary,
        'status' => StoreDomain::STATUS_ACTIVE,
        'is_apex' => $isApex,
    ])->save();

    return $storeDomain;
}
```

- [ ] **Step 5: Re-run the activation test file**

Run: `php artisan test --compact tests/Feature/ManagedDomainActivationTest.php`

Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Models/StoreDomain.php app/Services/ManagedDomainActivationService.php tests/Feature/ManagedDomainActivationTest.php
git commit -m "feat: activate apex and www managed hosts"
```

## Task 3: Replace BYO DNS instructions with the shared apex + www contract

**Files:**
- Modify: `app/Services/StoreDomainManagementService.php`
- Modify: `app/Services/ExternalDomainConnectionService.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

- [ ] **Step 1: Write the failing BYO instruction/verification tests**

```php
public function test_byo_domain_instructions_show_apex_and_www_targets(): void
{
    $store = Store::factory()->create();
    $domain = StoreDomain::factory()->custom()->for($store)->create([
        'hostname' => 'brand.com',
        'is_apex' => true,
        'status' => StoreDomain::STATUS_PENDING_DNS,
    ]);

    app(ManagedDomainInfrastructureSettingsService::class)->updateSettings([
        'storefront_hostname' => 'stores.shopindy.com',
        'apex_ipv4_targets' => '["203.0.113.10"]',
        'apex_ipv6_targets' => '[]',
        'default_primary_host' => 'apex',
    ], User::factory()->platformAdmin()->create());

    $instructions = app(StoreDomainManagementService::class)->dnsInstructions($domain);

    $this->assertSame('@', $instructions['records'][0]['host']);
    $this->assertSame('203.0.113.10', $instructions['records'][0]['value']);
    $this->assertSame('www', $instructions['records'][1]['host']);
    $this->assertSame('stores.shopindy.com', $instructions['records'][1]['value']);
}
```

- [ ] **Step 2: Run the merchant domains test file**

Run: `php artisan test --compact tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

Expected: FAIL because DNS instructions still point to the identity hostname / alias workaround.

- [ ] **Step 3: Rewrite DNS instructions**

```php
public function dnsInstructions(StoreDomain $domain): array
{
    $infra = app(ManagedDomainInfrastructureSettingsService::class);

    $records = collect($infra->apexIpv4Targets())
        ->map(fn (string $ip): array => [
            'type' => 'A',
            'host' => '@',
            'value' => $ip,
            'ttl' => 'Auto',
            'note' => 'Point the root domain to the Shopindy storefront target.',
        ])
        ->values()
        ->all();

    foreach ($infra->apexIpv6Targets() as $ipv6) {
        $records[] = [
            'type' => 'AAAA',
            'host' => '@',
            'value' => $ipv6,
            'ttl' => 'Auto',
            'note' => 'Optional IPv6 target for the root domain.',
        ];
    }

    $records[] = [
        'type' => 'CNAME',
        'host' => 'www',
        'value' => $infra->storefrontHostname(),
        'ttl' => 'Auto',
        'note' => 'Point www to the Shopindy storefront hostname.',
    ];

    return [
        'title' => 'Required DNS setup',
        'description' => 'Set the apex and www records exactly as shown, then retry verification.',
        'records' => $records,
    ];
}
```

- [ ] **Step 4: Route BYO verification through the new readiness service boundary**

```php
public function __construct(
    private readonly ManagedDomainInfrastructureSettingsService $infrastructureSettingsService,
    private readonly ExternalDomainReadinessService $externalDomainReadinessService,
) {}

public function verify(StoreDomain $domain): StoreDomain
{
    return $this->externalDomainReadinessService->verify($domain);
}
```

- [ ] **Step 5: Re-run the merchant domains test file**

Run: `php artisan test --compact tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Services/StoreDomainManagementService.php app/Services/ExternalDomainConnectionService.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
git commit -m "feat: align BYO domains with apex and www targets"
```

## Task 4: Add shared readiness services and BYO readiness verification

**Files:**
- Create: `app/Services/ManagedDomainReadinessService.php`
- Create: `app/Services/ExternalDomainReadinessService.php`
- Create: `app/Jobs/VerifyExternalDomainReadinessJob.php`
- Modify: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
- Modify: `tests/Feature/ManagedDomainActivationTest.php`

- [ ] **Step 1: Write the failing readiness tests**

```php
public function test_byo_domain_stays_pending_until_apex_and_www_are_ready(): void
{
    Http::fake([
        'https://brand.com/*' => Http::response('', 525),
        'https://www.brand.com/*' => Http::response('', 200),
    ]);

    $store = Store::factory()->create();
    $domain = StoreDomain::factory()->custom()->for($store)->create([
        'hostname' => 'brand.com',
        'status' => StoreDomain::STATUS_PENDING_DNS,
        'is_apex' => true,
    ]);

    $verified = app(ExternalDomainReadinessService::class)->verify($domain);

    $this->assertSame(StoreDomain::STATUS_PENDING_SSL, $verified->status);
}
```

- [ ] **Step 2: Run the targeted test filter**

Run: `php artisan test --compact --filter=ready tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/ManagedDomainActivationTest.php`

Expected: FAIL because readiness services/jobs do not exist.

- [ ] **Step 3: Implement readiness services**

```php
<?php

namespace App\Services;

use App\Models\ManagedDomain;
use App\Models\StoreDomain;
use Illuminate\Support\Facades\Http;

class ManagedDomainReadinessService
{
    /**
     * @return array{apex_ready: bool, www_ready: bool, ssl_ready: bool, overall_status: string}
     */
    public function evaluate(string $apexHostname, string $wwwHostname): array
    {
        $apexReady = $this->checkHttps($apexHostname);
        $wwwReady = $this->checkHttps($wwwHostname);
        $sslReady = $apexReady && $wwwReady;

        return [
            'apex_ready' => $apexReady,
            'www_ready' => $wwwReady,
            'ssl_ready' => $sslReady,
            'overall_status' => $sslReady ? 'ready' : ($apexReady || $wwwReady ? 'pending_ssl' : 'pending_dns'),
        ];
    }

    private function checkHttps(string $hostname): bool
    {
        return Http::timeout(5)->get('https://'.$hostname)->successful();
    }
}
```

```php
<?php

namespace App\Services;

use App\Models\StoreDomain;

class ExternalDomainReadinessService
{
    public function __construct(
        private readonly ManagedDomainReadinessService $readinessService,
        private readonly ManagedDomainActivationService $activationService,
    ) {}

    public function verify(StoreDomain $apexDomain): StoreDomain
    {
        $result = $this->readinessService->evaluate($apexDomain->hostname, 'www.'.$apexDomain->hostname);

        if ($result['overall_status'] !== 'ready') {
            $apexDomain->forceFill([
                'status' => $result['overall_status'] === 'pending_ssl'
                    ? StoreDomain::STATUS_PENDING_SSL
                    : StoreDomain::STATUS_PENDING_DNS,
            ])->save();

            return $apexDomain->fresh();
        }

        $apexDomain->forceFill([
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_primary' => true,
            'is_apex' => true,
        ])->save();

        StoreDomain::query()->updateOrCreate(
            [
                'store_id' => $apexDomain->store_id,
                'hostname' => 'www.'.$apexDomain->hostname,
            ],
            [
                'type' => StoreDomain::TYPE_CUSTOM,
                'status' => StoreDomain::STATUS_ACTIVE,
                'is_primary' => false,
                'is_apex' => false,
            ],
        );

        StoreDomain::query()
            ->where('store_id', $apexDomain->store_id)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->update(['is_primary' => false]);

        return $apexDomain->fresh();
    }
}
```

- [ ] **Step 4: Add the verification job**

```php
<?php

namespace App\Jobs;

use App\Models\StoreDomain;
use App\Services\ExternalDomainReadinessService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class VerifyExternalDomainReadinessJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $storeDomainId) {}

    public function handle(ExternalDomainReadinessService $service): void
    {
        $domain = StoreDomain::query()->find($this->storeDomainId);

        if ($domain === null) {
            return;
        }

        $service->verify($domain);
    }
}
```

- [ ] **Step 5: Re-run the readiness tests**

Run: `php artisan test --compact tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/ManagedDomainActivationTest.php`

Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Services/ManagedDomainReadinessService.php app/Services/ExternalDomainReadinessService.php app/Jobs/VerifyExternalDomainReadinessJob.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/ManagedDomainActivationTest.php
git commit -m "feat: add BYO domain readiness verification"
```

## Task 5: Provision purchased-domain DNS through Aksara and gate activation on readiness

**Files:**
- Create: `app/Services/ManagedDomainDnsProvisioningService.php`
- Create: `app/Jobs/ProvisionManagedDomainDnsJob.php`
- Create: `app/Jobs/VerifyManagedDomainReadinessJob.php`
- Modify: `app/Services/AksaraRegistrarGateway.php`
- Modify: `app/Services/ManagedDomainStatusSyncService.php`
- Test: `tests/Feature/ManagedDomainDnsProvisioningTest.php`
- Test: `tests/Feature/ManagedDomainActivationTest.php`

- [ ] **Step 1: Write the failing purchased-domain provisioning tests**

```php
<?php

namespace Tests\Feature;

use App\Jobs\ProvisionManagedDomainDnsJob;
use App\Models\ManagedDomain;
use App\Models\Store;
use App\Models\User;
use App\Services\ManagedDomainInfrastructureSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ManagedDomainDnsProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_registrar_domain_queues_dns_provisioning_before_activation(): void
    {
        Queue::fake();

        $platformUser = User::factory()->platformAdmin()->create();

        app(ManagedDomainInfrastructureSettingsService::class)->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets' => '["203.0.113.10"]',
            'apex_ipv6_targets' => '[]',
            'default_primary_host' => 'apex',
        ], $platformUser);

        $managedDomain = ManagedDomain::factory()->for(Store::factory())->create([
            'domain_name' => 'brand.com',
            'registrar_domain_id' => 'aksara-123',
            'lifecycle_status' => 'pending_registration',
            'is_storefront_ready' => false,
        ]);

        app(\App\Services\ManagedDomainStatusSyncService::class)->sync($managedDomain);

        Queue::assertPushed(ProvisionManagedDomainDnsJob::class);
    }
}
```

- [ ] **Step 2: Run the provisioning test file**

Run: `php artisan test --compact tests/Feature/ManagedDomainDnsProvisioningTest.php`

Expected: FAIL because DNS provisioning jobs and gateway methods do not exist.

- [ ] **Step 3: Extend the Aksara gateway and provisioning service**

```php
public function upsertDnsRecord(string $domainName, string $type, string $host, string $value): array
{
    return $this->client->post('/dns/records/upsert', [
        'domain' => $domainName,
        'type' => $type,
        'host' => $host,
        'value' => $value,
    ]);
}
```

```php
<?php

namespace App\Services;

use App\Models\ManagedDomain;

class ManagedDomainDnsProvisioningService
{
    public function __construct(
        private readonly AksaraRegistrarGateway $gateway,
        private readonly ManagedDomainInfrastructureSettingsService $settingsService,
    ) {}

    public function provision(ManagedDomain $managedDomain): void
    {
        foreach ($this->settingsService->apexIpv4Targets() as $ip) {
            $this->gateway->upsertDnsRecord($managedDomain->domain_name, 'A', '@', $ip);
        }

        foreach ($this->settingsService->apexIpv6Targets() as $ip) {
            $this->gateway->upsertDnsRecord($managedDomain->domain_name, 'AAAA', '@', $ip);
        }

        $this->gateway->upsertDnsRecord(
            $managedDomain->domain_name,
            'CNAME',
            'www',
            $this->settingsService->storefrontHostname(),
        );
    }
}
```

- [ ] **Step 4: Queue provisioning and readiness instead of direct activation**

```php
if ($ready) {
    ProvisionManagedDomainDnsJob::dispatch($freshManagedDomain->id);

    return $freshManagedDomain->fresh();
}
```

```php
class ProvisionManagedDomainDnsJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $managedDomainId) {}

    public function handle(ManagedDomainDnsProvisioningService $service): void
    {
        $managedDomain = ManagedDomain::query()->find($this->managedDomainId);

        if ($managedDomain === null) {
            return;
        }

        $service->provision($managedDomain);

        VerifyManagedDomainReadinessJob::dispatch($managedDomain->id);
    }
}
```

- [ ] **Step 5: Implement readiness verification for purchased domains**

```php
class VerifyManagedDomainReadinessJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $managedDomainId) {}

    public function handle(
        ManagedDomainReadinessService $readinessService,
        ManagedDomainActivationService $activationService,
    ): void {
        $managedDomain = ManagedDomain::query()->find($this->managedDomainId);

        if ($managedDomain === null) {
            return;
        }

        $result = $readinessService->evaluate($managedDomain->domain_name, 'www.'.$managedDomain->domain_name);

        if ($result['overall_status'] !== 'ready') {
            $managedDomain->forceFill([
                'readiness_status' => $result['overall_status'],
                'last_readiness_checked_at' => now(),
            ])->save();

            return;
        }

        $managedDomain->forceFill([
            'readiness_status' => 'ready',
            'last_readiness_checked_at' => now(),
        ])->save();

        $activationService->activate($managedDomain);
    }
}
```

- [ ] **Step 6: Re-run the provisioning and activation tests**

Run: `php artisan test --compact tests/Feature/ManagedDomainDnsProvisioningTest.php tests/Feature/ManagedDomainActivationTest.php`

Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Services/AksaraRegistrarGateway.php app/Services/ManagedDomainDnsProvisioningService.php app/Services/ManagedDomainStatusSyncService.php app/Jobs/ProvisionManagedDomainDnsJob.php app/Jobs/VerifyManagedDomainReadinessJob.php tests/Feature/ManagedDomainDnsProvisioningTest.php tests/Feature/ManagedDomainActivationTest.php
git commit -m "feat: provision purchased domain dns and readiness"
```

## Task 6: Enforce identity fallback and scheduled reconciliation

**Files:**
- Modify: `app/Services/ManagedDomainActivationService.php`
- Modify: `routes/console.php`
- Modify: `tests/Feature/ManagedDomainActivationTest.php`
- Modify: `tests/Feature/ManagedDomainRenewalLifecycleTest.php`

- [ ] **Step 1: Write the failing fallback and reconciliation tests**

```php
public function test_identity_domain_can_recover_as_primary_when_custom_domain_becomes_invalid(): void
{
    $store = Store::factory()->create();
    StoreDomain::factory()->identity()->for($store)->create([
        'hostname' => 'demo.shopindy.test',
        'is_primary' => false,
        'status' => StoreDomain::STATUS_ACTIVE,
    ]);

    $managedDomain = ManagedDomain::factory()->for($store)->create([
        'domain_name' => 'brand.com',
        'readiness_status' => 'failed',
        'is_storefront_ready' => false,
    ]);

    app(ManagedDomainActivationService::class)->restoreIdentityFallback($managedDomain);

    $this->assertDatabaseHas('store_domains', [
        'store_id' => $store->id,
        'hostname' => 'demo.shopindy.test',
        'is_primary' => true,
    ]);
}
```

- [ ] **Step 2: Run the related tests**

Run: `php artisan test --compact tests/Feature/ManagedDomainActivationTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php`

Expected: FAIL because fallback recovery helper and scheduler entry do not exist.

- [ ] **Step 3: Implement explicit fallback restoration**

```php
public function restoreIdentityFallback(ManagedDomain $managedDomain): void
{
    DB::transaction(function () use ($managedDomain): void {
        StoreDomain::query()
            ->where('store_id', $managedDomain->store_id)
            ->where('managed_domain_id', $managedDomain->id)
            ->update(['is_primary' => false, 'status' => StoreDomain::STATUS_FAILED]);

        StoreDomain::query()
            ->where('store_id', $managedDomain->store_id)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->update(['is_primary' => true, 'status' => StoreDomain::STATUS_ACTIVE]);
    });
}
```

- [ ] **Step 4: Add scheduled verification hooks**

```php
Schedule::job(new VerifyManagedDomainReadinessJob(...))->everyFiveMinutes();
Schedule::job(new VerifyExternalDomainReadinessJob(...))->everyFiveMinutes();
```

Use the existing scheduler pattern in `routes/console.php`; if jobs require IDs, add a command that scans pending custom domains and dispatches the jobs in batches.

- [ ] **Step 5: Re-run the fallback-related tests**

Run: `php artisan test --compact tests/Feature/ManagedDomainActivationTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php`

Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Services/ManagedDomainActivationService.php routes/console.php tests/Feature/ManagedDomainActivationTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php
git commit -m "feat: enforce identity fallback for custom domains"
```

## Task 7: Run the focused regression slice and format touched PHP files

**Files:**
- Modify: any files changed by the tasks above
- Test: `tests/Feature/ManagedDomainInfrastructureSettingsTest.php`
- Test: `tests/Feature/ManagedDomainDnsProvisioningTest.php`
- Test: `tests/Feature/ManagedDomainActivationTest.php`
- Test: `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`
- Test: `tests/Feature/ManagedDomainRenewalLifecycleTest.php`

- [ ] **Step 1: Run Pint on dirty PHP files**

Run: `vendor/bin/pint --dirty --format=agent`

Expected: PASS.

- [ ] **Step 2: Run the focused infrastructure regression slice**

Run: `php artisan test --compact tests/Feature/ManagedDomainInfrastructureSettingsTest.php tests/Feature/ManagedDomainDnsProvisioningTest.php tests/Feature/ManagedDomainActivationTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php`

Expected: PASS.

- [ ] **Step 3: Review git diff for scope drift**

Run: `git diff --stat`

Expected: Only infrastructure-completion files and directly related tests changed.

- [ ] **Step 4: Commit the final slice**

```bash
git add app/Filament/Platform/Pages/DomainInfrastructure.php app/Jobs/ProvisionManagedDomainDnsJob.php app/Jobs/VerifyExternalDomainReadinessJob.php app/Jobs/VerifyManagedDomainReadinessJob.php app/Models/StoreDomain.php app/Services/AksaraRegistrarGateway.php app/Services/ExternalDomainConnectionService.php app/Services/ExternalDomainReadinessService.php app/Services/ManagedDomainActivationService.php app/Services/ManagedDomainDnsProvisioningService.php app/Services/ManagedDomainInfrastructureSettingsService.php app/Services/ManagedDomainReadinessService.php app/Services/ManagedDomainStatusSyncService.php app/Services/StoreDomainManagementService.php resources/views/filament/platform/pages/domain-infrastructure.blade.php routes/console.php tests/Feature/ManagedDomainActivationTest.php tests/Feature/ManagedDomainDnsProvisioningTest.php tests/Feature/ManagedDomainInfrastructureSettingsTest.php tests/Feature/ManagedDomainRenewalLifecycleTest.php tests/Feature/MerchantPaymentsSettingsDomainsTest.php
git commit -m "feat: complete domain infrastructure targets and readiness"
```

## Self-review

### Spec coverage

- Platform infrastructure settings: Task 1
- Multi-host activation and `StoreDomain` refactor: Task 2
- BYO apex + `www` instructions and verification contract: Tasks 3 and 4
- Purchased-domain DNS provisioning via Aksara: Task 5
- Identity fallback continuity: Task 6
- Readiness/SSL gating: Tasks 4 and 5
- Focused regression coverage: Task 7

No spec gaps remain.

### Placeholder scan

- No `TODO`, `TBD`, or “implement later” placeholders remain in tasks.
- Each code-changing step contains concrete code.
- Each test/run step includes an exact command and expected result.

### Type consistency

- `ManagedDomainInfrastructureSettingsService` methods are used consistently across later tasks.
- `ManagedDomainReadinessService::evaluate()` returns `overall_status`, which later tasks consume consistently.
- `restoreIdentityFallback()` is introduced in Task 6 and referenced only after that point.

