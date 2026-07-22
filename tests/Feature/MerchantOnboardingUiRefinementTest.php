<?php

namespace Tests\Feature;

use App\Filament\Pages\Onboarding;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\PaymentProviderAccount;
use App\Models\PlatformSiteSetting;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreShippingSetting;
use App\Models\StoreTheme;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class MerchantOnboardingUiRefinementTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_store_screen_matches_required_contract_copy(): void
    {
        PlatformSiteSetting::query()->create([
            'key' => 'brand.brand_name_id',
            'group' => 'brand',
            'value_type' => 'string',
            'value' => 'Toko Nusantara',
        ]);

        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/admin/create-store');

        $response
            ->assertOk()
            ->assertSee('<title>Buat toko | Toko Nusantara</title>', false)
            ->assertSee('<span class="brand-fallback">T</span>Toko Nusantara', false)
            ->assertSee('auth-shell')
            ->assertDontSee('visual-panel')
            ->assertSee('Buat toko Anda')
            ->assertSee('Buat toko sekarang, lalu lengkapi pengaturan sebelum dipublikasikan. Domain sendiri dapat dihubungkan nanti.')
            ->assertSee('Nama toko')
            ->assertSee('URL toko')
            ->assertSee('Nama ini akan ditampilkan di etalase toko Anda.')
            ->assertSee('Digunakan sebagai tautan toko dan harus unik.')
            ->assertSee('Buat toko')
            ->assertSee('Memeriksa ketersediaan...')
            ->assertSee('Tersedia')
            ->assertSee('Sudah digunakan')
            ->assertSee('Terlalu banyak pemeriksaan. Coba lagi sebentar.')
            ->assertSee('Ketersediaan belum dapat diperiksa. Coba lagi.')
            ->assertSeeInOrder([
                'Nama toko',
                'URL toko',
            ]);
    }

    public function test_onboarding_shell_matches_required_contract_copy(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)
            ->withSession([
                'store_created' => 'Your store has been created',
                'identity_domain' => 'tokoku.localhost',
            ])
            ->get('/admin/onboarding');

        $response
            ->assertOk()
            ->assertSee(__('Welcome to your store'))
            ->assertSee(__('Your store has been created. Next, set up the essentials before publishing.'))
            ->assertSee(__('Next steps'))
            ->assertSee(__('Add first product'))
            ->assertSee(__('Add product'))
            ->assertSee('/admin/products/create', false)
            ->assertSee(__('Choose theme preset'))
            ->assertSee(__('Browse themes'))
            ->assertSee('/admin/themes', false)
            ->assertSee(__('Set up shipping'))
            ->assertSee(__('Activate payments'))
            ->assertSee(__('Not started'))
            ->assertSee(__('Open payments'))
            ->assertSee('/admin/settings/payments', false)
            ->assertSee(__('Publish store'))
            ->assertSee(__('Coming next'));
    }

    public function test_onboarding_rendered_state_cannot_be_tampered_through_livewire_public_state(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);

        $component = Livewire::test(Onboarding::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('identityDomain', 'attacker.example.test');
    }

    public function test_store_settings_screen_matches_required_contract_copy(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->get('/admin/settings/store');

        $response
            ->assertOk()
            ->assertSee(__('merchant.pages.store_settings.title'))
            ->assertSee(__('merchant.pages.store_settings.subheading'))
            ->assertSee(__('Store profile'))
            ->assertSee(__('Store name'))
            ->assertSee(__('Contact email'))
            ->assertSee(__('WhatsApp / phone'))
            ->assertSee(__('Logo'))
            ->assertSee(__('Store identity'))
            ->assertSee(__('Store URL'))
            ->assertSee(__('Handle'))
            ->assertSee(__('Storefront status'))
            ->assertSee(__('Save changes'))
            ->assertSeeInOrder([
                __('Store name'),
                __('Contact email'),
                __('WhatsApp / phone'),
                __('Logo'),
            ]);
    }

    public function test_onboarding_keeps_theme_step_open_for_platform_generated_theme_defaults(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        StoreTheme::query()->create([
            'store_id' => $store->id,
            'preset_key' => 'minimal',
            'draft_settings_json' => [
                'preset_key' => 'minimal',
                'sections' => [],
            ],
            'published_settings_json' => [
                'preset_key' => 'minimal',
                'sections' => [],
            ],
            'global_settings_json' => [],
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($user)->get('/admin/onboarding');

        $response
            ->assertOk()
            ->assertSeeInOrder([
                __('Choose theme preset'),
                __('Ready'),
                __('Browse themes'),
            ]);
    }

    public function test_onboarding_marks_theme_step_completed_after_merchant_selects_theme_preset(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->post('/admin/theme/apply-preset', [
                'preset_key' => 'minimal',
                'redirect_to' => '/admin/themes',
            ])
            ->assertRedirect('/admin/themes');

        $theme = StoreTheme::query()
            ->where('store_id', $store->id)
            ->first();

        self::assertNotNull($theme);
        self::assertNotNull($theme->selected_at);

        $response = $this->actingAs($user)->get('/admin/onboarding');

        $response
            ->assertOk()
            ->assertSee(__('Choose theme preset'))
            ->assertSee(__('Completed'))
            ->assertSee(__('Done'))
            ->assertDontSee(__('Browse themes'));
    }

    public function test_onboarding_marks_shipping_step_completed_when_shipping_is_ready(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        StoreShippingSetting::query()->updateOrCreate(
            ['store_id' => $store->id],
            [
                'domestic_shipping_enabled' => true,
                'origin_contact_name' => 'Warehouse',
                'origin_phone' => '0811111111',
                'origin_address_line_1' => 'Jl. Origin 1',
                'origin_address_line_2' => null,
                'origin_postal_code' => '40111',
                'origin_province_id' => '11',
                'origin_province_name' => 'Jawa Barat',
                'origin_city_id' => '1101',
                'origin_city_name' => 'Bandung',
                'origin_district_id' => '110101',
                'origin_district_name' => 'Coblong',
                'origin_subdistrict_id' => '11010101',
                'origin_subdistrict_name' => 'Dago',
                'weight_unit' => 'g',
                'dimensions_enabled' => false,
                'default_package_length' => null,
                'default_package_width' => null,
                'default_package_height' => null,
                'is_ready' => true,
                'last_readiness_check_at' => now(),
                'last_readiness_error' => null,
                'last_rate_tested_at' => now(),
                'last_rate_test_succeeded_at' => now(),
                'last_rate_test_error' => null,
                'last_rate_test_destination_json' => null,
                'last_rate_test_response_json' => null,
            ],
        );

        $response = $this->actingAs($user)->get('/admin/onboarding');

        $response
            ->assertOk()
            ->assertSee(__('Set up shipping'))
            ->assertSee(__('Completed'))
            ->assertSee(__('Done'));
    }

    public function test_completed_onboarding_redirects_to_admin_dashboard(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->completeOnboardingForStore($store);

        $this->actingAs($user)
            ->get('/admin/onboarding')
            ->assertRedirect('/admin');
    }

    public function test_completed_onboarding_no_longer_registers_navigation(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user);
        $this->assertTrue(Onboarding::shouldRegisterNavigation());

        $this->completeOnboardingForStore($store);

        $this->assertFalse(Onboarding::shouldRegisterNavigation());
    }

    public function test_ready_onboarding_shows_publish_action_for_final_step(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->completeOnboardingForStore($store);
        $store->forceFill(['status' => 'coming_soon'])->save();

        $this->actingAs($user)
            ->get('/admin/onboarding')
            ->assertOk()
            ->assertSee('/admin/onboarding/publish', false)
            ->assertSeeInOrder([
                __('Publish store'),
                __('Ready'),
                __('Publish'),
            ]);
    }

    public function test_ready_onboarding_publish_action_publishes_store(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->completeOnboardingForStore($store);
        $store->forceFill(['status' => 'coming_soon'])->save();

        $this->actingAs($user)
            ->post('/admin/onboarding/publish')
            ->assertRedirect('/admin')
            ->assertSessionHas('status', __('Store published.'));

        self::assertSame('published', $store->fresh()->status);
    }

    public function test_onboarding_publish_action_refuses_incomplete_setup(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->post('/admin/onboarding/publish')
            ->assertRedirect('/admin/onboarding')
            ->assertSessionHasErrors(['publish']);

        self::assertSame('coming_soon', $store->fresh()->status);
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
            'role' => 'admin',
            'permissions_json' => null,
        ]);

        return $store;
    }

    private function completeOnboardingForStore(Store $store): void
    {
        Product::query()->create([
            'store_id' => $store->id,
            'status' => 'active',
            'title' => 'Starter Product',
            'slug' => 'starter-product-'.$store->id,
            'description_html' => 'Starter product.',
            'product_type' => 'general',
            'has_variants' => false,
            'option1_name' => null,
            'option2_name' => null,
            'price_amount' => 100000,
            'compare_at_price_amount' => null,
            'weight_grams' => 200,
            'length_mm' => null,
            'width_mm' => null,
            'height_mm' => null,
        ]);

        StoreTheme::query()->create([
            'store_id' => $store->id,
            'preset_key' => 'velvet_vogue',
            'draft_settings_json' => [
                'preset_key' => 'velvet_vogue',
                'sections' => [],
            ],
            'published_settings_json' => [
                'preset_key' => 'velvet_vogue',
                'sections' => [],
            ],
            'global_settings_json' => [],
            'selected_at' => now(),
            'updated_at' => now(),
        ]);

        StoreShippingSetting::query()->updateOrCreate(
            ['store_id' => $store->id],
            [
                'domestic_shipping_enabled' => true,
                'origin_contact_name' => 'Warehouse',
                'origin_phone' => '0811111111',
                'origin_address_line_1' => 'Jl. Origin 1',
                'origin_address_line_2' => null,
                'origin_postal_code' => '40111',
                'origin_province_id' => '11',
                'origin_province_name' => 'Jawa Barat',
                'origin_city_id' => '1101',
                'origin_city_name' => 'Bandung',
                'origin_district_id' => '110101',
                'origin_district_name' => 'Coblong',
                'origin_subdistrict_id' => '11010101',
                'origin_subdistrict_name' => 'Dago',
                'weight_unit' => 'g',
                'dimensions_enabled' => false,
                'default_package_length' => null,
                'default_package_width' => null,
                'default_package_height' => null,
                'is_ready' => true,
                'last_readiness_check_at' => now(),
                'last_readiness_error' => null,
                'last_rate_tested_at' => now(),
                'last_rate_test_succeeded_at' => now(),
                'last_rate_test_error' => null,
                'last_rate_test_destination_json' => null,
                'last_rate_test_response_json' => null,
            ],
        );

        $store->forceFill(['status' => 'published'])->save();

        $providerAccount = app(EnsureStorePaymentCoreDefaultsService::class)
            ->ensureForStore($store, true)['provider_account'];

        $providerAccount->forceFill([
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'provider_account_id' => 'subacct-'.$store->id,
            'business_name' => $store->name,
            'business_email' => $store->contact_email ?? 'payments@'.$store->handle.'.test',
            'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'capabilities_status' => PaymentProviderAccount::CAPABILITIES_ACTIVE,
            'payments_enabled' => true,
            'payouts_enabled' => true,
            'submitted_at' => now(),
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
                'ktp_number' => '3201010101010001',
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
    }
}
