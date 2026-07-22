<?php

namespace Tests\Feature;

use App\Contracts\RegistrarGateway;
use App\Filament\Pages\DomainsBuy;
use App\Jobs\SubmitManagedDomainRegistrationJob;
use App\Jobs\SubmitManagedDomainRenewalJob;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainContact;
use App\Models\ManagedDomainOrder;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\CreateManagedDomainOrderPaymentLinkService;
use App\Services\CreateManagedDomainRenewalOrderService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\FinalizeManagedDomainOrderPaymentService;
use App\Services\ManagedDomainRenewalService;
use App\Services\ProcessWebhookEventService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ManagedDomainPurchasePaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_domain_purchase_payment_link_is_created_for_an_awaiting_payment_order(): void
    {
        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.secret_key', 'xendit-secret');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::response([
                'id' => 'sess_domain_123',
                'payment_request_id' => 'pr_domain_123',
                'payment_link_url' => 'https://checkout.xendit.test/domain-order-123',
            ], 200),
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'amount' => 175000,
            'currency' => 'IDR',
        ]);

        $fresh = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);

        $this->assertSame(EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER, $fresh->payment_provider);
        $this->assertSame('pr_domain_123', $fresh->payment_link_reference);
        $this->assertSame('https://checkout.xendit.test/domain-order-123', $fresh->payment_link_url);

        Http::assertSent(function (HttpRequest $request) use ($order): bool {
            $payload = $request->data();
            $referenceId = (string) ($payload['reference_id'] ?? '');

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/sessions'
                && $request->hasHeader('Idempotency-key')
                && $request->header('Idempotency-key')[0] === $referenceId
                && str_starts_with($referenceId, 'managed-domain-order-'.$order->id.'-')
                && ($payload['amount'] ?? null) === 175000
                && ($payload['currency'] ?? null) === 'IDR';
        });
    }

    public function test_xendit_paid_webhook_marks_the_managed_domain_order_paid_and_advances_lifecycle(): void
    {
        Queue::fake();

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
            'is_storefront_ready' => false,
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'payment_link_reference' => 'pr_domain_123',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
        ]);

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-1',
            'event_type' => 'payment.paid',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.paid',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'SUCCEEDED',
                    'payment_request_id' => 'pr_domain_123',
                    'reference_id' => 'managed-domain-order-'.$order->id,
                    'request_amount' => 175000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        app(ProcessWebhookEventService::class)->process($event);

        $order->refresh();
        $managedDomain->refresh();
        $event->refresh();

        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('paid', $order->order_status);
        $this->assertNotNull($order->paid_at);
        $this->assertSame('pending_registration', $managedDomain->lifecycle_status);
        $this->assertSame(WebhookEvent::STATUS_PROCESSED, $event->status);
        Queue::assertPushed(SubmitManagedDomainRegistrationJob::class, function (SubmitManagedDomainRegistrationJob $job) use ($order): bool {
            return $job->managedDomainOrderId === $order->id;
        });
    }

    public function test_replayed_paid_webhook_is_idempotent_for_registration_job_dispatch(): void
    {
        Queue::fake();

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'payment_link_reference' => 'pr_domain_123',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
        ]);

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-replay',
            'event_type' => 'payment.paid',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.paid',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'SUCCEEDED',
                    'payment_request_id' => 'pr_domain_123',
                    'reference_id' => 'managed-domain-order-'.$order->id,
                    'request_amount' => 175000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        $service = app(ProcessWebhookEventService::class);

        $service->process($event);
        $service->process($event->fresh());

        Queue::assertPushed(SubmitManagedDomainRegistrationJob::class, 1);
    }

    public function test_registration_submission_job_is_unique_per_managed_domain_order(): void
    {
        $job = new SubmitManagedDomainRegistrationJob(123);

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame('123', $job->uniqueId());
    }

    public function test_xendit_paid_webhook_queues_renewal_submission_for_paid_renewal_orders(): void
    {
        Queue::fake();

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
            'registrar_domain_id' => 'rc-123',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'amount' => 175000,
            'payment_link_reference' => 'pr_domain_renewal_123',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'provider_payload_json' => [],
        ]);

        $order->forceFill([
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-'.$order->id,
                    'amount' => 175000,
                    'currency' => 'IDR',
                ],
            ],
        ])->save();

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-renewal-paid',
            'event_type' => 'payment.paid',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.paid',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'SUCCEEDED',
                    'payment_request_id' => 'pr_domain_renewal_123',
                    'reference_id' => 'managed-domain-order-'.$order->id,
                    'request_amount' => 175000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        app(ProcessWebhookEventService::class)->process($event);

        $order->refresh();
        $managedDomain->refresh();

        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('paid', $order->order_status);
        $this->assertSame('active', $managedDomain->lifecycle_status);
        Queue::assertPushed(SubmitManagedDomainRenewalJob::class, function (SubmitManagedDomainRenewalJob $job) use ($order): bool {
            return $job->managedDomainOrderId === $order->id;
        });
        Queue::assertNotPushed(SubmitManagedDomainRegistrationJob::class);
    }

    public function test_xendit_paid_webhook_queues_renewal_submission_for_restore_orders_without_forcing_pending_registration(): void
    {
        Queue::fake();

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'failed',
            'registrar_domain_id' => 'rc-restore-123',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'restore',
            'amount' => 275000,
            'payment_link_reference' => 'pr_domain_restore_123',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'provider_payload_json' => [],
        ]);

        $order->forceFill([
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-'.$order->id,
                    'amount' => 275000,
                    'currency' => 'IDR',
                ],
            ],
        ])->save();

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-restore-paid',
            'event_type' => 'payment.paid',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.paid',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'SUCCEEDED',
                    'reference_id' => 'managed-domain-order-'.$order->id,
                    'payment_request_id' => 'pr_domain_restore_123',
                    'request_amount' => 275000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        app(ProcessWebhookEventService::class)->process($event);

        $order->refresh();
        $managedDomain->refresh();

        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('paid', $order->order_status);
        $this->assertSame('failed', $managedDomain->lifecycle_status);
        Queue::assertPushed(SubmitManagedDomainRenewalJob::class, function (SubmitManagedDomainRenewalJob $job) use ($order): bool {
            return $job->managedDomainOrderId === $order->id;
        });
        Queue::assertNotPushed(SubmitManagedDomainRegistrationJob::class);
    }

    public function test_late_expired_webhook_does_not_reopen_a_superseded_renewal_order(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
            'registrar_domain_id' => 'rc-renew-keep-active',
        ]);

        $supersededOrder = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'amount' => 175000,
            'currency' => 'IDR',
            'payment_status' => 'awaiting_payment',
            'order_status' => 'awaiting_payment',
            'payment_provider' => 'xendit',
            'payment_link_reference' => 'pr-domain-old-renewal',
            'payment_link_url' => 'https://checkout.xendit.test/pr-domain-old-renewal',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-stale-renewal',
                ],
            ],
        ]);

        app(CreateManagedDomainRenewalOrderService::class)->create(
            managedDomain: $managedDomain,
            amount: 190000,
            orderType: 'renewal',
            dueAt: now()->addDays(5),
        );

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-renewal-expired-stale',
            'event_type' => 'payment.expired',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.expired',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'EXPIRED',
                    'payment_request_id' => 'pr-domain-old-renewal',
                    'reference_id' => 'managed-domain-order-stale-renewal',
                    'request_amount' => 175000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        app(ProcessWebhookEventService::class)->process($event);

        $supersededOrder->refresh();

        $this->assertSame('expired', $supersededOrder->payment_status);
        $this->assertSame('expired', $supersededOrder->order_status);
        $this->assertNull($supersededOrder->payment_link_reference);
        $this->assertNull($supersededOrder->payment_link_url);
        $this->assertNull(data_get($supersededOrder->provider_payload_json, 'request_payload.reference_id'));
        $this->assertSame(1, ManagedDomainOrder::query()
            ->where('managed_domain_id', $managedDomain->id)
            ->where('order_type', 'renewal')
            ->where('payment_status', 'awaiting_payment')
            ->where('order_status', 'awaiting_payment')
            ->count());
    }

    public function test_submit_managed_domain_renewal_job_performs_real_renewal_submission_work(): void
    {
        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'active',
            'registrar_domain_id' => 'rc-renew-123',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'order_type' => 'renewal',
            'amount' => 190000,
            'payment_status' => 'paid',
            'order_status' => 'paid',
            'paid_at' => now()->subMinute(),
        ]);

        $this->mock(RegistrarGateway::class, function ($mock) use ($managedDomain, $order): void {
            $mock->shouldReceive('renewDomain')
                ->once()
                ->with(Mockery::on(function (array $payload) use ($managedDomain, $order): bool {
                    return $payload['domain_id'] === 'rc-renew-123'
                        && $payload['domain_name'] === $managedDomain->domain_name
                        && $payload['order_reference'] === 'managed-domain-order-'.$order->id;
                }))
                ->andReturn([
                    'invoice_id' => 'rc-renew-invoice-123',
                ]);
        });

        app(SubmitManagedDomainRenewalJob::class, [
            'managedDomainOrderId' => $order->id,
        ])->handle(app(ManagedDomainRenewalService::class));

        $order->refresh();
        $managedDomain->refresh();

        $this->assertSame('completed', $order->order_status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('rc-renew-invoice-123', $order->provider_invoice_reference);
        $this->assertNotNull($order->completed_at);
        $this->assertNotNull($managedDomain->last_renewed_at);
        $this->assertSame('active', $managedDomain->lifecycle_status);
    }

    public function test_expired_managed_domain_payment_link_is_cleared_and_can_be_regenerated(): void
    {
        Queue::fake();

        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.secret_key', 'xendit-secret');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::response([
                'id' => 'sess_domain_456',
                'payment_request_id' => 'pr_domain_456',
                'payment_link_url' => 'https://checkout.xendit.test/domain-order-456',
            ], 200),
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'payment_provider' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'payment_link_reference' => 'pr_domain_123',
            'payment_link_url' => 'https://checkout.xendit.test/domain-order-123',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-pending',
                    'amount' => 175000,
                    'currency' => 'IDR',
                ],
            ],
        ]);

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-expired',
            'event_type' => 'payment.expired',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.expired',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'EXPIRED',
                    'payment_request_id' => 'pr_domain_123',
                    'reference_id' => 'managed-domain-order-'.$order->id,
                    'request_amount' => 175000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        app(ProcessWebhookEventService::class)->process($event);

        $order->refresh();

        $this->assertNull($order->payment_link_reference);
        $this->assertNull($order->payment_link_url);
        $this->assertSame('awaiting_payment', $order->payment_status);
        $this->assertSame('awaiting_payment', $order->order_status);

        $fresh = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);

        $this->assertSame('pr_domain_456', $fresh->payment_link_reference);
        $this->assertSame('https://checkout.xendit.test/domain-order-456', $fresh->payment_link_url);
    }

    public function test_payment_link_is_regenerated_when_awaiting_payment_order_amount_changes(): void
    {
        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.secret_key', 'xendit-secret');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::response([
                'id' => 'sess_domain_789',
                'payment_request_id' => 'pr_domain_789',
                'payment_link_url' => 'https://checkout.xendit.test/domain-order-789',
            ], 200),
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 200000,
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'payment_provider' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'payment_link_reference' => 'pr_domain_old',
            'payment_link_url' => 'https://checkout.xendit.test/domain-order-old',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-stale',
                    'amount' => 175000,
                    'currency' => 'IDR',
                ],
            ],
        ]);

        $fresh = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);

        $this->assertSame('pr_domain_789', $fresh->payment_link_reference);
        $this->assertSame('https://checkout.xendit.test/domain-order-789', $fresh->payment_link_url);
        $this->assertSame(200000, data_get($fresh->provider_payload_json, 'request_payload.amount'));
        $this->assertNotSame('managed-domain-order-stale', data_get($fresh->provider_payload_json, 'request_payload.reference_id'));
    }

    public function test_repeated_ensure_calls_reuse_the_same_persisted_payment_link(): void
    {
        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.secret_key', 'xendit-secret');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::response([
                'id' => 'sess_domain_repeat',
                'payment_request_id' => 'pr_domain_repeat',
                'payment_link_url' => 'https://checkout.xendit.test/domain-order-repeat',
            ], 200),
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'currency' => 'IDR',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
        ]);

        $service = app(CreateManagedDomainOrderPaymentLinkService::class);

        $first = $service->ensure($order);
        $second = $service->ensure($first);

        $this->assertSame($first->payment_link_reference, $second->payment_link_reference);
        $this->assertSame($first->payment_link_url, $second->payment_link_url);
        Http::assertSentCount(1);
    }

    public function test_local_fake_mode_reuses_the_same_fake_link(): void
    {
        config()->set('payments.provider_mode', 'local_fake');
        config()->set('app.env', 'testing');

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'currency' => 'IDR',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
        ]);

        $service = app(CreateManagedDomainOrderPaymentLinkService::class);

        $first = $service->ensure($order);
        $second = $service->ensure($first);

        $this->assertSame($first->payment_link_reference, $second->payment_link_reference);
        $this->assertSame($first->payment_link_url, $second->payment_link_url);
    }

    public function test_provider_mode_switch_regenerates_the_payment_link_for_the_active_provider(): void
    {
        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.secret_key', 'xendit-secret');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::response([
                'id' => 'sess_domain_provider_switch',
                'payment_request_id' => 'pr_domain_provider_switch',
                'payment_link_url' => 'https://checkout.xendit.test/domain-order-provider-switch',
            ], 200),
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'currency' => 'IDR',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'payment_provider' => 'local_fake',
            'payment_link_reference' => 'local-managed-domain-order-1',
            'payment_link_url' => 'https://shopindy.test/local-fake-link',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-'.$managedDomain->id.'-stale',
                    'amount' => 175000,
                    'currency' => 'IDR',
                ],
            ],
        ]);

        $fresh = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);

        $this->assertSame(EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER, $fresh->payment_provider);
        $this->assertSame('pr_domain_provider_switch', $fresh->payment_link_reference);
        $this->assertSame('https://checkout.xendit.test/domain-order-provider-switch', $fresh->payment_link_url);
        Http::assertSentCount(1);
    }

    public function test_orphan_order_is_rejected_before_payment_link_creation(): void
    {
        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.secret_key', 'xendit-secret');

        $store = Store::factory()->create();

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => null,
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'amount' => 175000,
            'currency' => 'IDR',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Managed domain orders must be linked to a managed domain before payment-link creation.');

        app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);
    }

    public function test_non_payable_order_is_rejected_before_payment_link_creation(): void
    {
        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.secret_key', 'xendit-secret');

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'currency' => 'IDR',
            'order_status' => 'paid',
            'payment_status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Only awaiting-payment managed domain orders can create a payment link.');

        app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);
    }

    public function test_failed_regeneration_keeps_the_existing_link_state_intact(): void
    {
        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.secret_key', 'xendit-secret');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::response([
                'message' => 'provider exploded',
            ], 500),
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 200000,
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'payment_provider' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'payment_link_reference' => 'pr_domain_old',
            'payment_link_url' => 'https://checkout.xendit.test/domain-order-old',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-old',
                    'amount' => 150000,
                    'currency' => 'IDR',
                ],
            ],
        ]);

        try {
            app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);

            $this->fail('Expected a RuntimeException to be thrown.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Xendit managed domain payment link creation failed', $exception->getMessage());
        }

        $order->refresh();

        $this->assertSame('pr_domain_old', $order->payment_link_reference);
        $this->assertSame('https://checkout.xendit.test/domain-order-old', $order->payment_link_url);
        $this->assertSame('managed-domain-order-old', data_get($order->provider_payload_json, 'active_reference_id'));
        $this->assertNotSame('managed-domain-order-old', data_get($order->provider_payload_json, 'request_payload.reference_id'));
    }

    public function test_failed_payment_link_creation_reuses_the_same_reference_on_retry(): void
    {
        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.secret_key', 'xendit-secret');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::sequence()
                ->push(['message' => 'provider exploded'], 500)
                ->push([
                    'id' => 'sess_domain_retry',
                    'payment_request_id' => 'pr_domain_retry',
                    'payment_link_url' => 'https://checkout.xendit.test/domain-order-retry',
                ], 200),
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'currency' => 'IDR',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
        ]);

        try {
            app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);

            $this->fail('Expected a RuntimeException to be thrown.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Xendit managed domain payment link creation failed', $exception->getMessage());
        }

        $order->refresh();
        $firstReferenceId = (string) data_get($order->provider_payload_json, 'request_payload.reference_id');

        $retried = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);
        $retriedReferenceId = (string) data_get($retried->provider_payload_json, 'request_payload.reference_id');

        $this->assertNotSame('', $firstReferenceId);
        $this->assertSame($firstReferenceId, $retriedReferenceId);
        $this->assertSame('pr_domain_retry', $retried->payment_link_reference);
        $this->assertSame('https://checkout.xendit.test/domain-order-retry', $retried->payment_link_url);

        Http::assertSentCount(2);
        Http::assertSent(function (HttpRequest $request) use ($firstReferenceId): bool {
            return $request->header('Idempotency-key')[0] === $firstReferenceId
                && (string) ($request->data()['reference_id'] ?? '') === $firstReferenceId;
        });
    }

    public function test_amount_mismatch_webhook_fails_without_mutating_order_or_domain(): void
    {
        Queue::fake();

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'payment_link_reference' => 'pr_domain_123',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
        ]);

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-mismatch',
            'event_type' => 'payment.paid',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.paid',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'SUCCEEDED',
                    'payment_request_id' => 'pr_domain_123',
                    'reference_id' => 'managed-domain-order-'.$order->id,
                    'request_amount' => 180000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        try {
            app(ProcessWebhookEventService::class)->process($event);

            $this->fail('Expected a RuntimeException to be thrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Webhook payment amount did not match the internal managed domain order.', $exception->getMessage());
        }

        $order->refresh();
        $managedDomain->refresh();
        $event->refresh();

        $this->assertSame('awaiting_payment', $order->payment_status);
        $this->assertSame('awaiting_payment', $order->order_status);
        $this->assertSame('pending_payment', $managedDomain->lifecycle_status);
        $this->assertSame(WebhookEvent::STATUS_FAILED, $event->status);
        Queue::assertNothingPushed();
    }

    public function test_finalize_ignores_a_stale_paid_payload_after_the_order_link_was_cleared(): void
    {
        Queue::fake();

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'payment_link_reference' => 'pr_domain_stale',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-stale',
                    'amount' => 175000,
                    'currency' => 'IDR',
                ],
            ],
        ]);

        $staleResolvedOrder = $order->fresh();

        $order->forceFill([
            'payment_link_reference' => null,
            'payment_link_url' => null,
            'provider_payload_json' => [
                'request_payload' => null,
            ],
        ])->save();

        $finalized = app(FinalizeManagedDomainOrderPaymentService::class)->finalize($staleResolvedOrder, [
            'provider_payment_request_id' => 'pr_domain_stale',
            'paid_at' => now()->toIso8601String(),
            'provider_payload' => [
                'data' => [
                    'reference_id' => 'managed-domain-order-stale',
                    'payment_request_id' => 'pr_domain_stale',
                ],
            ],
        ]);

        $order->refresh();
        $managedDomain->refresh();

        $this->assertSame($order->id, $finalized->id);
        $this->assertSame('awaiting_payment', $order->payment_status);
        $this->assertSame('awaiting_payment', $order->order_status);
        $this->assertNull($order->paid_at);
        $this->assertSame('pending_payment', $managedDomain->lifecycle_status);
        Queue::assertNothingPushed();
    }

    public function test_paid_webhook_after_an_expired_reset_is_ignored_for_the_old_link(): void
    {
        Queue::fake();

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'payment_link_reference' => 'pr_domain_original',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-original',
                    'amount' => 175000,
                    'currency' => 'IDR',
                ],
            ],
        ]);

        $expiredEvent = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-expired-first',
            'event_type' => 'payment.expired',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.expired',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'EXPIRED',
                    'payment_request_id' => 'pr_domain_original',
                    'reference_id' => 'managed-domain-order-original',
                    'request_amount' => 175000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        app(ProcessWebhookEventService::class)->process($expiredEvent);

        $paidEvent = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-paid-late',
            'event_type' => 'payment.paid',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.paid',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'SUCCEEDED',
                    'payment_request_id' => 'pr_domain_original',
                    'reference_id' => 'managed-domain-order-original',
                    'request_amount' => 175000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        app(ProcessWebhookEventService::class)->process($paidEvent);

        $order->refresh();
        $paidEvent->refresh();

        $this->assertSame('awaiting_payment', $order->payment_status);
        $this->assertNull($order->payment_link_reference);
        $this->assertSame(WebhookEvent::STATUS_IGNORED, $paidEvent->status);
        Queue::assertNothingPushed();
    }

    public function test_expired_webhook_is_ignored_after_order_is_already_paid(): void
    {
        Queue::fake();

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_registration',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'payment_link_reference' => 'pr_domain_123',
            'order_status' => 'paid',
            'payment_status' => 'paid',
            'paid_at' => now()->subMinute(),
        ]);

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-expired-late',
            'event_type' => 'payment.expired',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.expired',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'EXPIRED',
                    'payment_request_id' => 'pr_domain_123',
                    'reference_id' => 'managed-domain-order-'.$order->id,
                    'request_amount' => 175000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        app(ProcessWebhookEventService::class)->process($event);

        $order->refresh();
        $event->refresh();

        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('paid', $order->order_status);
        $this->assertSame(WebhookEvent::STATUS_IGNORED, $event->status);
    }

    public function test_domains_buy_requires_full_registrant_profile_before_checkout(): void
    {
        config()->set('payments.provider_mode', 'local_fake');
        config()->set('app.env', 'testing');

        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        Livewire::actingAs($merchant)
            ->test(DomainsBuy::class)
            ->set('selectedDomain', 'brand.com')
            ->set('selectedPriceAmount', 175000)
            ->set('contactFullName', 'Test Buyer')
            ->set('contactEmail', 'buyer@example.test')
            ->set('contactPhoneCountryCode', '')
            ->set('contactPhone', '')
            ->set('contactCompanyName', '')
            ->set('contactAddressLine1', '')
            ->set('contactAddressLine2', '')
            ->set('contactCity', '')
            ->set('contactProvince', '')
            ->set('contactCountryCode', '')
            ->set('contactPostalCode', '')
            ->call('startCheckout')
            ->assertHasErrors([
                'contactPhoneCountryCode' => 'required',
                'contactPhone' => 'required',
                'contactCompanyName' => 'required',
                'contactAddressLine1' => 'required',
                'contactCity' => 'required',
                'contactProvince' => 'required',
                'contactCountryCode' => 'required',
                'contactPostalCode' => 'required',
            ]);
    }

    public function test_domains_buy_limits_phone_country_code_to_three_digits(): void
    {
        config()->set('payments.provider_mode', 'local_fake');
        config()->set('app.env', 'testing');

        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        Livewire::actingAs($merchant)
            ->test(DomainsBuy::class)
            ->assertSeeHtml('maxlength="3"')
            ->set('selectedDomain', 'brand.com')
            ->set('selectedPriceAmount', 175000)
            ->set('contactFullName', 'Test Buyer')
            ->set('contactEmail', 'buyer@example.test')
            ->set('contactPhoneCountryCode', '1234')
            ->set('contactPhone', '81234567890')
            ->set('contactCompanyName', 'Test Commerce')
            ->set('contactAddressLine1', 'Jl. Merdeka 1')
            ->set('contactCity', 'Bandung')
            ->set('contactProvince', 'Jawa Barat')
            ->set('contactCountryCode', 'ID')
            ->set('contactPostalCode', '40111')
            ->call('startCheckout')
            ->assertHasErrors([
                'contactPhoneCountryCode' => 'max',
            ]);
    }

    public function test_domains_buy_search_renders_results_and_loading_copy(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('searchCandidates')
            ->once()
            ->with('rband')
            ->andReturn([
                [
                    'domain' => 'rband.com',
                    'status' => 'available',
                    'available' => true,
                    'price' => 185000,
                    'currency' => 'IDR',
                    'raw' => [
                        'domain' => 'rband.com',
                    ],
                ],
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        Livewire::actingAs($merchant)
            ->test(DomainsBuy::class)
            ->assertSee('Searching...')
            ->set('query', 'rband')
            ->call('search')
            ->assertSet('hasSearched', true)
            ->assertSee('rband.com')
            ->assertSee('185,000 IDR')
            ->assertSee('Select');
    }

    public function test_domains_buy_search_marks_available_domains_without_prices_as_unselectable(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('searchCandidates')
            ->once()
            ->with('rband')
            ->andReturn([
                [
                    'domain' => 'rband.com',
                    'status' => 'available',
                    'available' => true,
                    'price' => null,
                    'currency' => null,
                    'raw' => [
                        'domain' => 'rband.com',
                    ],
                ],
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        Livewire::actingAs($merchant)
            ->test(DomainsBuy::class)
            ->set('query', 'rband')
            ->call('search')
            ->assertSee('rband.com')
            ->assertSee('Price unavailable')
            ->assertDontSeeHtml('wire:click="choose');
    }

    public function test_domains_buy_search_is_rate_limited_per_merchant_store(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('searchCandidates')
            ->times(20)
            ->with('rband')
            ->andReturn([]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        $component = Livewire::actingAs($merchant)
            ->test(DomainsBuy::class)
            ->set('query', 'rband');

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $component->call('search');
        }

        $component
            ->call('search')
            ->assertHasErrors(['query']);
    }

    public function test_domains_buy_collapses_search_results_to_the_selected_domain(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('searchCandidates')
            ->once()
            ->with('rband')
            ->andReturn([
                [
                    'domain' => 'rband.com',
                    'status' => 'available',
                    'available' => true,
                    'price' => 169000,
                    'currency' => 'IDR',
                    'raw' => [
                        'domain' => 'rband.com',
                    ],
                ],
                [
                    'domain' => 'rband.id',
                    'status' => 'available',
                    'available' => true,
                    'price' => 210000,
                    'currency' => 'IDR',
                    'raw' => [
                        'domain' => 'rband.id',
                    ],
                ],
            ]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        Livewire::actingAs($merchant)
            ->test(DomainsBuy::class)
            ->set('query', 'rband')
            ->call('search')
            ->assertSee('rband.com')
            ->assertSee('rband.id')
            ->call('choose', 'rband.id', 210000, 'IDR')
            ->assertSet('selectedDomain', 'rband.id')
            ->assertSet('selectedPriceAmount', 210000)
            ->assertSee('rband.id')
            ->assertSee('Selected')
            ->assertDontSee('rband.com')
            ->assertDontSeeHtml('wire:click="choose');
    }

    public function test_domains_buy_persists_the_full_registrant_profile_during_checkout(): void
    {
        config()->set('payments.provider_mode', 'local_fake');
        config()->set('app.env', 'testing');

        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('checkAvailability')
            ->once()
            ->with('brand.com')
            ->andReturn([[
                'domain' => 'brand.com',
                'status' => 'available',
                'available' => true,
                'price' => 175000,
                'currency' => 'IDR',
                'raw' => [],
            ]]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        Livewire::actingAs($merchant)
            ->test(DomainsBuy::class)
            ->set('selectedDomain', 'brand.com')
            ->set('selectedPriceAmount', 175000)
            ->set('contactFullName', 'Test Buyer')
            ->set('contactEmail', 'buyer@example.test')
            ->set('contactPhoneCountryCode', '62')
            ->set('contactPhone', '81234567890')
            ->set('contactCompanyName', 'Test Commerce')
            ->set('contactAddressLine1', 'Jl. Merdeka 1')
            ->set('contactAddressLine2', 'Suite 5')
            ->set('contactCity', 'Bandung')
            ->set('contactProvince', 'Jawa Barat')
            ->set('contactCountryCode', 'ID')
            ->set('contactPostalCode', '40111')
            ->call('startCheckout')
            ->assertRedirect();

        $managedDomain = ManagedDomain::query()
            ->where('domain_name', 'brand.com')
            ->firstOrFail();

        $this->assertSame('resellercamp', $managedDomain->registrar_provider);
        $this->assertSame('pending_payment', $managedDomain->lifecycle_status);

        $contact = ManagedDomainContact::query()
            ->where('managed_domain_id', $managedDomain->id)
            ->where('contact_type', 'registrant')
            ->firstOrFail();

        $this->assertSame('Test Buyer', $contact->full_name);
        $this->assertSame('buyer@example.test', $contact->email);
        $this->assertSame('81234567890', $contact->phone);
        $this->assertSame('Test Commerce', $contact->company_name);
        $this->assertSame('id', $contact->country_code);
        $this->assertSame('Jl. Merdeka 1', $contact->address_line_1);
        $this->assertSame('Suite 5', $contact->address_line_2);
        $this->assertSame('Bandung', $contact->city);
        $this->assertSame('Jawa Barat', $contact->province);
        $this->assertSame('40111', $contact->postal_code);
        $this->assertSame([
            'phone_country_code' => '62',
        ], $contact->metadata);
    }

    public function test_domains_buy_revalidates_availability_and_uses_authoritative_provider_price_before_checkout(): void
    {
        config()->set('payments.provider_mode', 'local_fake');
        config()->set('app.env', 'testing');

        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('checkAvailability')
            ->once()
            ->with('brand.com')
            ->andReturn([[
                'domain' => 'brand.com',
                'status' => 'available',
                'available' => true,
                'price' => 175000,
                'currency' => 'IDR',
                'raw' => [],
            ]]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        Livewire::actingAs($merchant)
            ->test(DomainsBuy::class)
            ->set('selectedDomain', 'brand.com')
            ->set('selectedPriceAmount', 1)
            ->set('contactFullName', 'Test Buyer')
            ->set('contactEmail', 'buyer@example.test')
            ->set('contactPhoneCountryCode', '62')
            ->set('contactPhone', '81234567890')
            ->set('contactCompanyName', 'Test Commerce')
            ->set('contactAddressLine1', 'Jl. Merdeka 1')
            ->set('contactCity', 'Bandung')
            ->set('contactProvince', 'Jawa Barat')
            ->set('contactCountryCode', 'ID')
            ->set('contactPostalCode', '40111')
            ->call('startCheckout')
            ->assertRedirect();

        $this->assertDatabaseHas('managed_domain_orders', [
            'domain_name' => 'brand.com',
            'amount' => 175000,
            'currency' => 'IDR',
        ]);
    }

    public function test_domains_buy_rejects_checkout_when_provider_says_the_domain_is_taken(): void
    {
        config()->set('payments.provider_mode', 'local_fake');
        config()->set('app.env', 'testing');

        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $gateway = Mockery::mock(RegistrarGateway::class);
        $gateway->shouldReceive('checkAvailability')
            ->once()
            ->with('brand.com')
            ->andReturn([[
                'domain' => 'brand.com',
                'status' => 'taken',
                'available' => false,
                'price' => 175000,
                'currency' => 'IDR',
                'raw' => [],
            ]]);

        $this->app->instance(RegistrarGateway::class, $gateway);

        Livewire::actingAs($merchant)
            ->test(DomainsBuy::class)
            ->set('selectedDomain', 'brand.com')
            ->set('selectedPriceAmount', 175000)
            ->set('contactFullName', 'Test Buyer')
            ->set('contactPhoneCountryCode', '62')
            ->set('contactPhone', '81234567890')
            ->set('contactCompanyName', 'Test Commerce')
            ->set('contactAddressLine1', 'Jl. Merdeka 1')
            ->set('contactCity', 'Bandung')
            ->set('contactProvince', 'Jawa Barat')
            ->set('contactCountryCode', 'ID')
            ->set('contactPostalCode', '40111')
            ->call('startCheckout')
            ->assertHasErrors(['selectedDomain']);

        $this->assertDatabaseMissing('managed_domains', [
            'domain_name' => 'brand.com',
        ]);
    }

    public function test_mismatched_webhook_identifiers_do_not_bind_to_any_managed_domain_order(): void
    {
        Queue::fake();

        $firstManagedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'first-brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $secondManagedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'second-brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $firstOrder = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $firstManagedDomain->id,
            'amount' => 175000,
            'payment_link_reference' => 'pr_domain_first',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-first',
                    'amount' => 175000,
                    'currency' => 'IDR',
                ],
            ],
        ]);

        $secondOrder = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $secondManagedDomain->id,
            'amount' => 175000,
            'payment_link_reference' => 'pr_domain_second',
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-second',
                    'amount' => 175000,
                    'currency' => 'IDR',
                ],
            ],
        ]);

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-cross-boundary',
            'event_type' => 'payment.paid',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.paid',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'SUCCEEDED',
                    'payment_request_id' => 'pr_domain_first',
                    'reference_id' => 'managed-domain-order-second',
                    'request_amount' => 175000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        app(ProcessWebhookEventService::class)->process($event);

        $firstOrder->refresh();
        $secondOrder->refresh();
        $firstManagedDomain->refresh();
        $secondManagedDomain->refresh();
        $event->refresh();

        $this->assertSame('awaiting_payment', $firstOrder->payment_status);
        $this->assertSame('awaiting_payment', $secondOrder->payment_status);
        $this->assertSame('pending_payment', $firstManagedDomain->lifecycle_status);
        $this->assertSame('pending_payment', $secondManagedDomain->lifecycle_status);
        $this->assertSame(WebhookEvent::STATUS_IGNORED, $event->status);
        Queue::assertNothingPushed();
    }

    public function test_regenerated_payment_link_uses_a_fresh_reference_and_stale_reference_webhook_is_ignored(): void
    {
        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.secret_key', 'xendit-secret');

        Http::fake([
            'https://api.xendit.test/sessions' => Http::response([
                'id' => 'sess_domain_900',
                'payment_request_id' => 'pr_domain_900',
                'payment_link_url' => 'https://checkout.xendit.test/domain-order-900',
            ], 200),
        ]);

        $managedDomain = ManagedDomain::factory()->create([
            'domain_name' => 'brand.com',
            'lifecycle_status' => 'pending_payment',
        ]);

        $order = ManagedDomainOrder::factory()->create([
            'managed_domain_id' => $managedDomain->id,
            'amount' => 175000,
            'order_status' => 'awaiting_payment',
            'payment_status' => 'awaiting_payment',
            'payment_provider' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'payment_link_reference' => 'pr_old',
            'payment_link_url' => 'https://checkout.xendit.test/domain-order-old',
            'provider_payload_json' => [
                'request_payload' => [
                    'reference_id' => 'managed-domain-order-old',
                    'amount' => 150000,
                    'currency' => 'IDR',
                ],
            ],
        ]);

        $oldReferenceId = (string) data_get($order->provider_payload_json, 'request_payload.reference_id');

        $fresh = app(CreateManagedDomainOrderPaymentLinkService::class)->ensure($order);
        $newReferenceId = (string) data_get($fresh->provider_payload_json, 'request_payload.reference_id');

        $this->assertNotSame($oldReferenceId, $newReferenceId);

        $event = WebhookEvent::query()->create([
            'provider_code' => 'xendit',
            'event_key' => 'evt-domain-stale-reference',
            'event_type' => 'payment.expired',
            'status' => WebhookEvent::STATUS_RECEIVED,
            'headers_json' => [],
            'payload_json' => [
                'event' => 'payment.expired',
                'created' => now()->toIso8601String(),
                'data' => [
                    'status' => 'EXPIRED',
                    'reference_id' => $oldReferenceId,
                    'request_amount' => 175000,
                    'updated' => now()->toIso8601String(),
                ],
            ],
            'failure_reason' => null,
            'received_at' => now(),
        ]);

        app(ProcessWebhookEventService::class)->process($event);

        $event->refresh();
        $fresh->refresh();

        $this->assertSame('pr_domain_900', $fresh->payment_link_reference);
        $this->assertSame('https://checkout.xendit.test/domain-order-900', $fresh->payment_link_url);
        $this->assertSame($newReferenceId, data_get($fresh->provider_payload_json, 'request_payload.reference_id'));
        $this->assertSame('awaiting_payment', $fresh->payment_status);
        $this->assertSame(WebhookEvent::STATUS_IGNORED, $event->status);
    }

    public function test_regenerated_payment_link_uses_a_fresh_reference_even_with_frozen_time(): void
    {
        Carbon::setTestNow('2026-04-20 12:34:56');

        try {
            config()->set('payments.provider_mode', 'xendit');
            config()->set('services.xendit.base_url', 'https://api.xendit.test');
            config()->set('services.xendit.secret_key', 'xendit-secret');

            Http::fake([
                'https://api.xendit.test/sessions' => Http::sequence()
                    ->push([
                        'id' => 'sess_domain_freeze_1',
                        'payment_request_id' => 'pr_domain_freeze_1',
                        'payment_link_url' => 'https://checkout.xendit.test/domain-order-freeze-1',
                    ], 200)
                    ->push([
                        'id' => 'sess_domain_freeze_2',
                        'payment_request_id' => 'pr_domain_freeze_2',
                        'payment_link_url' => 'https://checkout.xendit.test/domain-order-freeze-2',
                    ], 200),
            ]);

            $managedDomain = ManagedDomain::factory()->create([
                'domain_name' => 'brand.com',
                'lifecycle_status' => 'pending_payment',
            ]);

            $order = ManagedDomainOrder::factory()->create([
                'managed_domain_id' => $managedDomain->id,
                'amount' => 175000,
                'currency' => 'IDR',
                'order_status' => 'awaiting_payment',
                'payment_status' => 'awaiting_payment',
            ]);

            $service = app(CreateManagedDomainOrderPaymentLinkService::class);

            $first = $service->ensure($order);
            $firstReferenceId = (string) data_get($first->provider_payload_json, 'request_payload.reference_id');

            $first->forceFill([
                'payment_link_reference' => null,
                'payment_link_url' => null,
                'provider_payload_json' => [
                    'request_payload' => [
                        'reference_id' => $firstReferenceId,
                        'amount' => 200000,
                        'currency' => 'IDR',
                    ],
                ],
            ])->save();

            $regenerated = $service->ensure($first->fresh());
            $regeneratedReferenceId = (string) data_get($regenerated->provider_payload_json, 'request_payload.reference_id');

            $this->assertNotSame($firstReferenceId, $regeneratedReferenceId);
        } finally {
            Carbon::setTestNow();
        }
    }

    private function createStoreForUser(User $user, string $handle): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
            'contact_email' => null,
            'contact_phone' => null,
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $handle.'.localhost',
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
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
}
