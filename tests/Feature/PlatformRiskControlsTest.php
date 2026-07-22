<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\PaymentProviderAccount;
use App\Models\PlatformAuditLog;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreRiskAction;
use App\Models\StoreRiskFlag;
use App\Models\StoreRiskNote;
use App\Models\StoreRiskState;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\StorePaymentReadinessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PlatformRiskControlsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_platform_login_and_tenant_hosts_do_not_serve_platform_risk_routes(): void
    {
        $store = $this->createPublishedStore('risk-store', 'risk-store.localhost');

        $this->get($this->centralUrl('/platform/risk'))
            ->assertRedirect('/platform/login');

        $this->get('http://risk-store.localhost/platform/risk')->assertNotFound();
        $this->get('http://risk-store.localhost/platform/risk/'.$store->id)->assertNotFound();
        $this->get('http://risk-store.localhost/platform/risk/flags')->assertNotFound();
    }

    public function test_merchant_is_denied_and_platform_operator_can_access_platform_risk_queue(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $merchant = User::factory()->create();
        $store = $this->createPublishedStore('queue-store', 'queue-store.localhost', $merchant);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/platform/risk'))
            ->assertForbidden();

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/risk'))
            ->assertOk()
            ->assertSee('Risk controls')
            ->assertSee('Review flagged stores, explainable risk signals, and operator actions.');
    }

    public function test_risk_queue_review_and_flags_pages_render_explainable_risk_data(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('flagged-store', 'flagged-store.localhost');
        $this->seedHighRiskSignals($store);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/risk'))
            ->assertOk()
            ->assertSee('Flagged stores table')
            ->assertSee($store->name)
            ->assertSee('High')
            ->assertSee('80')
            ->assertSee('Payment failure burst')
            ->assertSee('Monitoring');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/risk/'.$store->id))
            ->assertOk()
            ->assertSee('Risk review for '.$store->name)
            ->assertSee('Risk score summary')
            ->assertSee('Explainable risk signals')
            ->assertSee('Payment and operational signal summary')
            ->assertSee('Internal notes')
            ->assertSee('Risk actions')
            ->assertSee('Payment failure burst')
            ->assertSee('High payment failure rate')
            ->assertSee('Risky product keyword hit');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/risk/flags'))
            ->assertOk()
            ->assertSee('Risk flags')
            ->assertSee('Category')
            ->assertSee('Signal')
            ->assertSee('Severity / points')
            ->assertSee('Active')
            ->assertSee('Payment failure burst')
            ->assertSee('Risky product keyword hit');
    }

    public function test_risk_state_calculation_persists_expected_score_and_level_from_known_signals(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('scored-store', 'scored-store.localhost');
        $this->seedHighRiskSignals($store);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/risk/'.$store->id))
            ->assertOk();

        $state = StoreRiskState::query()->where('store_id', $store->id)->firstOrFail();

        $this->assertSame(80, (int) $state->score);
        $this->assertSame(StoreRiskState::LEVEL_HIGH, (string) $state->risk_level);
        $this->assertSame(StoreRiskState::STATE_MONITORING, (string) $state->operator_state);

        $this->assertDatabaseHas('store_risk_flags', [
            'store_id' => $store->id,
            'signal_key' => 'payment_failure_burst',
            'status' => StoreRiskFlag::STATUS_ACTIVE,
        ]);

        $this->assertDatabaseHas('store_risk_flags', [
            'store_id' => $store->id,
            'signal_key' => 'payment_failure_rate_high',
            'status' => StoreRiskFlag::STATUS_ACTIVE,
        ]);

        $this->assertDatabaseHas('store_risk_flags', [
            'store_id' => $store->id,
            'signal_key' => 'risky_product_keyword_hit',
            'status' => StoreRiskFlag::STATUS_ACTIVE,
        ]);
    }

    public function test_platform_operator_can_add_risk_note_and_audit_entry(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create(['email' => 'ops-risk@test.local']);
        $store = $this->createPublishedStore('note-risk-store', 'note-risk-store.localhost');

        $this->actingAs($platformAdmin)
            ->post($this->centralUrl('/platform/risk/'.$store->id.'/notes'), [
                'note_body' => 'Store is under manual review for payment anomalies.',
            ])
            ->assertRedirect('/platform/risk/'.$store->id)
            ->assertSessionHas('status', 'Risk note added.');

        $this->assertDatabaseHas('store_risk_notes', [
            'store_id' => $store->id,
            'author_id' => $platformAdmin->id,
            'body' => 'Store is under manual review for payment anomalies.',
        ]);

        $this->assertDatabaseHas('platform_audit_logs', [
            'store_id' => $store->id,
            'actor_user_id' => $platformAdmin->id,
            'action' => 'risk.note.added',
        ]);
    }

    public function test_platform_operator_can_apply_checkout_block_and_runtime_readiness_reflects_it(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('checkout-block-store', 'checkout-block-store.localhost');
        $this->provisionReadyPayments($store);

        $readiness = app(StorePaymentReadinessService::class)->evaluate($store->fresh());
        $this->assertTrue($readiness['overall_ready']);
        $this->assertFalse($readiness['risk_blocked']);

        $this->actingAs($platformAdmin)
            ->post($this->centralUrl('/platform/risk/'.$store->id.'/actions'), [
                'action' => 'checkout_blocked',
                'reason' => 'Operator checkout block for abnormal payment failures.',
            ])
            ->assertRedirect('/platform/risk/'.$store->id)
            ->assertSessionHas('status', 'Risk action applied.');

        $store->refresh();
        $state = StoreRiskState::query()->where('store_id', $store->id)->firstOrFail();

        $this->assertSame(StoreRiskState::STATE_CHECKOUT_BLOCKED, (string) $state->operator_state);
        $this->assertDatabaseHas('store_risk_actions', [
            'store_id' => $store->id,
            'actor_id' => $platformAdmin->id,
            'action' => 'checkout_blocked',
        ]);
        $this->assertDatabaseHas('platform_audit_logs', [
            'store_id' => $store->id,
            'actor_user_id' => $platformAdmin->id,
            'action' => 'risk.operator_state.updated',
        ]);

        $readiness = app(StorePaymentReadinessService::class)->evaluate($store->fresh());
        $this->assertFalse($readiness['overall_ready']);
        $this->assertTrue($readiness['risk_blocked']);

        try {
            app(StorePaymentReadinessService::class)->assertCheckoutReady($store->fresh());
            $this->fail('Expected checkout readiness assertion to fail when risk checkout block is active.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Checkout is temporarily unavailable for this store.',
                $exception->errors()['checkout'][0] ?? null,
            );
        }

        $this->get('http://checkout-block-store.localhost/')
            ->assertOk();
    }

    public function test_platform_operator_can_suspend_store_and_existing_suspension_runtime_is_used(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('suspended-risk-store', 'suspended-risk-store.localhost');

        $this->actingAs($platformAdmin)
            ->post($this->centralUrl('/platform/risk/'.$store->id.'/actions'), [
                'action' => 'suspended',
                'reason' => 'Operator suspended store for confirmed policy abuse.',
            ])
            ->assertRedirect('/platform/risk/'.$store->id)
            ->assertSessionHas('status', 'Risk action applied.');

        $store->refresh();
        $state = StoreRiskState::query()->where('store_id', $store->id)->firstOrFail();

        $this->assertSame('suspended', (string) $store->status);
        $this->assertSame(StoreRiskState::STATE_SUSPENDED, (string) $state->operator_state);
        $this->assertDatabaseHas('platform_audit_logs', [
            'store_id' => $store->id,
            'actor_user_id' => $platformAdmin->id,
            'action' => 'risk.operator_state.updated',
        ]);

        $this->get('http://suspended-risk-store.localhost/')
            ->assertOk()
            ->assertSee('This storefront is currently unavailable.');
    }

    public function test_no_op_risk_action_does_not_create_noisy_audit_entry(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('monitoring-store', 'monitoring-store.localhost');

        StoreRiskState::query()->create([
            'store_id' => $store->id,
            'score' => 0,
            'risk_level' => StoreRiskState::LEVEL_LOW,
            'operator_state' => StoreRiskState::STATE_MONITORING,
        ]);

        $this->actingAs($platformAdmin)
            ->post($this->centralUrl('/platform/risk/'.$store->id.'/actions'), [
                'action' => 'monitoring',
            ])
            ->assertRedirect('/platform/risk/'.$store->id)
            ->assertSessionHas('status', 'No risk state change was needed.');

        $this->assertSame(0, StoreRiskAction::query()->count());
        $this->assertSame(0, PlatformAuditLog::query()->where('action', 'risk.operator_state.updated')->count());
        $this->assertSame(0, PlatformAuditLog::query()->where('action', 'platform.risk.actions.store')->count());
    }

    public function test_crafted_payload_cannot_mutate_derived_risk_fields_outside_allowed_action_path(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $store = $this->createPublishedStore('immutable-risk-store', 'immutable-risk-store.localhost');
        $this->seedHighRiskSignals($store);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/risk/'.$store->id))
            ->assertOk();

        $originalState = StoreRiskState::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame(80, (int) $originalState->score);
        $this->assertSame(StoreRiskState::LEVEL_HIGH, (string) $originalState->risk_level);

        $this->actingAs($platformAdmin)
            ->post($this->centralUrl('/platform/risk/'.$store->id.'/actions'), [
                'action' => 'checkout_blocked',
                'reason' => 'Block checkout while review continues.',
                'score' => 0,
                'risk_level' => 'low',
                'operator_state' => 'monitoring',
            ])
            ->assertRedirect('/platform/risk/'.$store->id);

        $state = StoreRiskState::query()->where('store_id', $store->id)->firstOrFail();

        $this->assertSame(80, (int) $state->score);
        $this->assertSame(StoreRiskState::LEVEL_HIGH, (string) $state->risk_level);
        $this->assertSame(StoreRiskState::STATE_CHECKOUT_BLOCKED, (string) $state->operator_state);
    }

    public function test_merchant_panel_and_platform_core_ops_remain_accessible_after_risk_controls_integration(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();
        $merchant = User::factory()->create();
        $store = $this->createPublishedStore('merchant-safe-store', 'merchant-safe-store.localhost', $merchant);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/products'))
            ->assertOk()
            ->assertSee('Products');

        $this->actingAs($platformAdmin)
            ->followingRedirects()
            ->get($this->centralUrl('/platform'))
            ->assertOk()
            ->assertSee('Platform');
    }

    private function seedHighRiskSignals(Store $store): void
    {
        $this->createPublishedStore(
            'shared-risk-peer',
            'shared-risk-peer.localhost',
            null,
            $store->contact_email,
            $store->contact_phone,
        );

        Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Casino replica package',
            'slug' => 'casino-replica-package',
            'description_html' => '<p>Replica accessories with casino bonus terms.</p>',
            'product_type' => 'general',
            'has_variants' => false,
            'price_amount' => 125000,
            'compare_at_price_amount' => null,
            'weight_grams' => 500,
            'length_mm' => 100,
            'width_mm' => 100,
            'height_mm' => 100,
        ]);

        $checkoutBase = $this->createCheckoutBase($store, 'risk-signal');
        $paymentIntent = $checkoutBase['payment_intent'];

        foreach (range(1, 5) as $attemptNumber) {
            PaymentAttempt::query()->create([
                'payment_intent_id' => $paymentIntent->id,
                'payment_provider_account_id' => null,
                'attempt_number' => $attemptNumber,
                'provider_code' => 'xendit',
                'payment_method_code' => 'bank_transfer',
                'provider_reference_id' => 'risk-attempt-'.$store->id.'-'.$attemptNumber,
                'provider_payment_request_id' => 'risk-request-'.$store->id.'-'.$attemptNumber,
                'provider_checkout_url' => 'https://checkout.test/risk-'.$store->id.'-'.$attemptNumber,
                'status' => PaymentAttempt::STATUS_FAILED,
                'requested_amount' => 55000,
                'currency' => 'IDR',
                'expires_at' => now()->addHour(),
                'failed_at' => now()->subHours(6 - $attemptNumber),
                'created_at' => now()->subHours(6 - $attemptNumber),
                'updated_at' => now()->subHours(6 - $attemptNumber),
            ]);
        }
    }

    private function provisionReadyPayments(Store $store): PaymentProviderAccount
    {
        return PaymentProviderAccount::query()->create([
            'store_id' => $store->id,
            'provider_code' => 'xendit',
            'provider_account_id' => 'subacct-'.$store->id,
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'payments_enabled' => true,
            'payouts_enabled' => true,
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_READY,
        ]);
    }

    /**
     * @return array{customer:Customer,order:Order,payment_intent:PaymentIntent}
     */
    private function createCheckoutBase(Store $store, string $suffix): array
    {
        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'user_id' => null,
            'name' => 'Risk Customer '.$suffix,
            'email' => $suffix.'@'.$store->handle.'.test',
            'phone_raw' => '08120000'.str_pad((string) $store->id, 4, '0', STR_PAD_LEFT),
            'phone_normalized' => '628120000'.str_pad((string) $store->id, 4, '0', STR_PAD_LEFT),
            'password' => Hash::make('password123'),
            'whatsapp_opt_in' => true,
            'email_opt_in' => true,
        ]);

        $order = Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-'.strtoupper($suffix).'-'.$store->id,
            'customer_email_snapshot' => $customer->email,
            'customer_phone_snapshot' => $customer->phone_raw,
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => Order::PAYMENT_STATUS_PENDING,
            'fulfillment_status' => 'unfulfilled',
            'items_subtotal_amount' => 45000,
            'discount_amount' => 0,
            'shipping_amount' => 10000,
            'total_amount' => 55000,
            'created_at' => now()->subHours(6),
            'updated_at' => now()->subHours(6),
        ]);

        $paymentIntent = PaymentIntent::query()->create([
            'store_id' => $store->id,
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'intent_number' => 'PI-'.strtoupper($suffix).'-'.$store->id,
            'amount' => 55000,
            'currency' => 'IDR',
            'status' => PaymentIntent::STATUS_PAYMENT_PENDING,
            'expires_at' => now()->addHours(2),
        ]);

        return [
            'customer' => $customer,
            'order' => $order,
            'payment_intent' => $paymentIntent,
        ];
    }

    private function createPublishedStore(
        string $handle,
        string $hostname,
        ?User $owner = null,
        ?string $contactEmail = null,
        ?string $contactPhone = null,
    ): Store {
        $store = Store::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $handle)),
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => $contactEmail ?? $handle.'@store.test',
            'contact_phone' => $contactPhone ?? '081234'.str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT),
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

        if ($owner instanceof User) {
            StoreUser::query()->create([
                'store_id' => $store->id,
                'user_id' => $owner->id,
                'role' => StoreUser::ROLE_ADMIN,
                'permissions_json' => null,
            ]);
        }

        return $store;
    }

    private function centralUrl(string $path): string
    {
        return 'http://localhost'.$path;
    }
}
