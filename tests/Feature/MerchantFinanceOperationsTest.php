<?php

namespace Tests\Feature;

use App\Filament\Pages\FinanceLedger;
use App\Filament\Pages\PayoutDetail;
use App\Filament\Pages\PayoutRequestCreate;
use App\Filament\Pages\PayoutRequests;
use App\Filament\Pages\Wallet;
use App\Filament\Platform\Pages\PayoutRequests as PlatformPayoutRequests;
use App\Filament\Widgets\WalletOverviewStats;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\MerchantWallet;
use App\Models\Order;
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
use App\Models\XenditSplitRule;
use App\Services\CreatePayoutBankAccountService;
use App\Services\CreatePayoutRequestService;
use App\Services\CreateSubAccountService;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\ReleasePendingBalanceService;
use App\Services\StoreThemeService;
use App\Services\TransactionFinanceService;
use App\Services\XenditApiClient;
use App\Services\XenditCreatePayoutService;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class MerchantFinanceOperationsTest extends TestCase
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
                            'value' => '00020101021226670016COM.NOBUBANK.WWW01189360050300000879140214445135744007280303UMI51440014ID.CO.QRIS.WWW0215ID20253648609590303UMI52045411530336054061000005802ID5914Shopindy Test6007Bandung6105401126304ABCD',
                        ]]
                        : [[
                            'type' => 'PRESENT_TO_CUSTOMER',
                            'descriptor' => 'VIRTUAL_ACCOUNT_NUMBER',
                            'value' => '8808123456789001',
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
                $request->method() === 'GET' && str_starts_with($request->url(), 'https://api.xendit.test/payouts_channels') => Http::response([
                    [
                        'channel_code' => 'ID_BCA',
                        'channel_category' => 'BANK',
                        'currency' => 'IDR',
                        'channel_name' => 'Bank Central Asia',
                        'amount_limits' => [
                            'minimum' => 10000,
                            'maximum' => 1999999999999,
                            'minimum_increment' => 1,
                        ],
                    ],
                    [
                        'channel_code' => 'ID_BCA_SYARIAH',
                        'channel_category' => 'BANK',
                        'currency' => 'IDR',
                        'channel_name' => 'BCA Syariah',
                        'amount_limits' => [
                            'minimum' => 10000,
                            'maximum' => 1999999999999,
                            'minimum_increment' => 1,
                        ],
                    ],
                    [
                        'channel_code' => 'ID_OVO',
                        'channel_category' => 'EWALLET',
                        'currency' => 'IDR',
                        'channel_name' => 'OVO',
                        'amount_limits' => [
                            'minimum' => 1000,
                            'maximum' => 10000000,
                            'minimum_increment' => 1,
                        ],
                    ],
                ], 200),
                $request->method() === 'GET' && str_starts_with($request->url(), 'https://api.xendit.test/v2/payouts/') => Http::response([
                    'id' => basename($request->url()),
                    'status' => 'SUCCEEDED',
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

    public function test_wallet_overview_page_renders_with_summary_cards_and_recent_activity(): void
    {
        $store = $this->createPublishedStore();
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $transaction = $this->markOrderPaidViaWebhook($order);

        $response = $this->actingAs($merchant)->get($this->centralUrl('/admin/finance/wallet'));

        $response
            ->assertOk()
            ->assertSee('Dompet')
            ->assertSee('Lihat saldo toko dan pahami kapan dana bisa ditarik.')
            ->assertSee('Dompet')
            ->assertSee('Laporan')
            ->assertSee('Penarikan dana')
            ->assertSee('Saldo')
            ->assertSee('Termasuk dana tertunda dan dana tersedia')
            ->assertSee('Menunggu tersedia')
            ->assertSee('Saldo dapat ditarik')
            ->assertSee('Belum ada saldo yang dapat ditarik')
            ->assertDontSee('Ready for a reviewed payout request')
            ->assertSee('Aktivitas terbaru')
            ->assertSee('Tinjau penarikan dana')
            ->assertSee('Lihat laporan keuangan lengkap')
            ->assertDontSee('Payout status')
            ->assertDontSee('Blocked')
            ->assertDontSee('Finance wallet')
            ->assertDontSee('Balances')
            ->assertDontSee('Balance breakdown')
            ->assertDontSee('Other balance details')
            ->assertDontSee('Key guidance')
            ->assertDontSee('Wallet rules')
            ->assertDontSee('Payouts pending')
            ->assertDontSee('Paid out')
            ->assertDontSee('Net balance')
            ->assertDontSee('Manual review')
            ->assertDontSee('How your balances work')
            ->assertDontSee('Support and next steps');

        $this->assertDatabaseHas('wallet_ledger_entries', [
            'reference_type' => Transaction::class,
            'reference_id' => $transaction->id,
            'type' => 'payment_received_pending',
        ]);
    }

    public function test_wallet_page_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore('wallet-lock-store', 'wallet-lock-store.localhost');
        $otherStore = $this->createPublishedStore('wallet-lock-other-store', 'wallet-lock-other-store.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant);

        $component = Livewire::test(Wallet::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_wallet_stats_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore('wallet-stats-lock-store', 'wallet-stats-lock-store.localhost');
        $otherStore = $this->createPublishedStore('wallet-stats-other-store', 'wallet-stats-other-store.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant);

        $component = Livewire::test(WalletOverviewStats::class, [
            'storeId' => $store->id,
        ]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_finance_ledger_page_renders_rows_and_filters(): void
    {
        $store = $this->createPublishedStore('ledger-store', 'ledger-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $transaction = $this->markOrderPaidViaWebhook($order);
        $this->makeTransactionReleasable($transaction);

        app(ReleasePendingBalanceService::class)->release($transaction->fresh());

        $response = $this->actingAs($merchant)->get($this->centralUrl('/admin/finance/ledger?type=releases&status=completed'));

        $response
            ->assertOk()
            ->assertSee(__('merchant.pages.finance_ledger.title'))
            ->assertSee(__('merchant.pages.finance_ledger.subheading'))
            ->assertSee('Dompet')
            ->assertSee('Laporan')
            ->assertSee('Penarikan dana')
            ->assertSee(__('Search'))
            ->assertSee(__('Filters'))
            ->assertDontSee('Summary and filters')
            ->assertDontSee('Finance ledger table')
            ->assertSee(__('Date/time'))
            ->assertSee(__('Reference'))
            ->assertSee(__('Amount paid'))
            ->assertSee(__('Shopindy fee'))
            ->assertSee(__('Your amount'))
            ->assertSee('Dana tertunda tersedia');
    }

    public function test_finance_ledger_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createPublishedStore('ledger-stale-store', 'ledger-stale-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $defaults = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);

        WalletLedgerEntry::query()->create([
            'store_id' => $store->id,
            'merchant_wallet_id' => $defaults['merchant_wallet']->id,
            'entry_number' => 'LEDGER-STALE-001',
            'type' => 'payment_received_pending',
            'direction' => 'credit',
            'from_bucket' => null,
            'to_bucket' => 'pending',
            'amount' => 50000,
            'reference_type' => null,
            'reference_id' => null,
            'provider_reference_id' => null,
            'notes' => 'Stale membership ledger row.',
            'metadata_json' => [],
        ]);

        $component = Livewire::actingAs($merchant)->test(FinanceLedger::class);
        $method = new \ReflectionMethod(FinanceLedger::class, 'ledgerTableQuery');
        $method->setAccessible(true);

        self::assertSame(1, $method->invoke($component->instance())->count());

        $this->removeStoreMembership($store, $merchant);

        $this->expectException(NotFoundHttpException::class);

        $method->invoke($component->instance())->count();
    }

    public function test_dynamic_commission_truth_flows_into_transaction_and_merchant_finance_surfaces(): void
    {
        $store = $this->createPublishedStore('dynamic-finance-store', 'dynamic-finance-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product, 'QRIS', ['QRIS' => '3.00']);
        $transaction = $this->markOrderPaidViaWebhook($order)->fresh();
        $expectedPlatformFeeAmount = (int) floor(((int) $transaction->gross_amount) * 0.03);
        $expectedMerchantEntitlementAmount = (int) $transaction->gross_amount - $expectedPlatformFeeAmount;
        $expectedPlatformNetAmount = $expectedPlatformFeeAmount - 2500;

        $this->assertSame('3.00', (string) $transaction->commission_percent);
        $this->assertSame($expectedMerchantEntitlementAmount, $transaction->merchantEntitlementAmount());
        $this->assertSame($expectedPlatformFeeAmount, $transaction->platformGrossFeeAmount());
        $this->assertSame(2500, $transaction->processorFeeAmount());
        $this->assertSame($expectedPlatformNetAmount, $transaction->platformNetRevenueAmount());

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/finance/ledger'))
            ->assertOk()
            ->assertSee('3.00%')
            ->assertSee('IDR '.number_format($expectedMerchantEntitlementAmount));

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/orders/'.$order->id))
            ->assertOk()
            ->assertSee('3.00%')
            ->assertDontSee('95% merchant entitlement');
    }

    public function test_wallet_overview_allows_payouts_when_platform_review_and_payment_activation_are_both_ready(): void
    {
        $store = $this->createPublishedStore('wallet-ready-store', 'wallet-ready-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $transaction = $this->markOrderPaidViaWebhook($order);

        $this->makeTransactionReleasable($transaction);
        app(ReleasePendingBalanceService::class)->release($transaction->fresh());

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/finance/wallet'))
            ->assertOk()
            ->assertSee('Saldo dapat ditarik')
            ->assertSee('Tersedia untuk permintaan penarikan dana yang ditinjau')
            ->assertDontSee('Belum ada saldo yang dapat ditarik')
            ->assertDontSee('Payout status')
            ->assertDontSee('Active')
            ->assertDontSee('Payouts blocked');
    }

    public function test_wallet_overview_blocks_payouts_below_shopindy_minimum_amount(): void
    {
        $store = $this->createPublishedStore('wallet-minimum-block-store', 'wallet-minimum-block-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $this->activateProviderForCheckout($store);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 24999,
            'net_balance' => 24999,
        ]);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/finance/wallet'))
            ->assertOk()
            ->assertDontSee('Payout status')
            ->assertDontSee('Blocked')
            ->assertDontSee('Minimum payout amount is IDR 25,000.');
    }

    public function test_payout_request_form_explains_when_available_balance_is_below_minimum(): void
    {
        $store = $this->createPublishedStore('payout-low-balance-store', 'payout-low-balance-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);
        $this->createPayoutBankAccount($store);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 0,
            'net_balance' => 0,
        ]);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/finance/payouts/request'))
            ->assertOk()
            ->assertSee('Nominal yang diizinkan: IDR 25,000 - IDR 500,000,000')
            ->assertDontSee('Nominal yang diizinkan: IDR 25,000 - IDR 0')
            ->assertDontSee('No withdrawable balance is available yet. Minimum payout amount is IDR 25,000.');
    }

    public function test_merchant_payout_request_form_validates_and_creates_request_correctly(): void
    {
        $store = $this->createPublishedStore('payout-form-store', 'payout-form-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);
        $payoutBankAccount = $this->createPayoutBankAccount($store);

        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $wallet->update([
            'available_balance' => 125000,
            'net_balance' => 125000,
        ]);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/finance/payouts/request'))
            ->assertOk()
            ->assertSee('Ajukan penarikan dana')
            ->assertDontSee('Payout availability summary')
            ->assertSee('Detail rekening tujuan')
            ->assertSee('Pilih rekening tujuan')
            ->assertSee('Tambahkan Rekening')
            ->assertDontSee('ID_BCA')
            ->assertSee('Bagian nominal')
            ->assertSee('x-mask:dynamic', false)
            ->assertSee('$money($input)', false)
            ->assertSee('Nominal yang diizinkan: IDR 25,000 - IDR 500,000,000')
            ->assertSee('Tinjau & kirim');

        $this->actingAs($merchant)
            ->postJson($this->centralUrl('/admin/payout-requests'), [
                'store_id' => $store->id,
                'amount' => 0,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount', 'payout_bank_account_id'])
            ->assertJsonMissingValidationErrors(['bank_code', 'bank_account_name', 'bank_account_number']);

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/payout-requests'), [
                'store_id' => $store->id,
                'payout_bank_account_id' => $payoutBankAccount->id,
                'amount' => 75000,
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Permintaan penarikan dana dikirim.');

        $this->assertDatabaseHas('payout_requests', [
            'store_id' => $store->id,
            'payout_bank_account_id' => $payoutBankAccount->id,
            'status' => PayoutRequest::STATUS_REQUESTED,
            'amount' => 75000,
            'bank_code' => 'ID_BCA',
            'bank_account_name' => 'Ledger Store',
        ]);

        $this->assertSame('1234567890', PayoutRequest::query()->latest('id')->firstOrFail()->bank_account_number);
    }

    public function test_payout_request_enforces_shopindy_amount_limits(): void
    {
        $store = $this->createPublishedStore('payout-shopindy-limit-store', 'payout-shopindy-limit-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);
        $payoutBankAccount = $this->createPayoutBankAccount($store);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 600000000,
            'net_balance' => 600000000,
        ]);

        try {
            app(CreatePayoutRequestService::class)->create($store, 24999, $payoutBankAccount, $merchant);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
            $this->assertStringContainsString('Minimum penarikan dana adalah IDR 25,000', $exception->errors()['amount'][0]);
        }

        try {
            app(CreatePayoutRequestService::class)->create($store, 500000001, $payoutBankAccount, $merchant);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
            $this->assertStringContainsString('Maksimum penarikan dana adalah IDR 500,000,000', $exception->errors()['amount'][0]);

            return;
        }

        $this->fail('Expected payout requests outside Shopindy amount limits to be rejected.');
    }

    public function test_payout_request_enforces_stricter_xendit_channel_limits(): void
    {
        $store = $this->createPublishedStore('payout-channel-limit-store', 'payout-channel-limit-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);
        $payoutBankAccount = $this->createPayoutBankAccount($store);

        $payoutBankAccount->payoutChannel()->update([
            'minimum_amount' => 30000,
            'maximum_amount' => 100000,
            'minimum_increment' => 5000,
        ]);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 150000,
            'net_balance' => 150000,
        ]);

        try {
            app(CreatePayoutRequestService::class)->create($store, 25000, $payoutBankAccount->fresh(), $merchant);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
            $this->assertStringContainsString('Minimum penarikan dana adalah IDR 30,000', $exception->errors()['amount'][0]);
        }

        try {
            app(CreatePayoutRequestService::class)->create($store, 105000, $payoutBankAccount->fresh(), $merchant);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
            $this->assertStringContainsString('Maksimum penarikan dana adalah IDR 100,000', $exception->errors()['amount'][0]);
        }

        try {
            app(CreatePayoutRequestService::class)->create($store, 32000, $payoutBankAccount->fresh(), $merchant);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('amount', $exception->errors());
            $this->assertStringContainsString('kelipatan IDR 5,000', $exception->errors()['amount'][0]);

            return;
        }

        $this->fail('Expected payout requests outside Xendit channel limits to be rejected.');
    }

    public function test_payout_channel_sync_imports_xendit_idr_bank_channels(): void
    {
        Http::fake([
            '*payouts_channels*' => Http::response([
                [
                    'channel_code' => 'ID_BCA',
                    'channel_category' => 'BANK',
                    'currency' => 'IDR',
                    'channel_name' => 'Bank Central Asia',
                    'amount_limits' => [
                        'minimum' => 10000,
                        'maximum' => 1999999999999,
                        'minimum_increment' => 1,
                    ],
                ],
                [
                    'channel_code' => 'ID_OVO',
                    'channel_category' => 'EWALLET',
                    'currency' => 'IDR',
                    'channel_name' => 'OVO',
                    'amount_limits' => [
                        'minimum' => 1000,
                        'maximum' => 10000000,
                        'minimum_increment' => 1,
                    ],
                ],
            ]),
        ]);

        $this->artisan('payouts:sync-channels')
            ->assertExitCode(0);

        $this->assertDatabaseHas('payout_channels', [
            'provider_code' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'channel_code' => 'ID_BCA',
            'channel_name' => 'Bank Central Asia',
            'channel_category' => 'BANK',
            'currency' => 'IDR',
            'is_enabled' => true,
        ]);

        $this->assertDatabaseMissing('payout_channels', [
            'channel_code' => 'ID_OVO',
        ]);
    }

    public function test_platform_admin_can_sync_payout_bank_channels_from_payout_requests_page(): void
    {
        $platformAdmin = User::factory()->platformAdmin()->create();

        Livewire::actingAs($platformAdmin)
            ->test(PlatformPayoutRequests::class)
            ->callAction('syncPayoutChannels');

        $this->assertDatabaseHas('payout_channels', [
            'provider_code' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'channel_code' => 'ID_BCA',
            'channel_name' => 'Bank Central Asia',
            'channel_category' => 'BANK',
            'currency' => 'IDR',
            'is_enabled' => true,
        ]);
        $this->assertDatabaseHas('payout_channels', [
            'provider_code' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'channel_code' => 'ID_BCA_SYARIAH',
            'channel_name' => 'BCA Syariah',
            'channel_category' => 'BANK',
            'currency' => 'IDR',
            'is_enabled' => true,
        ]);
        $this->assertDatabaseMissing('payout_channels', [
            'channel_code' => 'ID_OVO',
        ]);
    }

    public function test_payout_bank_account_rejects_non_digit_account_numbers(): void
    {
        $store = $this->createPublishedStore('payout-bank-guard-store', 'payout-bank-guard-store.localhost');
        $channel = PayoutChannel::query()->create([
            'provider_code' => EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER,
            'channel_code' => 'ID_BCA',
            'channel_name' => 'Bank Central Asia',
            'channel_category' => 'BANK',
            'currency' => 'IDR',
            'minimum_amount' => 10000,
            'maximum_amount' => 1999999999999,
            'minimum_increment' => 1,
            'is_enabled' => true,
            'last_synced_at' => now(),
        ]);

        try {
            app(CreatePayoutBankAccountService::class)->create(
                $store,
                $channel->id,
                'Ledger Store',
                '1234-5678<script>',
            );
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('account_number', $exception->errors());
            $this->assertDatabaseMissing('payout_bank_accounts', [
                'store_id' => $store->id,
                'account_holder_name' => 'Ledger Store',
            ]);

            return;
        }

        $this->fail('Expected a validation exception for a non-digit payout account number.');
    }

    public function test_payout_request_bank_account_snapshot_is_encrypted_at_rest(): void
    {
        $store = $this->createPublishedStore('payout-encryption-store', 'payout-encryption-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 125000,
            'net_balance' => 125000,
        ]);

        $payout = $this->createPayoutRequest($store, 75000, $merchant);

        $rawAccountNumber = DB::table('payout_requests')
            ->where('id', $payout->id)
            ->value('bank_account_number');

        $this->assertNotSame('1234567890', $rawAccountNumber);
        $this->assertStringNotContainsString(
            '1234567890',
            (string) DB::table('payout_requests')->where('id', $payout->id)->value('request_payload_json'),
        );
        $this->assertSame('1234567890', $payout->fresh()->bank_account_number);
    }

    public function test_full_payout_account_numbers_are_hidden_from_serialized_models(): void
    {
        $store = $this->createPublishedStore('payout-hidden-account-store', 'payout-hidden-account-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 125000,
            'net_balance' => 125000,
        ]);

        $payoutBankAccount = $this->createPayoutBankAccount($store);
        $payout = app(CreatePayoutRequestService::class)->create($store, 75000, $payoutBankAccount, $merchant);

        $this->assertSame('1234567890', $payoutBankAccount->fresh()->account_number);
        $this->assertSame('1234567890', $payout->fresh()->bank_account_number);
        $this->assertArrayNotHasKey('account_number', $payoutBankAccount->fresh()->toArray());
        $this->assertArrayNotHasKey('bank_account_number', $payout->fresh()->toArray());
    }

    public function test_merchant_payout_bank_labels_hide_provider_channel_codes(): void
    {
        $store = $this->createPublishedStore('payout-label-store', 'payout-label-store.localhost');
        $payoutBankAccount = $this->createPayoutBankAccount($store);

        $channel = PayoutChannel::query()->where('channel_code', 'ID_BCA')->firstOrFail();

        $this->assertSame('Bank Central Asia', $channel->merchantDisplayName());
        $this->assertSame('Bank Central Asia', $payoutBankAccount->bankDisplayName());
        $this->assertStringNotContainsString('ID_BCA', $payoutBankAccount->displayLabel());
    }

    public function test_merchant_payout_list_and_detail_pages_render(): void
    {
        $store = $this->createPublishedStore('payout-list-store', 'payout-list-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $wallet->update([
            'available_balance' => 125000,
            'net_balance' => 125000,
        ]);

        $payout = $this->createPayoutRequest($store, 75000, $merchant);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/finance/payouts'))
            ->assertOk()
            ->assertSee('Penarikan dana')
            ->assertSee('Dompet')
            ->assertSee('Laporan')
            ->assertSee(__('Search'))
            ->assertSee(__('Filters'))
            ->assertSee($payout->payout_number);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/finance/payouts/'.$payout->id))
            ->assertOk()
            ->assertSee('Penarikan dana')
            ->assertSee('Tinjau status dan detail permintaan penarikan dana ini.')
            ->assertSee('Catatan dampak saldo')
            ->assertDontSee((string) $payout->subAccountContext());
    }

    public function test_filament_payout_requests_table_renders_current_store_records(): void
    {
        $store = $this->createPublishedStore('payout-table-store', 'payout-table-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 125000,
            'net_balance' => 125000,
        ]);

        $payout = $this->createPayoutRequest($store, 50000, $merchant);

        $this->actingAs($merchant);

        Livewire::test(PayoutRequests::class)
            ->assertCanSeeTableRecords([$payout])
            ->searchTable($payout->payout_number)
            ->assertCanSeeTableRecords([$payout]);
    }

    public function test_payout_requests_page_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createPublishedStore('payout-lock-store', 'payout-lock-store.localhost');
        $otherStore = $this->createPublishedStore('payout-lock-other-store', 'payout-lock-other-store.localhost');
        $merchant = $this->createMerchantAdmin($store);

        $this->actingAs($merchant);

        $component = Livewire::test(PayoutRequests::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_payout_requests_page_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createPublishedStore('payout-stale-store', 'payout-stale-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 125000,
            'net_balance' => 125000,
        ]);

        $payout = $this->createPayoutRequest($store, 50000, $merchant);

        $component = Livewire::actingAs($merchant)->test(PayoutRequests::class)
            ->assertCanSeeTableRecords([$payout]);
        $method = new \ReflectionMethod(PayoutRequests::class, 'payoutsTableQuery');
        $method->setAccessible(true);

        self::assertSame(1, $method->invoke($component->instance())->count());

        $this->removeStoreMembership($store, $merchant);

        $this->expectException(NotFoundHttpException::class);

        $method->invoke($component->instance())->count();
    }

    public function test_filament_payout_request_create_page_submits_with_existing_service_rules(): void
    {
        $store = $this->createPublishedStore('payout-filament-create-store', 'payout-filament-create-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 125000,
            'net_balance' => 125000,
        ]);
        $payoutBankAccount = $this->createPayoutBankAccount($store);

        $this->actingAs($merchant);

        Livewire::test(PayoutRequestCreate::class)
            ->fillForm([
                'payout_bank_account_id' => $payoutBankAccount->id,
                'amount' => '75,000',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/finance/payouts/1');

        $this->assertDatabaseHas('payout_requests', [
            'store_id' => $store->id,
            'payout_bank_account_id' => $payoutBankAccount->id,
            'amount' => 75000,
            'status' => PayoutRequest::STATUS_REQUESTED,
            'bank_code' => 'ID_BCA',
            'bank_account_name' => 'Ledger Store',
        ]);

        $this->assertSame('1234567890', PayoutRequest::query()->latest('id')->firstOrFail()->bank_account_number);
    }

    public function test_payout_request_create_rechecks_current_store_access_before_saving(): void
    {
        $store = $this->createPublishedStore('payout-create-stale-store', 'payout-create-stale-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 125000,
            'net_balance' => 125000,
        ]);
        $payoutBankAccount = $this->createPayoutBankAccount($store);

        $component = Livewire::actingAs($merchant)
            ->test(PayoutRequestCreate::class)
            ->fillForm([
                'payout_bank_account_id' => $payoutBankAccount->id,
                'amount' => '75,000',
            ]);

        $this->removeStoreMembership($store, $merchant);

        $component
            ->call('save')
            ->assertStatus(404);

        $this->assertDatabaseMissing('payout_requests', [
            'store_id' => $store->id,
            'payout_bank_account_id' => $payoutBankAccount->id,
            'amount' => 75000,
        ]);
    }

    public function test_payout_detail_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createPublishedStore('payout-detail-stale-store', 'payout-detail-stale-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        MerchantWallet::query()->where('store_id', $store->id)->firstOrFail()->update([
            'available_balance' => 125000,
            'net_balance' => 125000,
        ]);

        $payout = $this->createPayoutRequest($store, 75000, $merchant);

        $component = Livewire::actingAs($merchant)
            ->test(PayoutDetail::class, [
                'payout' => (string) $payout->id,
            ])
            ->assertSee($payout->payout_number);

        $this->removeStoreMembership($store, $merchant);

        $this->expectException(NotFoundHttpException::class);

        $method = new \ReflectionMethod(PayoutDetail::class, 'getViewData');
        $method->setAccessible(true);
        $method->invoke($component->instance());
    }

    public function test_platform_admin_payout_approval_processes_through_correct_service_path(): void
    {
        $store = $this->createPublishedStore('platform-approve-store', 'platform-approve-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $wallet->update([
            'available_balance' => 120000,
            'net_balance' => 120000,
        ]);

        $payout = $this->createPayoutRequest($store, 75000, $merchant);

        $this->actingAs($platformAdmin)
            ->post($this->centralUrl('/platform/payout-requests/'.$payout->id.'/approve-process'))
            ->assertRedirect()
            ->assertSessionHas('status', 'Payout request approved and sent for processing.');

        $payout->refresh();

        $this->assertSame(PayoutRequest::STATUS_PROCESSING, $payout->status);
        $this->assertNotNull($payout->provider_payout_id);
        $this->assertSame('subacct-'.$store->id, $payout->xendit_for_user_id);
        $this->assertSame('platform_triggered_only', data_get($payout->request_payload_json, 'payout_authority'));
        $this->assertStringNotContainsString('1234567890', json_encode($payout->request_payload_json));

        Http::assertSent(function (HttpRequest $request) use ($store): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/v2/payouts'
                && $request->hasHeader('for-user-id', 'subacct-'.$store->id)
                && ($payload['channel_code'] ?? null) === 'ID_BCA'
                && data_get($payload, 'channel_properties.account_number') === '1234567890'
                && data_get($payload, 'channel_properties.account_holder_name') === 'Ledger Store';
        });
    }

    public function test_xendit_payout_creation_rejects_malformed_provider_response(): void
    {
        $store = $this->createPublishedStore('platform-malformed-payout-store', 'platform-malformed-payout-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $wallet->update([
            'available_balance' => 120000,
            'net_balance' => 120000,
        ]);

        $payout = $this->createPayoutRequest($store, 75000, $merchant);
        $providerAccount = PaymentProviderAccount::query()->where('store_id', $store->id)->firstOrFail();
        $xenditCreatePayoutService = new XenditCreatePayoutService(
            new class extends XenditApiClient
            {
                public function ensureSuccessful(\Illuminate\Http\Client\Response $response, string $context): array
                {
                    return [
                        'status' => 'ACCEPTED',
                    ];
                }

                public function post(
                    string $uri,
                    array $payload,
                    PaymentProviderAccount|string|null $providerAccount = null,
                    array $headers = [],
                ): \Illuminate\Http\Client\Response {
                    return new \Illuminate\Http\Client\Response(
                        new Response(200, [], json_encode(['status' => 'ACCEPTED'])),
                    );
                }
            },
        );

        try {
            $xenditCreatePayoutService->create($payout, $providerAccount);
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('missing provider payout id', $exception->getMessage());

            return;
        }

        $this->fail('Expected malformed provider payout creation response to be rejected.');
    }

    public function test_platform_admin_payout_list_and_detail_pages_render(): void
    {
        $store = $this->createPublishedStore('platform-pages-store', 'platform-pages-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $wallet->update([
            'available_balance' => 120000,
            'net_balance' => 120000,
        ]);

        $payout = $this->createPayoutRequest($store, 75000, $merchant);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/payout-requests'))
            ->assertOk()
            ->assertSee('Payout requests')
            ->assertSee('Review and process merchant payout requests.')
            ->assertSee($payout->payout_number);

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/payout-requests/'.$payout->id))
            ->assertOk()
            ->assertSee('Payout request summary')
            ->assertSee('Destination details')
            ->assertSee('Approve &amp; process', false);
    }

    public function test_successful_payout_execution_updates_payout_state_and_wallet_ledger_correctly(): void
    {
        $store = $this->createPublishedStore('payout-success-store', 'payout-success-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $wallet->update([
            'available_balance' => 120000,
            'net_balance' => 120000,
        ]);

        $payout = $this->createPayoutRequest($store, 75000, $merchant);

        $this->actingAs($platformAdmin)->post($this->centralUrl('/platform/payout-requests/'.$payout->id.'/approve-process'))->assertRedirect();
        $this->actingAs($platformAdmin)->post($this->centralUrl('/platform/payout-requests/'.$payout->id.'/refresh'))->assertRedirect();

        $payout->refresh();
        $wallet->refresh();

        $this->assertSame(PayoutRequest::STATUS_COMPLETED, $payout->status);
        $this->assertSame(45000, (int) $wallet->available_balance);
        $this->assertSame(0, (int) $wallet->on_hold_balance);
        $this->assertSame(75000, (int) $wallet->withdrawn_balance);
        $this->assertSame(45000, (int) $wallet->net_balance);
        $this->assertDatabaseHas('wallet_ledger_entries', [
            'reference_type' => PayoutRequest::class,
            'reference_id' => $payout->id,
            'type' => 'payout_completed_withdrawn',
            'amount' => 75000,
        ]);
    }

    public function test_failed_payout_webhook_restores_available_balance_and_persists_failure_truth(): void
    {
        $store = $this->createPublishedStore('payout-failed-store', 'payout-failed-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $wallet->update([
            'available_balance' => 120000,
            'net_balance' => 120000,
        ]);

        $payout = $this->createPayoutRequest($store, 75000, $merchant);

        $this->actingAs($platformAdmin)->post($this->centralUrl('/platform/payout-requests/'.$payout->id.'/approve-process'))->assertRedirect();

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-payout-failed-'.$payout->id,
            'event_type' => 'payout.updated',
            'status' => 'FAILED',
            'provider_payout_id' => $payout->fresh()->provider_payout_id,
            'xendit_for_user_id' => 'subacct-'.$store->id,
            'amount' => 75000,
            'failure_code' => 'BANK_REJECTED',
            'failure_message' => 'Destination account is temporarily unavailable.',
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $payout->refresh();
        $wallet->refresh();

        $this->assertSame(PayoutRequest::STATUS_FAILED, $payout->status);
        $this->assertSame('BANK_REJECTED', $payout->failure_code);
        $this->assertSame('Destination account is temporarily unavailable.', $payout->failure_reason);
        $this->assertSame(120000, (int) $wallet->available_balance);
        $this->assertSame(0, (int) $wallet->on_hold_balance);
        $this->assertSame(0, (int) $wallet->withdrawn_balance);
        $this->assertDatabaseHas('wallet_ledger_entries', [
            'reference_type' => PayoutRequest::class,
            'reference_id' => $payout->id,
            'type' => 'payout_failed_released',
            'amount' => 75000,
        ]);
    }

    public function test_payout_webhook_resolves_by_reference_id_and_is_idempotent_for_wallet_effects(): void
    {
        $store = $this->createPublishedStore('payout-webhook-store', 'payout-webhook-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $platformAdmin = User::factory()->platformAdmin()->create();
        app(CreateSubAccountService::class)->provisionForStore($store, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $wallet->update([
            'available_balance' => 120000,
            'net_balance' => 120000,
        ]);

        $payout = $this->createPayoutRequest($store, 75000, $merchant);

        $this->actingAs($platformAdmin)->post($this->centralUrl('/platform/payout-requests/'.$payout->id.'/approve-process'))->assertRedirect();

        $payload = [
            'event_type' => 'payout.updated',
            'status' => 'SUCCEEDED',
            'reference_id' => $payout->payout_number,
            'amount' => 75000,
            'xendit_for_user_id' => 'subacct-'.$store->id,
            'completed_at' => now()->toIso8601String(),
        ];

        $this->postJson('/webhooks/payments/xendit', array_merge($payload, [
            'event_key' => 'evt-payout-'.$payout->id,
        ]), [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $this->postJson('/webhooks/payments/xendit', array_merge($payload, [
            'event_key' => 'evt-payout-repeat-'.$payout->id,
        ]), [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $payout->refresh();
        $wallet->refresh();

        $this->assertSame(PayoutRequest::STATUS_COMPLETED, $payout->status);
        $this->assertSame(45000, (int) $wallet->available_balance);
        $this->assertSame(0, (int) $wallet->on_hold_balance);
        $this->assertSame(75000, (int) $wallet->withdrawn_balance);
        $this->assertSame(1, WalletLedgerEntry::query()
            ->where('reference_type', PayoutRequest::class)
            ->where('reference_id', $payout->id)
            ->where('type', 'payout_completed_withdrawn')
            ->count());
    }

    public function test_release_logic_moves_pending_to_available_and_updates_ledger(): void
    {
        $store = $this->createPublishedStore('release-store', 'release-store.localhost');
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $transaction = $this->markOrderPaidViaWebhook($order);
        $this->makeTransactionReleasable($transaction);

        app(ReleasePendingBalanceService::class)->release($transaction->fresh());

        $transaction->refresh();
        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();

        $this->assertSame(Transaction::RELEASE_AVAILABLE, $transaction->release_status);
        $this->assertNotNull($transaction->released_to_available_at);
        $this->assertSame(0, (int) $wallet->pending_balance);
        $this->assertSame($transaction->merchantEntitlementAmount(), (int) $wallet->available_balance);
        $this->assertDatabaseHas('wallet_ledger_entries', [
            'reference_type' => Transaction::class,
            'reference_id' => $transaction->id,
            'type' => 'pending_released_available',
        ]);
    }

    public function test_provider_confirmed_refund_updates_wallet_and_ledger_correctly(): void
    {
        $store = $this->createPublishedStore('refund-store', 'refund-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $transaction = $this->markOrderPaidViaWebhook($order);
        $this->makeTransactionReleasable($transaction);
        app(ReleasePendingBalanceService::class)->release($transaction->fresh());

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/transactions/'.$transaction->id.'/refund-requests'), [
                'amount' => 50000,
                'reason' => 'customer_request',
                'notes' => 'Refund requested from admin.',
            ])
            ->assertRedirect();

        $refund = Refund::query()->latest('id')->firstOrFail();

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-refund-'.$refund->id,
            'event_type' => 'refund.succeeded',
            'provider_refund_id' => $refund->provider_refund_id,
            'amount' => 50000,
            'status' => 'SUCCEEDED',
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $refund->refresh();
        $transaction->refresh();
        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $remainingAvailable = app(TransactionFinanceService::class)->remainingMerchantNetAfterRefunds($transaction);

        $this->assertSame(Refund::STATUS_SUCCEEDED, $refund->status);
        $this->assertSame(Transaction::STATUS_PARTIALLY_REFUNDED, $transaction->status);
        $this->assertSame($transaction->provider_payment_request_id, $refund->xendit_payment_request_id);
        $this->assertSame('subacct-'.$store->id, $refund->xendit_for_user_id);
        $this->assertSame((int) floor($transaction->gross_amount * 0.05), $transaction->platformGrossFeeAmount());

        $this->assertSame($remainingAvailable, (int) $wallet->available_balance);
        $this->assertSame($remainingAvailable, (int) $wallet->net_balance);
        $this->assertDatabaseHas('wallet_ledger_entries', [
            'reference_type' => Refund::class,
            'reference_id' => $refund->id,
            'type' => 'refund_processed_available',
            'amount' => (int) $refund->raw_response_json['wallet_impact_amount'],
        ]);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/finance/ledger?type=refunds&status=completed'))
            ->assertOk()
            ->assertSee('Refund diproses')
            ->assertSee($refund->refund_number);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/finance/wallet'))
            ->assertOk()
            ->assertSee('Refund diproses');
    }

    public function test_provider_failed_refund_keeps_wallet_unchanged_and_persists_failure_truth(): void
    {
        $store = $this->createPublishedStore('refund-failed-store', 'refund-failed-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $transaction = $this->markOrderPaidViaWebhook($order);
        $this->makeTransactionReleasable($transaction);
        app(ReleasePendingBalanceService::class)->release($transaction->fresh());

        $walletBefore = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $availableBefore = (int) $walletBefore->available_balance;
        $netBefore = (int) $walletBefore->net_balance;

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/transactions/'.$transaction->id.'/refund-requests'), [
                'amount' => 50000,
                'reason' => 'customer_request',
                'notes' => 'Refund expected to fail.',
            ])
            ->assertRedirect();

        $refund = Refund::query()->latest('id')->firstOrFail();

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-refund-failed-'.$refund->id,
            'event_type' => 'refund.failed',
            'provider_refund_id' => $refund->provider_refund_id,
            'payment_request_id' => $refund->xendit_payment_request_id,
            'failure_code' => 'INSUFFICIENT_BALANCE',
            'failure_message' => 'Balance top up required before retrying the refund.',
            'status' => 'FAILED',
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $refund->refresh();
        $transaction->refresh();
        $walletAfter = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();

        $this->assertSame(Refund::STATUS_FAILED, $refund->status);
        $this->assertSame('INSUFFICIENT_BALANCE', $refund->failure_code);
        $this->assertSame($availableBefore, (int) $walletAfter->available_balance);
        $this->assertSame($netBefore, (int) $walletAfter->net_balance);
        $this->assertSame(Transaction::STATUS_PAID, $transaction->status);
        $this->assertDatabaseMissing('wallet_ledger_entries', [
            'reference_type' => Refund::class,
            'reference_id' => $refund->id,
        ]);
    }

    public function test_negative_balance_is_supported_after_payout_then_refund(): void
    {
        $store = $this->createPublishedStore('negative-store', 'negative-store.localhost');
        $merchant = $this->createMerchantAdmin($store);
        $platformAdmin = User::factory()->platformAdmin()->create();
        [$product] = $this->createCheckoutProduct($store);
        $order = $this->checkoutOrder($store, $product);
        $transaction = $this->markOrderPaidViaWebhook($order);
        $this->makeTransactionReleasable($transaction);
        app(ReleasePendingBalanceService::class)->release($transaction->fresh());

        $payout = $this->createPayoutRequest($store, (int) $transaction->net_amount, $merchant);
        $this->actingAs($platformAdmin)->post($this->centralUrl('/platform/payout-requests/'.$payout->id.'/approve-process'))->assertRedirect();
        $this->actingAs($platformAdmin)->post($this->centralUrl('/platform/payout-requests/'.$payout->id.'/refresh'))->assertRedirect();

        $this->actingAs($merchant)
            ->post($this->centralUrl('/admin/transactions/'.$transaction->id.'/refund-requests'), [
                'amount' => 50000,
                'reason' => 'customer_request',
                'notes' => 'Refund after payout.',
            ])
            ->assertRedirect();

        $refund = Refund::query()->latest('id')->firstOrFail();

        $this->postJson('/webhooks/payments/xendit', [
            'event_key' => 'evt-negative-refund-'.$refund->id,
            'event_type' => 'refund.succeeded',
            'provider_refund_id' => $refund->provider_refund_id,
            'amount' => 50000,
            'status' => 'SUCCEEDED',
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $wallet = MerchantWallet::query()->where('store_id', $store->id)->firstOrFail();
        $expectedRefundImpact = app(TransactionFinanceService::class)->walletImpactFromRefund($refund->fresh());

        $this->assertSame(-$expectedRefundImpact, (int) $wallet->available_balance);
        $this->assertSame(-$expectedRefundImpact, (int) $wallet->net_balance);
        $this->assertSame((int) $transaction->net_amount, (int) $wallet->withdrawn_balance);
        $this->assertDatabaseHas('wallet_ledger_entries', [
            'reference_type' => Refund::class,
            'reference_id' => $refund->id,
            'type' => 'refund_negative_balance_adjustment',
            'amount' => $expectedRefundImpact,
        ]);
    }

    public function test_tenant_safety_holds_for_finance_surfaces_and_platform_access(): void
    {
        $merchantStore = $this->createPublishedStore('merchant-finance-store', 'merchant-finance-store.localhost');
        $foreignStore = $this->createPublishedStore('foreign-finance-store', 'foreign-finance-store.localhost');
        $merchant = $this->createMerchantAdmin($merchantStore);
        $foreignMerchant = $this->createMerchantAdmin($foreignStore);
        app(CreateSubAccountService::class)->provisionForStore($foreignStore, EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER);

        $foreignWallet = MerchantWallet::query()->where('store_id', $foreignStore->id)->firstOrFail();
        $foreignWallet->update([
            'available_balance' => 90000,
            'net_balance' => 90000,
        ]);

        $foreignPayout = $this->createPayoutRequest($foreignStore, 50000, $foreignMerchant);

        $this->actingAs($merchant)
            ->get($this->centralUrl('/admin/finance/payouts/'.$foreignPayout->id))
            ->assertNotFound();

        $this->actingAs($merchant)
            ->postJson($this->centralUrl('/admin/payout-requests'), [
                'store_id' => $merchantStore->id,
                'amount' => 10000,
                'payout_bank_account_id' => $foreignPayout->payout_bank_account_id,
            ])
            ->assertNotFound();

        $this->actingAs($merchant)
            ->get($this->centralUrl('/platform/payout-requests'))
            ->assertForbidden();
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

    /**
     * @param  array<string, string>|null  $ratesByMethod
     */
    private function checkoutOrder(Store $store, Product $product, string $paymentMethodCode = 'DANA', ?array $ratesByMethod = null): Order
    {
        $this->activateProviderForCheckout($store);
        $this->seedReadySplitRulesForStore($store, $ratesByMethod);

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

    private function makeTransactionReleasable(Transaction $transaction): void
    {
        $transaction->forceFill([
            'expected_release_at' => now()->subMinute(),
            'release_status' => Transaction::RELEASE_PENDING,
        ])->save();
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

    private function primaryHostname(Store $store): string
    {
        return (string) $store->domains()->where('is_primary', true)->value('hostname');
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
            'account_holder_name' => 'Ledger Store',
            'account_number' => '1234567890',
            'account_number_last_four' => '7890',
            'status' => PayoutBankAccount::STATUS_ACTIVE,
            'is_default' => true,
        ]);
    }

    private function createPayoutRequest(Store $store, int $amount, User $merchant): PayoutRequest
    {
        return app(CreatePayoutRequestService::class)->create(
            $store,
            $amount,
            $this->createPayoutBankAccount($store),
            $merchant,
        );
    }

    private function removeStoreMembership(Store $store, User $user): void
    {
        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $user->id)
            ->delete();

        auth()->setUser($user->fresh());
    }

    private function tenantUrl(string $path, string $hostname): string
    {
        return 'http://'.$hostname.$path;
    }

    private function centralUrl(string $path): string
    {
        return 'http://localhost'.$path;
    }
}
