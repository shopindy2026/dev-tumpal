<?php

namespace Tests\Feature;

use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\PaymentProviderAccount;
use App\Models\PaymentProviderAccountRequirement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Models\XenditSplitRule;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StorePaymentReadinessService;
use App\Services\StoreThemeService;
use App\Services\SubscriptionPlanPaymentMethodRateService;
use App\Services\XenditSplitRuleRegistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class OwnedSubAccountVerificationReadinessTest extends TestCase
{
    use InteractsWithShippingCheckout;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        $this->configureRajaOngkir();

        Http::fake(fn (HttpRequest $request) => $this->fakeRajaOngkirResponse($request) ?? Http::response([], 404));
    }

    public function test_checkout_is_blocked_before_order_creation_when_payments_are_not_enabled(): void
    {
        $store = $this->createPublishedStore();
        [$product, $variant] = $this->createCheckoutProduct($store);
        $checkoutUrl = $this->tenantUrl('/checkout', $this->primaryHostname($store));

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->from($checkoutUrl)
            ->post($checkoutUrl, [
                'email' => 'shopper@example.com',
                'name' => 'Shopper Example',
                'phone' => '081234567890',
                'address_line1' => 'Jl. Merdeka No. 10',
                'address_line2' => 'Unit A',
                ...$this->checkoutShippingFields(),
            ])
            ->assertRedirect($checkoutUrl)
            ->assertSessionHasErrors('checkout');

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, (int) $variant->fresh()->reserved_quantity);
    }

    public function test_non_production_fallback_keeps_onboarding_submission_truthful_when_provider_provisioning_is_unavailable(): void
    {
        Http::fake(fn (HttpRequest $request) => $this->fakeRajaOngkirResponse($request) ?? Http::response([], 404));

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->submitFullOnboarding($merchant)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        Http::assertSentCount(1);
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && str_starts_with($request->url(), 'https://api.xendit.test/callback_urls/'));

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $this->assertSame(PaymentProviderAccount::ONBOARDING_SUBMITTED, $providerAccount->onboarding_status);
        $this->assertSame(PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION, $providerAccount->provider_status);
        $this->assertTrue($providerAccount->hasRealProviderIdentity());
        $this->assertFalse($providerAccount->payments_enabled);
        $this->assertSame(PaymentProviderAccount::ACCOUNT_TYPE_OWNED, $providerAccount->provider_account_type);
        $this->assertTrue((bool) data_get($providerAccount->metadata_json, 'simulation.active', false));
        $this->assertSame('non_production_fallback', data_get($providerAccount->metadata_json, 'simulation.mode'));

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/status')
            ->assertOk()
            ->assertSee('Non-production fallback mode is active', false);
    }

    public function test_payment_onboarding_submission_persists_structured_profile_and_stays_intermediate(): void
    {
        Http::fake([
            'https://api.xendit.test/v2/accounts' => Http::response([
                'id' => 'subacct-1',
                'status' => 'PENDING_REVIEW',
            ], 200),
            '*' => Http::response([], 404),
        ]);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->submitFullOnboarding($merchant)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        Http::assertSentCount(1);
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && str_starts_with($request->url(), 'https://api.xendit.test/callback_urls/'));

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $this->assertSame(PaymentProviderAccount::ONBOARDING_SUBMITTED, $providerAccount->onboarding_status);
        $this->assertSame(PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION, $providerAccount->provider_status);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_PENDING_REVIEW, $providerAccount->verification_status);
        $this->assertFalse($providerAccount->payments_enabled);
        $this->assertSame(PaymentProviderAccount::ACCOUNT_TYPE_OWNED, $providerAccount->provider_account_type);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_METHOD_PLATFORM_MANAGED, $providerAccount->provider_verification_method);
        $this->assertSame(PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED, $providerAccount->webhook_status);
        $this->assertSame('Tokoku Commerce', $providerAccount->business_name);
        $this->assertSame('payments@tokoku.test', $providerAccount->business_email);

        $this->assertDatabaseHas('payment_provider_account_requirements', [
            'payment_provider_account_id' => $providerAccount->id,
            'requirement_code' => 'platform_webhook_readiness',
            'status' => PaymentProviderAccountRequirement::STATUS_SATISFIED,
        ]);

        $this->assertDatabaseHas('merchant_payment_onboarding_profiles', [
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
            'status' => PaymentProviderAccount::ONBOARDING_SUBMITTED,
        ]);

        $this->assertSame(
            '3174123412341234',
            MerchantPaymentOnboardingProfile::query()
                ->where('store_id', $store->id)
                ->where('payment_provider_account_id', $providerAccount->id)
                ->firstOrFail()
                ->ktp_number,
        );

        $this->assertDatabaseHas('merchant_payment_onboarding_documents', [
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'document_type' => 'ktp_photo',
            'provider_submission_status' => 'not_submitted',
        ]);

        $this->assertDatabaseHas('merchant_payment_platform_reviews', [
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('payment_provider_account_status_logs', [
            'payment_provider_account_id' => $providerAccount->id,
            'to_onboarding_status' => PaymentProviderAccount::ONBOARDING_SUBMITTED,
        ]);
    }

    public function test_refresh_status_updates_provider_lifecycle_truth_and_status_logs(): void
    {
        Http::fake([
            'https://api.xendit.test/v2/accounts' => Http::response([
                'id' => 'subacct-1',
                'status' => 'PENDING_REVIEW',
            ], 200),
            'https://api.xendit.test/v2/accounts/*' => Http::response([
                'id' => 'subacct-1',
                'status' => 'ACTIVE',
                'account_info' => [
                    'payments_enabled' => true,
                    'payouts_enabled' => true,
                ],
            ], 200),
            '*' => Http::response([], 404),
        ]);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->submitFullOnboarding($merchant)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $providerAccount->forceFill([
            'metadata_json' => array_merge($providerAccount->metadata_json ?? [], [
                'simulation' => array_merge(
                    data_get($providerAccount->metadata_json, 'simulation', []),
                    [
                        'status_payload' => [
                            'id' => $providerAccount->provider_account_id,
                            'status' => 'ACTIVE',
                            'account_info' => [
                                'payments_enabled' => true,
                                'payouts_enabled' => true,
                            ],
                        ],
                    ],
                ),
            ]),
        ])->save();

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/status/refresh')
            ->assertRedirect();

        $providerAccount->refresh();

        $this->assertSame(PaymentProviderAccount::STATUS_ACTIVE, $providerAccount->status);
        $this->assertSame(PaymentProviderAccount::ONBOARDING_COMPLETED, $providerAccount->onboarding_status);
        $this->assertSame(PaymentProviderAccount::PROVIDER_LIVE, $providerAccount->provider_status);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_VERIFIED, $providerAccount->verification_status);
        $this->assertTrue($providerAccount->payments_enabled);
        $this->assertNotNull($providerAccount->last_provider_sync_at);

        $this->assertDatabaseHas('payment_provider_account_status_logs', [
            'payment_provider_account_id' => $providerAccount->id,
            'source' => 'provider_status_refresh',
            'to_payments_enabled' => true,
        ]);
    }

    public function test_refresh_status_treats_live_provider_status_as_payments_enabled_when_xendit_omits_boolean(): void
    {
        Http::fake([
            'https://api.xendit.test/v2/accounts' => Http::response([
                'id' => 'subacct-1',
                'status' => 'PENDING_REVIEW',
            ], 200),
            'https://api.xendit.test/v2/accounts/*' => Http::response([
                'id' => 'subacct-1',
                'status' => 'LIVE',
            ], 200),
            '*' => Http::response([], 404),
        ]);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->submitFullOnboarding($merchant)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $providerAccount->forceFill([
            'metadata_json' => array_merge($providerAccount->metadata_json ?? [], [
                'simulation' => array_merge(
                    data_get($providerAccount->metadata_json, 'simulation', []),
                    [
                        'status_payload' => [
                            'id' => $providerAccount->provider_account_id,
                            'status' => 'LIVE',
                        ],
                    ],
                ),
            ]),
        ])->save();

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/status/refresh')
            ->assertRedirect();

        $providerAccount->refresh();

        $this->assertSame(PaymentProviderAccount::PROVIDER_LIVE, $providerAccount->provider_status);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_VERIFIED, $providerAccount->verification_status);
        $this->assertTrue($providerAccount->payments_enabled);
        $this->assertTrue($providerAccount->isPaymentsEnabled());
    }

    public function test_account_activation_webhook_updates_payments_enabled_truth(): void
    {
        Http::fake([
            'https://api.xendit.test/v2/accounts' => Http::response([
                'id' => 'subacct-1',
                'status' => 'PENDING_REVIEW',
            ], 200),
            '*' => Http::response([], 404),
        ]);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->submitFullOnboarding($merchant)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $this->postJson('/webhooks/payments/xendit', [
            'event' => 'account.activated',
            'created' => now()->toIso8601String(),
            'data' => [
                'user_id' => $providerAccount->provider_account_id,
                'updated' => now()->toIso8601String(),
                'account_info' => [
                    'payments_enabled' => true,
                    'payouts_enabled' => true,
                ],
            ],
        ], [
            'x-callback-token' => 'xendit-webhook-token',
        ])->assertAccepted();

        $providerAccount->refresh();

        $this->assertSame(PaymentProviderAccount::STATUS_ACTIVE, $providerAccount->status);
        $this->assertTrue($providerAccount->payments_enabled);
        $this->assertSame(PaymentProviderAccount::PROVIDER_LIVE, $providerAccount->provider_status);

        $this->assertDatabaseHas('payment_provider_account_status_logs', [
            'payment_provider_account_id' => $providerAccount->id,
            'source' => 'xendit_account_webhook',
            'to_payments_enabled' => true,
        ]);
    }

    public function test_checkout_readiness_becomes_active_only_after_provider_live_and_platform_review_approved(): void
    {
        Http::fake([
            'https://api.xendit.test/v2/accounts' => Http::response([
                'id' => 'subacct-1',
                'status' => 'PENDING_REVIEW',
            ], 200),
            '*' => Http::response([], 404),
        ]);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $store->update(['status' => 'published']);

        $this->submitFullOnboarding($merchant)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $providerAccount->forceFill([
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'payments_enabled' => true,
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
        ])->save();

        MerchantPaymentPlatformReview::query()
            ->where('payment_provider_account_id', $providerAccount->id)
            ->update([
                'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
                'reviewed_at' => now(),
            ]);
        $this->seedReadySplitRulesForStore($store);

        $evaluation = app(StorePaymentReadinessService::class)->evaluate($store->fresh());

        $this->assertTrue($evaluation['payments_ready']);
        $this->assertTrue($evaluation['overall_ready']);

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/status')
            ->assertOk()
            ->assertSee('Active');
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
        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);
        $this->prepareStoreShipping($store);

        return $store;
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
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        app(StoreThemeService::class)->ensureForStore($store);
        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);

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

    private function primaryHostname(Store $store): string
    {
        return (string) $store->domains()->where('is_primary', true)->value('hostname');
    }

    /**
     * @param  list<string>  $methodCodes
     */
    private function seedReadySplitRulesForStore(Store $store, array $methodCodes = ['QRIS']): void
    {
        app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);

        $registry = app(XenditSplitRuleRegistryService::class);

        foreach ($methodCodes as $methodCode) {
            $commissionPercent = app(SubscriptionPlanPaymentMethodRateService::class)
                ->commissionPercentForStoreAndMethod($store, $methodCode);

            XenditSplitRule::query()->updateOrCreate([
                'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
                'environment_key' => $registry->environmentKey(),
                'method_code' => $registry->configuredMethodCode($methodCode),
                'commission_percent' => $commissionPercent,
                'currency' => 'IDR',
                'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
            ], [
                'provider_split_rule_id' => 'splitru_'.strtolower($methodCode).'_ready',
                'sync_status' => XenditSplitRule::STATUS_READY,
                'last_synced_at' => now(),
                'last_error_message' => null,
            ]);
        }
    }

    private function tenantUrl(string $path, string $hostname = 'tokoku.localhost'): string
    {
        return 'http://'.$hostname.$path;
    }

    private function submitFullOnboarding(User $merchant)
    {
        Storage::fake(config('filesystems.default', 'local'));

        return $this->actingAs($merchant)->post('/admin/settings/payments/onboarding/business', [
            'intent' => 'submit_for_approval',
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
            'ktp_number' => '3174123412341234',
            'ktp_photo' => UploadedFile::fake()->image('ktp-photo.jpg'),
            'ktp_selfie_photo' => UploadedFile::fake()->image('ktp-selfie.jpg'),
        ]);
    }
}
