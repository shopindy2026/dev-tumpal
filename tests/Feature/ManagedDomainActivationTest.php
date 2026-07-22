<?php

namespace Tests\Feature;

use App\Jobs\ProvisionManagedDomainDnsJob;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainContact;
use App\Models\ManagedDomainDocument;
use App\Models\ManagedDomainOrder;
use App\Models\Store;
use App\Services\ManagedDomainRegistrationService;
use App\Services\ManagedDomainStatusSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ManagedDomainActivationTest extends TestCase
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

    public function test_paid_managed_domain_submission_creates_contact_uploads_documents_and_moves_to_pending_review(): void
    {
        Http::fake([
            'https://api.resellercamp.test/customers' => Http::response([
                'customer_id' => 'rc-customer-123',
            ], 200),
            'https://api.resellercamp.test/contacts' => Http::response([
                'contact_id' => 'rc-contact-123',
            ], 200),
            'https://api.resellercamp.test/domains/documents' => Http::response([
                'ok' => true,
            ], 200),
            'https://api.resellercamp.test/domains/register' => Http::response([
                'domain_id' => 'rc-domain-123',
            ], 200),
        ]);

        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'pending_registration',
            'is_storefront_ready' => false,
        ]);

        $registrant = ManagedDomainContact::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'contact_type' => 'registrant',
            'full_name' => 'Tokoku Owner',
            'email' => 'owner@brand.test',
            'phone' => '08123456789',
            'company_name' => 'Tokoku Commerce',
            'country_code' => 'ID',
            'address_line_1' => 'Jl. Merdeka 1',
            'address_line_2' => null,
            'city' => 'Bandung',
            'province' => 'Jawa Barat',
            'postal_code' => '40111',
            'identity_document_type' => 'ktp',
            'identity_document_number' => '3201010101010001',
            'metadata' => null,
        ]);

        ManagedDomainDocument::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'managed_domain_contact_id' => $registrant->id,
            'document_type' => 'ktp',
            'storage_path' => 'managed-domains/ktp.jpg',
            'review_status' => 'pending',
            'review_notes' => null,
            'uploaded_at' => now(),
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_status' => 'paid',
            'payment_status' => 'paid',
            'paid_at' => now(),
        ]);

        app(ManagedDomainRegistrationService::class)->submit($order);

        $managedDomain->refresh();

        $this->assertSame('rc-domain-123', $managedDomain->registrar_domain_id);
        $this->assertSame('rc-customer-123', $managedDomain->registrar_customer_id);
        $this->assertSame('pending_review', $managedDomain->lifecycle_status);
        $this->assertNotNull($managedDomain->last_synced_at);

        Http::assertSentCount(4);
        Http::assertSent(function (HttpRequest $request): bool {
            return $request->url() === 'https://api.resellercamp.test/customers';
        });
        Http::assertSent(function (HttpRequest $request): bool {
            return $request->url() === 'https://api.resellercamp.test/domains/register';
        });
    }

    public function test_paid_managed_domain_active_registrar_state_queues_dns_provisioning_instead_of_direct_activation(): void
    {
        Queue::fake();

        Http::fake([
            'https://api.resellercamp.test/domains/rc-123*' => Http::response([
                'data' => [
                    'id' => 'rc-123',
                    'domain_name' => 'brand.com',
                    'status' => 'active',
                ],
            ], 200),
        ]);

        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-123',
            'lifecycle_status' => 'pending_review',
            'is_storefront_ready' => false,
        ]);

        app(ManagedDomainStatusSyncService::class)->sync($managedDomain);

        Queue::assertPushed(ProvisionManagedDomainDnsJob::class, function (ProvisionManagedDomainDnsJob $job) use ($managedDomain): bool {
            return $job->managedDomainId === $managedDomain->id;
        });
        $this->assertSame('active', $managedDomain->fresh()->lifecycle_status);
        $this->assertFalse($managedDomain->fresh()->is_storefront_ready);
    }
}
