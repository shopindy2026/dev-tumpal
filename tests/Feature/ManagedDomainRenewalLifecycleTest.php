<?php

namespace Tests\Feature;

use App\Contracts\RegistrarGateway;
use App\Jobs\VerifyExternalDomainReadinessJob;
use App\Jobs\VerifyManagedDomainReadinessJob;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainBillingCycle;
use App\Models\ManagedDomainOrder;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\User;
use App\Services\CreateManagedDomainRenewalOrderService;
use App\Services\FinalizeManagedDomainOrderPaymentService;
use App\Services\ManagedDomainActivationService;
use App\Services\ManagedDomainLifecyclePricingService;
use App\Services\ManagedDomainLifecycleSyncService;
use App\Services\ManagedDomainPricingSettingsService;
use App\Services\ManagedDomainRenewalService;
use App\Services\ToggleManagedDomainAutoRenewService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class ManagedDomainRenewalLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_managed_domains_can_store_v2_lifecycle_metadata(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-123',
            'lifecycle_status' => 'expiring_soon',
            'is_storefront_ready' => true,
            'auto_renew_enabled' => true,
            'transfer_lock_enabled' => true,
            'privacy_enabled' => false,
            'expiry_status' => 'expiring_soon',
            'expiring_soon_at' => now()->addDays(21),
            'grace_period_ends_at' => now()->addDays(30),
            'redemption_ends_at' => now()->addDays(45),
            'last_renewed_at' => now()->subDays(10),
            'last_renewal_failed_at' => now()->subDays(12),
            'last_restored_at' => now()->subDays(40),
        ]);

        $this->assertDatabaseHas('managed_domains', [
            'id' => $managedDomain->id,
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'expiring_soon',
            'auto_renew_enabled' => true,
            'transfer_lock_enabled' => true,
            'privacy_enabled' => false,
            'expiry_status' => 'expiring_soon',
        ]);
    }

    public function test_managed_domain_orders_store_v2_due_and_completion_metadata(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'due_at' => now()->addDays(7),
            'completed_at' => now(),
            'provider_invoice_reference' => 'rc-invoice-123',
        ]);

        $this->assertDatabaseHas('managed_domain_orders', [
            'id' => $order->id,
            'store_id' => $managedDomain->store_id,
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'provider_invoice_reference' => 'rc-invoice-123',
        ]);
    }

    public function test_managed_domain_has_billing_cycles(): void
    {
        $managedDomain = ManagedDomain::factory()->create();

        $billingCycle = ManagedDomainBillingCycle::query()->create([
            'managed_domain_id' => $managedDomain->id,
            'cycle_type' => 'renewal',
            'period_start_at' => now()->subMonths(11),
            'period_end_at' => now()->addMonth(),
            'renewal_due_at' => now()->addDays(21),
            'reminder_status' => 'pending',
            'billing_status' => 'open',
            'retry_count' => 0,
            'last_retry_at' => null,
            'next_retry_at' => null,
            'closed_at' => null,
        ]);

        $this->assertSame($managedDomain->store_id, $billingCycle->store_id);
        $this->assertDatabaseHas('managed_domain_billing_cycles', [
            'id' => $billingCycle->id,
            'store_id' => $managedDomain->store_id,
            'managed_domain_id' => $managedDomain->id,
        ]);
        $this->assertTrue($managedDomain->billingCycles()->whereKey($billingCycle)->exists());
    }

    public function test_create_managed_domain_renewal_order_service_creates_an_awaiting_payment_renewal_order(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
        ]);

        $dueAt = Carbon::parse('2026-05-01 10:00:00');

        $order = app(CreateManagedDomainRenewalOrderService::class)->create(
            managedDomain: $managedDomain,
            amount: 190000,
            orderType: 'renewal',
            dueAt: $dueAt,
        );

        $this->assertSame($managedDomain->store_id, $order->store_id);
        $this->assertSame($managedDomain->id, $order->managed_domain_id);
        $this->assertSame('renewal', $order->order_type);
        $this->assertSame('awaiting_payment', $order->order_status);
        $this->assertSame('awaiting_payment', $order->payment_status);
        $this->assertSame(190000, $order->amount);
        $this->assertTrue($dueAt->equalTo($order->due_at));
    }

    public function test_managed_domain_lifecycle_pricing_service_resolves_configured_renewal_amounts_by_tld(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(ManagedDomainPricingSettingsService::class)->updateSettings([
            'currency' => 'IDR',
            'restore_multiplier' => 6,
            'renewal_amounts_json' => "{\n    \"com\": 185000,\n    \"id\": 225000\n}\n",
            'restore_amounts_json' => "{}\n",
        ], $platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
        ]);

        $quote = app(ManagedDomainLifecyclePricingService::class)->quote($managedDomain, 'renewal');

        $this->assertSame(185000, $quote['amount']);
        $this->assertSame('IDR', $quote['currency']);
        $this->assertSame('config', $quote['source']);
    }

    public function test_managed_domain_lifecycle_pricing_service_uses_restore_multiplier_when_no_restore_override_exists(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(ManagedDomainPricingSettingsService::class)->updateSettings([
            'currency' => 'IDR',
            'restore_multiplier' => 6,
            'renewal_amounts_json' => "{\n    \"id\": 225000\n}\n",
            'restore_amounts_json' => "{}\n",
        ], $platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.id',
            'lifecycle_status' => 'redemption_period',
        ]);

        $quote = app(ManagedDomainLifecyclePricingService::class)->quote($managedDomain, 'restore');

        $this->assertSame(1350000, $quote['amount']);
        $this->assertSame('renewal_multiplier', $quote['source']);
    }

    public function test_managed_domain_lifecycle_pricing_service_falls_back_to_historical_renewal_orders(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.net',
            'lifecycle_status' => 'active',
        ]);

        ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'currency' => 'IDR',
            'amount' => 210000,
            'payment_status' => 'paid',
            'order_status' => 'completed',
        ]);

        $quote = app(ManagedDomainLifecyclePricingService::class)->quote($managedDomain, 'renewal');

        $this->assertSame(210000, $quote['amount']);
        $this->assertSame('historical_renewal', $quote['source']);
    }

    public function test_managed_domain_lifecycle_pricing_service_fails_when_no_safe_renewal_price_source_exists(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.xyz',
            'lifecycle_status' => 'active',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Managed domain renewal pricing is not configured for .xyz');

        app(ManagedDomainLifecyclePricingService::class)->renewalAmount($managedDomain);
    }

    public function test_create_managed_domain_renewal_order_service_can_create_a_priced_order_from_the_pricing_service(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(ManagedDomainPricingSettingsService::class)->updateSettings([
            'currency' => 'IDR',
            'restore_multiplier' => 6,
            'renewal_amounts_json' => "{\n    \"com\": 185000\n}\n",
            'restore_amounts_json' => "{}\n",
        ], $platformAdmin);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
        ]);

        $order = app(CreateManagedDomainRenewalOrderService::class)->createPriced(
            managedDomain: $managedDomain,
            orderType: 'renewal',
            dueAt: now()->addDays(5),
        );

        $this->assertSame('renewal', $order->order_type);
        $this->assertSame('IDR', $order->currency);
        $this->assertSame(185000, $order->amount);
        $this->assertSame('awaiting_payment', $order->payment_status);
    }

    public function test_replacing_a_renewal_order_expires_older_open_payable_orders(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
        ]);

        $firstOldOrder = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'amount' => 175000,
            'currency' => 'IDR',
            'payment_status' => 'awaiting_payment',
            'order_status' => 'awaiting_payment',
            'payment_provider' => 'xendit',
            'payment_link_reference' => 'pr-old-1',
            'payment_link_url' => 'https://checkout.xendit.test/pr-old-1',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-'.$managedDomain->id.'-old-1',
                ],
            ],
        ]);

        $secondOldOrder = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'amount' => 175000,
            'currency' => 'IDR',
            'payment_status' => 'awaiting_payment',
            'order_status' => 'awaiting_payment',
            'payment_provider' => 'xendit',
            'payment_link_reference' => 'pr-old-2',
            'payment_link_url' => 'https://checkout.xendit.test/pr-old-2',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-'.$managedDomain->id.'-old-2',
                ],
            ],
        ]);

        $replacementOrder = app(CreateManagedDomainRenewalOrderService::class)->create(
            managedDomain: $managedDomain,
            amount: 190000,
            orderType: 'renewal',
            dueAt: now()->addDays(5),
        );

        $firstOldOrder->refresh();
        $secondOldOrder->refresh();

        $this->assertNotSame($secondOldOrder->id, $replacementOrder->id);
        $this->assertSame('expired', $firstOldOrder->payment_status);
        $this->assertSame('expired', $firstOldOrder->order_status);
        $this->assertNull($firstOldOrder->payment_link_reference);
        $this->assertNull($firstOldOrder->payment_link_url);
        $this->assertSame('expired', $secondOldOrder->payment_status);
        $this->assertSame('expired', $secondOldOrder->order_status);
        $this->assertNull($secondOldOrder->payment_link_reference);
        $this->assertNull($secondOldOrder->payment_link_url);
        $this->assertSame(1, ManagedDomainOrder::query()
            ->where('managed_domain_id', $managedDomain->id)
            ->where('order_type', 'renewal')
            ->where('payment_status', 'awaiting_payment')
            ->where('order_status', 'awaiting_payment')
            ->count());

        $finalized = app(FinalizeManagedDomainOrderPaymentService::class)->finalize($secondOldOrder, [
            'provider_payment_request_id' => 'pr-old-2',
            'provider_payload' => [
                'data' => [
                    'reference_id' => 'managed-domain-order-'.$managedDomain->id.'-old-2',
                    'payment_request_id' => 'pr-old-2',
                ],
            ],
        ]);

        $this->assertSame($secondOldOrder->id, $finalized->id);
        $this->assertSame('expired', $secondOldOrder->fresh()->payment_status);
        $this->assertSame('expired', $secondOldOrder->fresh()->order_status);
    }

    public function test_toggle_managed_domain_auto_renew_service_updates_the_flag(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'auto_renew_enabled' => false,
        ]);

        $service = app(ToggleManagedDomainAutoRenewService::class);

        $enabled = $service->toggle($managedDomain, true);
        $disabled = $service->toggle($enabled, false);

        $this->assertTrue($enabled->auto_renew_enabled);
        $this->assertFalse($disabled->auto_renew_enabled);
        $this->assertDatabaseHas('managed_domains', [
            'id' => $managedDomain->id,
            'auto_renew_enabled' => false,
        ]);
    }

    public function test_managed_domain_renewal_service_submits_restore_orders_without_regressing_lifecycle(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'failed',
            'registrar_domain_id' => 'rc-restore-123',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'restore',
            'payment_status' => 'paid',
            'order_status' => 'paid',
            'paid_at' => now()->subMinute(),
        ]);

        $this->mock(RegistrarGateway::class, function ($mock) use ($managedDomain, $order): void {
            $mock->shouldReceive('restoreDomain')
                ->once()
                ->with(Mockery::on(function (array $payload) use ($managedDomain, $order): bool {
                    return $payload['domain_id'] === 'rc-restore-123'
                        && $payload['domain_name'] === $managedDomain->domain_name
                        && $payload['order_reference'] === 'managed-domain-order-'.$order->id;
                }))
                ->andReturn([
                    'invoice_id' => 'rc-restore-invoice-123',
                ]);
        });

        $submittedOrder = app(ManagedDomainRenewalService::class)->submit($order);

        $managedDomain->refresh();

        $this->assertSame('completed', $submittedOrder->order_status);
        $this->assertSame('rc-restore-invoice-123', $submittedOrder->provider_invoice_reference);
        $this->assertNotNull($submittedOrder->completed_at);
        $this->assertSame('failed', $managedDomain->lifecycle_status);
        $this->assertNotNull($managedDomain->last_restored_at);
    }

    public function test_repeated_renewal_submission_attempts_do_not_call_the_registrar_twice(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
            'registrar_domain_id' => 'rc-renew-dup-123',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'payment_status' => 'paid',
            'order_status' => 'paid',
            'paid_at' => now()->subMinute(),
        ]);

        $this->mock(RegistrarGateway::class, function ($mock) use ($order): void {
            $mock->shouldReceive('renewDomain')
                ->once()
                ->andReturnUsing(function (array $payload) use ($order): array {
                    app(ManagedDomainRenewalService::class)->submit($order->fresh());

                    return [
                        'invoice_id' => 'rc-renew-dup-invoice-123',
                        'request_payload' => $payload,
                    ];
                });
        });

        $submittedOrder = app(ManagedDomainRenewalService::class)->submit($order);

        $this->assertSame('completed', $submittedOrder->order_status);
        $this->assertSame('rc-renew-dup-invoice-123', $submittedOrder->provider_invoice_reference);
    }

    public function test_stale_submitting_renewal_order_is_marked_failed_and_blocks_automatic_retry(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
            'registrar_domain_id' => 'rc-renew-retry-123',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'payment_status' => 'paid',
            'order_status' => 'submitting',
            'paid_at' => now()->subMinutes(10),
        ]);

        ManagedDomainOrder::query()
            ->whereKey($order->id)
            ->update([
                'updated_at' => now()->subMinutes(10),
            ]);

        $this->mock(RegistrarGateway::class, function ($mock): void {
            $mock->shouldReceive('renewDomain')
                ->never();
        });

        try {
            app(ManagedDomainRenewalService::class)->submit($order->fresh());
            $this->fail('Expected stale submission attempt to be reset before retry.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Managed domain renewal submission timed out and requires reconciliation before retry.', $exception->getMessage());
        }

        $order->refresh();
        $managedDomain->refresh();

        $this->assertSame('failed', $order->order_status);
        $this->assertNotNull($order->failed_at);
        $this->assertSame('Managed domain renewal submission timed out and requires reconciliation before retry.', $order->failure_reason);
        $this->assertSame('Managed domain renewal submission timed out and requires reconciliation before retry.', $managedDomain->failure_reason);
        $this->assertNotNull($managedDomain->last_renewal_failed_at);

        try {
            app(ManagedDomainRenewalService::class)->submit($order->fresh());
            $this->fail('Expected failed stale submission to require reconciliation before retry.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Managed domain renewal submission requires reconciliation before retry.', $exception->getMessage());
        }
    }

    public function test_renewal_submission_failure_records_order_and_managed_domain_failure_metadata(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
            'registrar_domain_id' => 'rc-renew-fail-123',
            'failure_reason' => null,
            'last_renewal_failed_at' => null,
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'payment_status' => 'paid',
            'order_status' => 'paid',
            'paid_at' => now()->subMinute(),
            'failed_at' => null,
            'failure_reason' => null,
        ]);

        $this->mock(RegistrarGateway::class, function ($mock): void {
            $mock->shouldReceive('renewDomain')
                ->once()
                ->andThrow(new \RuntimeException('ResellerCamp renewal failed.'));
        });

        try {
            app(ManagedDomainRenewalService::class)->submit($order);
            $this->fail('Expected renewal submission to throw.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('ResellerCamp renewal failed.', $exception->getMessage());
        }

        $order->refresh();
        $managedDomain->refresh();

        $this->assertSame('failed', $order->order_status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertNotNull($order->failed_at);
        $this->assertSame('Managed domain renewal submission failed.', $order->failure_reason);
        $this->assertSame('Managed domain renewal submission failed.', $managedDomain->failure_reason);
        $this->assertSame('ResellerCamp renewal failed.', data_get($order->provider_payload_json, 'renewal_submission_failure.message'));
        $this->assertNotNull($managedDomain->last_renewal_failed_at);
        $this->assertSame('active', $managedDomain->lifecycle_status);
    }

    public function test_failed_renewal_orders_require_reconciliation_before_retrying_submission(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
            'registrar_domain_id' => 'rc-renew-reconcile-123',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'payment_status' => 'paid',
            'order_status' => 'failed',
            'paid_at' => now()->subMinute(),
            'failed_at' => now()->subSeconds(30),
            'failure_reason' => 'Managed domain renewal submission failed.',
        ]);

        $this->mock(RegistrarGateway::class, function ($mock): void {
            $mock->shouldReceive('renewDomain')
                ->never();
        });

        try {
            app(ManagedDomainRenewalService::class)->submit($order);
            $this->fail('Expected failed renewal order to require reconciliation before retry.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Managed domain renewal submission requires reconciliation before retry.', $exception->getMessage());
        }
    }

    public function test_lifecycle_sync_updates_expiring_soon_metadata_for_active_managed_domains(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'registrar_domain_id' => 'rc-life-123',
            'is_storefront_ready' => true,
            'activated_at' => now()->subDay(),
        ]);

        StoreDomain::query()->create([
            'store_id' => $managedDomain->store_id,
            'hostname' => 'brand.com',
            'managed_domain_id' => $managedDomain->id,
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $this->mock(RegistrarGateway::class, function ($mock): void {
            $mock->shouldReceive('getDomainInfo')
                ->once()
                ->with('rc-life-123', 'brand.com')
                ->andReturn([
                    'status' => 'active',
                    'expiry_status' => 'expiring_soon',
                    'registration_expires_at' => '2026-06-01T00:00:00+00:00',
                    'expiring_soon_at' => '2026-05-11T00:00:00+00:00',
                    'grace_period_ends_at' => '2026-06-08T00:00:00+00:00',
                    'redemption_ends_at' => '2026-06-18T00:00:00+00:00',
                ]);
        });

        $syncedManagedDomain = app(ManagedDomainLifecycleSyncService::class)->sync($managedDomain);

        $this->assertSame('expiring_soon', $syncedManagedDomain->lifecycle_status);
        $this->assertSame('expiring_soon', $syncedManagedDomain->expiry_status);
        $this->assertTrue($syncedManagedDomain->is_storefront_ready);
        $this->assertSame('2026-06-01 00:00:00', $syncedManagedDomain->registration_expires_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-05-11 00:00:00', $syncedManagedDomain->expiring_soon_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-08 00:00:00', $syncedManagedDomain->grace_period_ends_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-18 00:00:00', $syncedManagedDomain->redemption_ends_at?->format('Y-m-d H:i:s'));
    }

    public function test_second_lifecycle_sync_for_expiring_soon_storefront_ready_domain_does_not_throw_or_drop_activation(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-expiring-123',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'is_storefront_ready' => true,
            'activated_at' => now()->subDay(),
        ]);

        $this->mock(RegistrarGateway::class, function ($mock) use ($managedDomain): void {
            $mock->shouldReceive('getDomainInfo')
                ->twice()
                ->with($managedDomain->registrar_domain_id, $managedDomain->domain_name)
                ->andReturn([
                    'status' => 'expiring_soon',
                    'expiry_status' => 'expiring_soon',
                ]);
        });

        $firstSyncedManagedDomain = app(ManagedDomainLifecycleSyncService::class)->sync($managedDomain);
        $secondSyncedManagedDomain = app(ManagedDomainLifecycleSyncService::class)->sync($firstSyncedManagedDomain);

        $apexDomain = StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('hostname', 'brand.com')
            ->firstOrFail();

        $wwwDomain = StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('hostname', 'www.brand.com')
            ->firstOrFail();

        $this->assertSame('expiring_soon', $secondSyncedManagedDomain->lifecycle_status);
        $this->assertSame('expiring_soon', $secondSyncedManagedDomain->expiry_status);
        $this->assertTrue($secondSyncedManagedDomain->is_storefront_ready);
        $this->assertSame(StoreDomain::STATUS_ACTIVE, $apexDomain->fresh()->status);
        $this->assertSame(StoreDomain::STATUS_ACTIVE, $wwwDomain->fresh()->status);
        $this->assertTrue($apexDomain->fresh()->is_primary);
        $this->assertFalse($wwwDomain->fresh()->is_primary);
    }

    public function test_lifecycle_sync_activates_the_transitioned_storefront_ready_row_on_each_pass(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'registrar_domain_id' => 'rc-transition-order-123',
            'is_storefront_ready' => true,
            'activated_at' => now()->subDay(),
        ]);

        $this->mock(RegistrarGateway::class, function ($mock) use ($managedDomain): void {
            $mock->shouldReceive('getDomainInfo')
                ->twice()
                ->with($managedDomain->registrar_domain_id, $managedDomain->domain_name)
                ->andReturn([
                    'status' => 'expiring_soon',
                    'expiry_status' => 'expiring_soon',
                ]);
        });

        $this->mock(ManagedDomainActivationService::class, function ($mock): void {
            $mock->shouldReceive('activate')
                ->twice()
                ->withArgs(function (ManagedDomain $managedDomain): bool {
                    return $managedDomain->lifecycle_status === 'expiring_soon'
                        && $managedDomain->is_storefront_ready === true;
                })
                ->andReturnUsing(function (ManagedDomain $managedDomain): StoreDomain {
                    return StoreDomain::make([
                        'store_id' => $managedDomain->store_id,
                        'hostname' => $managedDomain->domain_name,
                        'managed_domain_id' => $managedDomain->id,
                        'type' => StoreDomain::TYPE_CUSTOM,
                        'is_primary' => true,
                        'status' => StoreDomain::STATUS_ACTIVE,
                        'is_apex' => true,
                    ]);
                });
        });

        $service = app(ManagedDomainLifecycleSyncService::class);

        $service->sync($managedDomain);
        $service->sync($managedDomain->fresh());

        $this->assertSame('expiring_soon', $managedDomain->fresh()->lifecycle_status);
        $this->assertTrue($managedDomain->fresh()->is_storefront_ready);
    }

    public function test_lifecycle_sync_does_not_infer_ready_like_storefront_readiness_for_never_activated_domains(): void
    {
        $scenarios = [
            ['domain' => 'expiring-soon.com', 'registrar_id' => 'rc-expiring-soon-456', 'status' => 'expiring_soon', 'expiry_status' => 'expiring_soon'],
            ['domain' => 'grace-period.com', 'registrar_id' => 'rc-grace-456', 'status' => 'grace_period', 'expiry_status' => 'grace_period'],
            ['domain' => 'redemption-period.com', 'registrar_id' => 'rc-redemption-456', 'status' => 'redemption_period', 'expiry_status' => 'redemption_period'],
        ];

        foreach ($scenarios as $scenario) {
            $managedDomain = ManagedDomain::factory()->create([
                'domain_name' => $scenario['domain'],
                'registrar_provider' => 'resellercamp',
                'registrar_domain_id' => $scenario['registrar_id'],
                'lifecycle_status' => 'active',
                'expiry_status' => 'active',
                'is_storefront_ready' => false,
                'activated_at' => null,
            ]);

            $this->mock(RegistrarGateway::class, function ($mock) use ($managedDomain, $scenario): void {
                $mock->shouldReceive('getDomainInfo')
                    ->once()
                    ->with($managedDomain->registrar_domain_id, $managedDomain->domain_name)
                    ->andReturn([
                        'status' => $scenario['status'],
                        'expiry_status' => $scenario['expiry_status'],
                    ]);
            });

            $this->mock(ManagedDomainActivationService::class, function ($mock): void {
                $mock->shouldReceive('activate')->never();
            });

            $syncedManagedDomain = app(ManagedDomainLifecycleSyncService::class)->sync($managedDomain);

            $this->assertSame($scenario['status'], $syncedManagedDomain->lifecycle_status);
            $this->assertSame($scenario['expiry_status'], $syncedManagedDomain->expiry_status);
            $this->assertFalse($syncedManagedDomain->is_storefront_ready);
            $this->assertDatabaseMissing('store_domains', [
                'managed_domain_id' => $managedDomain->id,
            ]);

            $this->app->forgetInstance(RegistrarGateway::class);
            $this->app->forgetInstance(ManagedDomainActivationService::class);
        }
    }

    public function test_lifecycle_sync_reverts_primary_back_to_identity_when_managed_domain_becomes_invalid(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-expired-123',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $identityDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $managedStoreDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'managed_domain_id' => $managedDomain->id,
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $this->mock(RegistrarGateway::class, function ($mock): void {
            $mock->shouldReceive('getDomainInfo')
                ->once()
                ->with('rc-expired-123', 'brand.com')
                ->andReturn([
                    'status' => 'expired',
                    'expiry_status' => 'expired',
                    'message' => 'Domain renewal window lapsed.',
                ]);
        });

        $syncedManagedDomain = app(ManagedDomainLifecycleSyncService::class)->sync($managedDomain);

        $identityDomain->refresh();
        $managedStoreDomain->refresh();

        $this->assertSame('expired', $syncedManagedDomain->lifecycle_status);
        $this->assertSame('expired', $syncedManagedDomain->expiry_status);
        $this->assertFalse($syncedManagedDomain->is_storefront_ready);
        $this->assertTrue($identityDomain->is_primary);
        $this->assertFalse($managedStoreDomain->is_primary);
        $this->assertSame(StoreDomain::STATUS_FAILED, $managedStoreDomain->status);
    }

    public function test_lifecycle_sync_downgrade_to_pending_review_makes_linked_store_domain_non_routable(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-pending-123',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $identityDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $managedStoreDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'managed_domain_id' => $managedDomain->id,
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $this->mock(RegistrarGateway::class, function ($mock): void {
            $mock->shouldReceive('getDomainInfo')
                ->once()
                ->with('rc-pending-123', 'brand.com')
                ->andReturn([
                    'status' => 'pending_review',
                    'expiry_status' => 'active',
                ]);
        });

        $syncedManagedDomain = app(ManagedDomainLifecycleSyncService::class)->sync($managedDomain);

        $identityDomain->refresh();
        $managedStoreDomain->refresh();

        $this->assertSame('pending_review', $syncedManagedDomain->lifecycle_status);
        $this->assertFalse($syncedManagedDomain->is_storefront_ready);
        $this->assertTrue($identityDomain->is_primary);
        $this->assertFalse($managedStoreDomain->is_primary);
        $this->assertSame(StoreDomain::STATUS_PENDING_SSL, $managedStoreDomain->status);
    }

    public function test_lifecycle_and_renewal_sync_scopes_keep_polling_regressed_non_ready_states(): void
    {
        $pendingReviewDomain = ManagedDomain::factory()->create([
            'domain_name' => 'review.com',
            'registrar_domain_id' => 'rc-review-123',
            'lifecycle_status' => 'pending_review',
            'expiry_status' => 'active',
            'is_storefront_ready' => false,
        ]);

        $pendingDocumentsDomain = ManagedDomain::factory()->create([
            'domain_name' => 'documents.com',
            'registrar_domain_id' => 'rc-docs-123',
            'lifecycle_status' => 'pending_documents',
            'expiry_status' => 'active',
            'is_storefront_ready' => false,
        ]);

        $provisioningDomain = ManagedDomain::factory()->create([
            'domain_name' => 'provisioning.com',
            'registrar_domain_id' => 'rc-prov-123',
            'lifecycle_status' => 'provisioning',
            'expiry_status' => 'active',
            'is_storefront_ready' => false,
        ]);

        $this->mock(RegistrarGateway::class, function ($mock) use ($pendingReviewDomain, $pendingDocumentsDomain, $provisioningDomain): void {
            $expectedCalls = [
                [$pendingReviewDomain->registrar_domain_id, $pendingReviewDomain->domain_name],
                [$pendingDocumentsDomain->registrar_domain_id, $pendingDocumentsDomain->domain_name],
                [$provisioningDomain->registrar_domain_id, $provisioningDomain->domain_name],
            ];

            $mock->shouldReceive('getDomainInfo')
                ->times(6)
                ->withArgs(function (?string $registrarDomainId, string $domainName) use (&$expectedCalls): bool {
                    foreach ($expectedCalls as $expectedCall) {
                        if ($expectedCall[0] === $registrarDomainId && $expectedCall[1] === $domainName) {
                            return true;
                        }
                    }

                    return false;
                })
                ->andReturnUsing(function (?string $registrarDomainId, string $domainName) use ($pendingReviewDomain, $pendingDocumentsDomain, $provisioningDomain): array {
                    return match ([$registrarDomainId, $domainName]) {
                        [$pendingReviewDomain->registrar_domain_id, $pendingReviewDomain->domain_name] => [
                            'status' => 'pending_review',
                            'expiry_status' => 'active',
                        ],
                        [$pendingDocumentsDomain->registrar_domain_id, $pendingDocumentsDomain->domain_name] => [
                            'status' => 'pending_documents',
                            'expiry_status' => 'active',
                        ],
                        [$provisioningDomain->registrar_domain_id, $provisioningDomain->domain_name] => [
                            'status' => 'provisioning',
                            'expiry_status' => 'active',
                        ],
                        default => throw new \RuntimeException('Unexpected domain info lookup.'),
                    };
                });
        });

        $service = app(ManagedDomainLifecycleSyncService::class);

        $this->assertSame(3, $service->syncLifecycleStatuses());
        $this->assertSame(3, $service->syncRenewalStatuses());
    }

    public function test_scheduler_reconciles_managed_and_external_domain_readiness_every_five_minutes(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->map(fn ($event): array => [
                'command' => $event->command,
                'expression' => $event->expression,
            ]);

        $this->assertTrue($events->contains(
            fn (array $event): bool => str_contains((string) $event['command'], 'domains:dispatch-managed-readiness-checks')
                && $event['expression'] === '*/5 * * * *'
        ));

        $this->assertTrue($events->contains(
            fn (array $event): bool => str_contains((string) $event['command'], 'domains:dispatch-external-readiness-checks')
                && $event['expression'] === '*/5 * * * *'
        ));
    }

    public function test_managed_domain_readiness_dispatch_command_only_queues_eligible_domains(): void
    {
        Queue::fake();

        $eligibleManagedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'registrar_domain_id' => 'rc-eligible',
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
        ]);

        $eligibleRedemptionManagedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand-redemption.com',
            'registrar_domain_id' => 'rc-redemption',
            'lifecycle_status' => 'redemption_period',
            'expiry_status' => 'active',
        ]);

        $expiredManagedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'expired.com',
            'registrar_domain_id' => 'rc-expired',
            'lifecycle_status' => 'active',
            'expiry_status' => 'expired',
        ]);

        $pendingManagedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'pending.com',
            'registrar_domain_id' => 'rc-pending',
            'lifecycle_status' => 'pending_review',
            'expiry_status' => 'active',
        ]);

        $missingRegistrarManagedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'noregistrar.com',
            'registrar_domain_id' => null,
            'lifecycle_status' => 'active',
            'expiry_status' => 'active',
        ]);

        $this->artisan('domains:dispatch-managed-readiness-checks')->assertExitCode(0);

        Queue::assertPushed(VerifyManagedDomainReadinessJob::class, 2);
        Queue::assertPushed(VerifyManagedDomainReadinessJob::class, fn (VerifyManagedDomainReadinessJob $job): bool => $job->managedDomainId === $eligibleManagedDomain->id);
        Queue::assertPushed(VerifyManagedDomainReadinessJob::class, fn (VerifyManagedDomainReadinessJob $job): bool => $job->managedDomainId === $eligibleRedemptionManagedDomain->id);
        Queue::assertNotPushed(VerifyManagedDomainReadinessJob::class, fn (VerifyManagedDomainReadinessJob $job): bool => in_array($job->managedDomainId, [
            $expiredManagedDomain->id,
            $pendingManagedDomain->id,
            $missingRegistrarManagedDomain->id,
        ], true));
    }

    public function test_external_domain_readiness_dispatch_command_only_queues_supported_external_domains(): void
    {
        Queue::fake();

        $store = Store::factory()->create();

        $eligibleExternalDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        $eligibleActiveExternalDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'active-brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'managed.com',
        ]);

        $managedStoreDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'managed.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => $managedDomain->id,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $failedExternalDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'failed-brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_FAILED,
            'is_apex' => true,
        ]);

        $identityDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'demo.shopindy.test',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $this->artisan('domains:dispatch-external-readiness-checks')->assertExitCode(0);

        Queue::assertPushed(VerifyExternalDomainReadinessJob::class, 2);
        Queue::assertPushed(VerifyExternalDomainReadinessJob::class, fn (VerifyExternalDomainReadinessJob $job): bool => $job->storeDomainId === $eligibleExternalDomain->id);
        Queue::assertPushed(VerifyExternalDomainReadinessJob::class, fn (VerifyExternalDomainReadinessJob $job): bool => $job->storeDomainId === $eligibleActiveExternalDomain->id);
        Queue::assertNotPushed(VerifyExternalDomainReadinessJob::class, fn (VerifyExternalDomainReadinessJob $job): bool => in_array($job->storeDomainId, [
            $managedStoreDomain->id,
            $failedExternalDomain->id,
            $identityDomain->id,
        ], true));
    }
}
