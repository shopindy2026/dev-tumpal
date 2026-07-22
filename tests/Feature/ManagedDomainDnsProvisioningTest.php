<?php

namespace Tests\Feature;

use App\Contracts\RegistrarGateway;
use App\Jobs\ProvisionManagedDomainDnsJob;
use App\Jobs\VerifyManagedDomainReadinessJob;
use App\Models\ManagedDomain;
use App\Models\Store;
use App\Models\User;
use App\Services\ManagedDomainActivationService;
use App\Services\ManagedDomainDnsProvisioningService;
use App\Services\ManagedDomainInfrastructureSettingsService;
use App\Services\ManagedDomainReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ManagedDomainDnsProvisioningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config()->set('services.resellercamp.base_url', 'https://api.resellercamp.test');
        config()->set('services.resellercamp.reseller_id', 'reseller-123');
        config()->set('services.resellercamp.api_key', 'api-key-123');
    }

    public function test_provisioning_job_writes_apex_and_www_dns_records_without_ttl_and_queues_readiness_verification(): void
    {
        Queue::fake();

        $capturedPayloads = [];

        Http::fake(function (HttpRequest $request) use (&$capturedPayloads) {
            if ($request->url() === 'https://api.resellercamp.test/domains/rc-123/dns/upsert') {
                $capturedPayloads[] = $request->data();

                return Http::response([
                    'data' => [
                        'updated' => true,
                    ],
                ], 200);
            }

            return Http::response([], 404);
        });

        $platformAdmin = User::factory()->platformAdmin()->create();
        $infrastructureSettings = app(ManagedDomainInfrastructureSettingsService::class);

        $infrastructureSettings->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets_json' => "[\n    \"203.0.113.10\",\n    \"203.0.113.11\"\n]\n",
            'apex_ipv6_targets_json' => "[\n    \"2001:db8::10\"\n]\n",
            'default_primary_host' => 'apex',
            'state_hash' => $infrastructureSettings->stateHash(),
        ], $platformAdmin);

        $store = Store::factory()->create();

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => false,
        ]);

        (new ProvisionManagedDomainDnsJob($managedDomain->id))
            ->handle(app(ManagedDomainDnsProvisioningService::class));

        $this->assertCount(3, $capturedPayloads);
        $this->assertSame([
            'domain_name' => 'brand.com',
            'hostname' => '@',
            'type' => 'A',
            'values' => ['203.0.113.10', '203.0.113.11'],
        ], $capturedPayloads[0]);
        $this->assertSame([
            'domain_name' => 'brand.com',
            'hostname' => '@',
            'type' => 'AAAA',
            'values' => ['2001:db8::10'],
        ], $capturedPayloads[1]);
        $this->assertSame([
            'domain_name' => 'brand.com',
            'hostname' => 'www',
            'type' => 'CNAME',
            'values' => ['stores.shopindy.com'],
        ], $capturedPayloads[2]);

        Queue::assertPushed(VerifyManagedDomainReadinessJob::class, function (VerifyManagedDomainReadinessJob $job) use ($managedDomain): bool {
            return $job->managedDomainId === $managedDomain->id;
        });
    }

    public function test_stale_provisioning_job_skips_unsafe_managed_domains(): void
    {
        Queue::fake();
        Http::fake();

        $platformAdmin = User::factory()->platformAdmin()->create();
        $infrastructureSettings = app(ManagedDomainInfrastructureSettingsService::class);

        $infrastructureSettings->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets_json' => "[\n    \"203.0.113.10\"\n]\n",
            'apex_ipv6_targets_json' => "[]\n",
            'default_primary_host' => 'apex',
            'state_hash' => $infrastructureSettings->stateHash(),
        ], $platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-stale-123',
            'lifecycle_status' => 'failed',
            'is_storefront_ready' => false,
        ]);

        (new ProvisionManagedDomainDnsJob($managedDomain->id))
            ->handle(app(ManagedDomainDnsProvisioningService::class));

        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_managed_domain_dns_provisioning_uses_the_registrar_gateway_contract_for_resellercamp_domains(): void
    {
        Queue::fake();

        $capturedPayloads = [];

        $this->mock(RegistrarGateway::class, function ($mock) use (&$capturedPayloads): void {
            $mock->shouldReceive('upsertDnsRecord')
                ->times(2)
                ->andReturnUsing(function (ManagedDomain $managedDomain, string $name, string $type, array $values) use (&$capturedPayloads): array {
                    $capturedPayloads[] = [
                        'domain_name' => $managedDomain->domain_name,
                        'name' => $name,
                        'type' => $type,
                        'values' => $values,
                    ];

                    return ['updated' => true];
                });
        });

        $platformAdmin = User::factory()->platformAdmin()->create();
        $infrastructureSettings = app(ManagedDomainInfrastructureSettingsService::class);

        $infrastructureSettings->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets_json' => "[\n    \"203.0.113.10\"\n]\n",
            'apex_ipv6_targets_json' => "[]\n",
            'default_primary_host' => 'apex',
            'state_hash' => $infrastructureSettings->stateHash(),
        ], $platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => false,
        ]);

        (new ProvisionManagedDomainDnsJob($managedDomain->id))
            ->handle(app(ManagedDomainDnsProvisioningService::class));

        $this->assertCount(2, $capturedPayloads);
        $this->assertSame([
            'domain_name' => 'brand.com',
            'name' => 'brand.com',
            'type' => 'A',
            'values' => ['203.0.113.10'],
        ], $capturedPayloads[0]);
        $this->assertSame([
            'domain_name' => 'brand.com',
            'name' => 'www.brand.com',
            'type' => 'CNAME',
            'values' => ['stores.shopindy.com'],
        ], $capturedPayloads[1]);

        Queue::assertPushed(VerifyManagedDomainReadinessJob::class, function (VerifyManagedDomainReadinessJob $job) use ($managedDomain): bool {
            return $job->managedDomainId === $managedDomain->id;
        });
    }

    public function test_stale_readiness_job_skips_unsafe_managed_domains(): void
    {
        Queue::fake();

        $this->mock(ManagedDomainReadinessService::class, function ($mock): void {
            $mock->shouldReceive('evaluate')->never();
        });

        $this->mock(ManagedDomainActivationService::class, function ($mock): void {
            $mock->shouldReceive('activate')->never();
        });

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-unsafe-123',
            'lifecycle_status' => 'failed',
            'is_storefront_ready' => false,
            'failure_reason' => 'Existing failure state.',
            'last_synced_at' => null,
        ]);

        (new VerifyManagedDomainReadinessJob($managedDomain->id))
            ->handle(
                app(ManagedDomainReadinessService::class),
                app(ManagedDomainActivationService::class),
            );

        $managedDomain->refresh();

        $this->assertFalse($managedDomain->is_storefront_ready);
        $this->assertSame('Existing failure state.', $managedDomain->failure_reason);
        $this->assertNull($managedDomain->last_synced_at);
        $this->assertDatabaseMissing('store_domains', [
            'managed_domain_id' => $managedDomain->id,
        ]);
        Queue::assertNothingPushed();
    }
}
