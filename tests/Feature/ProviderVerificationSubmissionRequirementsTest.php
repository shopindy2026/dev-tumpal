<?php

namespace Tests\Feature;

use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\PaymentProviderAccount;
use App\Models\PaymentProviderAccountRequirement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StorePaymentReadinessService;
use App\Services\StoreThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class ProviderVerificationSubmissionRequirementsTest extends TestCase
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

    public function test_onboarding_submission_tracks_platform_managed_connection_truth_and_requirement_rows(): void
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

        $this->completeOnboardingAndSubmit($merchant)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        Http::assertSentCount(1);
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && str_starts_with($request->url(), 'https://api.xendit.test/callback_urls/'));

        $this->assertSame(PaymentProviderAccount::VERIFICATION_METHOD_PLATFORM_MANAGED, $providerAccount->provider_verification_method);
        $this->assertSame(PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED, $providerAccount->webhook_status);
        $this->assertSame('wait_for_platform_review', $providerAccount->provider_next_action);
        $this->assertDatabaseHas('payment_provider_account_requirements', [
            'payment_provider_account_id' => $providerAccount->id,
            'requirement_code' => 'platform_webhook_readiness',
            'status' => PaymentProviderAccountRequirement::STATUS_SATISFIED,
        ]);

        $this->assertDatabaseHas('merchant_payment_onboarding_documents', [
            'payment_provider_account_id' => $providerAccount->id,
            'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
            'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_NOT_SUBMITTED,
        ]);

        $this->assertDatabaseHas('merchant_payment_platform_reviews', [
            'payment_provider_account_id' => $providerAccount->id,
            'status' => 'pending',
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/status')
            ->assertOk()
            ->assertSee('Provider display note')
            ->assertDontSee('Continue with provider');
    }

    public function test_provider_status_refresh_keeps_checkout_blocked_until_platform_review_is_approved(): void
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
        $store->update(['status' => 'published']);

        $this->completeOnboardingAndSubmit($merchant)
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
        $this->assertTrue($providerAccount->isPaymentsEnabled());

        $businessDocument = MerchantPaymentOnboardingDocument::query()
            ->where('payment_provider_account_id', $providerAccount->id)
            ->where('document_type', MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_NOT_SUBMITTED, $businessDocument->provider_submission_status);

        $evaluation = app(StorePaymentReadinessService::class)->evaluate($store->fresh());
        $this->assertFalse($evaluation['payments_ready']);
        $this->assertFalse($evaluation['overall_ready']);
    }

    public function test_platform_connection_requirement_rows_keep_lifecycle_timestamps_instead_of_being_recreated(): void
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

        $this->completeOnboardingAndSubmit($merchant)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $platformWebhookRequirement = PaymentProviderAccountRequirement::query()
            ->where('payment_provider_account_id', $providerAccount->id)
            ->where('requirement_code', 'platform_webhook_readiness')
            ->where('source', PaymentProviderAccountRequirement::SOURCE_INFERRED)
            ->firstOrFail();

        $firstSeenAt = $platformWebhookRequirement->first_seen_at;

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

        $platformWebhookRequirement->refresh();

        $this->assertTrue($platformWebhookRequirement->last_seen_at !== null);
        $this->assertTrue($platformWebhookRequirement->first_seen_at?->equalTo($firstSeenAt));
        $this->assertSame(PaymentProviderAccountRequirement::STATUS_SATISFIED, $platformWebhookRequirement->status);
    }

    public function test_refresh_status_preserves_platform_kyc_approval_for_registered_owned_account(): void
    {
        Http::fake([
            'https://api.xendit.test/v2/accounts' => Http::response([
                'id' => 'subacct-1',
                'status' => 'PENDING_REVIEW',
            ], 200),
            'https://api.xendit.test/v2/accounts/*' => Http::response([
                'id' => 'subacct-1',
                'status' => 'REGISTERED',
            ], 200),
            '*' => Http::response([], 404),
        ]);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->completeOnboardingAndSubmit($merchant)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $review = MerchantPaymentPlatformReview::query()
            ->where('payment_provider_account_id', $providerAccount->id)
            ->firstOrFail();

        $review->forceFill([
            'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
            'reviewed_at' => now(),
            'reviewed_by_user_id' => $merchant->id,
        ])->save();

        $providerAccount->forceFill([
            'provider_status' => PaymentProviderAccount::PROVIDER_REGISTERED,
            'verification_status' => PaymentProviderAccount::VERIFICATION_SUBMITTED,
            'payments_enabled' => false,
            'metadata_json' => array_merge($providerAccount->metadata_json ?? [], [
                'simulation' => array_merge(
                    data_get($providerAccount->metadata_json, 'simulation', []),
                    [
                        'status_payload' => [
                            'id' => $providerAccount->provider_account_id,
                            'status' => 'REGISTERED',
                        ],
                    ],
                ),
            ]),
        ])->save();

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/status/refresh')
            ->assertRedirect();

        $this->assertSame(MerchantPaymentPlatformReview::STATUS_APPROVED, $review->fresh()->status);
        $this->assertSame(PaymentProviderAccount::PROVIDER_REGISTERED, $providerAccount->fresh()->provider_status);
        $this->assertFalse($providerAccount->fresh()->isPaymentsEnabled());
    }

    public function test_refresh_status_does_not_reset_active_owned_account_when_xendit_still_returns_registered(): void
    {
        Http::fake([
            'https://api.xendit.test/v2/accounts' => Http::response([
                'id' => 'subacct-1',
                'status' => 'REGISTERED',
            ], 200),
            'https://api.xendit.test/v2/accounts/*' => Http::response([
                'id' => 'subacct-1',
                'status' => 'REGISTERED',
            ], 200),
            '*' => Http::response([], 404),
        ]);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->completeOnboardingAndSubmit($merchant)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $review = MerchantPaymentPlatformReview::query()
            ->where('payment_provider_account_id', $providerAccount->id)
            ->firstOrFail();

        $review->forceFill([
            'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
            'reviewed_at' => now(),
            'reviewed_by_user_id' => $merchant->id,
        ])->save();

        $providerAccount->forceFill([
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'capabilities_status' => PaymentProviderAccount::CAPABILITIES_ACTIVE,
            'payments_enabled' => true,
            'payouts_enabled' => true,
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
            'activated_at' => now(),
            'metadata_json' => array_merge($providerAccount->metadata_json ?? [], [
                'simulation' => array_merge(
                    data_get($providerAccount->metadata_json, 'simulation', []),
                    [
                        'status_payload' => [
                            'id' => $providerAccount->provider_account_id,
                            'status' => 'REGISTERED',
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
        $this->assertSame(PaymentProviderAccount::PROVIDER_REGISTERED, $providerAccount->provider_status);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_VERIFIED, $providerAccount->verification_status);
        $this->assertTrue($providerAccount->isPaymentsEnabled());
        $this->assertSame(MerchantPaymentPlatformReview::STATUS_APPROVED, $review->fresh()->status);
    }

    public function test_provider_requirement_payload_maps_to_structured_rows_without_rewriting_local_platform_review_documents(): void
    {
        Http::fake([
            'https://api.xendit.test/v2/accounts' => Http::response([
                'id' => 'subacct-1',
                'status' => 'REGISTERED',
            ], 200),
            'https://api.xendit.test/v2/accounts/*' => Http::response([
                'id' => 'subacct-1',
                'status' => 'AWAITING_DOCS',
                'missing_requirements' => [
                    [
                        'code' => 'document_representative_identity_document',
                        'label' => 'Representative identity document',
                        'description' => 'Replace the representative identity document with a clearer copy.',
                        'status' => 'needs_action',
                    ],
                ],
            ], 200),
            '*' => Http::response([], 404),
        ]);

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->completeOnboardingAndSubmit($merchant)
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
                            'status' => 'AWAITING_DOCS',
                            'missing_requirements' => [
                                [
                                    'code' => 'document_representative_identity_document',
                                    'label' => 'Representative identity document',
                                    'description' => 'Replace the representative identity document with a clearer copy.',
                                    'status' => 'needs_action',
                                ],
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

        $this->assertDatabaseHas('payment_provider_account_requirements', [
            'payment_provider_account_id' => $providerAccount->id,
            'requirement_code' => 'document_representative_identity_document',
            'source' => PaymentProviderAccountRequirement::SOURCE_PROVIDER,
            'status' => PaymentProviderAccountRequirement::STATUS_NEEDS_ACTION,
        ]);

        $this->assertDatabaseHas('merchant_payment_onboarding_documents', [
            'payment_provider_account_id' => $providerAccount->id,
            'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO,
            'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_NOT_SUBMITTED,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/documents')
            ->assertRedirect('/admin/settings/payments/onboarding/business');
    }

    public function test_checkout_stays_blocked_when_provider_connection_is_known_broken(): void
    {
        $store = $this->createPublishedStore();
        [$product, $variant] = $this->createCheckoutProduct($store);
        $providerAccount = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true)['provider_account'];

        $providerAccount->forceFill([
            'provider_account_id' => 'subacct-'.$store->id,
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'payments_enabled' => true,
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_BROKEN,
        ])->save();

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

    private function completeOnboardingAndSubmit(User $merchant)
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

    private function primaryHostname(Store $store): string
    {
        return $store->domains()->where('is_primary', true)->value('hostname');
    }

    private function tenantUrl(string $path, ?string $host = null): string
    {
        $host ??= 'tokoku.localhost';

        return 'http://'.$host.$path;
    }
}
