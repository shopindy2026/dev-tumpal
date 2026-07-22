<?php

namespace Tests\Feature;

use App\Filament\Pages\PaymentOnboardingBusiness;
use App\Models\MerchantPaymentOnboardingDocument;
use App\Models\MerchantPaymentOnboardingProfile;
use App\Models\MerchantPaymentOnboardingRepresentative;
use App\Models\MerchantPaymentPlatformReview;
use App\Models\PaymentProviderAccount;
use App\Models\PaymentProviderAccountRequirement;
use App\Models\PaymentProviderAccountStatusLog;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class MerchantOwnedOnboardingUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.xendit.secret_key', 'xendit-test-key');
        config()->set('services.xendit.webhook_token', 'xendit-webhook-token');
        config()->set('services.xendit.base_url', 'https://api.xendit.test');
        config()->set('services.xendit.master_display_name', 'Shopindy Master');
    }

    public function test_onboarding_root_redirects_to_business_profile_form(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding')
            ->assertRedirect('/admin/settings/payments/onboarding/business');
    }

    public function test_business_profile_page_renders_platform_review_kyc_fields_and_review_page_redirects_back_to_business(): void
    {
        $merchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/business')
            ->assertOk()
            ->assertSee('Business profile')
            ->assertSee('Enter the public business identity first. Complete the local KYC details Shopindy needs for platform review.')
            ->assertSee('business_name')
            ->assertSee('business_email')
            ->assertSee('ktp_number')
            ->assertSee('ktp_photo')
            ->assertSee('ktp_selfie_photo')
            ->assertSee('Submission guidance')
            ->assertSee('Save draft')
            ->assertSee('Submit for approval')
            ->assertDontSee('Legal business name')
            ->assertDontSee('Industry category')
            ->assertDontSee('Registration / license number')
            ->assertDontSee('Tax identification number')
            ->assertDontSee('Representative details');

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/review')
            ->assertRedirect('/admin/settings/payments/onboarding/business');
    }

    public function test_deferred_payment_onboarding_substep_posts_redirect_without_mutating_records(): void
    {
        Storage::fake(config('filesystems.default', 'local'));

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/onboarding/address', [
                'intent' => 'save_continue',
                'address_line1' => 'Jl. Deferred 1',
                'city' => 'Jakarta',
                'province' => 'DKI Jakarta',
                'postal_code' => '10110',
                'country_code' => 'ID',
            ])
            ->assertRedirect('/admin/settings/payments/onboarding/business')
            ->assertSessionHasErrors('onboarding');

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/onboarding/representative', [
                'intent' => 'save_continue',
                'full_name' => 'Deferred Representative',
                'email' => 'representative@tokoku.test',
                'phone' => '08123456789',
                'role_title' => 'Owner',
                'date_of_birth' => '1990-01-01',
                'nationality' => 'ID',
                'id_document_type' => 'ktp',
                'id_document_number' => '3174123412341234',
            ])
            ->assertRedirect('/admin/settings/payments/onboarding/business')
            ->assertSessionHasErrors('onboarding');

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/onboarding/documents', [
                'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
                'document_file' => UploadedFile::fake()->image('ktp-photo.jpg'),
            ])
            ->assertRedirect('/admin/settings/payments/onboarding/business')
            ->assertSessionHasErrors('onboarding');

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/onboarding/review')
            ->assertRedirect('/admin/settings/payments/onboarding/business')
            ->assertSessionHasErrors('onboarding');

        $this->assertDatabaseMissing('merchant_payment_onboarding_profiles', [
            'store_id' => $store->id,
            'address_line1' => 'Jl. Deferred 1',
        ]);

        $this->assertDatabaseMissing('merchant_payment_onboarding_representatives', [
            'store_id' => $store->id,
            'full_name' => 'Deferred Representative',
        ]);

        $this->assertDatabaseMissing('merchant_payment_onboarding_documents', [
            'store_id' => $store->id,
            'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
        ]);

        $this->assertDatabaseMissing('merchant_payment_platform_reviews', [
            'store_id' => $store->id,
        ]);
    }

    public function test_business_profile_rejects_spoofed_ktp_upload_mime_type(): void
    {
        Storage::fake(config('filesystems.default', 'local'));

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->from('/admin/settings/payments/onboarding/business')
            ->post('/admin/settings/payments/onboarding/business', [
                'intent' => 'save_draft',
                'business_name' => 'Tokoku Commerce',
                'business_email' => 'payments@tokoku.test',
                'ktp_number' => '3174123412341234',
                'ktp_photo' => UploadedFile::fake()->create('ktp-photo.jpg', 10, 'text/plain'),
                'ktp_selfie_photo' => UploadedFile::fake()->image('ktp-selfie.jpg'),
            ])
            ->assertRedirect('/admin/settings/payments/onboarding/business')
            ->assertSessionHasErrors('ktp_photo');

        $this->assertDatabaseMissing('merchant_payment_onboarding_profiles', [
            'store_id' => $store->id,
            'business_name' => 'Tokoku Commerce',
        ]);

        $this->assertDatabaseMissing('merchant_payment_onboarding_documents', [
            'store_id' => $store->id,
            'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
        ]);
    }

    public function test_payment_onboarding_business_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $merchant = User::factory()->create();
        $otherMerchant = User::factory()->create();
        $this->createStoreForUser($merchant, 'tokoku');
        $otherStore = $this->createStoreForUser($otherMerchant, 'warunglain');

        $component = Livewire::actingAs($merchant)
            ->test(PaymentOnboardingBusiness::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('store', $otherStore);
    }

    public function test_step_forms_save_draft_and_continue_without_marking_account_active(): void
    {
        Storage::fake(config('filesystems.default', 'local'));

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/onboarding/business', [
                'intent' => 'save_draft',
                'business_name' => 'Tokoku Commerce',
                'business_email' => 'payments@tokoku.test',
                'ktp_number' => '3174123412341234',
                'ktp_photo' => UploadedFile::fake()->image('ktp-photo.jpg'),
                'ktp_selfie_photo' => UploadedFile::fake()->image('ktp-selfie.jpg'),
            ])
            ->assertRedirect('/admin/settings/payments/onboarding/business')
            ->assertSessionHas('status', 'Draft saved.');

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $this->assertSame(PaymentProviderAccount::ONBOARDING_DRAFT, $providerAccount->onboarding_status);
        $this->assertSame(PaymentProviderAccount::ACCOUNT_TYPE_OWNED, $providerAccount->provider_account_type);
        $this->assertFalse($providerAccount->payments_enabled);

        $this->assertDatabaseHas('merchant_payment_onboarding_profiles', [
            'store_id' => $store->id,
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
            'status' => PaymentProviderAccount::ONBOARDING_DRAFT,
        ]);
    }

    public function test_filament_business_profile_page_can_save_draft_without_changing_existing_onboarding_rules(): void
    {
        Storage::fake(config('filesystems.default', 'local'));

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/onboarding/business', [
                'intent' => 'save_draft',
                'business_name' => 'Tokoku Commerce',
                'business_email' => 'payments@tokoku.test',
                'ktp_number' => '3174123412341234',
                'ktp_photo' => UploadedFile::fake()->image('ktp-photo.jpg'),
                'ktp_selfie_photo' => UploadedFile::fake()->image('ktp-selfie.jpg'),
            ])
            ->assertRedirect('/admin/settings/payments/onboarding/business');

        Livewire::actingAs($merchant)
            ->test(PaymentOnboardingBusiness::class)
            ->set('data.business_name', 'Tokoku Commerce Updated')
            ->set('data.business_email', 'payments-updated@tokoku.test')
            ->set('data.ktp_number', '3174123412341234')
            ->call('saveDraft')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('merchant_payment_onboarding_profiles', [
            'store_id' => $store->id,
            'business_name' => 'Tokoku Commerce Updated',
            'business_email' => 'payments-updated@tokoku.test',
            'status' => PaymentProviderAccount::ONBOARDING_DRAFT,
        ]);
    }

    public function test_filament_business_profile_page_can_submit_for_approval_with_uploaded_ktp_documents(): void
    {
        Http::fake(function (HttpRequest $request) {
            $payload = json_decode($request->body(), true) ?? [];

            return match (true) {
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/v2/accounts' => Http::response([
                    'id' => 'subacct-'.$payload['metadata']['store_id'],
                    'status' => 'PENDING_REVIEW',
                ], 200),
                default => Http::response([], 404),
            };
        });
        Storage::fake(config('filesystems.default', 'local'));

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        Livewire::actingAs($merchant)
            ->test(PaymentOnboardingBusiness::class)
            ->set('data.business_name', 'Tokoku Commerce')
            ->set('data.business_email', 'payments@tokoku.test')
            ->set('data.ktp_number', '3174123412341234')
            ->set('data.ktp_photo', UploadedFile::fake()->image('ktp-photo.jpg'))
            ->set('data.ktp_selfie_photo', UploadedFile::fake()->image('ktp-selfie.jpg'))
            ->call('submitForApproval')
            ->assertHasNoErrors()
            ->assertRedirect('/admin/settings/payments/onboarding/status');

        $providerAccount = PaymentProviderAccount::query()
            ->where('store_id', $store->id)
            ->where('provider_code', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
            ->firstOrFail();

        $this->assertSame(PaymentProviderAccount::ONBOARDING_SUBMITTED, $providerAccount->onboarding_status);
        $this->assertSame(PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION, $providerAccount->provider_status);
        $this->assertFalse($providerAccount->payments_enabled);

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
    }

    public function test_business_profile_page_is_locked_while_platform_review_is_pending(): void
    {
        Storage::fake(config('filesystems.default', 'local'));

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)->post('/admin/settings/payments/onboarding/business', [
            'intent' => 'submit_for_approval',
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
            'ktp_number' => '3174123412341234',
            'ktp_photo' => UploadedFile::fake()->image('ktp-photo.jpg'),
            'ktp_selfie_photo' => UploadedFile::fake()->image('ktp-selfie.jpg'),
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/business')
            ->assertOk()
            ->assertDontSee('Save draft')
            ->assertDontSee('Submit for approval')
            ->assertDontSee('Business profile locked')
            ->assertDontSee('This submission is under platform review.')
            ->assertDontSee('ktp-photo.jpg')
            ->assertDontSee('ktp-selfie.jpg');

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/onboarding/business', [
                'intent' => 'save_draft',
                'business_name' => 'Changed Commerce',
                'business_email' => 'changed@tokoku.test',
                'ktp_number' => '3174123412341234',
            ])
            ->assertRedirect('/admin/settings/payments/onboarding/business')
            ->assertSessionHasErrors('business_profile');

        $this->assertDatabaseHas('merchant_payment_onboarding_profiles', [
            'store_id' => $store->id,
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
        ]);
    }

    public function test_business_profile_page_is_locked_after_platform_review_is_approved(): void
    {
        Storage::fake(config('filesystems.default', 'local'));

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)->post('/admin/settings/payments/onboarding/business', [
            'intent' => 'submit_for_approval',
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
            'ktp_number' => '3174123412341234',
            'ktp_photo' => UploadedFile::fake()->image('ktp-photo.jpg'),
            'ktp_selfie_photo' => UploadedFile::fake()->image('ktp-selfie.jpg'),
        ]);

        MerchantPaymentPlatformReview::query()
            ->where('store_id', $store->id)
            ->update([
                'status' => MerchantPaymentPlatformReview::STATUS_APPROVED,
                'reviewed_at' => now(),
            ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/business')
            ->assertOk()
            ->assertDontSee('Save draft')
            ->assertDontSee('Submit for approval')
            ->assertDontSee('Business profile locked')
            ->assertDontSee('This payment profile has already been approved.')
            ->assertDontSee('ktp-photo.jpg')
            ->assertDontSee('ktp-selfie.jpg');
    }

    public function test_business_profile_page_remains_editable_after_platform_review_is_rejected(): void
    {
        Storage::fake(config('filesystems.default', 'local'));

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)->post('/admin/settings/payments/onboarding/business', [
            'intent' => 'submit_for_approval',
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
            'ktp_number' => '3174123412341234',
            'ktp_photo' => UploadedFile::fake()->image('ktp-photo.jpg'),
            'ktp_selfie_photo' => UploadedFile::fake()->image('ktp-selfie.jpg'),
        ]);

        MerchantPaymentPlatformReview::query()
            ->where('store_id', $store->id)
            ->update([
                'status' => MerchantPaymentPlatformReview::STATUS_REJECTED,
                'reviewed_at' => now(),
                'rejection_note' => 'Please upload a clearer KTP selfie.',
            ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/business')
            ->assertOk()
            ->assertSee('Needs action')
            ->assertSee('Please upload a clearer KTP selfie.')
            ->assertSee('Save draft')
            ->assertSee('Submit for approval')
            ->assertDontSee('Business profile locked')
            ->assertDontSee('ktp-photo.jpg')
            ->assertDontSee('ktp-selfie.jpg');
    }

    public function test_business_profile_save_draft_can_store_local_ktp_documents_without_submitting_account(): void
    {
        Storage::fake(config('filesystems.default', 'local'));

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');

        $this->actingAs($merchant)
            ->post('/admin/settings/payments/onboarding/business', [
                'intent' => 'save_draft',
                'business_name' => 'Tokoku Commerce',
                'business_email' => 'payments@tokoku.test',
                'ktp_number' => '3174123412341234',
                'ktp_photo' => UploadedFile::fake()->image('ktp-photo.jpg'),
                'ktp_selfie_photo' => UploadedFile::fake()->image('ktp-selfie.jpg'),
            ])
            ->assertRedirect('/admin/settings/payments/onboarding/business')
            ->assertSessionHas('status', 'Draft saved.');

        $ktpPhoto = MerchantPaymentOnboardingDocument::query()
            ->where('store_id', $store->id)
            ->where('document_type', MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO)
            ->firstOrFail();

        $this->assertSame(MerchantPaymentOnboardingDocument::STATUS_UPLOADED, $ktpPhoto->status);
        $this->assertNotNull($ktpPhoto->storage_path);

        $this->assertDatabaseHas('merchant_payment_onboarding_documents', [
            'store_id' => $store->id,
            'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_SELFIE_PHOTO,
            'status' => MerchantPaymentOnboardingDocument::STATUS_UPLOADED,
        ]);

        $this->assertDatabaseMissing('merchant_payment_platform_reviews', [
            'store_id' => $store->id,
        ]);
    }

    public function test_review_submit_uses_full_onboarding_and_stays_truthfully_intermediate(): void
    {
        Http::fake(function (HttpRequest $request) {
            $payload = json_decode($request->body(), true) ?? [];

            return match (true) {
                $request->method() === 'POST' && $request->url() === 'https://api.xendit.test/v2/accounts' => Http::response([
                    'id' => 'subacct-'.$payload['metadata']['store_id'],
                    'status' => 'PENDING_REVIEW',
                ], 200),
                default => Http::response([], 404),
            };
        });

        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        Storage::fake(config('filesystems.default', 'local'));

        $response = $this->actingAs($merchant)->post('/admin/settings/payments/onboarding/business', [
            'intent' => 'submit_for_approval',
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
            'ktp_number' => '3174123412341234',
            'ktp_photo' => UploadedFile::fake()->image('ktp-photo.jpg'),
            'ktp_selfie_photo' => UploadedFile::fake()->image('ktp-selfie.jpg'),
        ]);

        $response
            ->assertRedirect('/admin/settings/payments/onboarding/status')
            ->assertSessionHas('status', 'Submitted for approval.');

        Http::assertSentCount(1);
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'POST'
            && str_starts_with($request->url(), 'https://api.xendit.test/callback_urls/'));
        Http::assertSent(function (HttpRequest $request): bool {
            if ($request->method() !== 'POST' || $request->url() !== 'https://api.xendit.test/v2/accounts') {
                return false;
            }

            $payload = json_decode($request->body(), true) ?? [];

            return data_get($payload, 'email') === 'payments@tokoku.test'
                && data_get($payload, 'public_profile.business_name') === 'Tokoku Commerce'
                && data_get($payload, 'ktp_number') === null
                && data_get($payload, 'ktp_photo') === null
                && data_get($payload, 'ktp_selfie_photo') === null;
        });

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
        $this->assertSame('subacct-'.$store->id, $providerAccount->provider_account_id);

        $this->assertDatabaseHas('merchant_payment_onboarding_profiles', [
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
            'status' => PaymentProviderAccount::ONBOARDING_SUBMITTED,
        ]);

        $profile = MerchantPaymentOnboardingProfile::query()
            ->where('store_id', $store->id)
            ->where('payment_provider_account_id', $providerAccount->id)
            ->firstOrFail();

        $this->assertSame('3174123412341234', $profile->ktp_number);
        $this->assertNotSame('3174123412341234', $profile->getRawOriginal('ktp_number'));
        $this->assertArrayNotHasKey('ktp_number', $profile->toArray());

        $this->assertDatabaseHas('merchant_payment_onboarding_documents', [
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'document_type' => 'ktp_photo',
            'status' => MerchantPaymentOnboardingDocument::STATUS_SUBMITTED,
        ]);

        $this->assertDatabaseHas('merchant_payment_onboarding_documents', [
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'document_type' => 'ktp_selfie_photo',
            'status' => MerchantPaymentOnboardingDocument::STATUS_SUBMITTED,
        ]);

        $this->assertDatabaseHas('merchant_payment_platform_reviews', [
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'status' => 'pending',
            'rejection_note' => null,
        ]);

        $this->actingAs($merchant)
            ->get('/admin/settings/payments/onboarding/status')
            ->assertOk()
            ->assertSee('Onboarding status')
            ->assertSee('Pending for approval')
            ->assertSee('Provider display note')
            ->assertSee('Provider payment pages may show the platform Master Name.')
            ->assertSee('platform/master legal name instead of your business name')
            ->assertSee('Master Name:')
            ->assertSee('Shopindy Master')
            ->assertDontSee('Your payment account is verified and live payments are enabled.');
    }

    public function test_payment_onboarding_sensitive_kyc_fields_are_encrypted_and_hidden_from_serialization(): void
    {
        $merchant = User::factory()->create();
        $store = $this->createStoreForUser($merchant, 'tokoku');
        $providerAccount = app(EnsureStorePaymentCoreDefaultsService::class)->ensureForStore($store, true)['provider_account'];

        $profile = MerchantPaymentOnboardingProfile::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'business_name' => 'Tokoku Commerce',
            'business_email' => 'payments@tokoku.test',
            'ktp_number' => '3174123412341234',
            'status' => PaymentProviderAccount::ONBOARDING_DRAFT,
        ]);

        $representative = MerchantPaymentOnboardingRepresentative::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'merchant_payment_onboarding_profile_id' => $profile->id,
            'full_name' => 'Maya Sari',
            'id_document_type' => 'ktp',
            'id_document_number' => '3174123412345678',
            'status' => 'draft',
        ]);

        $documentPath = 'merchant-payment-onboarding/'.$store->id.'/ktp_photo/photo.jpg';
        $document = MerchantPaymentOnboardingDocument::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'merchant_payment_onboarding_profile_id' => $profile->id,
            'document_type' => MerchantPaymentOnboardingDocument::TYPE_KTP_PHOTO,
            'storage_disk' => 'local',
            'storage_path' => $documentPath,
            'provider_submission_status' => MerchantPaymentOnboardingDocument::PROVIDER_SUBMISSION_NOT_SUBMITTED,
            'status' => MerchantPaymentOnboardingDocument::STATUS_UPLOADED,
        ]);

        $providerAccount->forceFill([
            'provider_status_payload_json' => ['kyc' => ['id_document_number' => '3174123412345678']],
            'provider_next_action_payload_json' => ['url' => 'https://provider.example.test/kyc'],
            'metadata_json' => ['provider_reference' => 'sensitive-provider-reference'],
        ])->save();

        $requirement = PaymentProviderAccountRequirement::query()->create([
            'store_id' => $store->id,
            'payment_provider_account_id' => $providerAccount->id,
            'merchant_payment_onboarding_document_id' => $document->id,
            'scope' => 'document',
            'requirement_code' => 'document_ktp_photo',
            'merchant_label' => 'KTP photo',
            'description' => 'Provider needs a clearer KTP photo.',
            'status' => PaymentProviderAccountRequirement::STATUS_NEEDS_ACTION,
            'source' => PaymentProviderAccountRequirement::SOURCE_PROVIDER,
            'provider_reference' => 'provider-document-reference',
            'provider_payload_json' => ['document_number' => '3174123412345678'],
            'first_seen_at' => now(),
        ]);

        $statusLog = PaymentProviderAccountStatusLog::query()->create([
            'payment_provider_account_id' => $providerAccount->id,
            'from_onboarding_status' => PaymentProviderAccount::ONBOARDING_DRAFT,
            'to_onboarding_status' => PaymentProviderAccount::ONBOARDING_NEEDS_ACTION,
            'from_provider_status' => PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION,
            'to_provider_status' => PaymentProviderAccount::PROVIDER_PENDING_VERIFICATION,
            'from_verification_status' => PaymentProviderAccount::VERIFICATION_PENDING_REVIEW,
            'to_verification_status' => PaymentProviderAccount::VERIFICATION_NEEDS_ACTION,
            'from_payments_enabled' => false,
            'to_payments_enabled' => false,
            'source' => 'provider_webhook',
            'payload_json' => ['kyc' => ['id_document_number' => '3174123412345678']],
        ]);

        $this->assertSame('3174123412341234', $profile->ktp_number);
        $this->assertNotSame('3174123412341234', $profile->getRawOriginal('ktp_number'));
        $this->assertArrayNotHasKey('ktp_number', $profile->toArray());

        $this->assertSame('3174123412345678', $representative->id_document_number);
        $this->assertNotSame('3174123412345678', $representative->getRawOriginal('id_document_number'));
        $this->assertArrayNotHasKey('id_document_number', $representative->toArray());

        $this->assertSame($documentPath, $document->storage_path);
        $this->assertNotSame($documentPath, $document->getRawOriginal('storage_path'));
        $this->assertArrayNotHasKey('storage_path', $document->toArray());
        $this->assertArrayNotHasKey('provider_payload_json', $document->toArray());

        $providerAccountArray = $providerAccount->fresh()->toArray();
        $this->assertArrayNotHasKey('provider_status_payload_json', $providerAccountArray);
        $this->assertArrayNotHasKey('provider_next_action_payload_json', $providerAccountArray);
        $this->assertArrayNotHasKey('metadata_json', $providerAccountArray);
        $this->assertArrayNotHasKey('provider_payload_json', $requirement->toArray());
        $this->assertArrayNotHasKey('payload_json', $statusLog->toArray());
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
}
