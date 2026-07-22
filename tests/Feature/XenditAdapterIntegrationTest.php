<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\PaymentIntent;
use App\Models\PaymentProviderAccount;
use App\Models\PayoutBankAccount;
use App\Models\PayoutChannel;
use App\Models\PayoutRequest;
use App\Models\Refund;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\Transaction;
use App\Models\User;
use App\Models\WalletLedgerEntry;
use App\Models\WebhookEvent;
use App\Models\XenditSplitRule;
use App\Services\CreatePaymentAttemptService;
use App\Services\CreatePaymentIntentService;
use App\Services\CreateSubAccountService;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\FinalizeSuccessfulPaymentService;
use App\Services\StoreThemeService;
use App\Services\SyncXenditSplitRuleRegistryService;
use App\Services\XenditApiClient;
use App\Services\XenditCreatePaymentRequestService;
use App\Services\XenditCreatePaymentService;
use App\Services\XenditReconcileProviderStateService;
use App\Services\XenditSplitRuleRegistryService;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class XenditAdapterIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');
        config()->set('services.xendit.master_display_name', 'Shopindy Master');
        config()->set('services.xendit.platform_destination_account_id', 'acct_platform_master_123');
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

        Http::fake(function (HttpRequest $request) {
            $payload = json_decode($request->body(), true) ?? [];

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
                    'payment_request_id' => 'pr-direct-'.$payload['metadata']['payment_attempt_id'],
                    'reference_id' => $payload['reference_id'] ?? null,
                    'status' => 'REQUIRES_ACTION',
                    'channel_code' => $payload['channel_code'] ?? null,
                    'capture_method' => $payload['capture_method'] ?? 'AUTOMATIC',
                    'channel_properties' => [
                        'display_name' => data_get($payload, 'channel_properties.display_name'),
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
                str_starts_with($request->url(), 'https://api.xendit.test/v3/payment_requests/') => Http::response([
                    'payment_request_id' => basename($request->url()),
                    'status' => 'SUCCEEDED',
                    'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
                    'payment_id' => 'pay-'.basename($request->url()),
                    'request_amount' => 150000,
                    'processor_fee_amount' => 2500,
                ], 200),
                default => Http::response([], 404),
            };
        });
    }

    public function test_generic_payment_core_defaults_can_keep_a_local_placeholder_provider_account_without_calling_xendit(): void
    {
        $store = $this->createPublishedStore();
        $defaults = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);

        Http::assertNothingSent();

        $this->assertNotNull($defaults['provider_account']);
        $this->assertSame('xendit', $defaults['provider_account']->provider_code);
        $this->assertSame(PaymentProviderAccount::STATUS_PENDING_PROVIDER_ACCOUNT, $defaults['provider_account']->status);
        $this->assertSame(PaymentProviderAccount::ONBOARDING_NOT_STARTED, $defaults['provider_account']->onboarding_status);
        $this->assertFalse($defaults['provider_account']->payments_enabled);
        $this->assertSame(PaymentProviderAccount::ACCOUNT_TYPE_OWNED, $defaults['provider_account']->provider_account_type);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_METHOD_PLATFORM_MANAGED, $defaults['provider_account']->provider_verification_method);
        $this->assertSame(PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED, $defaults['provider_account']->webhook_status);
        $this->assertSame('pending-xendit-store-'.$store->id, $defaults['provider_account']->provider_account_id);
        $this->assertSame($store->name, $defaults['provider_account']->business_name);
        $this->assertSame($store->contact_email, $defaults['provider_account']->business_email);
        $this->assertDatabaseHas('payment_provider_accounts', [
            'store_id' => $store->id,
            'provider_code' => 'xendit',
            'provider_account_id' => 'pending-xendit-store-'.$store->id,
            'status' => PaymentProviderAccount::STATUS_PENDING_PROVIDER_ACCOUNT,
        ]);
    }

    public function test_explicit_xendit_sub_account_provisioning_still_persists_real_provider_identity_for_a_store(): void
    {
        $store = $this->createPublishedStore();

        $providerAccount = app(CreateSubAccountService::class)->provisionForStore($store, 'xendit');

        $this->assertInstanceOf(PaymentProviderAccount::class, $providerAccount);
        $this->assertSame($store->id, $providerAccount->store_id);
        $this->assertSame('xendit', $providerAccount->provider_code);
        $this->assertNotEmpty($providerAccount->provider_account_id);
        $this->assertSame(PaymentProviderAccount::STATUS_ACTIVE, $providerAccount->status);
        $this->assertSame(PaymentProviderAccount::PROVIDER_LIVE, $providerAccount->provider_status);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_VERIFIED, $providerAccount->verification_status);
        $this->assertTrue($providerAccount->payments_enabled);
        $this->assertSame(PaymentProviderAccount::ACCOUNT_TYPE_OWNED, $providerAccount->provider_account_type);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_METHOD_PLATFORM_MANAGED, $providerAccount->provider_verification_method);
        $this->assertSame(PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED, $providerAccount->webhook_status);
        $this->assertSame('subacct-'.$store->id, $providerAccount->provider_account_id);
        $this->assertSame($store->name, $providerAccount->business_name);
        $this->assertSame($store->contact_email, $providerAccount->business_email);

        Http::assertSentCount(1);
        Http::assertSent(function (HttpRequest $request) use ($store): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/v2/accounts'
                && ($payload['type'] ?? null) === 'OWNED'
                && ($payload['email'] ?? null) === $store->contact_email
                && data_get($payload, 'public_profile.business_name') === $store->name;
        });
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && str_starts_with($request->url(), 'https://api.xendit.test/callback_urls/'));

        $this->assertDatabaseHas('payment_provider_accounts', [
            'store_id' => $store->id,
            'provider_code' => 'xendit',
            'provider_account_id' => $providerAccount->provider_account_id,
        ]);
    }

    public function test_placeholder_provider_account_creates_internal_attempt_without_calling_xendit_payment_session(): void
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store);
        $order = $this->createOrder($store, $customer);
        $providerAccount = app(CreateSubAccountService::class)->ensureForStore($store, 'xendit');
        $paymentIntent = app(CreatePaymentIntentService::class)->create($order, $customer);

        $attempt = app(CreatePaymentAttemptService::class)->create(
            $order,
            $paymentIntent,
            $providerAccount,
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => 'QRIS',
            ],
        );

        Http::assertNothingSent();

        $this->assertSame(PaymentAttempt::STATUS_PENDING, $attempt->status);
        $this->assertSame('xendit_pending_setup', $attempt->payment_method_code);
        $this->assertNull($attempt->provider_reference_id);
        $this->assertNull($attempt->provider_payment_request_id);
        $this->assertNull($attempt->provider_checkout_url);
        $this->assertSame('QRIS', $attempt->xendit_channel_code);
        $this->assertSame(PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION, $attempt->customer_instruction_mode);
        $this->assertNull($attempt->customer_instruction_payload_json);
        $this->assertSame('provider_onboarding_deferred', $attempt->request_payload_json['mode'] ?? null);
        $this->assertSame('provider_account_not_onboarded', $attempt->raw_response_json['reason'] ?? null);
    }

    public function test_split_rule_registry_service_can_lookup_a_ready_rule_for_method_and_commission(): void
    {
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');

        XenditSplitRule::query()->create([
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => 'sandbox-master-account',
            'method_code' => 'QRIS',
            'commission_percent' => '4.25',
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            'provider_split_rule_id' => 'splitru_qris_425',
            'sync_status' => XenditSplitRule::STATUS_READY,
        ]);

        $rule = app(XenditSplitRuleRegistryService::class)->readyRule('QRIS', '4.25');

        $this->assertNotNull($rule);
        $this->assertSame('splitru_qris_425', $rule->provider_split_rule_id);
    }

    public function test_split_rule_sync_creates_a_provider_rule_and_marks_the_registry_row_ready(): void
    {
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');
        $response = new \Illuminate\Http\Client\Response(
            new Response(200, [], '{}'),
        );
        $capturedPayload = null;

        $this->mock(XenditApiClient::class, function ($mock) use ($response, &$capturedPayload): void {
            $mock->shouldReceive('post')
                ->once()
                ->withArgs(function (string $uri, array $payload) use (&$capturedPayload): bool {
                    if ($uri !== '/split_rules') {
                        return false;
                    }

                    $capturedPayload = $payload;

                    return true;
                })
                ->andReturn($response);
            $mock->shouldReceive('ensureSuccessful')
                ->once()
                ->with($response, 'split rule creation')
                ->andReturn([
                    'id' => 'splitru_qris_3pct',
                ]);
        });

        $row = app(SyncXenditSplitRuleRegistryService::class)->ensureReady('QRIS', '3.00');

        $this->assertSame(XenditSplitRule::STATUS_READY, $row->sync_status, $row->last_error_message ?? 'no sync error message');
        $this->assertSame('splitru_qris_3pct', $row->provider_split_rule_id);
        $this->assertNotNull($row->last_synced_at);
        $this->assertNull($row->last_error_message);
        $this->assertSame('Shopindy QRIS 3 Percent', $capturedPayload['name'] ?? null);
        $this->assertSame('Shopindy 3 Percent commission for QRIS', $capturedPayload['description'] ?? null);
        $this->assertSame(3.0, $capturedPayload['routes'][0]['percent_amount'] ?? null);
        $this->assertSame('IDR', $capturedPayload['routes'][0]['currency'] ?? null);
        $this->assertSame('acct_platform_master_123', $capturedPayload['routes'][0]['destination_account_id'] ?? null);
        $this->assertSame('shopindy-qris-300-idr', $capturedPayload['routes'][0]['reference_id'] ?? null);

        $this->assertDatabaseHas('xendit_split_rules', [
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => 'sandbox-master-account',
            'method_code' => 'QRIS',
            'commission_percent' => '3.00',
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            'provider_split_rule_id' => 'splitru_qris_3pct',
            'sync_status' => XenditSplitRule::STATUS_READY,
        ]);
    }

    public function test_split_rule_sync_persists_failed_state_and_error_message_when_provider_rejects_the_request(): void
    {
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');
        $response = new \Illuminate\Http\Client\Response(
            new Response(500, [], '{"message":"provider exploded"}'),
        );

        $this->mock(XenditApiClient::class, function ($mock) use ($response): void {
            $mock->shouldReceive('post')
                ->once()
                ->withArgs(function (string $uri, array $payload): bool {
                    return $uri === '/split_rules' && is_array($payload);
                })
                ->andReturn($response);
            $mock->shouldReceive('ensureSuccessful')
                ->once()
                ->with($response, 'split rule creation')
                ->andThrow(new \RuntimeException(
                    'Xendit split rule creation failed with status 500 for https://api.xendit.test/split_rules: {"message":"provider exploded"}',
                ));
        });

        $row = app(SyncXenditSplitRuleRegistryService::class)->ensureReady('QRIS', '3.00');

        $this->assertSame(XenditSplitRule::STATUS_SYNC_FAILED, $row->sync_status);
        $this->assertNull($row->provider_split_rule_id);
        $this->assertNotNull($row->last_error_message);
        $this->assertStringContainsString('split rule creation failed', $row->last_error_message);

        $this->assertDatabaseHas('xendit_split_rules', [
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => 'sandbox-master-account',
            'method_code' => 'QRIS',
            'commission_percent' => '3.00',
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            'sync_status' => XenditSplitRule::STATUS_SYNC_FAILED,
        ]);
    }

    public function test_split_rule_sync_fails_locally_when_platform_destination_account_id_is_not_configured(): void
    {
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');
        config()->set('services.xendit.platform_destination_account_id', null);
        Http::fake();

        $row = app(SyncXenditSplitRuleRegistryService::class)->ensureReady('QRIS', '3.00');

        $this->assertSame(XenditSplitRule::STATUS_SYNC_FAILED, $row->sync_status);
        $this->assertNull($row->provider_split_rule_id);
        $this->assertStringContainsString(
            'XENDIT_PLATFORM_DESTINATION_ACCOUNT_ID',
            $row->last_error_message ?? '',
        );

        Http::assertNothingSent();
    }

    public function test_xendit_payment_attempt_creation_persists_provider_references_url_and_payload_snapshot(): void
    {
        $context = $this->createXenditPaymentCoreContext();

        $attempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => 'DANA',
            ],
        );

        $this->assertSame('xendit', $attempt->provider_code);
        $this->assertNotEmpty($attempt->provider_reference_id);
        $this->assertNotEmpty($attempt->provider_payment_request_id);
        $this->assertSame('ps-'.$attempt->id, $attempt->xendit_session_id);
        $this->assertSame($context['provider_account']->provider_account_id, $attempt->xendit_for_user_id);
        $this->assertSame('5.00', $attempt->commission_percent);
        $this->assertSame('splitru_dana_500', $attempt->xendit_split_rule_id);
        $this->assertSame(
            app(XenditSplitRuleRegistryService::class)->registryKey('DANA', '5.00'),
            $attempt->xendit_split_rule_registry_key,
        );
        $this->assertSame('AUTOMATIC', $attempt->xendit_capture_method);
        $this->assertSame('DANA', $attempt->xendit_channel_code);
        $this->assertNotEmpty($attempt->provider_checkout_url);
        $this->assertSame($context['payment_intent']->amount, (int) $attempt->requested_amount);
        $this->assertSame($context['payment_intent']->currency, $attempt->currency);
        $this->assertArrayHasKey('order_number', $attempt->request_payload_json ?? []);
        $this->assertArrayHasKey('attempt_number', $attempt->request_payload_json ?? []);
        $this->assertSame('session', $attempt->request_payload_json['metadata']['runtime_flow'] ?? null);
        $this->assertDatabaseHas('payment_attempts', [
            'id' => $attempt->id,
            'provider_code' => 'xendit',
            'payment_intent_id' => $context['payment_intent']->id,
        ]);

        Http::assertSent(function (HttpRequest $request) use ($context, $attempt): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/sessions'
                && $request->hasHeader('for-user-id', $context['provider_account']->provider_account_id)
                && $request->hasHeader('with-split-rule', 'splitru_dana_500')
                && ($payload['session_type'] ?? null) === 'PAY'
                && ($payload['mode'] ?? null) === 'PAYMENT_LINK'
                && ($payload['allowed_payment_channels'] ?? null) === ['DANA']
                && is_string(data_get($payload, 'customer.reference_id'))
                && str_ends_with((string) data_get($payload, 'customer.reference_id'), '-'.$attempt->id)
                && is_string(data_get($payload, 'metadata.store_id'))
                && is_string(data_get($payload, 'metadata.order_id'))
                && is_string(data_get($payload, 'metadata.payment_intent_id'))
                && is_string(data_get($payload, 'metadata.payment_attempt_id'));
        });
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.xendit.test/v3/payment_requests');
    }

    public function test_session_runtime_restricts_allowed_channels_to_the_selected_method(): void
    {
        $context = $this->createXenditPaymentCoreContext();

        $attempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => 'DANA',
            ],
        );

        $this->assertSame('DANA', $attempt->xendit_channel_code);
        $this->assertSame('5.00', $attempt->commission_percent);
        $this->assertSame('splitru_dana_500', $attempt->xendit_split_rule_id);
        $this->assertSame(PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT, $attempt->customer_instruction_mode);
        $this->assertNull($attempt->customer_instruction_payload_json);

        Http::assertSent(function (HttpRequest $request): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/sessions'
                && ($payload['allowed_payment_channels'] ?? null) === ['DANA'];
        });
    }

    public function test_bounded_payment_request_flow_persists_payment_request_runtime_truth(): void
    {
        $context = $this->createXenditPaymentCoreContext();

        $attempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
            ],
        );

        $this->assertSame(PaymentAttempt::METHOD_XENDIT_PAYMENT_REQUEST, $attempt->payment_method_code);
        $this->assertSame('pr-direct-'.$attempt->id, $attempt->provider_payment_request_id);
        $this->assertSame('pr-direct-'.$attempt->id, $attempt->provider_reference_id);
        $this->assertNull($attempt->xendit_session_id);
        $this->assertSame('BNI_VIRTUAL_ACCOUNT', $attempt->xendit_channel_code);
        $this->assertSame($context['provider_account']->provider_account_id, $attempt->xendit_for_user_id);
        $this->assertSame('5.00', $attempt->commission_percent);
        $this->assertSame('splitru_bni_virtual_account_500', $attempt->xendit_split_rule_id);
        $this->assertSame(
            app(XenditSplitRuleRegistryService::class)->registryKey('BNI_VIRTUAL_ACCOUNT', '5.00'),
            $attempt->xendit_split_rule_registry_key,
        );
        $this->assertSame('AUTOMATIC', $attempt->xendit_capture_method);
        $this->assertSame('payment_request', $attempt->request_payload_json['metadata']['runtime_flow'] ?? null);

        Http::assertSent(function (HttpRequest $request) use ($context): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/v3/payment_requests'
                && $request->hasHeader('for-user-id', $context['provider_account']->provider_account_id)
                && $request->hasHeader('with-split-rule', 'splitru_bni_virtual_account_500')
                && $request->hasHeader('api-version', '2024-11-11')
                && ($payload['type'] ?? null) === 'REUSABLE_PAYMENT_CODE'
                && ($payload['channel_code'] ?? null) === 'BNI_VIRTUAL_ACCOUNT'
                && data_get($payload, 'channel_properties.display_name') === 'Shopindy Master';
        });
    }

    public function test_qris_payment_request_persists_local_instruction_payload(): void
    {
        $context = $this->createXenditPaymentCoreContext();

        $attempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => 'QRIS',
            ],
        );

        $this->assertSame('QRIS', $attempt->xendit_channel_code);
        $this->assertSame(PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_LOCAL_INSTRUCTION, $attempt->customer_instruction_mode);
        $this->assertSame('qris', data_get($attempt->customer_instruction_payload_json, 'type'));
        $this->assertSame('QR_STRING', data_get($attempt->customer_instruction_payload_json, 'descriptor'));
        $this->assertNull($attempt->provider_checkout_url);

        Http::assertSent(function (HttpRequest $request) use ($context): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/v3/payment_requests'
                && $request->hasHeader('for-user-id', $context['provider_account']->provider_account_id)
                && $request->hasHeader('with-split-rule', 'splitru_qris_500')
                && $request->hasHeader('api-version', '2024-11-11')
                && ($payload['type'] ?? null) === 'PAY'
                && ($payload['channel_code'] ?? null) === 'QRIS'
                && data_get($payload, 'channel_properties.qr_string_type') === 'DYNAMIC'
                && ! array_key_exists('expires_at', $payload['channel_properties'] ?? []);
        });
    }

    public function test_payment_request_uses_provider_safe_customer_email_when_snapshot_is_invalid(): void
    {
        $context = $this->createXenditPaymentCoreContext();
        $context['order']->forceFill([
            'customer_email_snapshot' => 'not-an-email',
        ])->save();

        app(CreatePaymentAttemptService::class)->create(
            $context['order']->fresh(),
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
            ],
        );

        Http::assertSent(function (HttpRequest $request) use ($context): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/v3/payment_requests'
                && data_get($payload, 'customer.email') === sprintf('order-%d-store-%d@shopindy.local', $context['order']->id, $context['store']->id);
        });
    }

    public function test_session_uses_provider_safe_customer_email_when_snapshot_is_invalid(): void
    {
        $context = $this->createXenditPaymentCoreContext();
        $context['order']->forceFill([
            'customer_email_snapshot' => 'still-not-an-email',
        ])->save();

        app(CreatePaymentAttemptService::class)->create(
            $context['order']->fresh(),
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => 'DANA',
            ],
        );

        Http::assertSent(function (HttpRequest $request) use ($context): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/sessions'
                && data_get($payload, 'customer.email') === sprintf('order-%d-store-%d@shopindy.local', $context['order']->id, $context['store']->id);
        });
    }

    public function test_virtual_account_payment_request_falls_back_to_session_when_xendit_returns_server_error(): void
    {
        $context = $this->createXenditPaymentCoreContext();

        $this->mock(XenditCreatePaymentRequestService::class, function ($mock): void {
            $mock->shouldReceive('create')
                ->once()
                ->andThrow(new \RuntimeException(
                    'Xendit payment request creation failed with status 500 for https://api.xendit.test/v3/payment_requests: {"error_code":"SERVER_ERROR","message":"Something unexpected happened"}'
                ));
        });

        $this->mock(XenditCreatePaymentService::class, function ($mock): void {
            $mock->shouldReceive('create')
                ->once()
                ->andReturnUsing(function (Order $order, PaymentIntent $paymentIntent, PaymentAttempt $paymentAttempt, PaymentProviderAccount $providerAccount, ?string $channelCode, array $runtimePricing): array {
                    return [
                        'provider_reference_id' => 'ps-'.$paymentAttempt->id,
                        'provider_payment_request_id' => 'pr-'.$paymentAttempt->id,
                        'xendit_for_user_id' => $providerAccount->provider_account_id,
                        'xendit_split_rule_id' => (string) ($runtimePricing['xendit_split_rule_id'] ?? ''),
                        'xendit_split_rule_registry_key' => (string) ($runtimePricing['xendit_split_rule_registry_key'] ?? ''),
                        'xendit_session_id' => 'ps-'.$paymentAttempt->id,
                        'xendit_latest_payment_id' => null,
                        'xendit_channel_code' => $channelCode,
                        'commission_percent' => (string) ($runtimePricing['commission_percent'] ?? ''),
                        'xendit_capture_method' => 'AUTOMATIC',
                        'customer_instruction_mode' => PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT,
                        'customer_instruction_payload_json' => null,
                        'gross_paid_amount' => null,
                        'provider_checkout_url' => 'https://checkout.xendit.test/sessions/'.$paymentAttempt->id,
                        'payment_method_code' => PaymentAttempt::METHOD_XENDIT_PAYMENT_LINK,
                        'expires_at' => now()->addDay(),
                        'request_payload_json' => [
                            'allowed_payment_channels' => [$channelCode],
                            'metadata' => [
                                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                            ],
                        ],
                        'raw_response_json' => [
                            'id' => 'sess-'.$paymentAttempt->id,
                            'payment_session_id' => 'ps-'.$paymentAttempt->id,
                        ],
                    ];
                });
        });

        $attempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
            ],
        );

        $this->assertSame(PaymentAttempt::METHOD_XENDIT_PAYMENT_LINK, $attempt->payment_method_code);
        $this->assertSame(PaymentAttempt::CUSTOMER_INSTRUCTION_MODE_REDIRECT, $attempt->customer_instruction_mode);
        $this->assertSame('BNI_VIRTUAL_ACCOUNT', $attempt->xendit_channel_code);
        $this->assertSame('ps-'.$attempt->id, $attempt->provider_reference_id);
        $this->assertSame('ps-'.$attempt->id, $attempt->xendit_session_id);
        $this->assertSame('pr-'.$attempt->id, $attempt->provider_payment_request_id);
        $this->assertSame('https://checkout.xendit.test/sessions/'.$attempt->id, $attempt->provider_checkout_url);
        $this->assertNull($attempt->customer_instruction_payload_json);
        $this->assertSame(PaymentAttempt::RUNTIME_FLOW_SESSION, data_get($attempt->request_payload_json, 'metadata.runtime_flow'));
        $this->assertSame(['BNI_VIRTUAL_ACCOUNT'], data_get($attempt->request_payload_json, 'allowed_payment_channels'));
    }

    public function test_payment_request_runtime_rejects_unrenderable_present_to_customer_payload_without_redirect_url(): void
    {
        $context = $this->createXenditPaymentCoreContext();
        $response = new \Illuminate\Http\Client\Response(
            new Response(200, [], '{}'),
        );
        $payload = [
            'payment_request_id' => 'pr-unsupported-'.$context['payment_intent']->id,
            'reference_id' => 'payment-attempt-pending',
            'status' => 'REQUIRES_ACTION',
            'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
            'capture_method' => 'AUTOMATIC',
            'channel_properties' => [
                'expires_at' => now()->addDay()->toIso8601String(),
            ],
            'actions' => [[
                'type' => 'PRESENT_TO_CUSTOMER',
                'descriptor' => 'UNSUPPORTED_DESCRIPTOR',
                'value' => 'opaque-value',
            ]],
        ];

        $this->mock(XenditApiClient::class, function ($mock) use ($response, $payload): void {
            $mock->shouldReceive('post')
                ->once()
                ->andReturn($response);
            $mock->shouldReceive('ensureSuccessful')
                ->once()
                ->with($response, 'payment request creation')
                ->andReturn($payload);
        });

        $caught = null;

        try {
            app(CreatePaymentAttemptService::class)->create(
                $context['order'],
                $context['payment_intent'],
                $context['provider_account'],
                null,
                [
                    'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                    'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
                ],
            );
        } catch (\RuntimeException $exception) {
            $caught = $exception;
        }

        $this->assertInstanceOf(\RuntimeException::class, $caught);
        $this->assertSame(
            'Xendit payment request response did not include a supported local instruction payload or redirect URL.',
            $caught->getMessage(),
        );
        $this->assertDatabaseCount('payment_attempts', 0);
    }

    public function test_payment_webhook_prefers_provider_primary_object_id_over_lower_priority_identifiers(): void
    {
        $first = $this->createXenditPaymentCoreContext();
        $secondOrder = $this->createOrder($first['store'], $first['customer']);
        $secondIntent = app(CreatePaymentIntentService::class)->create($secondOrder, $first['customer']);

        $firstAttempt = app(CreatePaymentAttemptService::class)->create(
            $first['order'],
            $first['payment_intent'],
            $first['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
            ],
        );
        $secondAttempt = app(CreatePaymentAttemptService::class)->create(
            $secondOrder,
            $secondIntent,
            $first['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
            ],
        );

        $firstAttempt->forceFill([
            'xendit_latest_payment_id' => 'pay-provider-priority',
        ])->save();

        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-provider-priority',
            'event_type' => 'payment.paid',
            'payment_id' => 'pay-provider-priority',
            'provider_payment_request_id' => $secondAttempt->provider_payment_request_id,
            'requested_amount' => (int) $firstAttempt->requested_amount,
            'business_id' => $firstAttempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->assertDatabaseHas('transactions', [
            'payment_attempt_id' => $firstAttempt->id,
        ]);
        $this->assertDatabaseMissing('transactions', [
            'payment_attempt_id' => $secondAttempt->id,
        ]);
    }

    public function test_payment_webhook_prefers_internal_metadata_before_payment_request_fallback(): void
    {
        $first = $this->createXenditPaymentCoreContext();
        $secondOrder = $this->createOrder($first['store'], $first['customer']);
        $secondIntent = app(CreatePaymentIntentService::class)->create($secondOrder, $first['customer']);

        $firstAttempt = app(CreatePaymentAttemptService::class)->create(
            $first['order'],
            $first['payment_intent'],
            $first['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
            ],
        );
        $secondAttempt = app(CreatePaymentAttemptService::class)->create(
            $secondOrder,
            $secondIntent,
            $first['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
            ],
        );

        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');

        $this->postJson('/webhooks/payments/xendit', [
            'event' => 'payment.capture',
            'created' => now()->toIso8601String(),
            'data' => [
                'status' => 'SUCCEEDED',
                'metadata' => [
                    'payment_attempt_id' => $firstAttempt->id,
                ],
                'payment_request_id' => $secondAttempt->provider_payment_request_id,
                'request_amount' => (int) $firstAttempt->requested_amount,
                'business_id' => $firstAttempt->paymentProviderAccount?->provider_account_id,
            ],
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->assertDatabaseHas('transactions', [
            'payment_attempt_id' => $firstAttempt->id,
        ]);
        $this->assertDatabaseMissing('transactions', [
            'payment_attempt_id' => $secondAttempt->id,
        ]);
    }

    public function test_payment_webhook_can_fall_back_to_session_id_when_payment_request_id_is_absent(): void
    {
        $context = $this->createXenditPaymentCoreContext();
        $attempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => 'DANA',
            ],
        );

        $attempt->forceFill([
            'provider_payment_request_id' => null,
        ])->save();

        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-session-fallback-'.$attempt->id,
            'event_type' => 'payment.paid',
            'session_id' => $attempt->xendit_session_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->assertDatabaseHas('transactions', [
            'payment_attempt_id' => $attempt->id,
        ]);
    }

    public function test_payment_request_runtime_can_reconcile_through_payment_request_status_lookup(): void
    {
        $context = $this->createXenditPaymentCoreContext();

        $attempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_PAYMENT_REQUEST,
                'channel_code' => 'BNI_VIRTUAL_ACCOUNT',
            ],
        );

        app(XenditReconcileProviderStateService::class)->reconcile([
            'payment_attempt' => $attempt,
        ]);

        $attempt->refresh();
        $transaction = Transaction::query()->where('payment_attempt_id', $attempt->id)->first();

        $this->assertNotNull($transaction);
        $this->assertSame(PaymentAttempt::STATUS_PAID, $attempt->status);
        $this->assertSame('pr-direct-'.$attempt->id, $attempt->provider_payment_request_id);
        $this->assertSame('pay-pr-direct-'.$attempt->id, $attempt->xendit_latest_payment_id);
        $this->assertSame('BNI_VIRTUAL_ACCOUNT', $attempt->xendit_channel_code);
        $this->assertSame(150000, (int) $attempt->gross_paid_amount);
        $this->assertSame(142500, $transaction->merchantEntitlementAmount());
        $this->assertSame(7500, $transaction->platformGrossFeeAmount());
        $this->assertSame(2500, $transaction->processorFeeAmount());
        $this->assertSame(5000, $transaction->platformNetRevenueAmount());

        Http::assertSent(fn (HttpRequest $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://api.xendit.test/v3/payment_requests/pr-direct-'.$attempt->id
            && $request->hasHeader('for-user-id', $context['provider_account']->provider_account_id)
            && $request->hasHeader('api-version', '2024-11-11'));
    }

    public function test_webhook_token_verification_rejects_invalid_xendit_callback_token(): void
    {
        $context = $this->createXenditPaymentCoreContext();
        $attempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => 'DANA',
            ],
        );

        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-invalid-'.$attempt->id,
            'event_type' => 'payment.paid',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'requested_amount' => (int) $attempt->requested_amount,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'invalid-token',
        ])
            ->assertForbidden()
            ->assertExactJson([
                'message' => 'Forbidden',
            ]);
    }

    public function test_payment_webhook_route_rejects_unknown_providers_before_inboxing(): void
    {
        $this->postJson('/webhooks/payments/stripe', [
            'event_key' => 'evt-unknown-provider',
            'event_type' => 'payment.paid',
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertNotFound();

        $this->assertSame(0, WebhookEvent::query()->count());
    }

    public function test_payment_webhook_route_is_rate_limited(): void
    {
        $route = Route::getRoutes()->getByName('payments.webhooks.store');

        $this->assertNotNull($route);
        $this->assertContains('throttle:60,1', $route->gatherMiddleware());
    }

    public function test_valid_xendit_webhook_inboxes_and_finalizes_only_once(): void
    {
        $context = $this->createXenditPaymentCoreContext();
        $attempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => 'DANA',
            ],
        );

        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');

        $payload = [
            'event_key' => 'evt-paid-'.$attempt->id,
            'event_type' => 'payment.paid',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'provider_reference_id' => $attempt->provider_reference_id,
            'payment_id' => 'pay-'.$attempt->id,
            'requested_amount' => (int) $attempt->requested_amount,
            'processor_fee_amount' => 2500,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ];

        $firstResponse = $this->postJson('/webhooks/payments/xendit', $payload, [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $context['order']->refresh();

        $transaction = Transaction::query()->where('payment_attempt_id', $attempt->id)->first();

        $this->assertNotNull($transaction);
        $this->assertSame(Order::PAYMENT_STATUS_PAID, $context['order']->payment_status);
        $this->assertSame(Transaction::STATUS_PAID, $transaction->status);
        $this->assertSame($context['payment_intent']->amount, (int) $transaction->gross_amount);
        $this->assertSame(2500, $transaction->processorFeeAmount());
        $this->assertSame($context['payment_intent']->amount - (int) floor($context['payment_intent']->amount * 0.05), $transaction->merchantEntitlementAmount());
        $this->assertSame('ps-'.$attempt->id, $attempt->fresh()->xendit_session_id);
        $this->assertSame('pay-'.$attempt->id, $attempt->fresh()->xendit_latest_payment_id);
        $this->assertSame($attempt->provider_reference_id, $transaction->provider_reference_id);

        $secondResponse = $this->postJson('/webhooks/payments/xendit', $payload, [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->assertSame($firstResponse->json('webhook_event_id'), $secondResponse->json('webhook_event_id'));
        $this->assertSame(1, WebhookEvent::query()->count());
        $this->assertSame(1, Transaction::query()->count());
        $this->assertSame(1, WalletLedgerEntry::query()->count());
    }

    public function test_duplicate_xendit_webhook_processing_is_idempotent_safe(): void
    {
        $context = $this->createXenditPaymentCoreContext();
        $attempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => 'DANA',
            ],
        );

        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');

        $payload = [
            'event_key' => 'evt-idempotent-'.$attempt->id,
            'event_type' => 'payment.paid',
            'provider_payment_request_id' => $attempt->provider_payment_request_id,
            'payment_id' => 'pay-'.$attempt->id,
            'requested_amount' => (int) $attempt->requested_amount,
            'business_id' => $attempt->paymentProviderAccount?->provider_account_id,
        ];

        $firstResponse = $this->postJson('/webhooks/payments/xendit', $payload, [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $secondResponse = $this->postJson('/webhooks/payments/xendit', $payload, [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->assertSame($firstResponse->json('webhook_event_id'), $secondResponse->json('webhook_event_id'));
        $this->assertSame(1, WebhookEvent::query()->count());
        $this->assertSame(1, Transaction::query()->count());
        $this->assertSame(1, WalletLedgerEntry::query()->count());
    }

    public function test_expired_xendit_attempt_preserves_latest_visible_attempt_rule(): void
    {
        $context = $this->createXenditPaymentCoreContext();
        $firstAttempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => 'DANA',
            ],
        );

        $secondAttempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => 'DANA',
            ],
        );

        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-expired-'.$firstAttempt->id,
            'event_type' => 'payment.expired',
            'provider_payment_request_id' => $firstAttempt->provider_payment_request_id,
            'requested_amount' => (int) $firstAttempt->requested_amount,
            'business_id' => $firstAttempt->paymentProviderAccount?->provider_account_id,
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $context['order']->refresh();
        $context['order']->load('paymentIntent.paymentAttempts');

        $this->assertSame($secondAttempt->id, $context['order']->latestVisiblePaymentAttempt()?->id);
        $this->assertSame(PaymentAttempt::STATUS_SUPERSEDED, $firstAttempt->refresh()->status);
        $this->assertSame(PaymentAttempt::STATUS_PENDING, $secondAttempt->refresh()->status);
        $this->assertSame(Order::PAYMENT_STATUS_PENDING, $context['order']->payment_status);
    }

    public function test_refund_adapter_foundation_persists_provider_refund_state_snapshots(): void
    {
        $context = $this->createPaidXenditTransactionContext();
        $merchant = $this->createMerchantAdmin($context['store']);

        $response = $this->actingAs($merchant)
            ->postJson('/admin/transactions/'.$context['transaction']->id.'/refund-requests', [
                'amount' => 50000,
                'reason' => 'customer_request',
                'notes' => 'Requested from merchant admin.',
            ]);

        $response->assertCreated();

        $refund = Refund::query()->latest('id')->first();

        $this->assertNotNull($refund);
        $this->assertSame($context['store']->id, $refund->store_id);
        $this->assertSame('xendit', $refund->provider_code);
        $this->assertSame($context['transaction']->payment_attempt_id, $refund->payment_attempt_id);
        $this->assertSame(50000, (int) $refund->requested_amount);
        $this->assertSame($context['transaction']->provider_payment_request_id, $refund->xendit_payment_request_id);
        $this->assertSame($context['provider_account']->provider_account_id, $refund->xendit_for_user_id);
        $this->assertSame(Refund::STATUS_PROCESSING, $refund->status);
        $this->assertNotNull($refund->request_payload_json);
        $this->assertDatabaseHas('refunds', [
            'id' => $refund->id,
            'provider_code' => 'xendit',
        ]);

        Http::assertSent(function (HttpRequest $request) use ($context): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/refunds'
                && $request->hasHeader('for-user-id', $context['provider_account']->provider_account_id)
                && ($payload['payment_request_id'] ?? null) === $context['transaction']->provider_payment_request_id;
        });
    }

    public function test_payout_request_creation_still_requires_an_active_provider_account_before_m6c_execution(): void
    {
        $store = $this->createPublishedStore('payout-store', 'payout-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $wallet = $this->ensurePaymentCoreDefaults($store)['merchant_wallet'];

        $wallet->update([
            'available_balance' => 120000,
            'net_balance' => 120000,
        ]);
        $payoutBankAccount = $this->createPayoutBankAccount($store);

        $response = $this->actingAs($merchant)
            ->postJson('/admin/payout-requests', [
                'store_id' => $store->id,
                'amount' => 75000,
                'payout_bank_account_id' => $payoutBankAccount->id,
            ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount'])
            ->assertJsonMissingValidationErrors(['payout_bank_account_id']);

        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        $response = $this->actingAs($merchant)
            ->postJson('/admin/payout-requests', [
                'store_id' => $store->id,
                'amount' => 75000,
                'payout_bank_account_id' => $payoutBankAccount->id,
            ]);

        $response->assertCreated();

        $payoutRequest = PayoutRequest::query()->latest('id')->first();

        $this->assertNotNull($payoutRequest);
        $this->assertSame($store->id, $payoutRequest->store_id);
        $this->assertSame('xendit', $payoutRequest->provider_code);
        $this->assertSame(75000, (int) $payoutRequest->amount);
        $this->assertSame('subacct-'.$store->id, $payoutRequest->xendit_for_user_id);
        $this->assertNotNull($payoutRequest->request_payload_json);
        $this->assertDatabaseHas('payout_requests', [
            'id' => $payoutRequest->id,
            'provider_code' => 'xendit',
            'xendit_for_user_id' => 'subacct-'.$store->id,
        ]);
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

        return $store;
    }

    private function createMerchantAdmin(Store $store): User
    {
        $user = User::factory()->create([
            'email' => $store->handle.'-merchant@example.test',
            'password' => Hash::make('merchant-pass'),
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        return $user;
    }

    /**
     * @return array{store: Store, customer: Customer, order: Order, payment_intent: PaymentIntent, provider_account: PaymentProviderAccount}
     */
    private function createXenditPaymentCoreContext(): array
    {
        $store = $this->createPublishedStore();
        $customer = $this->createCustomer($store);
        $order = $this->createOrder($store, $customer);

        $providerAccount = app(CreateSubAccountService::class)->provisionForStore($store, 'xendit');
        $this->seedReadySplitRulesForStore($store);
        $paymentIntent = app(CreatePaymentIntentService::class)->create($order, $customer);

        return [
            'store' => $store,
            'customer' => $customer,
            'order' => $order,
            'payment_intent' => $paymentIntent,
            'provider_account' => $providerAccount,
        ];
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
            XenditSplitRule::query()->updateOrCreate([
                'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
                'environment_key' => 'sandbox-master-account',
                'method_code' => (string) $methodCode,
                'commission_percent' => $normalizedPercent,
                'currency' => 'IDR',
                'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            ], [
                'provider_split_rule_id' => 'splitru_'.strtolower((string) $methodCode).'_'.str_replace('.', '', $normalizedPercent),
                'sync_status' => XenditSplitRule::STATUS_READY,
                'last_synced_at' => now(),
                'last_error_message' => null,
            ]);
        }

        $subscription = app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);

        foreach ($ratesByMethod as $methodCode => $commissionPercent) {
            $subscription->subscriptionPlan->paymentMethodRates()->updateOrCreate([
                'method_code' => (string) $methodCode,
            ], [
                'commission_percent' => number_format((float) $commissionPercent, 2, '.', ''),
            ]);
        }
    }

    /**
     * @return array{store: Store, customer: Customer, order: Order, payment_intent: PaymentIntent, payment_attempt: PaymentAttempt, provider_account: PaymentProviderAccount, transaction: Transaction}
     */
    private function createPaidXenditTransactionContext(): array
    {
        $context = $this->createXenditPaymentCoreContext();
        $paymentAttempt = app(CreatePaymentAttemptService::class)->create(
            $context['order'],
            $context['payment_intent'],
            $context['provider_account'],
            null,
            [
                'runtime_flow' => PaymentAttempt::RUNTIME_FLOW_SESSION,
                'channel_code' => 'DANA',
            ],
        );

        $transaction = app(FinalizeSuccessfulPaymentService::class)->finalize($paymentAttempt, [
            'provider_reference_id' => $paymentAttempt->provider_reference_id,
            'provider_payment_request_id' => $paymentAttempt->provider_payment_request_id,
            'status' => 'paid',
        ]);

        $this->assertNotNull($transaction);

        return $context + [
            'payment_attempt' => $paymentAttempt,
            'transaction' => $transaction,
        ];
    }

    private function ensurePaymentCoreDefaults(Store $store): array
    {
        return app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store);
    }

    private function createCustomer(Store $store): Customer
    {
        return Customer::query()->create([
            'store_id' => $store->id,
            'name' => 'Shopper Example',
            'email' => 'shopper-'.$store->id.'@example.test',
            'email_verified_at' => now(),
            'phone_raw' => '081234567890',
            'phone_normalized' => '6281234567890',
            'password' => Hash::make('secret1234'),
            'remember_token' => Str::random(10),
            'whatsapp_opt_in' => true,
            'email_opt_in' => true,
        ]);
    }

    private function createOrder(Store $store, Customer $customer): Order
    {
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
            'utm_source' => null,
            'utm_medium' => null,
            'utm_campaign' => null,
            'referrer' => null,
        ]);
    }

    private function createPayoutBankAccount(Store $store): PayoutBankAccount
    {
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
            'account_holder_name' => 'Tokoku Store',
            'account_number' => '1234567890',
            'account_number_last_four' => '7890',
            'status' => PayoutBankAccount::STATUS_ACTIVE,
            'is_default' => true,
        ]);
    }
}
