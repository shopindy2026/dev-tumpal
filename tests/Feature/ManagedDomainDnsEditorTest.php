<?php

namespace Tests\Feature;

use App\Filament\Pages\ManagedDomainDetail;
use App\Jobs\VerifyManagedDomainReadinessJob;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainEvent;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\ManagedDomainDnsService;
use App\Services\ManagedDomainInfrastructureSettingsService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ManagedDomainDnsEditorTest extends TestCase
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

    public function test_dns_service_normalizes_resellercamp_records_and_flags_storefront_defaults(): void
    {
        Http::fake(function (HttpRequest $request) {
            if (str_starts_with($request->url(), 'https://api.resellercamp.test/domains/rc-dns-123/dns/list')) {
                return Http::response([
                    'data' => [
                        [
                            'name' => 'brand.com.',
                            'type' => 'A',
                            'Line' => 11,
                            'class' => 'IN',
                            'address' => '203.0.113.10',
                        ],
                        [
                            'name' => 'www.brand.com.',
                            'type' => 'CNAME',
                            'Line' => 12,
                            'class' => 'IN',
                            'cname' => 'stores.shopindy.com',
                        ],
                        [
                            'name' => 'brand.com.',
                            'type' => 'MX',
                            'Line' => 13,
                            'class' => 'IN',
                            'exchange' => 'mail.brand.com',
                            'preference' => '10',
                        ],
                    ],
                ], 200);
            }

            return Http::response([], 404);
        });

        $platformAdmin = User::factory()->platformAdmin()->create();
        $this->configureInfrastructure($platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-dns-123',
            'lifecycle_status' => 'active',
        ]);

        $context = app(ManagedDomainDnsService::class)->editorContext($managedDomain);

        $this->assertTrue($context['available']);
        $this->assertCount(3, $context['records']);
        $this->assertSame('@', $context['records'][0]['host']);
        $this->assertTrue($context['records'][0]['is_storefront_default']);
        $this->assertTrue($context['records'][0]['is_storefront_critical']);
        $this->assertSame('www', $context['records'][1]['host']);
        $this->assertSame('stores.shopindy.com', $context['records'][1]['value']);
        $this->assertSame('Custom record', $context['records'][2]['source_label']);
        $this->assertSame('10 mail.brand.com', $context['records'][2]['value']);
        $this->assertCount(2, $context['storefront_defaults']);
        $this->assertTrue($context['storefront_defaults'][0]['is_satisfied']);
        $this->assertTrue($context['storefront_defaults'][1]['is_satisfied']);
    }

    public function test_reset_storefront_defaults_reapplies_expected_records_without_deleting_unrelated_custom_records(): void
    {
        Queue::fake();

        $deletedPayloads = [];
        $upsertPayloads = [];

        Http::fake(function (HttpRequest $request) use (&$deletedPayloads, &$upsertPayloads) {
            if (str_starts_with($request->url(), 'https://api.resellercamp.test/domains/rc-reset-123/dns/list')) {
                return Http::response([
                    'data' => [
                        [
                            'name' => 'brand.com.',
                            'type' => 'A',
                            'Line' => 21,
                            'class' => 'IN',
                            'address' => '198.51.100.20',
                        ],
                        [
                            'name' => 'www.brand.com.',
                            'type' => 'CNAME',
                            'Line' => 22,
                            'class' => 'IN',
                            'cname' => 'old.shopindy.test',
                        ],
                        [
                            'name' => 'brand.com.',
                            'type' => 'MX',
                            'Line' => 23,
                            'class' => 'IN',
                            'exchange' => 'mail.brand.com',
                            'preference' => '10',
                        ],
                    ],
                ], 200);
            }

            if ($request->url() === 'https://api.resellercamp.test/domains/rc-reset-123/dns/delete') {
                $deletedPayloads[] = $request->data();

                return Http::response([
                    'data' => true,
                ], 200);
            }

            if ($request->url() === 'https://api.resellercamp.test/domains/rc-reset-123/dns/upsert') {
                $upsertPayloads[] = $request->data();

                return Http::response([
                    'data' => [
                        'updated' => true,
                    ],
                ], 200);
            }

            return Http::response([], 404);
        });

        $platformAdmin = User::factory()->platformAdmin()->create();
        $this->configureInfrastructure($platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-reset-123',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
        ]);

        app(ManagedDomainDnsService::class)->resetStorefrontDefaults($managedDomain, $platformAdmin);

        $this->assertCount(0, $deletedPayloads);
        $this->assertCount(2, $upsertPayloads);
        $this->assertSame('A', $upsertPayloads[0]['type']);
        $this->assertSame(['203.0.113.10'], $upsertPayloads[0]['values']);
        $this->assertSame('CNAME', $upsertPayloads[1]['type']);
        $this->assertSame(['stores.shopindy.com'], $upsertPayloads[1]['values']);

        $this->assertDatabaseHas('managed_domain_events', [
            'managed_domain_id' => $managedDomain->id,
            'event_type' => 'dns_storefront_defaults_reset',
            'event_source' => 'merchant',
        ]);

        Queue::assertPushed(VerifyManagedDomainReadinessJob::class, function (VerifyManagedDomainReadinessJob $job) use ($managedDomain): bool {
            return $job->managedDomainId === $managedDomain->id;
        });
    }

    public function test_dns_service_rejects_server_side_mutations_for_non_resellercamp_domains(): void
    {
        Http::fake();

        $platformAdmin = User::factory()->platformAdmin()->create();
        $this->configureInfrastructure($platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'registrar_provider' => 'manual',
            'registrar_domain_id' => 'manual-123',
            'lifecycle_status' => 'active',
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('DNS editing is only available for ResellerCamp-managed domains.');

        app(ManagedDomainDnsService::class)->saveRecord($managedDomain, [
            'name' => 'mail',
            'type' => 'TXT',
            'value' => 'token-value',
        ], $platformAdmin);
    }

    public function test_managed_domain_detail_can_add_a_custom_dns_record(): void
    {
        Queue::fake();

        $createdPayloads = [];

        Http::fake(function (HttpRequest $request) use (&$createdPayloads) {
            if (str_starts_with($request->url(), 'https://api.resellercamp.test/domains/rc-edit-123/dns/list')) {
                return Http::response([
                    'data' => [],
                ], 200);
            }

            if ($request->url() === 'https://api.resellercamp.test/domains/rc-edit-123/dns/create') {
                $createdPayloads[] = $request->data();

                return Http::response([
                    'data' => true,
                ], 200);
            }

            return Http::response([], 404);
        });

        $platformAdmin = User::factory()->platformAdmin()->create();
        $this->configureInfrastructure($platformAdmin);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-edit-123',
            'registrar_customer_id' => 'rc-customer-123',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
        ]);

        Livewire::actingAs($merchant)
            ->test(ManagedDomainDetail::class, ['managedDomain' => (string) $managedDomain->id])
            ->set('dnsEditorForm.name', 'mail')
            ->set('dnsEditorForm.type', 'MX')
            ->set('dnsEditorForm.value', 'mail.brand.com')
            ->set('dnsEditorForm.priority', 10)
            ->call('saveDnsRecord')
            ->assertHasNoErrors();

        $this->assertCount(1, $createdPayloads);
        $this->assertSame('brand.com', $createdPayloads[0]['domain_name']);
        $this->assertSame('mail', $createdPayloads[0]['hostname']);
        $this->assertSame('MX', $createdPayloads[0]['type']);
        $this->assertSame('rc-customer-123', $createdPayloads[0]['customer_id']);
        $this->assertSame(['mail.brand.com', 10], $createdPayloads[0]['values']);

        $this->assertDatabaseHas('managed_domain_events', [
            'managed_domain_id' => $managedDomain->id,
            'event_type' => 'dns_record_created',
            'event_source' => 'merchant',
        ]);

        Queue::assertNothingPushed();
    }

    public function test_managed_domain_detail_requires_acknowledgement_before_editing_a_storefront_record(): void
    {
        $capturedUpdatePayloads = [];

        Http::fake(function (HttpRequest $request) use (&$capturedUpdatePayloads) {
            if (str_starts_with($request->url(), 'https://api.resellercamp.test/domains/rc-critical-123/dns/list')) {
                return Http::response([
                    'data' => [
                        [
                            'name' => 'brand.com.',
                            'type' => 'A',
                            'Line' => 31,
                            'class' => 'IN',
                            'address' => '203.0.113.10',
                        ],
                    ],
                ], 200);
            }

            if ($request->url() === 'https://api.resellercamp.test/domains/rc-critical-123/dns/update') {
                $capturedUpdatePayloads[] = $request->data();

                return Http::response([
                    'data' => true,
                ], 200);
            }

            return Http::response([], 404);
        });

        $platformAdmin = User::factory()->platformAdmin()->create();
        $this->configureInfrastructure($platformAdmin);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-critical-123',
            'registrar_customer_id' => 'rc-customer-123',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
        ]);

        Livewire::actingAs($merchant)
            ->test(ManagedDomainDetail::class, ['managedDomain' => (string) $managedDomain->id])
            ->set('dnsEditorForm.line', 31)
            ->set('dnsEditorForm.name', '@')
            ->set('dnsEditorForm.type', 'A')
            ->set('dnsEditorForm.value', '203.0.113.25')
            ->call('saveDnsRecord')
            ->assertHasErrors(['acknowledgeDnsRisk']);

        $this->assertCount(0, $capturedUpdatePayloads);

        Queue::fake();

        Livewire::actingAs($merchant)
            ->test(ManagedDomainDetail::class, ['managedDomain' => (string) $managedDomain->id])
            ->set('dnsEditorForm.line', 31)
            ->set('dnsEditorForm.name', '@')
            ->set('dnsEditorForm.type', 'A')
            ->set('dnsEditorForm.value', '203.0.113.25')
            ->set('acknowledgeDnsRisk', true)
            ->call('saveDnsRecord')
            ->assertHasNoErrors();

        $this->assertCount(1, $capturedUpdatePayloads);
        $this->assertSame(31, $capturedUpdatePayloads[0]['line']);
        $this->assertSame('@', $capturedUpdatePayloads[0]['hostname']);
        $this->assertSame('rc-customer-123', $capturedUpdatePayloads[0]['customer_id']);
        $this->assertSame(['203.0.113.25'], $capturedUpdatePayloads[0]['values']);

        Queue::assertPushed(VerifyManagedDomainReadinessJob::class);
    }

    public function test_txt_dns_event_redacts_the_stored_value(): void
    {
        Http::fake(function (HttpRequest $request) {
            if ($request->url() === 'https://api.resellercamp.test/domains/rc-txt-123/dns/create') {
                return Http::response([
                    'data' => true,
                ], 200);
            }

            return Http::response([], 404);
        });

        $platformAdmin = User::factory()->platformAdmin()->create();
        $this->configureInfrastructure($platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-txt-123',
            'registrar_customer_id' => 'rc-customer-123',
            'lifecycle_status' => 'active',
        ]);

        app(ManagedDomainDnsService::class)->saveRecord($managedDomain, [
            'name' => '_acme-challenge',
            'type' => 'TXT',
            'value' => 'super-secret-verification-token',
        ], $platformAdmin);

        /** @var ManagedDomainEvent $event */
        $event = ManagedDomainEvent::query()
            ->where('managed_domain_id', $managedDomain->id)
            ->where('event_type', 'dns_record_created')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('[redacted]', $event->payload['value']);
        $this->assertNotEmpty($event->payload['value_fingerprint']);
        $this->assertNotSame('super-secret-verification-token', $event->payload['value']);
    }

    private function configureInfrastructure(User $platformAdmin): void
    {
        app(ManagedDomainInfrastructureSettingsService::class)->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets_json' => "[\"203.0.113.10\"]\n",
            'apex_ipv6_targets_json' => "[]\n",
            'default_primary_host' => 'apex',
            'state_hash' => app(ManagedDomainInfrastructureSettingsService::class)->stateHash(),
        ], $platformAdmin);
    }

    private function createStoreForUser(User $user, string $handle): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
            'contact_email' => 'merchant@'.$handle.'.test',
            'contact_phone' => null,
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $handle.'.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        return $store;
    }
}
