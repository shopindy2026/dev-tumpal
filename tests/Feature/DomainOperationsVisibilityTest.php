<?php

namespace Tests\Feature;

use App\Filament\Platform\Pages\DomainOperations;
use App\Models\ManagedDomain;
use App\Models\NotificationOutbox;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\User;
use App\Services\EnsureStoreNotificationDefaultsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DomainOperationsVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_operations_page_groups_attention_domains_by_risk_state(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createStoreWithIdentityDomain('ops-risk-groups', 'ops-risk-groups.localhost');

        $pendingReviewDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'pending-review.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-pending-review',
            'lifecycle_status' => 'pending_review',
            'is_storefront_ready' => false,
        ]);

        $dnsDriftDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'dns-drift.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-dns-drift',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => false,
            'failure_reason' => 'Storefront DNS drift is still unresolved.',
        ]);

        $renewalFailedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'renewal-failed.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-renewal-failed',
            'lifecycle_status' => 'renewal_failed',
            'is_storefront_ready' => true,
        ]);

        $fallbackDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'fallback-restored.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-fallback-restored',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => false,
            'activated_at' => now()->subHour(),
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_PENDING_REVIEW,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'Pending review',
            'body' => 'Pending review support signal.',
            'target_type' => ManagedDomain::class,
            'target_id' => $pendingReviewDomain->id,
            'dedupe_key' => 'test:ops:pending-review',
            'payload_json' => ['variables' => ['domain_name' => $pendingReviewDomain->domain_name]],
            'status' => NotificationOutbox::STATUS_SENT,
            'sent_at' => now(),
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'DNS drift',
            'body' => 'DNS drift support signal.',
            'target_type' => ManagedDomain::class,
            'target_id' => $dnsDriftDomain->id,
            'dedupe_key' => 'test:ops:dns-drift',
            'payload_json' => ['variables' => ['domain_name' => $dnsDriftDomain->domain_name]],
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
            'subject' => 'Fallback restored',
            'body' => 'Fallback restored support signal.',
            'target_type' => ManagedDomain::class,
            'target_id' => $fallbackDomain->id,
            'dedupe_key' => 'test:ops:fallback-restored',
            'payload_json' => ['variables' => ['domain_name' => $fallbackDomain->domain_name]],
            'status' => NotificationOutbox::STATUS_SENT,
            'sent_at' => now(),
            'queued_at' => now(),
            'attempt_count' => 1,
        ]);

        Livewire::actingAs($platformAdmin)
            ->test(DomainOperations::class)
            ->assertViewHas('managed_groups', function (array $managedGroups) use ($pendingReviewDomain, $dnsDriftDomain, $renewalFailedDomain, $fallbackDomain): bool {
                return $managedGroups['pending_review']['count'] === 1
                    && $managedGroups['dns_drift']['count'] === 1
                    && $managedGroups['renewal_failed']['count'] === 1
                    && $managedGroups['fallback_restored']['count'] === 1
                    && $managedGroups['pending_review']['domains']->contains('id', $pendingReviewDomain->id)
                    && $managedGroups['dns_drift']['domains']->contains('id', $dnsDriftDomain->id)
                    && $managedGroups['renewal_failed']['domains']->contains('id', $renewalFailedDomain->id)
                    && $managedGroups['fallback_restored']['domains']->contains('id', $fallbackDomain->id);
            })
            ->assertSee('Managed domain support queues')
            ->assertSee('Pending review')
            ->assertSee('DNS drift detected')
            ->assertSee('Renewal failed')
            ->assertSee('Identity fallback restored')
            ->assertSee($pendingReviewDomain->domain_name)
            ->assertSee($dnsDriftDomain->domain_name)
            ->assertSee($renewalFailedDomain->domain_name)
            ->assertSee($fallbackDomain->domain_name);
    }

    private function createStoreWithIdentityDomain(string $handle, string $hostname): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $handle)),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => $handle.'@store.test',
            'contact_phone' => null,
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

        return $store->fresh();
    }
}
