<?php

namespace Tests\Feature;

use App\Models\PaymentProviderAccount;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreMenu;
use App\Models\StoreSubscription;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\CreateSubAccountService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\StoreThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\InteractsWithShippingCheckout;
use Tests\TestCase;

class StorePublishStorefrontStatusCorrectionTest extends TestCase
{
    use InteractsWithShippingCheckout;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('payments.checkout_payment_readiness_bypass', false);
        config()->set('payments.provider_mode', 'xendit');
        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');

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
                default => Http::response([], 404),
            };
        });
    }

    public function test_store_with_zero_products_cannot_be_published_and_theme_publish_does_not_show_false_success(): void
    {
        $store = $this->createStoreForUser(User::factory()->create(), 'empty-store', 'coming_soon');

        $response = $this->actingAs($this->merchantUserFor($store))
            ->from('/admin/themes/customize')
            ->post($this->centralUrl('/admin/theme/publish'), $this->themePayload($store));

        $response
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHasErrors([
                'publish' => __('Theme published, but your store is still coming soon.').' Add at least one product before publishing.',
            ]);

        $this->assertFalse(session()->has('status'));
        $this->assertSame('coming_soon', $store->fresh()->status);
    }

    public function test_store_with_at_least_one_product_can_be_published_and_status_is_updated(): void
    {
        $store = $this->createStoreForUser(User::factory()->create(), 'publishable-store', 'coming_soon');
        $this->createCheckoutProduct($store);

        $this->actingAs($this->merchantUserFor($store))
            ->post($this->centralUrl('/admin/theme/publish'), $this->themePayload($store))
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHas('status', __('Theme published and store is now published.'));

        $this->assertSame('published', $store->fresh()->status);
    }

    public function test_published_store_no_longer_renders_coming_soon_storefront_after_publish(): void
    {
        $store = $this->createStoreForUser(User::factory()->create(), 'live-store', 'coming_soon');
        $this->createCheckoutProduct($store);

        $this->get($this->tenantUrl('/', $this->primaryHostname($store)))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'StorefrontStatus')
                ->where('storefrontStatus.title', $store->name.' is coming soon')
                ->where('storefrontStatus.message', 'We are getting everything ready for launch. Check back soon.'));

        $this->actingAs($this->merchantUserFor($store))
            ->post($this->centralUrl('/admin/theme/publish'), $this->themePayload($store))
            ->assertRedirect('/admin/themes/customize');

        $this->get($this->tenantUrl('/', $this->primaryHostname($store)))
            ->assertOk()
            ->assertSee('Storefront')
            ->assertDontSee('is coming soon');
    }

    public function test_published_store_with_inactive_payments_is_browsable_but_checkout_disabled(): void
    {
        $store = $this->createStoreForUser(User::factory()->create(), 'payments-pending-store', 'coming_soon');
        [$product] = $this->createCheckoutProduct($store);
        $this->prepareStoreShipping($store);

        $this->actingAs($this->merchantUserFor($store))
            ->post($this->centralUrl('/admin/theme/publish'), $this->themePayload($store))
            ->assertRedirect('/admin/themes/customize');

        $this->get($this->tenantUrl('/', $this->primaryHostname($store)))->assertOk();

        $this->post($this->tenantUrl('/cart/items', $this->primaryHostname($store)), [
            'product_id' => $product->id,
            'quantity' => 1,
        ])->assertRedirect();

        $this->from($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->post($this->tenantUrl('/checkout', $this->primaryHostname($store)), [
                'email' => 'shopper@example.com',
                'name' => 'Pending Payments Shopper',
                'phone' => '081234567890',
                'address_line1' => 'Jl. Example No. 1',
                'address_line2' => null,
                ...$this->checkoutShippingFields(),
            ])
            ->assertRedirect($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->assertSessionHasErrors([
                'checkout' => 'Checkout is temporarily unavailable while this store finishes payment setup.',
            ]);
    }

    public function test_published_store_with_billing_block_is_browsable_but_checkout_disabled(): void
    {
        $store = $this->createStoreForUser(User::factory()->create(), 'billing-blocked-store', 'coming_soon', now()->subDays(20));
        $this->createCheckoutProduct($store);
        $this->activateProviderForCheckout($store);

        $this->actingAs($this->merchantUserFor($store))
            ->post($this->centralUrl('/admin/theme/publish'), $this->themePayload($store))
            ->assertRedirect('/admin/themes/customize');

        $this->artisan('billing:generate-recurring-invoices')->assertExitCode(0);
        $this->artisan('billing:recalculate-lifecycle')->assertExitCode(0);

        $this->assertSame(StoreSubscription::STATUS_BLOCKED, $store->fresh()->subscription()->firstOrFail()->status);

        $this->get($this->tenantUrl('/', $this->primaryHostname($store)))
            ->assertOk()
            ->assertDontSee('is coming soon');

        $this->get($this->tenantUrl('/checkout', $this->primaryHostname($store)))
            ->assertOk()
            ->assertViewIs('app')
            ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
                ->component('StorefrontApp', false)
                ->where('page.name', 'CheckoutShow')
                ->where('checkout.billing.blocked', true)
                ->where('checkout.billing.blockedMessage', 'Checkout is temporarily unavailable for this store.'));
    }

    public function test_platform_admin_store_profile_reflects_published_status_after_merchant_publish(): void
    {
        $store = $this->createStoreForUser(User::factory()->create(), 'platform-visible-store', 'coming_soon');
        $this->createCheckoutProduct($store);
        $platformAdmin = User::factory()->platformAdmin()->create();

        $this->actingAs($this->merchantUserFor($store))
            ->post($this->centralUrl('/admin/theme/publish'), $this->themePayload($store))
            ->assertRedirect('/admin/themes/customize');

        $this->actingAs($platformAdmin)
            ->get($this->centralUrl('/platform/stores/'.$store->id))
            ->assertOk()
            ->assertSee('Store status')
            ->assertSee('published');
    }

    public function test_theme_draft_save_does_not_publish_store_visibility(): void
    {
        $store = $this->createStoreForUser(User::factory()->create(), 'draft-only-store', 'coming_soon');
        $this->createCheckoutProduct($store);

        $this->actingAs($this->merchantUserFor($store))
            ->post($this->centralUrl('/admin/theme/save-draft'), $this->themePayload($store))
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHas('status', __('Draft saved'));

        $this->assertSame('coming_soon', $store->fresh()->status);
    }

    public function test_suspended_store_behavior_remains_unchanged(): void
    {
        $store = $this->createStoreForUser(User::factory()->create(), 'suspended-store', 'suspended');
        $this->createCheckoutProduct($store);

        $this->actingAs($this->merchantUserFor($store))
            ->from('/admin/themes/customize')
            ->post($this->centralUrl('/admin/theme/publish'), $this->themePayload($store))
            ->assertRedirect('/admin/themes/customize')
            ->assertSessionHasErrors([
                'publish' => __('Theme published, but your store is still coming soon.').' This store is currently suspended. Contact support to restore storefront access.',
            ]);

        $this->assertSame('suspended', $store->fresh()->status);

        $this->get($this->tenantUrl('/', $this->primaryHostname($store)))
            ->assertOk()
            ->assertSee('Store Unavailable')
            ->assertSee('This storefront is currently unavailable.');
    }

    private function merchantUserFor(Store $store): User
    {
        return $store->storeUsers()->with('user')->firstOrFail()->user;
    }

    private function createStoreForUser(User $user, string $handle, string $status, $createdAt = null): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst(str_replace('-', ' ', $handle)),
            'handle' => $handle,
            'category_primary' => 'fashion',
            'storefront_mode' => 'catalog',
            'status' => $status,
            'contact_email' => 'support@'.$handle.'.test',
            'contact_phone' => '628123456789',
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        if ($createdAt !== null) {
            $store->forceFill([
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->saveQuietly();
        }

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
        $this->prepareStoreShipping($store);

        return $store->fresh();
    }

    /**
     * @return array{0: Product, 1: ProductVariant}
     */
    private function createCheckoutProduct(Store $store): array
    {
        $product = Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Publish Tee',
            'slug' => 'publish-tee-'.$store->id.'-'.Str::lower(Str::random(4)),
            'description_html' => 'Publish flow test product.',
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
            'sku' => 'PUBLISH-'.$store->id,
            'option1_value' => null,
            'option2_value' => null,
            'price_amount' => 110000,
            'stock_on_hand' => 10,
            'reserved_quantity' => 0,
            'is_default' => true,
        ]);

        return [$product, $variant];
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

        return $providerAccount->fresh();
    }

    private function themePayload(Store $store): array
    {
        $menus = StoreMenu::query()
            ->where('store_id', $store->id)
            ->get()
            ->keyBy('key');

        return [
            'preset_key' => 'minimal',
            'sections_json' => json_encode([
                [
                    'id' => 'section_hero',
                    'type' => 'hero',
                    'settings' => [
                        'heading' => 'Published hero',
                        'subheading' => 'Theme and storefront publish should stay truthful.',
                        'primary_cta_label' => 'Shop now',
                        'primary_cta_url' => '/collections',
                        'secondary_cta_label' => '',
                        'secondary_cta_url' => '',
                        'image_url' => '',
                        'enabled' => true,
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
            'logo_url' => 'https://cdn.local/theme/logo.png',
            'primary_color' => '#F59E0B',
            'accent_color' => '#1F2937',
            'background_color' => '#F8FAFC',
            'font_preset' => 'modern',
            'button_style' => 'pill',
            'page_width' => 'standard',
            'main_menu_id' => $menus['main']->id,
            'footer_menu_id' => $menus['footer']->id,
            'instagram_url' => '',
            'facebook_url' => '',
            'tiktok_url' => '',
            'youtube_url' => '',
            'whatsapp_number' => '',
        ];
    }

    private function primaryHostname(Store $store): string
    {
        return (string) $store->domains()->where('is_primary', true)->value('hostname');
    }

    private function tenantUrl(string $path, string $hostname): string
    {
        return 'http://'.$hostname.'/'.ltrim($path, '/');
    }

    private function centralUrl(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }
}
