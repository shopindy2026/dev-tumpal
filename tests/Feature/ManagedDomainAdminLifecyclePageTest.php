<?php

namespace Tests\Feature;

use App\Filament\Pages\Domains;
use App\Filament\Pages\ManagedDomainDetail;
use App\Jobs\ProvisionManagedDomainDnsJob;
use App\Jobs\VerifyManagedDomainReadinessJob;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainBillingCycle;
use App\Models\ManagedDomainEvent;
use App\Models\ManagedDomainOrder;
use App\Models\NotificationOutbox;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\ManagedDomainInfrastructureSettingsService;
use App\Services\ManagedDomainPricingSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ManagedDomainAdminLifecyclePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_domains_overview_uses_simplified_layout_without_lifecycle_warning_cards(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $renewalDueDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'renewme.id',
            'registrar_domain_id' => 'rc-001',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
            'registration_expires_at' => now()->addDays(21),
        ]);

        ManagedDomainBillingCycle::factory()->create([
            'managed_domain_id' => $renewalDueDomain->id,
            'store_id' => $store->id,
            'billing_status' => 'open',
            'renewal_due_at' => now()->addDays(7),
        ]);

        ManagedDomainOrder::query()->create([
            'managed_domain_id' => $renewalDueDomain->id,
            'order_type' => 'renewal',
            'currency' => 'IDR',
            'amount' => 250000,
            'payment_status' => 'awaiting_payment',
            'order_status' => 'awaiting_payment',
            'payment_link_url' => 'https://payments.test/renewme',
            'payment_link_reference' => 'renewme-link',
        ]);

        ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'expiringsoon.id',
            'registrar_domain_id' => 'rc-002',
            'lifecycle_status' => 'expiring_soon',
            'expiry_status' => 'expiring_soon',
            'is_storefront_ready' => true,
        ]);

        ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'failedrenewal.id',
            'registrar_domain_id' => 'rc-003',
            'lifecycle_status' => 'renewal_failed',
            'last_renewal_failed_at' => now()->subHour(),
            'is_storefront_ready' => true,
        ]);

        ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'graceperiod.id',
            'registrar_domain_id' => 'rc-004',
            'lifecycle_status' => 'grace_period',
            'expiry_status' => 'grace_period',
            'is_storefront_ready' => true,
        ]);

        ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'redemption.id',
            'registrar_domain_id' => 'rc-005',
            'lifecycle_status' => 'redemption_period',
            'expiry_status' => 'redemption_period',
            'is_storefront_ready' => true,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains')
            ->assertOk()
            ->assertSee('Primary domain')
            ->assertSee('Domain health')
            ->assertSee('Action required')
            ->assertSee('5 attention signals need review')
            ->assertSee('Connected domains')
            ->assertSee('1 connected, 0 alias')
            ->assertSee('0 aliases')
            ->assertSee('tokoku.localhost')
            ->assertDontSee('Next steps')
            ->assertDontSee('Connected custom domains')
            ->assertDontSee('Redirect behavior')
            ->assertDontSee('Lifecycle warnings')
            ->assertDontSee('Renewal due')
            ->assertDontSee('Expiring soon')
            ->assertDontSee('Renewal failed')
            ->assertDontSee('Grace period')
            ->assertDontSee('Redemption')
            ->assertDontSee($renewalDueDomain->domain_name)
            ->assertDontSee('expiringsoon.id')
            ->assertDontSee('failedrenewal.id')
            ->assertDontSee('graceperiod.id')
            ->assertDontSee('redemption.id')
            ->assertDontSee('Renew now')
            ->assertDontSee('Open managed domain')
            ->assertDontSee('View issue');
    }

    public function test_managed_domain_detail_page_hides_transfer_controls_and_history(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-managed-123',
            'lifecycle_status' => 'active',
            'expiry_status' => 'expiring_soon',
            'is_storefront_ready' => true,
            'auto_renew_enabled' => true,
            'transfer_lock_enabled' => false,
            'privacy_enabled' => true,
            'registration_expires_at' => now()->addDays(14),
            'last_synced_at' => now(),
        ]);

        ManagedDomainBillingCycle::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'store_id' => $store->id,
            'renewal_due_at' => now()->addDays(5),
            'billing_status' => 'open',
        ]);

        ManagedDomainOrder::query()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'currency' => 'IDR',
            'amount' => 250000,
            'payment_status' => 'awaiting_payment',
            'order_status' => 'awaiting_payment',
            'payment_link_url' => 'https://payments.test/renew-brand',
            'payment_link_reference' => 'renew-brand-link',
            'due_at' => now()->addDays(5),
        ]);

        ManagedDomainEvent::query()->create([
            'managed_domain_id' => $managedDomain->id,
            'event_type' => 'renewal_due',
            'event_source' => 'system',
            'status_before' => 'active',
            'status_after' => 'renewal_due',
            'payload' => ['message' => 'Renewal due'],
            'occurred_at' => now()->subHour(),
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'Brand.id is expiring soon',
            'body' => 'Brand.id will expire on '.now()->addDays(14)->format('d M Y').'.',
            'target_type' => ManagedDomain::class,
            'target_id' => $managedDomain->id,
            'dedupe_key' => 'test:managed-domain-alert-context:brand',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $managedDomain->domain_name,
                    'expiry_date' => now()->addDays(14)->format('d M Y'),
                ],
            ],
            'status' => NotificationOutbox::STATUS_SENT,
            'sent_at' => now(),
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $managedDomain->id,
            'hostname' => $managedDomain->domain_name,
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/managed/'.$managedDomain->id)
            ->assertOk()
            ->assertSee('Purchased domain')
            ->assertSee('Alerts &amp; notifications', false)
            ->assertSee('Current alert state')
            ->assertSee('Expiring soon')
            ->assertSee('Last notification sent')
            ->assertSee('Sent')
            ->assertSee('Sent at:')
            ->assertSee('Brand.id is expiring soon')
            ->assertSee('Lifecycle alerts enabled')
            ->assertSee('DNS alerts enabled')
            ->assertSee('Renewal &amp; recovery', false)
            ->assertSee('Registrar details')
            ->assertSee('Active')
            ->assertSee('resellercamp')
            ->assertSee('Latest billing &amp; order information', false)
            ->assertSee('Support &amp; event history', false)
            ->assertSee('Renew now')
            ->assertSee('Turn off auto-renew')
            ->assertSee('Retry renewal')
            ->assertDontSee('Ownership &amp; transfer', false)
            ->assertDontSee('Transfer request')
            ->assertDontSee('Transfer lock')
            ->assertDontSee('Unlock transfer lock')
            ->assertDontSee('Lock transfer')
            ->assertDontSee('Request transfer-out')
            ->assertDontSee('Reveal EPP code')
            ->assertSee('Renewal Due');
    }

    public function test_managed_domain_detail_page_surfaces_pending_review_as_current_alert_state(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'reviewme.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-review-123',
            'lifecycle_status' => 'pending_registration',
            'is_storefront_ready' => false,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'reviewme.id needs registrar review',
            'body' => 'Registrar review is still pending before the domain can continue provisioning.',
            'target_type' => ManagedDomain::class,
            'target_id' => $managedDomain->id,
            'dedupe_key' => 'test:managed-domain-pending-review:reviewme',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $managedDomain->domain_name,
                ],
            ],
            'status' => NotificationOutbox::STATUS_PENDING,
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/managed/'.$managedDomain->id)
            ->assertOk()
            ->assertSee('Current alert state')
            ->assertSee('Pending review')
            ->assertSee('registrar review')
            ->assertDontSee('No active alert');
    }

    public function test_domains_overview_dedupes_renewal_failure_risk_counts(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'failedrenewal.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-renewal-123',
            'lifecycle_status' => 'renewal_failed',
            'last_renewal_failed_at' => now()->subHour(),
            'is_storefront_ready' => true,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_RENEWAL_FAILED,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'failedrenewal.id renewal failed',
            'body' => 'The latest renewal attempt failed and needs attention.',
            'target_type' => ManagedDomain::class,
            'target_id' => $managedDomain->id,
            'dedupe_key' => 'test:managed-domain-renewal-failed:failedrenewal',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $managedDomain->domain_name,
                ],
            ],
            'status' => NotificationOutbox::STATUS_PENDING,
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);

        Livewire::actingAs($merchant)
            ->test(Domains::class)
            ->assertViewHas('merchantRiskSummary', function (array $summary): bool {
                return $summary['needs_attention'] === 1
                    && $summary['total_attention'] === 1
                    && $summary['renewal_failed'] === 1
                    && $summary['notification_signals'] === [];
            });
    }

    public function test_managed_domain_detail_page_shows_dns_operations_context(): void
    {
        $merchant = User::factory()->create();
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        app(ManagedDomainInfrastructureSettingsService::class)->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets_json' => "[\"203.0.113.10\"]\n",
            'apex_ipv6_targets_json' => "[]\n",
            'default_primary_host' => 'apex',
            'state_hash' => app(ManagedDomainInfrastructureSettingsService::class)->stateHash(),
        ], $platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-managed-ops-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => false,
            'last_synced_at' => now(),
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/managed/'.$managedDomain->id)
            ->assertOk()
            ->assertSee('DNS &amp; readiness operations', false)
            ->assertSee('203.0.113.10')
            ->assertSee('stores.shopindy.com')
            ->assertSee('Recheck readiness')
            ->assertSee('Reprovision DNS');
    }

    public function test_managed_domain_detail_page_reflects_identity_fallback_notifications_as_current_alerts(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'fallback.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-fallback-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'Identity fallback restored for fallback.id',
            'body' => 'fallback.id has been routed back through the identity domain.',
            'target_type' => ManagedDomain::class,
            'target_id' => $managedDomain->id,
            'dedupe_key' => 'test:fallback-alert:fallback-id',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $managedDomain->domain_name,
                ],
            ],
            'status' => NotificationOutbox::STATUS_PENDING,
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'Cancelled fallback history',
            'body' => 'This older cancelled notification should stay historical.',
            'target_type' => ManagedDomain::class,
            'target_id' => $managedDomain->id,
            'dedupe_key' => 'test:fallback-alert:fallback-id-cancelled',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $managedDomain->domain_name,
                ],
            ],
            'status' => NotificationOutbox::STATUS_CANCELLED,
            'cancelled_at' => now()->addMinutes(2),
            'queued_at' => now()->addMinutes(2),
            'attempt_count' => 0,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/managed/'.$managedDomain->id)
            ->assertOk()
            ->assertSee('Current alert state')
            ->assertSee('Identity fallback restored')
            ->assertSee('The managed domain fell back to the identity domain and needs follow-up before it can become the primary storefront again.')
            ->assertSee('Last notification sent')
            ->assertSee('No merchant notification has been sent yet.')
            ->assertDontSee('Sent fallback history')
            ->assertDontSee('Cancelled fallback history')
            ->assertDontSee('No active alert');
    }

    public function test_managed_domain_detail_hides_transfer_controls_when_lifecycle_is_not_eligible(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'lockedout.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-lockedout-123',
            'lifecycle_status' => 'renewal_due',
            'is_storefront_ready' => true,
            'transfer_lock_enabled' => false,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/managed/'.$managedDomain->id)
            ->assertOk()
            ->assertSee('Registrar details')
            ->assertDontSee('Lock transfer')
            ->assertDontSee('Unlock transfer lock')
            ->assertDontSee('Request transfer-out')
            ->assertDontSee('Reveal EPP code');
    }

    public function test_managed_domain_detail_does_not_surface_transfer_controls_when_lock_is_enabled(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'locked.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-locked-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
            'transfer_lock_enabled' => true,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/managed/'.$managedDomain->id)
            ->assertOk()
            ->assertDontSee('Unlock transfer lock')
            ->assertDontSee('Lock transfer')
            ->assertDontSee('Request transfer-out')
            ->assertDontSee('Reveal EPP code');
    }

    public function test_byo_detail_page_does_not_show_transfer_controls(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $storeDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'shop.tokoku.test',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => false,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/'.$storeDomain->id)
            ->assertOk()
            ->assertSee('Connected external domain')
            ->assertSee('No transfer, EPP, or renewal controls are shown for connected external domains.')
            ->assertDontSee('Reveal EPP code')
            ->assertDontSee('Request transfer-out')
            ->assertDontSee('Renew now');
    }

    public function test_managed_storefront_domain_detail_links_back_to_managed_purchase(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'managed.tokoku.test',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-link-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $storeDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $managedDomain->domain_name,
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => $managedDomain->id,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/'.$storeDomain->id)
            ->assertOk()
            ->assertSee('Purchased through Shopindy')
            ->assertSee('Shopindy-managed domain')
            ->assertSee('View managed purchase');
    }

    public function test_identity_domain_detail_page_keeps_identity_messaging_distinct(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $identityDomain = StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('type', StoreDomain::TYPE_IDENTITY)
            ->firstOrFail();

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/'.$identityDomain->id)
            ->assertOk()
            ->assertSee('Identity domain')
            ->assertSee('Store identity domain')
            ->assertSee('Identity domains do not expose transfer, EPP, or renewal controls on this page.')
            ->assertDontSee('Request transfer-out')
            ->assertDontSee('Reveal EPP code');
    }

    public function test_managed_domain_detail_page_surfaces_restore_domain_when_redemption_order_is_open(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'restoreme.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-restore-123',
            'lifecycle_status' => 'redemption_period',
            'expiry_status' => 'redemption_period',
            'is_storefront_ready' => true,
        ]);

        ManagedDomainOrder::query()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'restore',
            'currency' => 'IDR',
            'amount' => 500000,
            'payment_status' => 'awaiting_payment',
            'order_status' => 'awaiting_payment',
            'payment_link_url' => 'https://payments.test/restoreme',
            'payment_link_reference' => 'restore-link',
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/managed/'.$managedDomain->id)
            ->assertOk()
            ->assertSee('Restore domain')
            ->assertSee('This registrar record is in a recovery window and is kept visible for support follow-up.')
            ->assertDontSee('Lock transfer')
            ->assertDontSee('Unlock transfer lock');
    }

    public function test_managed_domain_detail_hides_transfer_lock_controls_when_lifecycle_is_in_grace_period(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'grace.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-grace-123',
            'lifecycle_status' => 'grace_period',
            'expiry_status' => 'grace_period',
            'is_storefront_ready' => true,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/managed/'.$managedDomain->id)
            ->assertOk()
            ->assertSee('Registrar details')
            ->assertSee('This registrar record is in a recovery window and is kept visible for support follow-up.')
            ->assertDontSee('Lock transfer')
            ->assertDontSee('Unlock transfer lock')
            ->assertDontSee('Request transfer-out')
            ->assertDontSee('Reveal EPP code');
    }

    public function test_recovered_managed_domain_does_not_keep_showing_retry_renewal(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'recovered.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-recovered-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
            'last_renewal_failed_at' => now()->subDays(7),
            'last_renewed_at' => now()->subDay(),
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/managed/'.$managedDomain->id)
            ->assertOk()
            ->assertDontSee('Retry renewal');
    }

    public function test_managed_domain_detail_start_renewal_creates_a_priced_payment_link_when_none_exists(): void
    {
        config()->set('payments.provider_mode', 'local_fake');

        $merchant = User::factory()->create();
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        app(ManagedDomainPricingSettingsService::class)->updateSettings([
            'currency' => 'IDR',
            'restore_multiplier' => 6,
            'renewal_amounts_json' => "{\n    \"id\": 225000\n}\n",
            'restore_amounts_json' => "{}\n",
        ], $platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'renew-now.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-renew-now-123',
            'lifecycle_status' => 'renewal_due',
            'is_storefront_ready' => true,
        ]);

        $billingCycle = ManagedDomainBillingCycle::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'store_id' => $store->id,
            'renewal_due_at' => now()->addDays(5),
            'billing_status' => 'open',
        ]);

        $expectedRedirect = url('/admin/settings/domains/managed/'.$managedDomain->id)
            .'?pay='
            .urlencode(url('/admin/settings/domains/managed/'.$managedDomain->id).'?local_fake_payment=1');

        Livewire::actingAs($merchant)
            ->test(ManagedDomainDetail::class, ['managedDomain' => (string) $managedDomain->id])
            ->call('startRenewal')
            ->assertRedirect($expectedRedirect);

        $order = ManagedDomainOrder::query()
            ->where('managed_domain_id', $managedDomain->id)
            ->where('order_type', 'renewal')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(225000, $order->amount);
        $this->assertSame('awaiting_payment', $order->payment_status);
        $this->assertSame('awaiting_payment', $order->order_status);
        $this->assertSame($billingCycle->renewal_due_at?->toDateTimeString(), $order->due_at?->toDateTimeString());
        $this->assertNotNull($order->payment_link_url);
    }

    public function test_managed_domain_detail_start_restore_creates_a_priced_restore_payment_link_when_none_exists(): void
    {
        config()->set('payments.provider_mode', 'local_fake');

        $merchant = User::factory()->create();
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        app(ManagedDomainPricingSettingsService::class)->updateSettings([
            'currency' => 'IDR',
            'restore_multiplier' => 6,
            'renewal_amounts_json' => "{\n    \"id\": 225000\n}\n",
            'restore_amounts_json' => "{}\n",
        ], $platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'restore-now.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-restore-now-123',
            'lifecycle_status' => 'redemption_period',
            'expiry_status' => 'redemption_period',
            'is_storefront_ready' => true,
        ]);

        $expectedRedirect = url('/admin/settings/domains/managed/'.$managedDomain->id)
            .'?pay='
            .urlencode(url('/admin/settings/domains/managed/'.$managedDomain->id).'?local_fake_payment=1');

        Livewire::actingAs($merchant)
            ->test(ManagedDomainDetail::class, ['managedDomain' => (string) $managedDomain->id])
            ->call('startRestore')
            ->assertRedirect($expectedRedirect);

        $order = ManagedDomainOrder::query()
            ->where('managed_domain_id', $managedDomain->id)
            ->where('order_type', 'restore')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(1350000, $order->amount);
        $this->assertSame('awaiting_payment', $order->payment_status);
        $this->assertSame('awaiting_payment', $order->order_status);
        $this->assertNotNull($order->payment_link_url);
    }

    public function test_managed_domain_detail_can_queue_readiness_recheck(): void
    {
        Queue::fake();

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'recheck.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-recheck-123',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'is_storefront_ready' => false,
        ]);

        Livewire::actingAs($merchant)
            ->test(ManagedDomainDetail::class, ['managedDomain' => (string) $managedDomain->id])
            ->call('queueReadinessRecheck')
            ->assertHasNoErrors();

        Queue::assertPushed(VerifyManagedDomainReadinessJob::class, fn (VerifyManagedDomainReadinessJob $job): bool => $job->managedDomainId === $managedDomain->id);
    }

    public function test_managed_domain_detail_can_queue_dns_reprovision(): void
    {
        Queue::fake();

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'reprovision.id',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-reprovision-123',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'is_storefront_ready' => false,
        ]);

        Livewire::actingAs($merchant)
            ->test(ManagedDomainDetail::class, ['managedDomain' => (string) $managedDomain->id])
            ->call('queueDnsReprovision')
            ->assertHasNoErrors();

        Queue::assertPushed(ProvisionManagedDomainDnsJob::class, fn (ProvisionManagedDomainDnsJob $job): bool => $job->managedDomainId === $managedDomain->id);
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
