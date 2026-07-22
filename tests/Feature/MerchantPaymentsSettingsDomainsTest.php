<?php

namespace Tests\Feature;

use App\Filament\Pages\Payments;
use App\Jobs\VerifyExternalDomainReadinessJob;
use App\Models\ManagedDomain;
use App\Models\ManagedDomainBillingCycle;
use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\NotificationOutbox;
use App\Models\PaymentProviderAccount;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanPaymentMethodRate;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\XenditSplitRule;
use App\Services\DnsRecordLookupService;
use App\Services\EnsureStoreBillingDefaultsService;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use App\Services\ExternalDomainConnectionService;
use App\Services\ExternalDomainReadinessService;
use App\Services\ManagedDomainInfrastructureSettingsService;
use App\Services\ManagedDomainReadinessService;
use App\Services\StoreDomainManagementService;
use App\Services\StorePaymentMethodAvailabilityService;
use App\Services\StorePaymentMethodSettingService;
use App\Services\SubscriptionPlanPaymentMethodRateService;
use App\Services\XenditSplitRuleRegistryService;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MerchantPaymentsSettingsDomainsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.master_display_name', 'Shopindy Master');
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');

        Http::fake(function (HttpRequest $request) {
            $payload = json_decode($request->body(), true) ?? [];

            return match (true) {
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/v2/accounts' => Http::response([
                    'id' => 'subacct-'.$payload['metadata']['store_id'],
                    'status' => 'PENDING_REVIEW',
                ], 200),
                str_starts_with($request->url(), 'https://api.xendit.test/v2/accounts/') => Http::response([
                    'id' => basename($request->url()),
                    'status' => 'ACTIVE',
                ], 200),
                default => Http::response([], 404),
            };
        });
    }

    public function test_merchant_payments_settings_page_renders_premium_minimal_dashboard(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $this->seedReadySplitRulesForStore($store);
        $paymentLogoPaths = [
            'payment-methods/qris.svg',
            'payment-methods/bni.svg',
            'payment-methods/bri.svg',
            'payment-methods/bsi.svg',
            'payment-methods/mandiri.svg',
            'payment-methods/permata.svg',
            'payment-methods/dana.svg',
            'payment-methods/shopeepay.svg',
        ];

        foreach ($paymentLogoPaths as $paymentLogoPath) {
            $this->assertFileExists(public_path($paymentLogoPath));
        }

        $response = $this->actingAs($merchant)->get('/admin/settings/payments');

        $response
            ->assertOk()
            ->assertSee('Pembayaran')
            ->assertSee('Kelola akun pembayaran dan metode checkout toko.')
            ->assertSee('Back to Settings')
            ->assertSee('/admin/settings', false)
            ->assertSee('Kelola akun')
            ->assertSee('/admin/settings/payments/onboarding/business', false)
            ->assertDontSee('Tes checkout')
            ->assertSee('Refresh')
            ->assertSee('Metode pembayaran')
            ->assertSee('Aktifkan metode yang ingin Anda gunakan.')
            ->assertSee('9 metode aktif')
            ->assertSee('Transfer bank')
            ->assertSee('E-wallet')
            ->assertSee('Lainnya')
            ->assertSee('merchant-payment-toggle', false)
            ->assertSee('Pilih minimal satu metode aktif agar pelanggan dapat melakukan pembayaran.')
            ->assertSee('Simpan perubahan')
            ->assertSee('Perubahan akan langsung diterapkan ke toko Anda.')
            ->assertSee('Akun pembayaran')
            ->assertSee('Nama bisnis')
            ->assertSee('Email')
            ->assertSee('Koneksi')
            ->assertSee('Setup')
            ->assertSee('Review')
            ->assertSee('Verifikasi')
            ->assertSee('Kesiapan checkout')
            ->assertSee('Etalase')
            ->assertSee('Pembayaran')
            ->assertSee('Billing')
            ->assertSee('Checkout')
            ->assertSee('Bantuan & langkah berikutnya', false)
            ->assertSee('Pelajari panduan atau hubungi tim kami jika mengalami kendala saat mengaktifkan metode pembayaran.')
            ->assertSee('Buka pusat bantuan')
            ->assertSee('/payment-methods/qris.svg', false)
            ->assertSee('/payment-methods/bni.svg', false)
            ->assertSee('/payment-methods/bri.svg', false)
            ->assertSee('/payment-methods/bsi.svg', false)
            ->assertSee('/payment-methods/mandiri.svg', false)
            ->assertSee('/payment-methods/permata.svg', false)
            ->assertSee('/payment-methods/dana.svg', false)
            ->assertSee('/payment-methods/shopeepay.svg', false)
            ->assertSee('Draft')
            ->assertSee('enabled_method_codes', false)
            ->assertDontSee('BCA Virtual Account')
            ->assertSee('BNI Virtual Account')
            ->assertSee('BRI Virtual Account')
            ->assertSee('BSI Virtual Account')
            ->assertSee('Mandiri Virtual Account')
            ->assertSee('Permata Virtual Account')
            ->assertSee('BRI Direct Debit')
            ->assertSee('DANA')
            ->assertSee('ShopeePay')
            ->assertSee('QRIS')
            ->assertDontSee('Status pembayaran')
            ->assertDontSee('Update terakhir')
            ->assertDontSee('Aktifkan metode pembayaran dan selesaikan kesiapan checkout.')
            ->assertDontSee('Biaya platform')
            ->assertDontSee('Top summary')
            ->assertDontSee('Payment account setup')
            ->assertDontSee('Connected account summary')
            ->assertDontSee('Connected account ID')
            ->assertDontSee('Supported groups')
            ->assertDontSee('Save changes')
            ->assertDontSee('Keep at least one method enabled.')
            ->assertDontSee('Preferred for your store')
            ->assertDontSee('Not preferred for your store')
            ->assertDontSee('Cards');

        Http::assertNothingSent();
    }

    public function test_filament_payments_page_updates_method_settings_without_changing_the_existing_rules(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $otherMerchant = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherMerchant, 'belanja');

        $this->seedReadySplitRulesForStore($store);
        $this->seedReadySplitRulesForStore($otherStore);

        app(StorePaymentMethodSettingService::class)->ensureForStore($store);
        app(StorePaymentMethodSettingService::class)->ensureForStore($otherStore);

        Livewire::actingAs($merchant)
            ->test(Payments::class)
            ->set('data.enabled_method_codes', ['QRIS', 'DANA'])
            ->call('saveMethodSettings')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('store_payment_method_settings', [
            'store_id' => $store->id,
            'method_code' => 'QRIS',
            'is_enabled' => true,
        ]);

        $this->assertDatabaseHas('store_payment_method_settings', [
            'store_id' => $store->id,
            'method_code' => 'DANA',
            'is_enabled' => true,
        ]);

        $this->assertDatabaseHas('store_payment_method_settings', [
            'store_id' => $store->id,
            'method_code' => 'BNI_VIRTUAL_ACCOUNT',
            'is_enabled' => false,
        ]);

        foreach (config('services.xendit.owned_payment_method_codes') as $code) {
            $this->assertDatabaseHas('store_payment_method_settings', [
                'store_id' => $otherStore->id,
                'method_code' => $code,
                'is_enabled' => true,
            ]);
        }
    }

    public function test_filament_payments_refresh_status_keeps_summary_connected_after_livewire_request(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $this->seedReadySplitRulesForStore($store);
        $providerAccount = $this->activatePaymentAccountForAdminStore($store);
        $providerAccount->forceFill([
            'provider_account_id' => 'subacct-'.$store->id,
        ])->save();

        Livewire::actingAs($merchant)
            ->test(Payments::class)
            ->callAction('refreshStatus')
            ->assertSee('Akun pembayaran')
            ->assertSee('Platform managed')
            ->assertSee('Active')
            ->assertDontSee('subacct-'.$store->id)
            ->assertDontSee('No payment account record exists yet.')
            ->assertDontSee('Not connected');
    }

    public function test_merchant_payments_settings_hides_methods_without_ready_split_rules_even_when_the_store_has_them_enabled(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        app(StorePaymentMethodSettingService::class)->ensureForStore($store);
        $this->seedReadySplitRulesForStore($store, ['QRIS']);
        $this->seedSplitRuleForStore($store, 'DANA', XenditSplitRule::STATUS_SYNC_FAILED, null, 'provider exploded');

        $this->actingAs($merchant)
            ->get('/admin/settings/payments')
            ->assertOk()
            ->assertSee('Metode pembayaran')
            ->assertSee('QRIS')
            ->assertDontSee('DANA')
            ->assertDontSee('BCA Virtual Account')
            ->assertDontSee('BNI Virtual Account');
    }

    public function test_merchant_payments_settings_page_materializes_default_enabled_method_rows_for_the_current_store(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->get('/admin/settings/payments')
            ->assertOk();

        $configuredCodes = config('services.xendit.owned_payment_method_codes');
        $rows = app(StorePaymentMethodSettingService::class)->catalog($store);

        $this->assertCount(count($configuredCodes), $rows);
        $this->assertSame($configuredCodes, $rows->pluck('method_code')->all());
        $this->assertTrue($rows->every(fn ($setting) => $setting->exists));
        $this->assertTrue($rows->every(fn ($setting) => $setting->is_enabled));

        foreach ($configuredCodes as $code) {
            $this->assertDatabaseHas('store_payment_method_settings', [
                'store_id' => $store->id,
                'method_code' => $code,
                'is_enabled' => true,
            ]);
        }
    }

    public function test_store_payment_method_availability_uses_bank_specific_runtime_classes_for_virtual_accounts(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $this->seedReadySplitRulesForStore($store);

        $methods = collect(app(StorePaymentMethodAvailabilityService::class)->methods($store))->keyBy('code');

        $this->assertSame('local_render', $methods['BNI_VIRTUAL_ACCOUNT']['runtime_class']);
        $this->assertSame('local_render', $methods['BSI_VIRTUAL_ACCOUNT']['runtime_class']);
        $this->assertSame('local_render', $methods['BRI_VIRTUAL_ACCOUNT']['runtime_class']);
        $this->assertSame('local_render', $methods['MANDIRI_VIRTUAL_ACCOUNT']['runtime_class']);
        $this->assertSame('local_render', $methods['PERMATA_VIRTUAL_ACCOUNT']['runtime_class']);
        $this->assertTrue($methods['BNI_VIRTUAL_ACCOUNT']['payment_request_supported']);
        $this->assertTrue($methods['BSI_VIRTUAL_ACCOUNT']['payment_request_supported']);
        $this->assertTrue($methods['BRI_VIRTUAL_ACCOUNT']['payment_request_supported']);
        $this->assertTrue($methods['MANDIRI_VIRTUAL_ACCOUNT']['payment_request_supported']);
        $this->assertTrue($methods['PERMATA_VIRTUAL_ACCOUNT']['payment_request_supported']);
    }

    public function test_method_settings_update_rejects_empty_enabled_method_codes(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $this->seedReadySplitRulesForStore($store);

        $this->actingAs($merchant)
            ->from('/admin/settings/payments')
            ->post('/admin/settings/payments/method-settings', [
                'enabled_method_codes' => [],
            ])
            ->assertRedirect('/admin/settings/payments')
            ->assertSessionHasErrors('enabled_method_codes');
    }

    public function test_commission_percent_resolves_from_the_store_subscription_plan(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $subscription = app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);

        SubscriptionPlanPaymentMethodRate::query()->updateOrCreate([
            'subscription_plan_id' => $subscription->subscription_plan_id,
            'method_code' => 'QRIS',
        ], [
            'commission_percent' => '4.25',
        ]);

        $this->assertSame(
            '4.25',
            app(SubscriptionPlanPaymentMethodRateService::class)->commissionPercentForStoreAndMethod($store, 'QRIS')
        );
    }

    public function test_split_rule_registry_service_builds_a_deterministic_registry_key(): void
    {
        config()->set('services.xendit.provider_environment_key', 'sandbox-master-account');

        $this->assertSame(
            'xendit:sandbox-master-account:QRIS:5.00:IDR:platform',
            app(XenditSplitRuleRegistryService::class)->registryKey('QRIS', '5')
        );
    }

    public function test_split_rule_registry_service_falls_back_to_a_stable_provider_config_fingerprint_when_no_provider_environment_key_is_configured(): void
    {
        config()->set('services.xendit.provider_environment_key', null);
        config()->set('services.xendit.base_url', 'https://api.xendit.sandbox.test');
        config()->set('services.xendit.secret_key', 'xnd_deploy_shared_secret');

        $service = app(XenditSplitRuleRegistryService::class);
        $expectedIdentity = substr(hash('sha256', 'https://api.xendit.sandbox.test|xnd_deploy_shared_secret'), 0, 16);

        $this->assertSame(
            'xendit:cfg-'.$expectedIdentity.':QRIS:5.00:IDR:platform',
            $service->registryKey('QRIS', '5')
        );
    }

    public function test_method_settings_update_persists_enabled_methods_and_does_not_affect_another_store(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $otherMerchant = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherMerchant, 'belanja');
        $this->seedReadySplitRulesForStore($store);
        $this->seedReadySplitRulesForStore($otherStore);

        $methodService = app(StorePaymentMethodSettingService::class);
        $methodService->ensureForStore($store);
        $methodService->ensureForStore($otherStore);

        $selectedCodes = ['QRIS', 'DANA'];

        $this->actingAs($merchant)
            ->from('/admin/settings/payments')
            ->post('/admin/settings/payments/method-settings', [
                'enabled_method_codes' => $selectedCodes,
            ])
            ->assertRedirect('/admin/settings/payments')
            ->assertSessionHasNoErrors();

        $updatedSettings = $methodService->catalog($store);

        $this->assertSame($selectedCodes, $updatedSettings->where('is_enabled', true)->pluck('method_code')->values()->all());

        foreach ($selectedCodes as $code) {
            $this->assertDatabaseHas('store_payment_method_settings', [
                'store_id' => $store->id,
                'method_code' => $code,
                'is_enabled' => true,
            ]);
        }

        $this->assertDatabaseHas('store_payment_method_settings', [
            'store_id' => $store->id,
            'method_code' => 'BNI_VIRTUAL_ACCOUNT',
            'is_enabled' => false,
        ]);

        $otherSettings = $methodService->catalog($otherStore);
        $this->assertTrue($otherSettings->every(fn ($setting) => $setting->is_enabled));
        foreach (config('services.xendit.owned_payment_method_codes') as $code) {
            $this->assertDatabaseHas('store_payment_method_settings', [
                'store_id' => $otherStore->id,
                'method_code' => $code,
                'is_enabled' => true,
            ]);
        }
    }

    public function test_method_settings_save_preserves_hidden_enabled_methods_that_are_not_currently_ready(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $methodService = app(StorePaymentMethodSettingService::class);
        $methodService->ensureForStore($store);
        $this->seedReadySplitRulesForStore($store, ['QRIS']);
        $this->seedSplitRuleForStore($store, 'DANA', XenditSplitRule::STATUS_SYNC_FAILED, null, 'provider exploded');

        $this->actingAs($merchant)
            ->from('/admin/settings/payments')
            ->post('/admin/settings/payments/method-settings', [
                'enabled_method_codes' => ['QRIS'],
            ])
            ->assertRedirect('/admin/settings/payments')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('store_payment_method_settings', [
            'store_id' => $store->id,
            'method_code' => 'QRIS',
            'is_enabled' => true,
        ]);

        $this->assertDatabaseHas('store_payment_method_settings', [
            'store_id' => $store->id,
            'method_code' => 'DANA',
            'is_enabled' => true,
        ]);
    }

    public function test_payment_onboarding_business_step_renders_and_validates_required_fields(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/business')
            ->assertOk()
            ->assertSee('Business profile')
            ->assertSee('Enter the public business identity first. Complete the local KYC details Shopindy needs for platform review.')
            ->assertSee('Back to Payments')
            ->assertSee('/admin/settings/payments', false)
            ->assertSee('business_name')
            ->assertSee('business_email')
            ->assertSee('ktp_number')
            ->assertSee('ktp_photo')
            ->assertSee('ktp_selfie_photo')
            ->assertSee('Submission guidance')
            ->assertSee('Save draft')
            ->assertSee('Submit for approval')
            ->assertDontSee('Legal business name')
            ->assertDontSee('Business phone')
            ->assertDontSee('Industry category');

        $this->actingAs($merchant)
            ->from('/admin/settings/payments/onboarding/business')
            ->post('/admin/settings/payments/onboarding/business', [
                'intent' => 'submit_for_approval',
                'business_name' => 'Tokoku Commerce',
                'business_email' => 'payments@tokoku.test',
            ])
            ->assertRedirect('/admin/settings/payments/onboarding/business')
            ->assertSessionHasErrors([
                'ktp_number',
                'ktp_photo',
                'ktp_selfie_photo',
            ]);
    }

    public function test_payment_onboarding_submission_triggers_explicit_provider_provisioning_path(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $response = $this->submitFullOnboarding($merchant, $store);

        $response
            ->assertRedirect('/admin/settings/payments/onboarding/status')
            ->assertSessionHas('status', 'Submitted for approval.');

        Http::assertSent(function (HttpRequest $request): bool {
            $payload = json_decode($request->body(), true) ?? [];

            return $request->method() === 'POST'
                && $request->url() === 'https://api.xendit.test/v2/accounts'
                && ($payload['type'] ?? null) === 'OWNED'
                && ($payload['email'] ?? null) === 'payments@tokoku.test'
                && data_get($payload, 'public_profile.business_name') === 'Tokoku Commerce';
        });
        Http::assertSentCount(1);
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && str_starts_with($request->url(), 'https://api.xendit.test/callback_urls/'));

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $this->assertSame(PaymentProviderAccount::STATUS_PENDING_VERIFICATION, $providerAccount->status);
        $this->assertSame(PaymentProviderAccount::ONBOARDING_SUBMITTED, $providerAccount->onboarding_status);
        $this->assertSame(PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION, $providerAccount->provider_status);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_PENDING_REVIEW, $providerAccount->verification_status);
        $this->assertSame(PaymentProviderAccount::ACCOUNT_TYPE_OWNED, $providerAccount->provider_account_type);
        $this->assertSame(PaymentProviderAccount::VERIFICATION_METHOD_PLATFORM_MANAGED, $providerAccount->provider_verification_method);
        $this->assertSame(PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED, $providerAccount->webhook_status);
        $this->assertFalse($providerAccount->payments_enabled);
        $this->assertSame('subacct-'.$store->id, $providerAccount->provider_account_id);
        $this->assertSame('Tokoku Commerce', $providerAccount->business_name);
        $this->assertSame('payments@tokoku.test', $providerAccount->business_email);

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
            'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
            'status' => MerchantPaymentOnboardingDocument::STATUS_SUBMITTED,
        ]);

        $this->assertDatabaseHas('merchant_payment_onboarding_documents', [
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO,
            'status' => MerchantPaymentOnboardingDocument::STATUS_SUBMITTED,
        ]);

        $this->assertDatabaseHas('merchant_payment_platform_reviews', [
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'status' => 'pending',
            'rejection_note' => null,
        ]);

        $this->assertDatabaseHas('payment_provider_account_status_logs', [
            'payment_provider_account_id' => $providerAccount->id,
            'to_onboarding_status' => PaymentProviderAccount::ONBOARDING_SUBMITTED,
        ]);
    }

    public function test_generic_store_defaults_do_not_auto_provision_real_provider_account(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $defaults = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);

        Http::assertNothingSent();

        $this->assertNotNull($defaults['provider_account']);
        $this->assertSame(PaymentProviderAccount::STATUS_PENDING_PROVIDER_ACCOUNT, $defaults['provider_account']->status);
        $this->assertSame(PaymentProviderAccount::ACCOUNT_TYPE_OWNED, $defaults['provider_account']->provider_account_type);
        $this->assertSame('pending-xendit-store-'.$store->id, $defaults['provider_account']->provider_account_id);
    }

    public function test_store_bootstrap_materializes_default_plan_rates_without_duplication(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);

        $plan = SubscriptionPlan::query()
            ->where('code', SubscriptionPlan::DEFAULT_CODE)
            ->firstOrFail();
        $configuredCodes = config('services.xendit.owned_payment_method_codes');

        $this->assertCount(count($configuredCodes), $plan->fresh()->paymentMethodRates);

        foreach ($configuredCodes as $code) {
            $this->assertDatabaseHas('subscription_plan_payment_method_rates', [
                'subscription_plan_id' => $plan->id,
                'method_code' => $code,
                'commission_percent' => '5.00',
            ]);
        }

        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);

        $this->assertCount(count($configuredCodes), $plan->fresh()->paymentMethodRates);
    }

    public function test_store_bootstrap_materializes_the_current_active_plan_rates_without_touching_other_active_plans(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku-pro');
        $configuredCodes = config('services.xendit.owned_payment_method_codes');

        $assignedPlan = SubscriptionPlan::query()->create([
            'code' => 'pro_store_bootstrap',
            'name' => 'Pro Store Bootstrap',
            'billing_interval' => 'monthly',
            'currency' => 'IDR',
            'trial_days' => 14,
            'intro_duration_months' => 1,
            'intro_monthly_amount' => 20000,
            'standard_monthly_amount' => 129000,
            'prepay_3_discount_bps' => 0,
            'prepay_6_discount_bps' => 500,
            'prepay_12_discount_bps' => 1000,
            'is_active' => true,
        ]);

        $otherActivePlan = SubscriptionPlan::query()->create([
            'code' => 'other_store_bootstrap',
            'name' => 'Other Store Bootstrap',
            'billing_interval' => 'monthly',
            'currency' => 'IDR',
            'trial_days' => 14,
            'intro_duration_months' => 1,
            'intro_monthly_amount' => 22000,
            'standard_monthly_amount' => 149000,
            'prepay_3_discount_bps' => 0,
            'prepay_6_discount_bps' => 500,
            'prepay_12_discount_bps' => 1000,
            'is_active' => true,
        ]);

        $subscription = app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);
        $subscription->forceFill([
            'subscription_plan_id' => $assignedPlan->id,
        ])->save();

        SubscriptionPlanPaymentMethodRate::query()
            ->where('subscription_plan_id', $assignedPlan->id)
            ->delete();

        SubscriptionPlanPaymentMethodRate::query()
            ->where('subscription_plan_id', $otherActivePlan->id)
            ->delete();

        app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true);

        $this->assertCount(count($configuredCodes), $assignedPlan->fresh()->paymentMethodRates);
        $this->assertCount(0, $otherActivePlan->fresh()->paymentMethodRates);
    }

    public function test_payment_account_status_page_renders_correctly(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->submitFullOnboarding($merchant, $store)
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        $response = $this->actingAs($merchant)->get('/admin/settings/payments/onboarding/status');

        $response
            ->assertOk()
            ->assertSee('Onboarding status')
            ->assertSee('Review the current approval state of your payment account.')
            ->assertSee('Current status')
            ->assertSee('Submitted business profile')
            ->assertSee('Provider display note')
            ->assertSee('Actions')
            ->assertSee('Pending for approval')
            ->assertSee('Tokoku Commerce')
            ->assertSee('payments@tokoku.test')
            ->assertSee('platform/master legal name instead of your business name')
            ->assertSee('Shopindy Master');
    }

    public function test_payments_page_marks_checkout_not_ready_when_no_payment_methods_are_currently_available(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $store->forceFill(['status' => 'published'])->save();
        $this->activatePaymentAccountForAdminStore($store);

        $this->actingAs($merchant)
            ->get('/admin/settings/payments')
            ->assertOk()
            ->assertSee('No payment methods are currently available')
            ->assertSee('Belum siap');
    }

    public function test_domains_overview_page_renders_correctly(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::query()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $warningDomain = ManagedDomain::query()->create([
            'store_id' => $store->id,
            'domain_name' => 'renewal.brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-456',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
            'registration_expires_at' => now()->addDays(14),
        ]);

        ManagedDomainBillingCycle::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $warningDomain->id,
            'cycle_type' => 'renewal',
            'period_start_at' => now()->subDays(351),
            'period_end_at' => now()->addDays(14),
            'renewal_due_at' => now()->addDays(7),
            'reminder_status' => 'pending',
            'billing_status' => 'open',
            'retry_count' => 0,
            'last_retry_at' => null,
            'next_retry_at' => null,
            'closed_at' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'managed_domain_id' => $managedDomain->id,
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'shop.tokoku.test',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => false,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'Expiring soon for renewal.brand.com',
            'body' => 'renewal.brand.com will expire on '.now()->addDays(14)->format('d M Y').'.',
            'target_type' => ManagedDomain::class,
            'target_id' => $warningDomain->id,
            'dedupe_key' => 'test:merchant-alert-summary:renewal-brand',
            'payload_json' => [
                'variables' => [
                    'domain_name' => 'renewal.brand.com',
                    'expiry_date' => now()->addDays(14)->format('d M Y'),
                ],
            ],
            'status' => NotificationOutbox::STATUS_PENDING,
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);

        $response = $this->actingAs($merchant)->get('/admin/settings/domains');

        $response
            ->assertOk()
            ->assertSee('Domain')
            ->assertSee('Kelola domain etalase dan kesiapan DNS.')
            ->assertSee('Back to Settings')
            ->assertSee('/admin/settings', false)
            ->assertSee('Add domain')
            ->assertSee('Primary domain')
            ->assertSee('tokoku.localhost')
            ->assertSee('Active')
            ->assertSee('Domain health')
            ->assertSee('Needs attention')
            ->assertSee('2 attention signals need review')
            ->assertSee('Connected domains')
            ->assertSee('3 connected, 2 alias')
            ->assertSee('2 aliases')
            ->assertSee('Use your Shopindy identity domain')
            ->assertSee('Buy a domain from Shopindy')
            ->assertSee('Connect a domain you already own')
            ->assertSee('Use identity domain')
            ->assertSee('Browse domains')
            ->assertSee('Connect domain')
            ->assertSee('Your identity domain remains attached to the store, while active custom domains and aliases redirect to the current primary storefront domain.')
            ->assertSee('Connected domains')
            ->assertSee('Identity domain')
            ->assertSee('Shopindy domain')
            ->assertSee('Purchased through Shopindy')
            ->assertSee('External domain')
            ->assertSee('Connected external domain')
            ->assertSee('Verification required')
            ->assertSee('brand.com')
            ->assertSee('shop.tokoku.test')
            ->assertDontSee('Domains overview')
            ->assertDontSee('Redirect behavior')
            ->assertDontSee('Risk summary')
            ->assertDontSee('Lifecycle warnings')
            ->assertDontSee('Next steps')
            ->assertDontSee('How do you want customers to reach your store?')
            ->assertDontSee($warningDomain->domain_name)
            ->assertDontSee('Expiring soon for renewal.brand.com');
    }

    public function test_domains_overview_page_does_not_promote_historical_notifications_to_current_alerts(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::query()->create([
            'store_id' => $store->id,
            'domain_name' => 'resolved.brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-789',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'Resolved historical alert',
            'body' => 'This is a historical notification for resolved.brand.com.',
            'target_type' => ManagedDomain::class,
            'target_id' => $managedDomain->id,
            'dedupe_key' => 'test:historical-alert:resolved-brand',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $managedDomain->domain_name,
                    'expiry_date' => now()->addDays(14)->format('d M Y'),
                ],
            ],
            'status' => NotificationOutbox::STATUS_SENT,
            'sent_at' => now(),
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains')
            ->assertOk()
            ->assertSee('Connected domains')
            ->assertSee('Domain health')
            ->assertSee('All good')
            ->assertSee('No attention needed')
            ->assertDontSee('Risk summary')
            ->assertDontSee('Needs attention')
            ->assertDontSee('0 total attention signals are currently tracked.')
            ->assertDontSee('Current live alert')
            ->assertDontSee('Historical notification context')
            ->assertDontSee('Notification signals')
            ->assertDontSee('Merchant alert summary');
    }

    public function test_domains_overview_page_treats_dns_drift_and_fallback_notifications_as_open_alerts(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $managedDomain = ManagedDomain::query()->create([
            'store_id' => $store->id,
            'domain_name' => 'healthy.brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-healthy-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'DNS drift detected for healthy.brand.com',
            'body' => 'healthy.brand.com no longer matches the managed DNS defaults.',
            'target_type' => ManagedDomain::class,
            'target_id' => $managedDomain->id,
            'dedupe_key' => 'test:dns-alert:healthy-brand',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $managedDomain->domain_name,
                ],
            ],
            'status' => NotificationOutbox::STATUS_PENDING,
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);

        $fallbackDomain = ManagedDomain::query()->create([
            'store_id' => $store->id,
            'domain_name' => 'fallback.brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-fallback-456',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_IDENTITY_FALLBACK_RESTORED,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'Identity fallback restored for fallback.brand.com',
            'body' => 'fallback.brand.com is currently serving through identity fallback routing.',
            'target_type' => ManagedDomain::class,
            'target_id' => $fallbackDomain->id,
            'dedupe_key' => 'test:open-alerts:fallback-brand',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $fallbackDomain->domain_name,
                ],
            ],
            'status' => NotificationOutbox::STATUS_PROCESSING,
            'queued_at' => now()->addMinute(),
            'attempt_count' => 0,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'Historical expiring soon alert',
            'body' => 'healthy.brand.com was previously flagged for expiry.',
            'target_type' => ManagedDomain::class,
            'target_id' => $managedDomain->id,
            'dedupe_key' => 'test:dns-alert:healthy-brand-historical',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $managedDomain->domain_name,
                ],
            ],
            'status' => NotificationOutbox::STATUS_SENT,
            'sent_at' => now()->addMinute(),
            'processing_started_at' => now(),
            'queued_at' => now()->addMinute(),
            'attempt_count' => 0,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_EXPIRING_SOON,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'Cancelled historical expiring soon alert',
            'body' => 'healthy.brand.com had a cancelled historical alert.',
            'target_type' => ManagedDomain::class,
            'target_id' => $managedDomain->id,
            'dedupe_key' => 'test:dns-alert:healthy-brand-cancelled',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $managedDomain->domain_name,
                ],
            ],
            'status' => NotificationOutbox::STATUS_CANCELLED,
            'cancelled_at' => now()->addMinutes(2),
            'queued_at' => now()->addMinutes(2),
            'attempt_count' => 0,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains')
            ->assertOk()
            ->assertSee('Connected domains')
            ->assertSee('Domain health')
            ->assertSee('Needs attention')
            ->assertSee('2 attention signals need review')
            ->assertDontSee('Risk summary')
            ->assertDontSee('DNS drift detected')
            ->assertDontSee('Fallback serving')
            ->assertDontSee('Identity fallback restored')
            ->assertDontSee('total attention signals are currently tracked.')
            ->assertDontSee('Notification signals')
            ->assertDontSee('DNS drift detected (1)')
            ->assertDontSee('Identity fallback restored (1)')
            ->assertDontSee('Current live alert')
            ->assertDontSee('Historical notification context');
    }

    public function test_domains_overview_page_counts_lifecycle_and_active_dns_alerts_together(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $warningDomain = ManagedDomain::query()->create([
            'store_id' => $store->id,
            'domain_name' => 'renewal.brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-warning-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
            'registration_expires_at' => now()->addDays(14),
        ]);

        ManagedDomainBillingCycle::query()->create([
            'store_id' => $store->id,
            'managed_domain_id' => $warningDomain->id,
            'cycle_type' => 'renewal',
            'period_start_at' => now()->subDays(351),
            'period_end_at' => now()->addDays(14),
            'renewal_due_at' => now()->addDays(7),
            'reminder_status' => 'pending',
            'billing_status' => 'open',
            'retry_count' => 0,
            'last_retry_at' => null,
            'next_retry_at' => null,
            'closed_at' => null,
        ]);

        $dnsAlertDomain = ManagedDomain::query()->create([
            'store_id' => $store->id,
            'domain_name' => 'healthy.brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-dns-456',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        NotificationOutbox::query()->create([
            'store_id' => $store->id,
            'event_key' => NotificationOutbox::EVENT_DOMAIN_DNS_DRIFT_DETECTED,
            'audience' => NotificationOutbox::AUDIENCE_MERCHANT,
            'channel' => NotificationOutbox::CHANNEL_EMAIL,
            'language' => 'id',
            'recipient' => $store->contact_email,
            'subject' => 'DNS drift detected for healthy.brand.com',
            'body' => 'healthy.brand.com no longer matches the managed DNS defaults.',
            'target_type' => ManagedDomain::class,
            'target_id' => $dnsAlertDomain->id,
            'dedupe_key' => 'test:mixed-alerts:healthy-brand',
            'payload_json' => [
                'variables' => [
                    'domain_name' => $dnsAlertDomain->domain_name,
                ],
            ],
            'status' => NotificationOutbox::STATUS_PENDING,
            'queued_at' => now(),
            'attempt_count' => 0,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains')
            ->assertOk()
            ->assertSee('Connected domains')
            ->assertSee('Domain health')
            ->assertSee('Needs attention')
            ->assertSee('2 attention signals need review')
            ->assertDontSee('Risk summary')
            ->assertDontSee('2 total attention signals are currently tracked.')
            ->assertDontSee('Notification signals')
            ->assertDontSee('DNS drift detected (1)')
            ->assertDontSee('Renewal due')
            ->assertDontSee($warningDomain->domain_name)
            ->assertDontSee('DNS drift detected')
            ->assertDontSee('Current live alert')
            ->assertDontSee('Historical notification context');
    }

    public function test_active_custom_domain_does_not_show_retry_verification_action(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/domains')
            ->assertOk()
            ->assertSee('brand.com')
            ->assertSee('Remove')
            ->assertDontSee('Retry verification');
    }

    public function test_add_custom_domain_flow_redirects_to_domain_setup_page(): void
    {
        Queue::fake();

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $response = $this->actingAs($merchant)->post('/admin/settings/domains', [
            'domain' => 'tokoku.test',
        ]);

        $domain = StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('hostname', 'tokoku.test')
            ->firstOrFail();

        $response
            ->assertRedirect('/admin/settings/domains/'.$domain->id)
            ->assertSessionHas('status', 'Domain added. Complete the DNS setup to activate it.');

        $this->assertSame(StoreDomain::TYPE_CUSTOM, $domain->type);
        $this->assertSame(StoreDomain::STATUS_PENDING_DNS, $domain->status);
        $this->assertFalse($domain->is_primary);

        Queue::assertPushed(VerifyExternalDomainReadinessJob::class, fn (VerifyExternalDomainReadinessJob $job): bool => $job->storeDomainId === $domain->id);
    }

    public function test_add_custom_domain_page_uses_apex_only_guidance(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        app(ManagedDomainInfrastructureSettingsService::class)->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets_json' => "[\n    \"203.0.113.10\"\n]\n",
            'apex_ipv6_targets_json' => "[]\n",
            'default_primary_host' => 'apex',
            'state_hash' => app(ManagedDomainInfrastructureSettingsService::class)->stateHash(),
        ], User::factory()->platformAdmin()->create());

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/add')
            ->assertOk()
            ->assertSee('Connect existing domain')
            ->assertSee('yourbrand.com')
            ->assertSee('Enter the root domain you already own and want to connect to Shopindy.')
            ->assertSee('You will add apex/root records for @ plus a www CNAME during DNS setup.')
            ->assertSee('DNS records you will add')
            ->assertSee('A')
            ->assertSee('@')
            ->assertSee('203.0.113.10')
            ->assertSee('CNAME')
            ->assertSee('www')
            ->assertSee('stores.shopindy.com')
            ->assertDontSee('shop.yourdomain.com')
            ->assertDontSee('subdomain');
    }

    public function test_add_custom_domain_flow_rejects_subdomain_input_under_the_apex_contract(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->from('/admin/settings/domains/add')
            ->post('/admin/settings/domains', [
                'domain' => 'shop.tokoku.test',
            ])
            ->assertRedirect('/admin/settings/domains/add')
            ->assertSessionHasErrors([
                'domain' => 'Enter a valid root domain such as yourbrand.com.',
            ]);

        $this->assertDatabaseMissing('store_domains', [
            'hostname' => 'shop.tokoku.test',
            'type' => StoreDomain::TYPE_CUSTOM,
        ]);
    }

    public function test_add_custom_domain_flow_releases_stale_pending_dns_claims_from_other_stores(): void
    {
        Queue::fake();

        config()->set('services.domain_claims.pending_ttl_minutes', 30);

        $oldMerchant = User::factory()->create();
        $oldStore = $this->createStoreForUser($oldMerchant, 'oldtokoku');
        $merchant = User::factory()->create();
        $newStore = $this->createStoreForUser($merchant, 'tokoku');

        $staleDomain = StoreDomain::query()->create([
            'store_id' => $oldStore->id,
            'hostname' => 'tokoku.test',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);
        $staleDomain->forceFill([
            'created_at' => now()->subMinutes(45),
            'updated_at' => now()->subMinutes(45),
        ])->save();

        $response = $this->actingAs($merchant)->post('/admin/settings/domains', [
            'domain' => 'tokoku.test',
        ]);

        $newDomain = StoreDomain::query()
            ->where('hostname', 'tokoku.test')
            ->firstOrFail();

        $response->assertRedirect('/admin/settings/domains/'.$newDomain->id);

        $this->assertNotSame($staleDomain->id, $newDomain->id);
        $this->assertSame($newStore->id, $newDomain->store_id);
        $this->assertDatabaseMissing('store_domains', [
            'id' => $staleDomain->id,
        ]);

        Queue::assertPushed(VerifyExternalDomainReadinessJob::class, fn (VerifyExternalDomainReadinessJob $job): bool => $job->storeDomainId === $newDomain->id);
    }

    public function test_add_custom_domain_flow_accepts_a_valid_multi_label_registrable_root_domain(): void
    {
        Queue::fake();

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $response = $this->actingAs($merchant)->post('/admin/settings/domains', [
            'domain' => 'tokoku.co.id',
        ]);

        $domain = StoreDomain::query()
            ->where('store_id', $store->id)
            ->where('hostname', 'tokoku.co.id')
            ->firstOrFail();

        $response
            ->assertRedirect('/admin/settings/domains/'.$domain->id)
            ->assertSessionHas('status', 'Domain added. Complete the DNS setup to activate it.');

        $this->assertTrue($domain->is_apex);
        $this->assertSame(StoreDomain::STATUS_PENDING_DNS, $domain->status);

        Queue::assertPushed(VerifyExternalDomainReadinessJob::class, fn (VerifyExternalDomainReadinessJob $job): bool => $job->storeDomainId === $domain->id);
    }

    public function test_add_custom_domain_flow_rejects_a_subdomain_under_a_multi_label_public_suffix(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->from('/admin/settings/domains/add')
            ->post('/admin/settings/domains', [
                'domain' => 'shop.tokoku.co.id',
            ])
            ->assertRedirect('/admin/settings/domains/add')
            ->assertSessionHasErrors([
                'domain' => 'Enter a valid root domain such as yourbrand.com.',
            ]);

        $this->assertDatabaseMissing('store_domains', [
            'hostname' => 'shop.tokoku.co.id',
            'type' => StoreDomain::TYPE_CUSTOM,
        ]);
    }

    public function test_domain_detail_page_renders_correctly(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku.test',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        app(ManagedDomainInfrastructureSettingsService::class)->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets_json' => "[\n    \"203.0.113.10\"\n]\n",
            'apex_ipv6_targets_json' => "[]\n",
            'default_primary_host' => 'apex',
            'state_hash' => app(ManagedDomainInfrastructureSettingsService::class)->stateHash(),
        ], User::factory()->platformAdmin()->create());

        $this->actingAs($merchant)
            ->get('/admin/settings/domains/'.$domain->id)
            ->assertOk()
            ->assertSee('Domain setup')
            ->assertSee('Back to Domains')
            ->assertSee('/admin/settings/domains', false)
            ->assertSee('Connected external domain')
            ->assertSee('DNS health')
            ->assertSee('Verification required')
            ->assertSee('Support & next steps')
            ->assertSee('Required DNS setup')
            ->assertSee('@')
            ->assertSee('203.0.113.10')
            ->assertSee('CNAME')
            ->assertSee('www')
            ->assertSee('stores.shopindy.com')
            ->assertSee('tokoku.test');
    }

    public function test_byo_domain_instructions_show_apex_and_www_targets(): void
    {
        $store = Store::factory()->create();
        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        app(ManagedDomainInfrastructureSettingsService::class)->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets_json' => "[\n    \"203.0.113.10\"\n]\n",
            'apex_ipv6_targets_json' => "[]\n",
            'default_primary_host' => 'apex',
            'state_hash' => app(ManagedDomainInfrastructureSettingsService::class)->stateHash(),
        ], User::factory()->platformAdmin()->create());

        $instructions = app(StoreDomainManagementService::class)->dnsInstructions($domain);

        $this->assertSame('Set the apex and www records exactly as shown, then retry verification.', $instructions['description']);
        $this->assertSame('@', $instructions['records'][0]['host']);
        $this->assertSame('203.0.113.10', $instructions['records'][0]['value']);
        $this->assertSame('www', $instructions['records'][1]['host']);
        $this->assertSame('stores.shopindy.com', $instructions['records'][1]['value']);
    }

    public function test_legacy_non_apex_custom_domain_gets_coherent_non_apex_dns_instructions(): void
    {
        $store = Store::factory()->create();
        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'shop.brand.co.id',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => false,
        ]);

        app(ManagedDomainInfrastructureSettingsService::class)->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets_json' => "[\n    \"203.0.113.10\"\n]\n",
            'apex_ipv6_targets_json' => "[]\n",
            'default_primary_host' => 'apex',
            'state_hash' => app(ManagedDomainInfrastructureSettingsService::class)->stateHash(),
        ], User::factory()->platformAdmin()->create());

        $instructions = app(StoreDomainManagementService::class)->dnsInstructions($domain);

        $this->assertSame('Legacy DNS setup', $instructions['title']);
        $this->assertSame('Update the existing host record exactly as shown, then retry verification.', $instructions['description']);
        $this->assertSame([
            [
                'type' => 'CNAME',
                'host' => 'shop',
                'value' => 'stores.shopindy.com',
                'ttl' => 'Auto',
                'note' => 'Legacy non-apex domains should point this host to the shared Shopindy storefront hostname.',
            ],
        ], $instructions['records']);
    }

    public function test_missing_domain_infrastructure_settings_return_a_safe_support_payload(): void
    {
        $store = Store::factory()->create();
        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        $instructions = app(StoreDomainManagementService::class)->dnsInstructions($domain);

        $this->assertSame('DNS setup unavailable', $instructions['title']);
        $this->assertSame('DNS targets are temporarily unavailable. Contact support before updating your DNS records.', $instructions['description']);
        $this->assertSame([
            [
                'type' => 'Support',
                'host' => '-',
                'value' => 'merchant-support@shopindy.test',
                'ttl' => '-',
                'note' => 'Shopindy domain infrastructure targets are missing or invalid. Contact support so we can confirm the correct DNS records for your store.',
            ],
        ], $instructions['records']);
    }

    public function test_partially_corrupt_domain_infrastructure_settings_return_a_safe_support_payload(): void
    {
        $store = Store::factory()->create();
        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        app(ManagedDomainInfrastructureSettingsService::class)->updateSettings([
            'storefront_hostname' => 'stores.shopindy.com',
            'apex_ipv4_targets_json' => "[\n    \"203.0.113.10\"\n]\n",
            'apex_ipv6_targets_json' => "[]\n",
            'default_primary_host' => 'apex',
            'state_hash' => app(ManagedDomainInfrastructureSettingsService::class)->stateHash(),
        ], User::factory()->platformAdmin()->create());

        SystemSetting::query()
            ->where('key', 'domain_infra.apex_ipv4_targets')
            ->update([
                'value' => "[\n    \"203.0.113.10\",\n    \"not-an-ip\"\n]\n",
            ]);

        $this->assertTrue(app(ManagedDomainInfrastructureSettingsService::class)->requiresRepair());

        $instructions = app(StoreDomainManagementService::class)->dnsInstructions($domain);

        $this->assertSame('DNS setup unavailable', $instructions['title']);
        $this->assertSame('DNS targets are temporarily unavailable. Contact support before updating your DNS records.', $instructions['description']);
        $this->assertSame([
            [
                'type' => 'Support',
                'host' => '-',
                'value' => 'merchant-support@shopindy.test',
                'ttl' => '-',
                'note' => 'Shopindy domain infrastructure targets are missing or invalid. Contact support so we can confirm the correct DNS records for your store.',
            ],
        ], $instructions['records']);
    }

    public function test_retry_verification_routes_byo_domains_through_the_readiness_service_boundary(): void
    {
        $store = Store::factory()->create();
        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        $boundary = \Mockery::mock(ExternalDomainReadinessService::class);
        $boundary->shouldReceive('verify')
            ->once()
            ->withArgs(fn (StoreDomain $candidate): bool => $candidate->is($domain))
            ->andReturn($domain);

        $this->app->instance(ExternalDomainReadinessService::class, $boundary);

        $verified = app(ExternalDomainConnectionService::class)->verify($domain);

        $this->assertTrue($verified->is($domain));
        $this->assertDatabaseHas('store_domains', [
            'id' => $domain->id,
            'status' => StoreDomain::STATUS_PENDING_DNS,
        ]);

        $this->app->forgetInstance(ExternalDomainReadinessService::class);
        $this->app->forgetInstance(ExternalDomainConnectionService::class);
    }

    public function test_domain_write_actions_are_rate_limited(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->actingAs($merchant)->post('/admin/settings/domains', [
                'domain' => 'not-a-root-domain',
            ]);
        }

        $this->actingAs($merchant)
            ->post('/admin/settings/domains', [
                'domain' => 'another-invalid-domain',
            ])
            ->assertTooManyRequests();
    }

    public function test_retry_verification_does_not_route_managed_linked_custom_domains_through_byo_readiness(): void
    {
        $store = Store::factory()->create();
        $managedDomain = ManagedDomain::factory()->create([
            'store_id' => $store->id,
            'domain_name' => 'brand.com',
            'registrar_provider' => 'resellercamp',
            'registrar_domain_id' => 'rc-boundary-123',
            'lifecycle_status' => 'active',
            'is_storefront_ready' => true,
        ]);

        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'managed_domain_id' => $managedDomain->id,
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        $boundary = \Mockery::mock(ExternalDomainReadinessService::class);
        $boundary->shouldNotReceive('verify');

        $this->app->instance(ExternalDomainReadinessService::class, $boundary);

        app(ExternalDomainConnectionService::class)->verify($domain);

        $this->assertDatabaseHas('store_domains', [
            'id' => $domain->id,
            'managed_domain_id' => $managedDomain->id,
            'status' => StoreDomain::STATUS_PENDING_DNS,
        ]);
        $this->assertDatabaseMissing('store_domains', [
            'store_id' => $store->id,
            'hostname' => 'www.brand.com',
            'managed_domain_id' => null,
        ]);
    }

    public function test_byo_apex_domain_stays_pending_ssl_until_apex_and_www_are_both_ready(): void
    {
        $store = Store::factory()->create();
        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        $readiness = \Mockery::mock(ManagedDomainReadinessService::class);
        $readiness->shouldReceive('evaluate')
            ->once()
            ->with('brand.com', 'www.brand.com')
            ->andReturn([
                'apex_ready' => true,
                'www_ready' => false,
                'ssl_ready' => false,
                'overall_status' => 'pending_ssl',
            ]);

        $verified = (new ExternalDomainReadinessService($readiness))->verify($domain);

        $this->assertSame(StoreDomain::STATUS_PENDING_SSL, $verified->status);
        $this->assertDatabaseMissing('store_domains', [
            'store_id' => $store->id,
            'hostname' => 'www.brand.com',
        ]);
    }

    public function test_byo_retry_refreshes_last_checked_timestamp_even_when_status_stays_pending_ssl(): void
    {
        $store = Store::factory()->create();
        $checkedAt = now()->subDay();
        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
            'updated_at' => $checkedAt,
        ]);

        $readiness = \Mockery::mock(ManagedDomainReadinessService::class);
        $readiness->shouldReceive('evaluate')
            ->once()
            ->with('brand.com', 'www.brand.com')
            ->andReturn([
                'apex_ready' => true,
                'www_ready' => false,
                'ssl_ready' => false,
                'overall_status' => 'pending_ssl',
            ]);

        $verified = (new ExternalDomainReadinessService($readiness))->verify($domain);

        $this->assertSame(StoreDomain::STATUS_PENDING_SSL, $verified->status);
        $this->assertNotNull($verified->updated_at);
        $this->assertTrue($verified->updated_at->gt($checkedAt));
    }

    public function test_byo_apex_domain_materializes_active_www_host_and_becomes_primary_when_identity_primary_is_still_active(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $identityDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => true,
        ]);

        $readiness = \Mockery::mock(ManagedDomainReadinessService::class);
        $readiness->shouldReceive('evaluate')
            ->once()
            ->with('brand.com', 'www.brand.com')
            ->andReturn([
                'apex_ready' => true,
                'www_ready' => true,
                'ssl_ready' => true,
                'overall_status' => 'ready',
            ]);

        $verified = (new ExternalDomainReadinessService($readiness))->verify($domain);

        $this->assertSame(StoreDomain::STATUS_ACTIVE, $verified->status);
        $this->assertTrue($verified->is_primary);
        $this->assertFalse($identityDomain->fresh()->is_primary);
        $this->assertDatabaseHas('store_domains', [
            'store_id' => $store->id,
            'hostname' => 'www.brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_primary' => false,
            'is_apex' => false,
        ]);
    }

    public function test_byo_apex_domain_becomes_primary_when_identity_domain_is_still_primary_after_readiness_completes(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        $readiness = \Mockery::mock(ManagedDomainReadinessService::class);
        $readiness->shouldReceive('evaluate')
            ->once()
            ->with('brand.com', 'www.brand.com')
            ->andReturn([
                'apex_ready' => true,
                'www_ready' => true,
                'ssl_ready' => true,
                'overall_status' => 'ready',
            ]);

        $verified = (new ExternalDomainReadinessService($readiness))->verify($domain);

        $this->assertSame(StoreDomain::STATUS_ACTIVE, $verified->status);
        $this->assertTrue($verified->fresh()->is_primary);
        $this->assertDatabaseHas('store_domains', [
            'store_id' => $store->id,
            'hostname' => 'tokoku.localhost',
            'is_primary' => false,
        ]);
    }

    public function test_byo_apex_domain_does_not_replace_an_existing_active_custom_primary_when_readiness_completes(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $existingPrimary = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'live-brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        $readiness = \Mockery::mock(ManagedDomainReadinessService::class);
        $readiness->shouldReceive('evaluate')
            ->once()
            ->with('brand.com', 'www.brand.com')
            ->andReturn([
                'apex_ready' => true,
                'www_ready' => true,
                'ssl_ready' => true,
                'overall_status' => 'ready',
            ]);

        $verified = (new ExternalDomainReadinessService($readiness))->verify($domain);

        $this->assertSame(StoreDomain::STATUS_ACTIVE, $verified->status);
        $this->assertFalse($verified->fresh()->is_primary);
        $this->assertTrue($existingPrimary->fresh()->is_primary);
    }

    public function test_byo_pending_retry_keeps_the_existing_active_identity_primary_when_multiple_identity_hosts_exist(): void
    {
        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        $legacyIdentityDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $currentIdentityPrimary = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku.shopindy.test',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_SSL,
            'is_apex' => true,
        ]);

        $readiness = \Mockery::mock(ManagedDomainReadinessService::class);
        $readiness->shouldReceive('evaluate')
            ->once()
            ->with('brand.com', 'www.brand.com')
            ->andReturn([
                'apex_ready' => false,
                'www_ready' => false,
                'ssl_ready' => false,
                'overall_status' => 'pending_dns',
            ]);

        $verified = (new ExternalDomainReadinessService($readiness))->verify($domain);

        $this->assertSame(StoreDomain::STATUS_PENDING_DNS, $verified->status);
        $this->assertFalse($legacyIdentityDomain->fresh()->is_primary);
        $this->assertTrue($currentIdentityPrimary->fresh()->is_primary);
    }

    public function test_managed_domain_readiness_treats_https_redirects_to_the_expected_domain_pair_as_ready(): void
    {
        $dns = $this->dnsLookupFor([
            'brand.com' => [
                'ipv4' => ['203.0.113.10'],
                'ipv6' => [],
                'cname' => [],
            ],
            'www.brand.com' => [
                'ipv4' => [],
                'ipv6' => [],
                'cname' => ['stores.shopindy.com'],
            ],
        ]);
        $infrastructure = $this->domainInfrastructure();

        Http::shouldReceive('connectTimeout')->twice()->with(5)->andReturnSelf();
        Http::shouldReceive('timeout')->twice()->with(5)->andReturnSelf();
        Http::shouldReceive('withoutRedirecting')->twice()->andReturnSelf();
        Http::shouldReceive('get')
            ->once()
            ->with('https://brand.com')
            ->andReturn(new \Illuminate\Http\Client\Response(
                new Response(200)
            ));
        Http::shouldReceive('get')
            ->once()
            ->with('https://www.brand.com')
            ->andReturn(new \Illuminate\Http\Client\Response(
                new Response(301, [
                    'Location' => 'https://brand.com',
                ])
            ));

        $evaluation = (new ManagedDomainReadinessService($dns, $infrastructure))->evaluate('brand.com', 'www.brand.com');

        $this->assertTrue($evaluation['apex_ready']);
        $this->assertTrue($evaluation['www_ready']);
        $this->assertTrue($evaluation['ssl_ready']);
        $this->assertSame('ready', $evaluation['overall_status']);
    }

    public function test_managed_domain_readiness_rejects_redirects_to_unrelated_hosts_or_non_https_targets(): void
    {
        $dns = $this->dnsLookupFor([
            'brand.com' => [
                'ipv4' => ['203.0.113.10'],
                'ipv6' => [],
                'cname' => [],
            ],
            'www.brand.com' => [
                'ipv4' => [],
                'ipv6' => [],
                'cname' => ['stores.shopindy.com'],
            ],
            'brand.test' => [
                'ipv4' => ['203.0.113.10'],
                'ipv6' => [],
                'cname' => [],
            ],
            'www.brand.test' => [
                'ipv4' => [],
                'ipv6' => [],
                'cname' => ['stores.shopindy.com'],
            ],
        ]);
        $infrastructure = $this->domainInfrastructure();

        Http::shouldReceive('connectTimeout')->times(4)->with(5)->andReturnSelf();
        Http::shouldReceive('timeout')->times(4)->with(5)->andReturnSelf();
        Http::shouldReceive('withoutRedirecting')->times(4)->andReturnSelf();
        Http::shouldReceive('get')
            ->once()
            ->with('https://brand.com')
            ->andReturn(new \Illuminate\Http\Client\Response(
                new Response(302, [
                    'Location' => 'https://evil.example.com',
                ])
            ));
        Http::shouldReceive('get')
            ->once()
            ->with('https://www.brand.com')
            ->andReturn(new \Illuminate\Http\Client\Response(
                new Response(200)
            ));
        Http::shouldReceive('get')
            ->once()
            ->with('https://brand.test')
            ->andReturn(new \Illuminate\Http\Client\Response(
                new Response(302, [
                    'Location' => 'http://www.brand.test',
                ])
            ));
        Http::shouldReceive('get')
            ->once()
            ->with('https://www.brand.test')
            ->andReturn(new \Illuminate\Http\Client\Response(
                new Response(200)
            ));

        $readiness = new ManagedDomainReadinessService($dns, $infrastructure);
        $unrelatedRedirect = $readiness->evaluate('brand.com', 'www.brand.com');
        $nonHttpsRedirect = $readiness->evaluate('brand.test', 'www.brand.test');

        $this->assertFalse($unrelatedRedirect['apex_ready']);
        $this->assertTrue($unrelatedRedirect['www_ready']);
        $this->assertSame('pending_ssl', $unrelatedRedirect['overall_status']);

        $this->assertFalse($nonHttpsRedirect['apex_ready']);
        $this->assertTrue($nonHttpsRedirect['www_ready']);
        $this->assertSame('pending_ssl', $nonHttpsRedirect['overall_status']);
    }

    public function test_managed_domain_readiness_rejects_successful_https_when_dns_does_not_point_to_shopindy(): void
    {
        $dns = $this->dnsLookupFor([
            'youtube.com' => [
                'ipv4' => ['142.250.4.93'],
                'ipv6' => [],
                'cname' => [],
            ],
            'www.youtube.com' => [
                'ipv4' => [],
                'ipv6' => [],
                'cname' => ['youtube-ui.l.google.com'],
            ],
        ]);
        $infrastructure = $this->domainInfrastructure();

        Http::shouldReceive('connectTimeout')->never();
        Http::shouldReceive('timeout')->never();
        Http::shouldReceive('withoutRedirecting')->never();
        Http::shouldReceive('get')->never();

        $evaluation = (new ManagedDomainReadinessService($dns, $infrastructure))->evaluate('youtube.com', 'www.youtube.com');

        $this->assertFalse($evaluation['apex_ready']);
        $this->assertFalse($evaluation['www_ready']);
        $this->assertFalse($evaluation['ssl_ready']);
        $this->assertSame('pending_dns', $evaluation['overall_status']);
    }

    public function test_healthy_byo_retry_with_a_canonical_redirect_keeps_an_active_primary_domain_active(): void
    {
        $dns = $this->dnsLookupFor([
            'brand.com' => [
                'ipv4' => ['203.0.113.10'],
                'ipv6' => [],
                'cname' => [],
            ],
            'www.brand.com' => [
                'ipv4' => [],
                'ipv6' => [],
                'cname' => ['stores.shopindy.com'],
            ],
        ]);
        $infrastructure = $this->domainInfrastructure();

        Http::shouldReceive('connectTimeout')->twice()->with(5)->andReturnSelf();
        Http::shouldReceive('timeout')->twice()->with(5)->andReturnSelf();
        Http::shouldReceive('withoutRedirecting')->twice()->andReturnSelf();
        Http::shouldReceive('get')
            ->once()
            ->with('https://brand.com')
            ->andReturn(new \Illuminate\Http\Client\Response(
                new Response(200)
            ));
        Http::shouldReceive('get')
            ->once()
            ->with('https://www.brand.com')
            ->andReturn(new \Illuminate\Http\Client\Response(
                new Response(301, [
                    'Location' => 'https://brand.com',
                ])
            ));

        $store = Store::factory()->create([
            'name' => 'Tokoku',
            'handle' => 'tokoku',
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'tokoku.localhost',
            'type' => StoreDomain::TYPE_IDENTITY,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $domain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => true,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => true,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'www.brand.com',
            'type' => StoreDomain::TYPE_CUSTOM,
            'managed_domain_id' => null,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $verified = (new ExternalDomainReadinessService(
            new ManagedDomainReadinessService($dns, $infrastructure),
        ))->verify($domain);

        $this->assertSame(StoreDomain::STATUS_ACTIVE, $verified->status);
        $this->assertTrue($verified->fresh()->is_primary);
        $this->assertDatabaseHas('store_domains', [
            'store_id' => $store->id,
            'hostname' => 'brand.com',
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('store_domains', [
            'store_id' => $store->id,
            'hostname' => 'www.brand.com',
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_primary' => false,
        ]);
    }

    public function test_only_active_domains_can_be_set_as_primary(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $pendingDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'shop.tokoku.test',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_PENDING_DNS,
            'is_apex' => false,
        ]);

        $this->actingAs($merchant)
            ->from('/admin/settings/domains/'.$pendingDomain->id)
            ->post('/admin/settings/domains/'.$pendingDomain->id.'/set-primary')
            ->assertRedirect('/admin/settings/domains/'.$pendingDomain->id)
            ->assertSessionHasErrors('domain');

        $this->assertDatabaseHas('store_domains', [
            'id' => $pendingDomain->id,
            'is_primary' => false,
        ]);

        $activeDomain = StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => 'live.tokoku.test',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $this->actingAs($merchant)
            ->post('/admin/settings/domains/'.$activeDomain->id.'/set-primary')
            ->assertRedirect('/admin/settings/domains')
            ->assertSessionHas('status', 'Primary domain updated.');

        $this->assertDatabaseHas('store_domains', [
            'id' => $activeDomain->id,
            'is_primary' => true,
        ]);
    }

    public function test_filament_admin_access_and_tenant_safety_remain_intact(): void
    {
        $noStoreUser = User::factory()->create();

        $this->actingAs($noStoreUser)
            ->get('/admin/settings/payments')
            ->assertRedirect('/admin/create-store');

        $owner = User::factory()->create();
        $ownerStore = $this->createStoreForUser($owner, 'tokoku');

        $otherMerchant = User::factory()->create();
        $otherStore = $this->createStoreForUser($otherMerchant, 'otherstore');

        $foreignDomain = StoreDomain::query()->create([
            'store_id' => $otherStore->id,
            'hostname' => 'shop.otherstore.test',
            'type' => StoreDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'status' => StoreDomain::STATUS_ACTIVE,
            'is_apex' => false,
        ]);

        $this->actingAs($owner)
            ->post('/admin/settings/domains/'.$foreignDomain->id.'/set-primary')
            ->assertNotFound();

        $this->assertDatabaseHas('store_domains', [
            'store_id' => $ownerStore->id,
            'hostname' => 'tokoku.localhost',
            'is_primary' => true,
        ]);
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

    private function submitFullOnboarding(User $merchant, Store $store)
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

    private function activatePaymentAccountForAdminStore(Store $store): PaymentProviderAccount
    {
        $providerAccount = app(EnsureStorePaymentCoreDefaultsService::class)
            ->ensureForStore($store, true)['provider_account'];

        $providerAccount->forceFill([
            'status' => PaymentProviderAccount::STATUS_ACTIVE,
            'onboarding_status' => PaymentProviderAccount::ONBOARDING_COMPLETED,
            'provider_status' => PaymentProviderAccount::PROVIDER_LIVE,
            'verification_status' => PaymentProviderAccount::VERIFICATION_VERIFIED,
            'payments_enabled' => true,
            'payouts_enabled' => true,
            'provider_next_action' => null,
            'missing_requirements_json' => [],
            'webhook_status' => PaymentProviderAccount::WEBHOOK_STATUS_PLATFORM_MANAGED,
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

        foreach ([MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO, MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO] as $documentType) {
            MerchantPaymentOnboardingDocument::query()->updateOrCreate(
                [
                    'payment_provider_account_id' => $providerAccount->id,
                    'document_type' => $documentType,
                ],
                [
                    'store_id' => $store->id,
                    'merchant_payment_onboarding_profile_id' => $profile->id,
                    'storage_disk' => 'local',
                    'storage_path' => 'merchant-payment-onboarding/'.$store->id.'/'.$documentType.'/verified.jpg',
                    'status' => MerchantPaymentOnboardingDocument::STATUS_VERIFIED,
                    'uploaded_at' => now(),
                    'submitted_at' => now(),
                    'verified_at' => now(),
                    'rejected_at' => null,
                    'rejection_reason' => null,
                    'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_NOT_SUBMITTED,
                ],
            );
        }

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
     * @param  list<string>|null  $methodCodes
     */
    private function seedReadySplitRulesForStore(Store $store, ?array $methodCodes = null): void
    {
        $methodCodes ??= config('services.xendit.owned_payment_method_codes');

        foreach ($methodCodes as $methodCode) {
            $this->seedSplitRuleForStore(
                $store,
                $methodCode,
                XenditSplitRule::STATUS_READY,
                'splitru_'.strtolower($methodCode).'_ready',
            );
        }
    }

    private function seedSplitRuleForStore(
        Store $store,
        string $methodCode,
        string $syncStatus,
        ?string $providerSplitRuleId = null,
        ?string $lastErrorMessage = null,
    ): void {
        app(EnsureStoreBillingDefaultsService::class)->ensureForStore($store);

        $commissionPercent = app(SubscriptionPlanPaymentMethodRateService::class)
            ->commissionPercentForStoreAndMethod($store, $methodCode);

        XenditSplitRule::query()->updateOrCreate([
            'provider_name' => XenditSplitRule::PROVIDER_NAME_XENDIT,
            'environment_key' => 'sandbox-master-account',
            'method_code' => $methodCode,
            'commission_percent' => $commissionPercent,
            'currency' => 'IDR',
            'destination_mode' => XenditSplitRule::DESTINATION_MODE_PLATFORM,
        ], [
            'provider_split_rule_id' => $providerSplitRuleId,
            'sync_status' => $syncStatus,
            'last_synced_at' => $syncStatus === XenditSplitRule::STATUS_READY ? now() : null,
            'last_error_message' => $lastErrorMessage,
        ]);
    }

    /**
     * @param  array<string, array{ipv4:list<string>,ipv6:list<string>,cname:list<string>}>  $recordsByHostname
     */
    private function dnsLookupFor(array $recordsByHostname): DnsRecordLookupService
    {
        $lookup = \Mockery::mock(DnsRecordLookupService::class);
        $lookup->shouldReceive('ipv4')
            ->andReturnUsing(fn (string $hostname): array => $recordsByHostname[$hostname]['ipv4'] ?? []);
        $lookup->shouldReceive('ipv6')
            ->andReturnUsing(fn (string $hostname): array => $recordsByHostname[$hostname]['ipv6'] ?? []);
        $lookup->shouldReceive('cname')
            ->andReturnUsing(fn (string $hostname): array => $recordsByHostname[$hostname]['cname'] ?? []);

        return $lookup;
    }

    private function domainInfrastructure(): ManagedDomainInfrastructureSettingsService
    {
        $infrastructure = \Mockery::mock(ManagedDomainInfrastructureSettingsService::class);
        $infrastructure->shouldReceive('requiresRepair')->andReturn(false);
        $infrastructure->shouldReceive('apexIpv4Targets')->andReturn(['203.0.113.10']);
        $infrastructure->shouldReceive('apexIpv6Targets')->andReturn([]);
        $infrastructure->shouldReceive('storefrontHostname')->andReturn('stores.shopindy.com');

        return $infrastructure;
    }
}
