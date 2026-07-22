<?php

namespace Tests\Feature;

use App\Contracts\RegistrarGateway;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainContact;
use App\Models\ManagedDomainDocument;
use App\Models\ManagedDomainOrder;
use App\Models\NotificationOutbox;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\DomainOperationsService;
use App\Services\EnqueueDomainNotificationOutboxService;
use App\Services\EnsureStoreNotificationDefaultsService;
use App\Services\ManagedDomainDnsService;
use App\Services\ManagedDomainRegistrationService;
use App\Services\ManagedDomainRenewalService;
use App\Services\ManagedDomainStatusSyncService;
use App\Services\ManagedDomainStorefrontDnsDefaultsService;
use App\Services\NotificationEventCatalog;
use App\Services\ResellerCampApiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class ManagedDomainNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_notification_events_are_registered_in_the_catalog(): void
    {
        $catalog = app(NotificationEventCatalog::class)->all();

        $this->assertArrayHasKey(NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW, $catalog);
        $this->assertArrayHasKey(NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON, $catalog);
        $this->assertArrayHasKey(NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED, $catalog);
        $this->assertArrayHasKey(NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED, $catalog);
        $this->assertArrayHasKey(NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED, $catalog);

        $this->assertSame('merchant_domain', $catalog[NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED]['category']);
        $this->assertSame('merchant', $catalog[NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED]['audience']);
    }

    public function test_store_notification_defaults_expose_domain_alert_toggles(): void
    {
        $store = Store::factory()->create();

        $settings = app(EnsureStoreNotificationDefaultsService::class)->ensureForStore($store);

        $this->assertTrue((bool) $settings->merchant_domain_lifecycle_email_enabled);
        $this->assertTrue((bool) $settings->merchant_domain_dns_email_enabled);
    }

    public function test_merchant_notifications_page_shows_domain_alert_summary(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->get('/admin/settings/notifications')
            ->assertOk()
            ->assertSee('Domain alerts')
            ->assertSee('Sistem memantau status domain toko.')
            ->assertDontSee('Domain alert toggles')
            ->assertDontSee('Lifecycle alerts')
            ->assertDontSee('DNS and readiness alerts');
    }

    public function test_managed_domain_renewal_failure_enqueues_a_domain_notification(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-100',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $order = ManagedDomainOrder::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'domain_name' => $managedDomain->domain_name,
            'order_type' => 'renewal',
            'currency' => 'IDR',
            'amount' => 175000,
            'payment_status' => 'paid',
            'order_status' => 'paid',
            'paid_at' => now(),
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('renewDomain')
            ->once()
            ->andThrow(new \RuntimeException('Registrar renewal failed.'));

        $this->app->instance(RegistrarGateway::class, $gateway);

        try {
            app(ManagedDomainRenewalService::class)->submit($order);
            $this->fail('Managed domain renewal submission should have thrown.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(1, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED)
            ->count());

        $this->assertDatabaseHas('notification_outbox', [
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED,
            'target_type' => ManagedDomainOrder::class,
            'target_id' => $order->id,
            'recipient' => $store->contact_email,
        ]);
    }

    public function test_managed_domain_renewal_failure_does_not_enqueue_when_the_order_is_completed_during_a_race(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-101',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $order = ManagedDomainOrder::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'domain_name' => $managedDomain->domain_name,
            'order_type' => 'renewal',
            'currency' => 'IDR',
            'amount' => 175000,
            'payment_status' => 'paid',
            'order_status' => 'paid',
            'paid_at' => now(),
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('renewDomain')
            ->once()
            ->andReturnUsing(function () use ($order) {
                ManagedDomainOrder::query()
                    ->whereKey($order->id)
                    ->update([
                        'order_status' => 'completed',
                        'completed_at' => now(),
                        'failure_reason' => null,
                        'failed_at' => null,
                    ]);

                throw new \RuntimeException('Registrar renewal failed after completion race.');
            });

        $this->app->instance(RegistrarGateway::class, $gateway);

        try {
            app(ManagedDomainRenewalService::class)->submit($order);
            $this->fail('Managed domain renewal submission should have thrown.');
        } catch (\RuntimeException) {
        }

        $this->assertSame('completed', $order->fresh()->order_status);
        $this->assertNotNull($order->fresh()->completed_at);
        $this->assertSame(0, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED)
            ->count());
    }

    public function test_managed_domain_status_sync_enqueues_pending_review_once_and_expiring_soon_when_reported(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        Queue::fake();

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'pending_registration',
            'is_storefront_ready' => false,
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('createCustomer')
            ->once()
            ->andReturn('rc-customer-123');
        $gateway->shouldReceive('createContact')
            ->once()
            ->with('rc-customer-123', Mockery::type('array'))
            ->andReturn('rc-contact-123');
        $gateway->shouldReceive('uploadDomainDocument')
            ->once();
        $gateway->shouldReceive('registerDomain')
            ->once()
            ->andReturn(['domain_id' => 'rc-200']);
        $gateway->shouldReceive('getDomainInfo')
            ->once()
            ->andReturn([
                'status' => 'pending_review',
                'failure_reason' => null,
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        ManagedDomainContact::query()->create([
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
            'managed_domain_contact_id' => $managedDomain->contacts()->firstOrFail()->id,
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
        app(ManagedDomainStatusSyncService::class)->sync($managedDomain->fresh());

        $this->assertSame(1, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW)
            ->count());

        $gateway->shouldReceive('getDomainInfo')
            ->once()
            ->andReturn([
                'status' => 'expiring_soon',
                'expiry_status' => 'expiring_soon',
                'registration_expires_at' => '2026-06-01T00:00:00+00:00',
            ]);

        $expiringDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'soon.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-201',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        app(ManagedDomainStatusSyncService::class)->sync($expiringDomain);

        $freshExpiringDomain = $expiringDomain->fresh();

        $this->assertTrue($freshExpiringDomain->is_storefront_ready);
        $this->assertSame('2026-06-01 00:00:00', $freshExpiringDomain->registration_expires_at?->format('Y-m-d H:i:s'));

        $outbox = NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON)
            ->firstOrFail();

        $this->assertStringContainsString('01 Jun 2026', $outbox->body);
    }

    public function test_managed_domain_status_sync_preserves_canonical_grace_period_status_from_registrar_response(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand-grace.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-402',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('getDomainInfo')
            ->once()
            ->andReturn([
                'status' => 'grace_period',
                'expiry_status' => 'grace_period',
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        $syncedManagedDomain = app(ManagedDomainStatusSyncService::class)->sync($managedDomain);

        $this->assertSame('grace_period', $syncedManagedDomain->lifecycle_status);
        $this->assertSame('grace_period', $syncedManagedDomain->expiry_status);
        $this->assertTrue($syncedManagedDomain->is_storefront_ready);
    }

    public function test_managed_domain_status_sync_keeps_ready_like_states_storefront_ready(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');

        foreach (['grace_period', 'redemption_period'] as $status) {
            $managedDomain = ManagedDomain::factory()->create([
                'store_id' => $store->id,
                'domain_name' => $status.'.brand.com',
                'registrar_provider' => 'resellercamp',
                'registrar_domain_id' => 'rc-ready-'.str_replace('_', '-', $status),
                'lifecycle_status' => 'active',
                'expiry_status' => 'active',
                'is_storefront_ready' => true,
                'activated_at' => now()->subDay(),
            ]);

            $gateway = Mockery::mock(RegistrarGateway::class);
            $gateway->shouldReceive('getDomainInfo')
                ->once()
                ->andReturn([
                    'status' => $status,
                    'expiry_status' => $status,
                ]);

            $this->app->instance(RegistrarGateway::class, $gateway);

            $syncedManagedDomain = app(ManagedDomainStatusSyncService::class)->sync($managedDomain);

            $this->assertSame($status, $syncedManagedDomain->lifecycle_status);
            $this->assertSame($status, $syncedManagedDomain->expiry_status);
            $this->assertTrue($syncedManagedDomain->is_storefront_ready);
        }
    }

    public function test_managed_domain_status_sync_keeps_expiring_soon_domains_storefront_ready(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand-expiring.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-401',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('getDomainInfo')
            ->once()
            ->andReturn([
                'status' => 'expiring_soon',
                'expiry_status' => 'expiring_soon',
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        $syncedManagedDomain = app(ManagedDomainStatusSyncService::class)->sync($managedDomain);

        $this->assertSame('expiring_soon', $syncedManagedDomain->lifecycle_status);
        $this->assertSame('expiring_soon', $syncedManagedDomain->expiry_status);
        $this->assertTrue($syncedManagedDomain->is_storefront_ready);
    }

    public function test_managed_domain_status_sync_preserves_existing_expiry_status_when_provider_omits_it(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-250',
            'lifecycle_status' => 'active',
            'expiry_status' => 'grace_period',
            'is_storefront_ready' => true,
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('getDomainInfo')
            ->once()
            ->andReturn([
                'status' => 'active',
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        app(ManagedDomainStatusSyncService::class)->sync($managedDomain);

        $this->assertSame('grace_period', $managedDomain->fresh()->expiry_status);
    }

    public function test_managed_domain_status_sync_preserves_known_date_fields_when_provider_omits_them(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        $registrationExpiresAt = now()->addDays(21);
        $expiringSoonAt = now()->addDays(14);
        $gracePeriodEndsAt = now()->addDays(7);
        $redemptionEndsAt = now()->addDays(3);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand-dates.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-403',
            'lifecycle_status' => 'grace_period',
            'expiry_status' => 'grace_period',
            'is_storefront_ready' => true,
            'registration_expires_at' => $registrationExpiresAt,
            'expiring_soon_at' => $expiringSoonAt,
            'grace_period_ends_at' => $gracePeriodEndsAt,
            'redemption_ends_at' => $redemptionEndsAt,
        ]);

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('getDomainInfo')
            ->once()
            ->andReturn([
                'status' => 'grace_period',
                'expiry_status' => 'grace_period',
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        $syncedManagedDomain = app(ManagedDomainStatusSyncService::class)->sync($managedDomain);

        $this->assertSame($registrationExpiresAt->format('Y-m-d H:i:s'), $syncedManagedDomain->registration_expires_at?->format('Y-m-d H:i:s'));
        $this->assertSame($expiringSoonAt->format('Y-m-d H:i:s'), $syncedManagedDomain->expiring_soon_at?->format('Y-m-d H:i:s'));
        $this->assertSame($gracePeriodEndsAt->format('Y-m-d H:i:s'), $syncedManagedDomain->grace_period_ends_at?->format('Y-m-d H:i:s'));
        $this->assertSame($redemptionEndsAt->format('Y-m-d H:i:s'), $syncedManagedDomain->redemption_ends_at?->format('Y-m-d H:i:s'));
    }

    public function test_identity_fallback_restored_enqueues_when_live_custom_domain_becomes_unsafe(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-300',
            'lifecycle_status' => 'expired',
            'expiry_status' => 'expired',
            'activated_at' => now()->subDay(),
            'is_storefront_ready' => false,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'managed_domain_id' => $managedDomain->id,
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'www.brand.com',
            'managed_domain_id' => $managedDomain->id,
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $managedDomain = $managedDomain->fresh();
        $managedDomain->setRelation('store', $store->setRelation('notificationSettings', (object) [
            'merchant_domain_lifecycle_email_enabled' => false,
            'merchant_domain_dns_email_enabled' => true,
            'default_language' => 'id',
        ]));

        app(EnqueueDomainNotificationOutboxService::class)->identityFallbackRestored($managedDomain, 'tokoku.localhost');

        $this->assertSame(1, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED)
            ->count());
    }

    public function test_identity_fallback_restored_can_enqueue_again_for_a_distinct_later_incident(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-301',
            'lifecycle_status' => 'expired',
            'expiry_status' => 'expired',
            'activated_at' => now()->subDay(),
            'is_storefront_ready' => false,
        ]);

        $managedDomain = $managedDomain->fresh();
        $managedDomain->setRelation('store', $store->setRelation('notificationSettings', (object) [
            'merchant_domain_lifecycle_email_enabled' => false,
            'merchant_domain_dns_email_enabled' => true,
            'default_language' => 'id',
        ]));

        try {
            Carbon::setTestNow(Carbon::parse('2026-04-21 10:00:00'));
            app(EnqueueDomainNotificationOutboxService::class)->identityFallbackRestored($managedDomain, 'tokoku.localhost');

            Carbon::setTestNow(Carbon::parse('2026-04-21 10:02:00'));
            app(EnqueueDomainNotificationOutboxService::class)->identityFallbackRestored($managedDomain, 'tokoku.localhost');
        } finally {
            Carbon::setTestNow();
        }

        $this->assertSame(2, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED)
            ->count());
    }

    public function test_dns_drift_enqueues_for_storefront_critical_changes_but_not_txt_changes(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-400',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);
        $actor = User::factory()->create();

        $apiClient = Mockery::mock(ResellerCampApiClient::class);
        $apiClient->shouldReceive('isConfigured')->andReturnTrue();

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('createDnsRecord')->twice();

        $defaultsService = Mockery::mock(ManagedDomainStorefrontDnsDefaultsService::class);
        $defaultsService->shouldReceive('isStorefrontCritical')
            ->with($managedDomain, Mockery::on(function (array $record): bool {
                return $record['type'] === 'A';
            }))
            ->andReturnTrue();
        $defaultsService->shouldReceive('expectedRecords')
            ->with($managedDomain)
            ->andReturn([
                [
                    'host' => '@',
                    'fqdn' => 'brand.com',
                    'type' => 'A',
                    'value' => '198.51.100.10',
                    'note' => 'Shopindy apex storefront target.',
                ],
            ]);
        $defaultsService->shouldReceive('isStorefrontCritical')
            ->with($managedDomain, Mockery::on(function (array $record): bool {
                return $record['type'] === 'TXT';
            }))
            ->andReturnFalse();

        $domainOperationsService = Mockery::mock(DomainOperationsService::class);
        $domainOperationsService->shouldReceive('dispatchManagedReadinessCheck')->andReturnFalse();

        $this->app->instance(ResellerCampApiClient::class, $apiClient);
        $this->app->instance(RegistrarGateway::class, $gateway);
        $this->app->instance(ManagedDomainStorefrontDnsDefaultsService::class, $defaultsService);
        $this->app->instance(DomainOperationsService::class, $domainOperationsService);

        app(ManagedDomainDnsService::class)->saveRecord($managedDomain, [
            'name' => '@',
            'type' => 'A',
            'value' => '203.0.113.10',
        ], $actor, true);

        app(ManagedDomainDnsService::class)->saveRecord($managedDomain, [
            'name' => 'notes',
            'type' => 'TXT',
            'value' => 'internal-note',
        ], $actor);

        $this->assertSame(1, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED)
            ->count());
    }

    public function test_repeated_dns_drift_detection_does_not_enqueue_duplicate_outbox_rows_for_the_same_state(): void
    {
        $store = $this->createStoreWithIdentityDomain('tokoku', 'tokoku.localhost');
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-401',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $service = app(EnqueueDomainNotificationOutboxService::class);

        $first = $service->dnsDriftDetected($managedDomain, 'Storefront DNS drifted away from the expected apex record.');
        $second = $service->dnsDriftDetected($managedDomain, 'Storefront DNS drifted away from the expected apex record.');

        $this->assertSame(1, $first);
        $this->assertSame(0, $second);
        $this->assertSame(1, NotificationOutbox::query()
            ->where('store_id', $store->id)
            ->where('event_key', NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED)
            ->count());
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
            'role' => StoreUser::ROLE_ADMIN,
            'permissions_json' => null,
        ]);

        return $store;
    }

    private function createStoreWithIdentityDomain(string $handle, string $hostname): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => 'support@'.$handle.'.test',
            'contact_phone' => null,
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => StoreDomain::TYPE_IDENTITY,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        app(EnsureStoreNotificationDefaultsService::class)->ensureForStore($store);

        return $store;
    }
}
