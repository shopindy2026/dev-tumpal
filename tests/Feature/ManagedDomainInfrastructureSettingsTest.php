<?php

namespace Tests\Feature;

use App\Filament\Platform\Pages\DomainInfrastructure;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ManagedDomainInfrastructureSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ManagedDomainInfrastructureSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_operator_can_access_domain_infrastructure_page(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/domain-infrastructure'))
            ->assertOk()
            ->assertSee('Domain infrastructure')
            ->assertSee('Storefront hostname')
            ->assertSee('Apex IPv4 targets')
            ->assertSee('Apex IPv6 targets')
            ->assertSee('Primary host');
    }

    public function test_guest_is_redirected_to_platform_login(): void
    {
        $this->get($this->centralUrl('/platform/domain-infrastructure'))
            ->assertRedirect('/platform/login');
    }

    public function test_merchant_user_is_forbidden_from_domain_infrastructure_page(): void
    {
        $merchant = User::factory()->create();

        $this->actingAs($merchant)
            ->get($this->centralUrl('/platform/domain-infrastructure'))
            ->assertForbidden();
    }

    public function test_tenant_host_does_not_serve_domain_infrastructure_page(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = Store::query()->create([
            'name' => 'Tenant Domain Infra',
            'handle' => 'tenant-domain-infra',
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => 'tenant-domain-infra@store.test',
            'contact_phone' => '08123456789',
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tenant-domain-infra.localhost',
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        $this->actingAs($platformAdmin)
            ->get('http://tenant-domain-infra.localhost/platform/domain-infrastructure')
            ->assertNotFound();
    }

    public function test_platform_operator_can_save_domain_infrastructure_settings(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(DomainInfrastructure::class)
            ->set('formData.storefront_hostname', 'stores.shopindy.com')
            ->set('formData.apex_ipv4_targets_json', "[\n    \"203.0.113.10\",\n    \"203.0.113.11\"\n]\n")
            ->set('formData.apex_ipv6_targets_json', "[\n    \"2001:db8::10\"\n]\n")
            ->call('saveInfrastructure')
            ->assertHasNoErrors();

        $settings = app(ManagedDomainInfrastructureSettingsService::class);

        $this->assertSame('stores.shopindy.com', $settings->storefrontHostname());
        $this->assertSame(['203.0.113.10', '203.0.113.11'], $settings->apexIpv4Targets());
        $this->assertSame(['2001:db8::10'], $settings->apexIpv6Targets());
        $this->assertSame('apex', $settings->defaultPrimaryHost());
        $this->assertDatabaseHas('system_settings', [
            'key' => 'domain_infra.storefront_hostname',
            'value' => 'stores.shopindy.com',
            'updated_by' => $platformAdmin->id,
        ]);
        $this->assertDatabaseHas('system_settings', [
            'key' => 'domain_infra.default_primary_host',
            'value' => 'apex',
            'updated_by' => $platformAdmin->id,
        ]);

        $this->assertDatabaseHas('platform_audit_logs', [
            'action' => 'platform.domain_infrastructure.updated',
            'actor_user_id' => $platformAdmin->id,
            'entity_type' => 'SystemSetting',
            'entity_id' => 'domain_infra',
        ]);
    }

    public function test_stale_save_is_rejected_when_another_admin_updates_the_page_first(): void
    {
        $firstAdmin = User::factory()->platformAdmin()->create();
        $secondAdmin = User::factory()->platformAdmin()->create();

        $service = app(ManagedDomainInfrastructureSettingsService::class);
        $snapshot = $service->loadSnapshot();

        $this->assertDatabaseMissing('system_settings', [
            'key' => 'domain_infra.storefront_hostname',
        ]);

        $service->updateSettings([
            'storefront_hostname' => 'stores-second.shopindy.com',
            'apex_ipv4_targets_json' => "[\n    \"203.0.113.20\"\n]\n",
            'apex_ipv6_targets_json' => "[\n]\n",
            'default_primary_host' => 'apex',
            'state_hash' => $snapshot['state_hash'],
        ], $secondAdmin);

        try {
            $service->updateSettings([
                'storefront_hostname' => 'stores-first.shopindy.com',
                'apex_ipv4_targets_json' => "[\n    \"203.0.113.10\"\n]\n",
                'apex_ipv6_targets_json' => "[\n]\n",
                'default_primary_host' => 'apex',
                'state_hash' => $snapshot['state_hash'],
            ], $firstAdmin);

            $this->fail('Expected the stale save to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame([
                'This page was updated by another admin. Reload and try again.',
            ], $exception->errors()['state_hash']);
        }

        $this->assertSame('stores-second.shopindy.com', app(ManagedDomainInfrastructureSettingsService::class)->storefrontHostname());
    }

    public function test_page_uses_a_single_snapshot_for_form_state_and_hash(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        $service = \Mockery::mock(ManagedDomainInfrastructureSettingsService::class);
        $service->shouldReceive('loadSnapshot')
            ->once()
            ->andReturn([
                'values' => [
                    'storefront_hostname' => 'stores.shopindy.com',
                    'apex_ipv4_targets_json' => "[\n    \"203.0.113.10\"\n]\n",
                    'apex_ipv6_targets_json' => "[\n    \"2001:db8::10\"\n]\n",
                    'default_primary_host' => 'apex',
                ],
                'state_hash' => 'snapshot-hash-123',
            ]);
        $service->shouldReceive('requiresRepair')
            ->once()
            ->andReturn(false);

        $this->app->instance(ManagedDomainInfrastructureSettingsService::class, $service);

        Livewire::actingAs($platformAdmin)
            ->test(DomainInfrastructure::class)
            ->assertSet('persistedData.storefront_hostname', 'stores.shopindy.com')
            ->assertSet('persistedData.state_hash', 'snapshot-hash-123')
            ->assertSet('formData.storefront_hostname', 'stores.shopindy.com')
            ->assertSet('formData.state_hash', 'snapshot-hash-123');
    }

    public function test_platform_operator_cannot_save_invalid_domain_infrastructure_settings(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(DomainInfrastructure::class)
            ->set('formData.storefront_hostname', 'not a hostname')
            ->set('formData.apex_ipv4_targets_json', '["not-an-ip"]')
            ->set('formData.apex_ipv6_targets_json', '["also-not-an-ip"]')
            ->set('formData.default_primary_host', 'www')
            ->call('saveInfrastructure')
            ->assertHasErrors([
                'formData.storefront_hostname',
                'formData.apex_ipv4_targets_json',
                'formData.apex_ipv6_targets_json',
                'formData.default_primary_host',
            ]);

        $this->assertDatabaseCount('platform_audit_logs', 0);
    }

    public function test_corrupt_storefront_hostname_row_is_normalized_on_read(): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => 'domain_infra.storefront_hostname'],
            [
                'group' => 'domain_infra',
                'value_type' => 'string',
                'value' => 'Bad Host!!',
                'updated_by' => null,
            ],
        );

        $settings = app(ManagedDomainInfrastructureSettingsService::class);

        $this->assertSame('bad host!!', $settings->storedStorefrontHostname());
        $this->assertSame('', $settings->storefrontHostname());
    }

    public function test_corrupt_ip_target_rows_are_normalized_on_read(): void
    {
        SystemSetting::query()->updateOrCreate(
            ['key' => 'domain_infra.apex_ipv4_targets'],
            [
                'group' => 'domain_infra',
                'value_type' => 'json',
                'value' => '["203.0.113.10","bad-ip","203.0.113.11"]',
                'updated_by' => null,
            ],
        );

        SystemSetting::query()->updateOrCreate(
            ['key' => 'domain_infra.apex_ipv6_targets'],
            [
                'group' => 'domain_infra',
                'value_type' => 'json',
                'value' => 'not-json',
                'updated_by' => null,
            ],
        );

        $settings = app(ManagedDomainInfrastructureSettingsService::class);

        $this->assertSame(['203.0.113.10', '203.0.113.11'], $settings->apexIpv4Targets());
        $this->assertSame([], $settings->apexIpv6Targets());
        $this->assertTrue($settings->requiresRepair());
    }

    public function test_corrupt_primary_host_row_is_visible_to_service_and_repaired_by_save_flow(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        SystemSetting::query()->updateOrCreate(
            ['key' => 'domain_infra.default_primary_host'],
            [
                'group' => 'domain_infra',
                'value_type' => 'string',
                'value' => 'www',
                'updated_by' => null,
            ],
        );

        $settings = app(ManagedDomainInfrastructureSettingsService::class);

        $this->assertSame('www', $settings->storedDefaultPrimaryHost());
        $this->assertSame('apex', $settings->defaultPrimaryHost());

        Livewire::actingAs($platformAdmin)
            ->test(DomainInfrastructure::class)
            ->set('formData.storefront_hostname', 'stores.shopindy.com')
            ->call('saveInfrastructure')
            ->assertHasNoErrors();

        $this->assertSame('apex', $settings->storedDefaultPrimaryHost());
        $this->assertDatabaseHas('system_settings', [
            'key' => 'domain_infra.default_primary_host',
            'value' => 'apex',
            'updated_by' => $platformAdmin->id,
        ]);
    }

    private function centralUrl(string $path): string
    {
        $baseUrl = rtrim((string) config('app.url'), '/');

        if ($baseUrl === '') {
            $baseUrl = 'http://localhost';
        }

        return $baseUrl.$path;
    }
}
