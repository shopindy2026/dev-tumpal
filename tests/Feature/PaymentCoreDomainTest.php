<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\MerchantWallet;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentProviderAccount;
use App\Models\PayoutBankAccount;
use App\Models\PayoutChannel;
use App\Models\PayoutRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WalletLedgerEntry;
use App\Models\WebhookEvent;
use App\Models\XenditSplitRule;
use App\Services\CheckoutSubmitService;
use App\Services\CreateSubAccountService;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StorePaymentMethodSettingService;
use App\Services\StoreThemeService;
use App\Services\XenditSplitRuleRegistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class PaymentCoreDomainTest extends TestCase
{
    use InteractsWithShippingCheckout;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');
        config()->set('services.xendit.master_display_name', 'Shopindy Master');
        config()->set('services.xendit.owned_session_allowed_payment_channels', [
            'QRIS',
            'BNI_VIRTUAL_ACCOUNT',
            'BRI_VIRTUAL_ACCOUNT',
            'BSI_VIRTUAL_ACCOUNT',
            'MANDIRI_VIRTUAL_ACCOUNT',
            'PERMATA_VIRTUAL_ACCOUNT',
            'BRI_DIRECT_DEBIT',
            'DANA',
            'SHOPEEPAY',
        ]);
        config()->set('services.xendit.owned_payment_request_channels', [
            'QRIS',
            'BNI_VIRTUAL_ACCOUNT',
            'BRI_VIRTUAL_ACCOUNT',
            'BSI_VIRTUAL_ACCOUNT',
            'MANDIRI_VIRTUAL_ACCOUNT',
            'PERMATA_VIRTUAL_ACCOUNT',
        ]);
        $this->configureRajaOngkir();

        Http::fake(function (HttpRequest $request) {
            $payload = json_decode($request->body(), true) ?? [];
            $rajaOngkirResponse = $this->fakeRajaOngkirResponse($request);

            if ($rajaOngkirResponse !== null) {
                return $rajaOngkirResponse;
            }

            return match (true) {
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/v2/accounts' => Http::response([
                    'id' => 'subacct-'.$payload['metadata']['store_id'],
                    'status' => 'ACTIVE',
                ], 200),
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/sessions' => Http::response([
                    'payment_session_id' => 'ps-'.$payload['metadata']['payment_attempt_id'],
                    'id' => 'sess-'.$payload['metadata']['payment_attempt_id'],
                    'status' => 'ACTIVE',
                    'payment_link_url' => 'https://checkout.xendit.test/sessions/'.$payload['metadata']['payment_attempt_id'],
                    'payment_request_id' => 'pr-'.$payload['metadata']['payment_attempt_id'],
                    'expires_at' => now()->addDay()->toIso8601String(),
                ], 200),
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/v3/payment_requests' => Http::response([
                    'payment_request_id' => 'pr-'.$payload['metadata']['payment_attempt_id'],
                    'reference_id' => $payload['reference_id'] ?? null,
                    'status' => 'REQUIRES_ACTION',
                    'channel_code' => $payload['channel_code'] ?? null,
                    'capture_method' => $payload['capture_method'] ?? 'AUTOMATIC',
                    'channel_properties' => [
                        'expires_at' => data_get($payload, 'channel_properties.expires_at'),
                    ],
                    'actions' => ($payload['channel_code'] ?? null) === 'QRIS'
                        ? [[
                            'type' => 'PRESENT_TO_CUSTOMER',
                            'descriptor' => 'QR_STRING',
                            'value' => '00020101021226690016COM.NOBUBANK.WWW01189360050300000879140214555500000000000303UMI51440014ID.CO.QRIS.WWW0215ID20260000000010303UMI5204541153033605802ID5912TOKOKU STORE6007JAKARTA61051234562070703A0163041D3F',
                        ]]
                        : [[
                            'type' => 'PRESENT_TO_CUSTOMER',
                            'descriptor' => 'VIRTUAL_ACCOUNT_NUMBER',
                            'value' => '8808123412341234',
                        ]],
                ], 200),
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/refunds' => Http::response([
                    'id' => 'rfd-'.$payload['reference_id'],
                    'status' => 'PENDING',
                    'payment_request_id' => $payload['payment_request_id'],
                ], 200),
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/v2/payouts' => Http::response([
                    'id' => 'disb-'.$payload['reference_id'],
                    'status' => 'ACCEPTED',
                    'reference_id' => $payload['reference_id'],
                ], 200),
                str_starts_with($request->url(), 'https://api.xendit.test/sessions/') => Http::response([
                    'id' => basename($request->url()),
                    'status' => 'ACTIVE',
                    'payment_request_id' => 'pr-'.basename($request->url()),
                ], 200),
                default => Http::response([], 404),
            };
        });
    }

    public function test_checkout_submission_creates_order_payment_intent_and_attempt_and_reserves_stock(): void
    {
        $store = $this->createPublishedStore();
        [$product, $variant] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRuleForStore($store, 'DANA', '5.00', 'splitru_dana_500');

        $this->post($this->tenantUrl('/cart/items'), [
            'product_id' => $product->id,
            'quantity' => 2,
        ])->assertRedirect();

        $response = $this->post($this->tenantUrl('/checkout'), [
            'email' => 'shopper@example.com',
            'name' => 'Shopper Example',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Merdeka No. 10',
            'address_line2' => 'Unit A',
            'payment_method_code' => 'DANA',
            ...$this->checkoutShippingFields(),
        ]);

        /** @var Order $order */
        $order = Order::query()->with('paymentIntent.paymentAttempts')->sole();

        $response->assertRedirect('/orders/'.$order->order_number);

        $this->assertNotNull($order->paymentIntent);
        $this->assertSame(Order::PAYMENT_STATUS_PENDING, $order->payment_status);
        $this->assertCount(1, $order->paymentIntent->paymentAttempts);
        $this->assertSame(PaymentAttempt::STATUS_PENDING, $order->paymentIntent->paymentAttempts->first()->status);
        $this->assertSame('5.00', $order->paymentIntent->paymentAttempts->first()->commission_percent);
        $this->assertSame('splitru_dana_500', $order->paymentIntent->paymentAttempts->first()->xendit_split_rule_id);
        $this->assertSame(
            app(XenditSplitRuleRegistryService::class)->registryKey('DANA', '5.00'),
            $order->paymentIntent->paymentAttempts->first()->xendit_split_rule_registry_key,
        );
        $this->assertSame('ps-'.$order->paymentIntent->paymentAttempts->first()->id, $order->paymentIntent->paymentAttempts->first()->xendit_session_id);
        $this->assertSame('DANA', $order->paymentIntent->paymentAttempts->first()->xendit_channel_code);
        $this->assertSame(2, (int) $variant->fresh()->reserved_quantity);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'actor_user_id' => null,
            'event_type' => 'reservation_created',
            'quantity_delta' => 0,
            'stock_before' => 10,
            'stock_after' => 10,
            'reserved_before' => 0,
            'reserved_after' => 2,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
        ]);

        Http::assertSent(function (HttpRequest $request) use ($store): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/sessions'
                && $request->hasHeader('for-user-id', 'subacct-'.$store->id)
                && $request->hasHeader('with-split-rule', 'splitru_dana_500')
                && ($payload['session_type'] ?? null) === 'PAY'
                && ($payload['mode'] ?? null) === 'PAYMENT_LINK'
                && ($payload['allowed_payment_channels'] ?? null) === ['DANA'];
        });
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.xendit.test/v3/payment_requests');
    }

    public function test_inventory_tracking_and_stock_movements_schema_exist(): void
    {
        $this->assertTrue(Schema::hasColumn('products', 'track_inventory'));
        $this->assertTrue(Schema::hasTable('stock_movements'));
        $this->assertTrue(Schema::hasColumns('stock_movements', [
            'store_id',
            'product_id',
            'variant_id',
            'actor_user_id',
            'event_type',
            'quantity_delta',
            'stock_before',
            'stock_after',
            'reserved_before',
            'reserved_after',
            'reference_type',
            'reference_id',
            'notes',
            'metadata_json',
        ]));
    }

    public function test_checkout_submission_with_qris_uses_payment_request_and_persists_local_instruction_truth(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRuleForStore($store, 'QRIS', '3.00', 'splitru_qris_300');

        $this->post($this->tenantUrl('/cart/items'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout'), [
            'email' => 'shopper@example.com',
            'name' => 'Shopper Example',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Merdeka No. 10',
            'address_line2' => 'Unit A',
            'payment_method_code' => 'QRIS',
            ...$this->checkoutShippingFields(),
        ])->assertRedirect();

        $attempt = Order::query()->with('paymentIntent.paymentAttempts')->sole()
            ->paymentIntent
            ?->paymentAttempts
            ?->first();

        $this->assertNotNull($attempt);
        $this->assertSame('QRIS', $attempt->xendit_channel_code);
        $this->assertSame('3.00', $attempt->commission_percent);
        $this->assertSame('splitru_qris_300', $attempt->xendit_split_rule_id);
        $this->assertSame('local_instruction', $attempt->customer_instruction_mode);
        $this->assertSame('qris', data_get($attempt->customer_instruction_payload_json, 'type'));
        $this->assertSame('QR_STRING', data_get($attempt->customer_instruction_payload_json, 'descriptor'));

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.xendit.test/v3/payment_requests');
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.xendit.test/sessions');
    }

    public function test_checkout_submission_threads_selected_payment_method_code_into_submit_context(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);
        $selectedPaymentMethodCode = 'DANA';
        $this->seedReadySplitRuleForStore($store, $selectedPaymentMethodCode, '5.00', 'splitru_dana_500');

        $this->post($this->tenantUrl('/cart/items'), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $order = $this->createCheckoutOrderPlaceholder($store);

        $this->mock(CheckoutSubmitService::class, function ($mock) use ($store, $order, $selectedPaymentMethodCode): void {
            $mock->shouldReceive('submit')
                ->once()
                ->withArgs(function (Store $storeArg, array $validated, array $requestContext) use ($store, $selectedPaymentMethodCode): bool {
                    return (int) $storeArg->id === (int) $store->id
                        && data_get($validated, 'payment_method_code') === $selectedPaymentMethodCode
                        && data_get($requestContext, 'selected_payment_method_code') === $selectedPaymentMethodCode;
                })
                ->andReturn($order);
        });

        $this->post($this->tenantUrl('/checkout'), [
            'email' => 'shopper@example.com',
            'name' => 'Shopper Example',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Merdeka No. 10',
            'address_line2' => 'Unit A',
            'payment_method_code' => $selectedPaymentMethodCode,
            ...$this->checkoutShippingFields(),
        ])->assertRedirect('/orders/'.$order->order_number);
    }

    public function test_retry_payment_reuses_same_order_and_intent_and_supersedes_previous_attempt(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);

        $order->load('paymentIntent.paymentAttempts');
        $firstIntentId = $order->paymentIntent->id;
        $firstAttempt = $order->paymentIntent->paymentAttempts->first();

        $this->seedReadySplitRuleForStore($store, 'DANA', '3.00', 'splitru_dana_300');

        $this->post($this->tenantUrl('/orders/'.$order->order_number.'/retry-payment'))
            ->assertRedirect('/orders/'.$order->order_number);

        $order->refresh();
        $order->load('paymentIntent.paymentAttempts');

        $latestAttempt = $order->latestVisiblePaymentAttempt();

        $this->assertSame($firstIntentId, $order->paymentIntent->id);
        $this->assertCount(2, $order->paymentIntent->paymentAttempts);
        $this->assertNotNull($latestAttempt);
        $this->assertNotSame($firstAttempt?->id, $latestAttempt->id);
        $this->assertSame(PaymentAttempt::STATUS_PENDING, $latestAttempt->status);
        $this->assertSame('DANA', $latestAttempt->xendit_channel_code);
        $this->assertSame('3.00', $latestAttempt->commission_percent);
        $this->assertSame('splitru_dana_300', $latestAttempt->xendit_split_rule_id);

        $this->assertDatabaseHas('payment_attempts', [
            'id' => $firstAttempt?->id,
            'status' => PaymentAttempt::STATUS_SUPERSEDED,
        ]);

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.xendit.test/sessions'
            && (json_decode($request->body(), true)['allowed_payment_channels'] ?? null) === ['DANA']);
    }

    public function test_retry_payment_falls_back_to_the_only_available_method_for_legacy_attempts_without_a_stored_channel(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $legacyAttempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($legacyAttempt);

        app(StorePaymentMethodSettingService::class)->updateEnabledMethodCodes($store, ['DANA']);

        $legacyAttempt->forceFill([
            'xendit_channel_code' => null,
        ])->save();

        $this->seedReadySplitRuleForStore($store, 'DANA', '3.00', 'splitru_dana_300');

        $this->post($this->tenantUrl('/orders/'.$order->order_number.'/retry-payment'))
            ->assertRedirect('/orders/'.$order->order_number);

        $latestAttempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($latestAttempt);
        $this->assertNotSame($legacyAttempt->id, $latestAttempt->id);
        $this->assertSame('DANA', $latestAttempt->xendit_channel_code);
        $this->assertSame('3.00', $latestAttempt->commission_percent);
        $this->assertSame('splitru_dana_300', $latestAttempt->xendit_split_rule_id);
    }

    public function test_retry_payment_request_legacy_attempt_reuses_the_historical_channel_code_from_the_request_payload(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product, 'BNI_VIRTUAL_ACCOUNT');
        $legacyAttempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($legacyAttempt);
        $this->assertSame('BNI_VIRTUAL_ACCOUNT', data_get($legacyAttempt->request_payload_json, 'channel_code'));

        $legacyAttempt->forceFill([
            'xendit_channel_code' => null,
        ])->save();

        $this->seedReadySplitRuleForStore($store, 'BNI_VIRTUAL_ACCOUNT', '4.00', 'splitru_bni_virtual_account_400');

        $this->post($this->tenantUrl('/orders/'.$order->order_number.'/retry-payment'))
            ->assertRedirect('/orders/'.$order->order_number);

        $latestAttempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($latestAttempt);
        $this->assertNotSame($legacyAttempt->id, $latestAttempt->id);
        $this->assertSame('BNI_VIRTUAL_ACCOUNT', $latestAttempt->xendit_channel_code);
        $this->assertSame('4.00', $latestAttempt->commission_percent);
        $this->assertSame('splitru_bni_virtual_account_400', $latestAttempt->xendit_split_rule_id);
    }

    public function test_split_rule_registry_supports_commission_rates_and_runtime_snapshot_columns(): void
    {
        $rateMigration = file_get_contents(base_path('database/migrations/2026_04_13_100000_create_subscription_plan_payment_method_rates_table.php'));
        $splitRuleMigration = file_get_contents(base_path('database/migrations/2026_04_13_101000_create_xendit_split_rules_table.php'));

        $this->assertIsString($rateMigration);
        $this->assertIsString($splitRuleMigration);
        $this->assertStringContainsString("\$table->string('method_code', 80);", $rateMigration);
        $this->assertStringContainsString("\$table->decimal('commission_percent', 5, 2)->unsigned();", $rateMigration);
        $this->assertStringContainsString("\$table->string('method_code', 80);", $splitRuleMigration);
        $this->assertStringContainsString("\$table->decimal('commission_percent', 5, 2)->unsigned();", $splitRuleMigration);
        $this->assertStringContainsString("\$table->decimal('commission_percent', 5, 2)->unsigned()->nullable();", $splitRuleMigration);

        $rule = XenditSplitRule::query()->create([
            'provider_name' => 'xendit',
            'environment_key' => 'testing',
            'method_code' => 'QRIS',
            'commission_percent' => '5.00',
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            'provider_split_rule_id' => null,
            'sync_status' => XenditSplitRule::STATUS_PENDING_SYNC,
            'last_synced_at' => null,
            'last_error_message' => null,
        ]);

        $this->assertInstanceOf(XenditSplitRule::class, $rule);
        $this->assertDatabaseHas('xendit_split_rules', [
            'method_code' => 'QRIS',
            'commission_percent' => '5.00',
            'currency' => 'IDR',
            'sync_status' => XenditSplitRule::STATUS_PENDING_SYNC,
        ]);
        $this->assertTrue(Schema::hasColumns('payment_attempts', [
            'commission_percent',
            'xendit_split_rule_registry_key',
        ]));
        $this->assertTrue(Schema::hasColumns('transactions', [
            'commission_percent',
            'payment_method_code',
            'provider_split_rule_id',
        ]));

        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($attempt);

        $attempt->forceFill([
            'commission_percent' => '3.50',
            'xendit_split_rule_registry_key' => 'testing:QRIS:3.50:IDR:platform',
        ])->save();

        $reloadedAttempt = PaymentAttempt::query()->findOrFail($attempt->id);

        $this->assertSame('3.50', $reloadedAttempt->commission_percent);
        $this->assertSame('testing:QRIS:3.50:IDR:platform', $reloadedAttempt->xendit_split_rule_registry_key);

        $transaction = Transaction::query()->create([
            'store_id' => $order->store_id,
            'order_id' => $order->id,
            'payment_intent_id' => $order->paymentIntent->id,
            'payment_attempt_id' => $attempt->id,
            'transaction_number' => 'TXN-SPLIT-SNAPSHOT-'.$attempt->id,
            'provider_code' => 'xendit',
            'provider_reference_id' => $attempt->provider_reference_id,
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'payment_method_code' => 'QRIS',
            'provider_split_rule_id' => 'splitru_qris_350',
            'gross_amount' => 100000,
            'commission_percent' => '3.50',
            'merchant_entitlement_amount' => 96500,
            'platform_gross_fee_amount' => 3500,
            'processor_fee_amount' => null,
            'platform_net_revenue_amount' => null,
            'provider_fee_amount' => 0,
            'platform_fee_amount' => 3500,
            'net_amount' => 96500,
            'currency' => 'IDR',
            'fee_rule_version' => 1,
            'status' => Transaction::STATUS_PAID,
            'release_mode_snapshot' => 'delay_days',
            'release_delay_days_snapshot' => 7,
            'requires_manual_review_snapshot' => false,
            'release_status' => Transaction::RELEASE_PENDING,
            'expected_release_at' => now()->addDays(7),
            'released_to_available_at' => null,
            'paid_at' => now(),
            'settled_at' => null,
            'metadata_json' => [
                'source' => 'task_1_schema_snapshot_test',
            ],
        ]);

        $reloadedTransaction = Transaction::query()->findOrFail($transaction->id);

        $this->assertSame('3.50', $reloadedTransaction->commission_percent);
        $this->assertSame('splitru_qris_350', $reloadedTransaction->provider_split_rule_id);
    }

    public function test_payment_webhook_finalizes_transaction_updates_projection_and_posts_pending_wallet_balance(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($attempt);

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-paid-'.$attempt->id,
            'event_type' => 'payment.paid',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'processor_fee_amount' => 2500,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $order->refresh();
        $transaction = Transaction::query()->where('order_id', $order->id)->first();
        $wallet = MerchantWallet::query()->where('store_id', $store->id)->first();

        $this->assertNotNull($transaction);
        $this->assertNotNull($wallet);
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $order->payment_status);
        $this->assertSame(Transaction::STATUS_PAID, $transaction->status);
        $this->assertSame($order->total_amount, (int) $transaction->gross_amount);
        $this->assertSame(2500, $transaction->processorFeeAmount());
        $this->assertSame((int) floor($order->total_amount * 0.05), $transaction->platformGrossFeeAmount());
        $this->assertSame($order->total_amount - (int) floor($order->total_amount * 0.05), $transaction->merchantEntitlementAmount());
        $this->assertSame($transaction->merchantEntitlementAmount(), (int) $transaction->net_amount);
        $this->assertSame($transaction->platformGrossFeeAmount() - 2500, $transaction->platformNetRevenueAmount());
        $this->assertSame('delay_days', $transaction->release_mode_snapshot);
        $this->assertSame(7, (int) $transaction->release_delay_days_snapshot);
        $this->assertSame(Transaction::RELEASE_PENDING, $transaction->release_status);
        $this->assertSame($transaction->merchantEntitlementAmount(), (int) $wallet->pending_balance);
        $this->assertSame($transaction->merchantEntitlementAmount(), (int) $wallet->net_balance);

        $this->assertDatabaseHas('wallet_ledger_entries', [
            'store_id' => $store->id,
            'merchant_wallet_id' => $wallet->id,
            'reference_type' => Transaction::class,
            'reference_id' => $transaction->id,
            'type' => 'payment_received_pending',
            'amount' => $transaction->merchantEntitlementAmount(),
        ]);
    }

    public function test_payment_webhook_prefers_provider_primary_object_id_over_payment_request_fallback(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $firstOrder = $this->checkoutOrder($store, $product);
        $secondOrder = $this->checkoutOrder($store, $product);
        $firstAttempt = $firstOrder->fresh()->latestVisiblePaymentAttempt();
        $secondAttempt = $secondOrder->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($firstAttempt);
        $this->assertNotNull($secondAttempt);

        $firstAttempt->forceFill([
            'xendit_latest_payment_id' => 'pay-provider-priority-domain',
        ])->save();

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-provider-priority-domain',
            'event_type' => 'payment.paid',
            'payment_id' => 'pay-provider-priority-domain',
            'provider_payment_request_id' => $secondAttempt->provider_payment_request_id,
            'requested_amount' => (int) $firstAttempt->requested_amount,
            'business_id' => $firstAttempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->assertDatabaseHas('transactions', [
            'order_id' => $firstOrder->id,
            'payment_attempt_id' => $firstAttempt->id,
        ]);
        $this->assertDatabaseMissing('transactions', [
            'order_id' => $secondOrder->id,
            'payment_attempt_id' => $secondAttempt->id,
        ]);
    }

    public function test_payment_webhook_can_fall_back_to_session_id_for_default_session_runtime(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($attempt);

        $attempt->forceFill([
            'provider_payment_request_id' => null,
        ])->save();

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-session-fallback-domain-'.$attempt->id,
            'event_type' => 'payment.paid',
            'session_id' => $attempt->xendit_session_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->assertDatabaseHas('transactions', [
            'order_id' => $order->id,
            'payment_attempt_id' => $attempt->id,
        ]);
    }

    public function test_payment_expired_webhook_updates_order_payment_projection(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($attempt);

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-expired-'.$attempt->id,
            'event_type' => 'payment.expired',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $order->refresh();

        $this->assertSame(Order::PAYMENT_STATUS_EXPIRED, $order->payment_status);
        $this->assertDatabaseHas('payment_attempts', [
            'id' => $attempt->id,
            'status' => PaymentAttempt::STATUS_EXPIRED,
        ]);
    }

    public function test_merchant_admin_can_request_refund_for_store_transaction(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $merchant = $this->createMerchantAdmin($store);
        $order = $this->checkoutOrder($store, $product);
        $transaction = $this->markOrderPaidViaWebhook($order);

        $this->actingAs($merchant)
            ->postJson($this->adminUrl('/admin/transactions/'.$transaction->id.'/refund-requests'), [
                'amount' => 50000,
                'reason' => 'customer_request',
                'notes' => 'Requested from admin panel.',
            ])
            ->assertCreated()
            ->assertJson([
                'status' => Refund::STATUS_PROCESSING,
            ]);

        $this->assertDatabaseHas('refunds', [
            'store_id' => $store->id,
            'transaction_id' => $transaction->id,
            'status' => Refund::STATUS_PROCESSING,
            'requested_amount' => 50000,
            'xendit_payment_request_id' => $transaction->provider_payment_request_id,
            'xendit_for_user_id' => 'subacct-'.$store->id,
        ]);

        Http::assertSent(function (HttpRequest $request) use ($transaction, $store): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/refunds'
                && $request->hasHeader('for-user-id', 'subacct-'.$store->id)
                && ($payload['payment_request_id'] ?? null) === $transaction->provider_payment_request_id
                && ($payload['amount'] ?? null) === 50000;
        });
    }

    public function test_merchant_admin_can_request_payout_when_funds_are_available(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);
        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();

        $wallet->update([
            'available_balance' => 120000,
            'net_balance' => 120000,
        ]);
        $payoutBankAccount = $this->createPayoutBankAccount($store, 'Tokoku Store', '1234567890');

        $this->actingAs($merchant)
            ->postJson($this->adminUrl('/admin/payout-requests'), [
                'store_id' => $store->id,
                'amount' => 75000,
                'payout_bank_account_id' => $payoutBankAccount->id,
            ])
            ->assertCreated()
            ->assertJson([
                'status' => PayoutRequest::STATUS_REQUESTED,
            ]);

        $wallet->refresh();

        $this->assertDatabaseHas('payout_requests', [
            'store_id' => $store->id,
            'amount' => 75000,
            'xendit_for_user_id' => 'subacct-'.$store->id,
        ]);
        $this->assertSame(45000, (int) $wallet->available_balance);
        $this->assertSame(75000, (int) $wallet->on_hold_balance);
        $this->assertDatabaseHas('wallet_ledger_entries', [
            'store_id' => $store->id,
            'merchant_wallet_id' => $wallet->id,
            'type' => 'payout_request_hold',
            'amount' => 75000,
        ]);
    }

    public function test_payment_webhook_inbox_is_idempotent_safe_for_duplicate_events(): void
    {
        $store = $this->createPublishedStore();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($attempt);

        $payload = [
            'event_key' => 'evt-idempotent-'.$attempt->id,
            'event_type' => 'payment.paid',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
        ];

        $payload['requested_amount'] = (int) $attempt->requested_amount;
        $payload['business_id'] = $attempt->paymentProviderAccount?->provider_account_id;

        $firstResponse = $this->postJson('/webhooks/payments/xendit', $payload, [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();
        $secondResponse = $this->postJson('/webhooks/payments/xendit', $payload, [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->assertSame(
            $firstResponse->json('webhook_event_id'),
            $secondResponse->json('webhook_event_id'),
        );

        $this->assertSame(1, WebhookEvent::query()->count());
        $this->assertSame(1, Transaction::query()->count());
        $this->assertSame(1, WalletLedgerEntry::query()->count());
    }

    public function test_tenant_safety_blocks_foreign_store_refund_and_payout_requests(): void
    {
        $merchantStore = $this->createPublishedStore('merchant-store', 'merchant-store.localhost');
        $foreignStore = $this->createPublishedStore('foreign-store', 'foreign-store.localhost');
        $merchant = $this->createMerchantAdmin($merchantStore);
        [$foreignProduct] = $this->createCheckoutProduct($foreignStore);

        $foreignOrder = $this->checkoutOrder($foreignStore, $foreignProduct);
        $foreignTransaction = $this->markOrderPaidViaWebhook($foreignOrder);
        $foreignWallet = MerchantWallet::query()->where('store_id', $foreignStore->id)->firstOrFail();
        $foreignWallet->update([
            'available_balance' => 90000,
            'net_balance' => max(90000, (int) $foreignWallet->net_balance),
        ]);

        $this->actingAs($merchant)
            ->postJson($this->adminUrl('/admin/transactions/'.$foreignTransaction->id.'/refund-requests'), [
                'amount' => 10000,
            ])
            ->assertNotFound();

        $this->actingAs($merchant)
            ->postJson($this->adminUrl('/admin/payout-requests'), [
                'store_id' => $foreignStore->id,
                'amount' => 10000,
                'payout_bank_account_id' => $this->createPayoutBankAccount($foreignStore, 'Foreign Store', '9876543210')->id,
            ])
            ->assertNotFound();
    }

    private function createPublishedStore(string $handle = 'tokoku', string $hostname = 'tokoku.localhost'): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $handle)),
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => 'support@'.$handle.'.test',
            'contact_phone' => '628123456789',
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname,
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        app(StoreThemeService::class)->ensureForStore($store);
        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store);
        $this->prepareStoreShipping($store);

        return $store;
    }

    /**
     * @return array{0: Product, 1: ProductVariant}
     */
    private function createCheckoutProduct(Store $store): array
    {
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Checkout Tee',
            'slug' => 'checkout-tee-'.$store->id,
            'description_html' => 'Checkout test product.',
            'product_type' => 'fashion',
            'has_variants' => false,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 110000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        $variant = ProductVariant::query()->create([
            'product_id' => $product->id,
            'sku' => 'CHECKOUT-'.$store->id,
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => 110000,
            'stock_on_hand' => 10,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        return [$product, $variant];
    }

    private function createMerchantAdmin(Store $store): User
    {
        $user = User::factory()->create([
            'email' => $store->handle.'-merchant@example.com',
            'password' => 'merchant-pass',
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        return $user;
    }

    private function createCheckoutOrderPlaceholder(Store $store): Order
    {
        $customer = Customer::query()->create([
            'store_id' => $store->id,
            'name' => 'Checkout Shopper',
            'email' => 'shopper-'.$store->id.'@example.test',
            'email_verified_at' => now(),
            'phone_raw' => '081234567890',
            'phone_normalized' => '6281234567890',
            'password' => null,
            'remember_token' => Str::random(10),
            'whatsapp_opt_in' => true,
            'email_opt_in' => true,
        ]);

        return Order::query()->create([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-'.Str::upper(Str::random(10)),
            'customer_email_snapshot' => $customer->email,
            'customer_phone_snapshot' => $customer->phone_raw,
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => Order::PAYMENT_STATUS_PENDING,
            'fulfillment_status' => 'unfulfilled',
            'items_subtotal_amount' => 110000,
            'discount_amount' => 0,
            'shipping_amount' => 0,
            'total_amount' => 110000,
        ]);
    }

    private function checkoutOrder(Store $store, Product $product, string $paymentMethodCode = 'DANA'): Order
    {
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRulesForStore($store);

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
            'email' => 'checkout-'.$store->id.'@example.com',
            'name' => 'Checkout Shopper',
            'phone' => '081234567890',
            'address_line1' => 'Jl. Example No. 1',
            'address_line2' => null,
            'payment_method_code' => $paymentMethodCode,
            ...$this->checkoutShippingFields(),
        ])->assertRedirect();

        return Order::query()->where('store_id', $store->id)->latest('id')->firstOrFail();
    }

    private function markOrderPaidViaWebhook(Order $order): Transaction
    {
        $attempt = $order->fresh()->latestVisiblePaymentAttempt();

        $this->assertNotNull($attempt);

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-paid-order-'.$order->id,
            'event_type' => 'payment.paid',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'processor_fee_amount' => 2500,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        return Transaction::query()->where('order_id', $order->id)->firstOrFail();
    }

    private function activateProviderForCheckout(Store $store): PaymentProviderAccount
    {
        $providerAccount = app(CreateSubAccountService::class)->provisionForStore(
            $store,
            EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
        );

        $providerAccount->requirementRows()->delete();

        $providerAccount->forceFill([
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'payments_enabled' => true,
            'payouts_enabled' => true,
            'provider_next_action' => null,
            'missing_requirements_json' => [],
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_READY,
            'webhook_configured_at' => now(),
            'last_webhook_received_at' => now(),
            'activated_at' => now(),
        ])->save();

        $profile = MerchantPaymentOnboardingProfile::query()->updateOrCreate(
            ['payment_provider_account_id' => $providerAccount->id],
            [
                'store_id' => $store->id,
                'business_name' => $store->name,
                'business_email' => $store->contact_email ?? 'payments@'.$store->handle.'.test',
                'status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            ],
        );

        MerchantPaymentPlatformReview::query()->updateOrCreate(
            ['payment_provider_account_id' => $providerAccount->id],
            [
                'store_id' => $store->id,
                'merchant_payment_onboarding_profile_id' => $profile->id,
                'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
                'submitted_at' => now(),
                'reviewed_at' => now(),
                'reviewed_by_user_id' => null,
                'rejection_note' => null,
            ],
        );

        return $providerAccount->fresh();
    }

    /**
     * @param  array<string, string>|null  $ratesByMethod
     */
    private function seedReadySplitRulesForStore(Store $store, ?array $ratesByMethod = null): void
    {
        $ratesByMethod ??= collect(config('services.xendit.owned_payment_method_codes'))
            ->mapWithKeys(fn (string $methodCode): array => [$methodCode => '5.00'])
            ->all();

        foreach ($ratesByMethod as $methodCode => $commissionPercent) {
            $normalizedPercent = number_format((float) $commissionPercent, 2, '.', '');
            $this->seedReadySplitRuleForStore(
                $store,
                (string) $methodCode,
                $normalizedPercent,
                'splitru_'.strtolower((string) $methodCode).'_'.str_replace('.', '', $normalizedPercent),
            );
        }
    }

    private function seedReadySplitRuleForStore(
        Store $store,
        string $methodCode,
        string $commissionPercent,
        string $providerSplitRuleId,
    ): void {
        $subscription = app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);
        $subscription->subscriptionPlan->paymentMethodRates()->updateOrCreate([
            'method_code' => $methodCode,
        ], [
            'commission_percent' => number_format((float) $commissionPercent, 2, '.', ''),
        ]);

        XenditSplitRule::query()->updateOrCreate([
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => 'sandbox-master-account',
            'method_code' => $methodCode,
            'commission_percent' => number_format((float) $commissionPercent, 2, '.', ''),
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
        ], [
            'provider_split_rule_id' => $providerSplitRuleId,
            'sync_status' => XenditSplitRule::STATUS_READY,
            'last_synced_at' => now(),
            'last_error_message' => null,
        ]);
    }

    private function createPayoutBankAccount(
        Store $store,
        string $accountHolderName = 'Tokoku Store',
        string $accountNumber = '1234567890',
    ): PayoutBankAccount {
        $channel = PayoutChannel::query()->updateOrCreate([
            'provider_code' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'channel_code' => 'ID_BCA',
        ], [
            'channel_name' => 'Bank Central Asia',
            'channel_category' => 'BANK',
            'currency' => 'IDR',
            'minimum_amount' => 10000,
            'maximum_amount' => 1999999999999,
            'minimum_increment' => 1,
            'is_enabled' => true,
            'last_synced_at' => now(),
        ]);

        return PayoutBankAccount::query()->create([
            'store_id' => $store->id,
            'payout_channel_id' => $channel->id,
            'provider_code' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'bank_code' => 'ID_BCA',
            'bank_name' => 'Bank Central Asia',
            'account_holder_name' => $accountHolderName,
            'account_number' => $accountNumber,
            'account_number_last_four' => substr($accountNumber, -4),
            'status' => PayoutBankAccount::STATUS_ACTIVE,
            'is_default' => true,
        ]);
    }

    private function primaryHostname(Store $store): string
    {
        return (string) $store->domains()->where('is_primary', true)->value('hostname');
    }

    private function tenantUrl(string $path, string $hostname = 'tokoku.localhost'): string
    {
        return 'http://'.$hostname.$path;
    }

    private function adminUrl(string $path): string
    {
        return rtrim((string) config('app.url', 'http://localhost'), '/').$path;
    }
}
