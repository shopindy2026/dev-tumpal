<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\CreateStoreService;
use App\Services\HandleSuggestionService;
use App\Support\MerchantRegistrationHandoff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MerchantOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.identity_domain_suffix', 'localhost');
    }

    public function test_authenticated_user_without_store_is_redirected_to_create_store_when_opening_admin(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/admin');

        $response->assertRedirect(route('admin.create-store'));
    }

    public function test_authenticated_user_with_store_is_not_redirected_to_create_store(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->get('/admin');

        $response->assertStatus(200);
    }

    public function test_create_store_request_creates_store_domain_and_store_admin_membership(): void
    {
        config()->set('app.identity_domain_suffix', 'shopindy.test');

        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession([
                MerchantRegistrationHandoff::STORE_NAME_SESSION_KEY => 'Registration Store Name',
            ])
            ->post('/admin/create-store', [
                'store_name' => 'Tokoku',
                'store_handle' => 'Toko Ku',
            ]);

        $response
            ->assertRedirect('/admin/onboarding')
            ->assertSessionMissing(MerchantRegistrationHandoff::STORE_NAME_SESSION_KEY);

        $store = Store::query()->where('handle', 'toko-ku')->first();

        self::assertNotNull($store);

        $this->assertDatabaseHas('stores', [
            'id' => $store->id,
            'name' => 'Tokoku',
            'handle' => 'toko-ku',
            'status' => 'coming_soon',
        ]);

        $this->assertDatabaseHas('store_domains', [
            'store_id' => $store->id,
            'hostname' => 'toko-ku.shopindy.test',
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
        ]);

        $this->assertDatabaseHas('store_users', [
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => 'admin',
        ]);

        $this->assertDatabaseMissing('store_themes', [
            'store_id' => $store->id,
        ]);
    }

    public function test_create_store_submission_and_handle_check_routes_are_rate_limited(): void
    {
        self::assertContains(
            'throttle:create-store-submissions',
            Route::getRoutes()->getByName('admin.create-store.store')?->middleware() ?? [],
        );

        self::assertContains(
            'throttle:create-store-handle-checks',
            Route::getRoutes()->getByName('admin.create-store.check-handle')?->middleware() ?? [],
        );
    }

    public function test_existing_store_user_cannot_submit_a_second_store(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');

        $response = $this->actingAs($user)->post('/admin/create-store', [
            'store_name' => 'Second Store',
            'store_handle' => 'second-store',
        ]);

        $response->assertRedirect('/admin/onboarding');

        $this->assertDatabaseCount('stores', 1);
        self::assertSame('tokoku', $store->fresh()->handle);
    }

    public function test_create_store_service_rejects_existing_store_user_when_called_directly(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->expectException(ValidationException::class);

        app(CreateStoreService::class)->createForUser(
            user: $user,
            storeName: 'Second Store',
            handle: 'second-store',
        );
    }

    public function test_create_store_service_rejects_overlong_normalized_handle_when_called_directly(): void
    {
        $user = User::factory()->create();

        $this->expectException(ValidationException::class);

        app(CreateStoreService::class)->createForUser(
            user: $user,
            storeName: 'Overlong Store',
            handle: str_repeat('a', 81),
        );
    }

    public function test_existing_store_user_cannot_probe_create_store_handle_availability(): void
    {
        $user = User::factory()->create();
        $this->createStoreForUser($user, 'tokoku');

        $this->actingAs($user)
            ->getJson('/admin/create-store/check-handle?handle=another-store')
            ->assertNotFound();
    }

    public function test_handle_check_rejects_overlong_probe_input(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/admin/create-store/check-handle?handle='.str_repeat('a', 81))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['handle']);
    }

    public function test_blank_identity_domain_suffix_falls_back_to_localhost(): void
    {
        config()->set('app.identity_domain_suffix', " \t ");

        $handleSuggestionService = app(HandleSuggestionService::class);

        self::assertSame('https://tokoku.localhost', $handleSuggestionService->previewUrl('tokoku'));
        self::assertSame('tokoku.localhost', $handleSuggestionService->identityHostname('tokoku'));
    }

    public function test_create_store_uses_configured_domain_suffix_in_server_and_browser_previews(): void
    {
        config()->set('app.identity_domain_suffix', 'shopindy.id');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession([
                MerchantRegistrationHandoff::STORE_NAME_SESSION_KEY => 'Batik Solo Modern',
            ])
            ->get('/admin/create-store')
            ->assertOk()
            ->assertSee('value="Batik Solo Modern"', false)
            ->assertSee('value="batik-solo-modern"', false)
            ->assertSee('https://batik-solo-modern.shopindy.id')
            ->assertSee('https:\/\/{handle}.shopindy.id', false)
            ->assertSee('let handleManuallyEdited = false', false)
            ->assertDontSee('https://${handle}.localhost', false);

        $this->actingAs($user)
            ->getJson('/admin/create-store/check-handle?handle=Batik Solo Modern')
            ->assertOk()
            ->assertJsonPath('preview_url', 'https://batik-solo-modern.shopindy.id');
    }

    public function test_create_store_rejects_when_identity_hostname_is_already_taken_even_if_handle_is_available(): void
    {
        $existingOwner = User::factory()->create();
        $this->createStoreForUser($existingOwner, 'existing-store');

        StoreDomain::query()->create([
            'store_id' => Store::query()->where('handle', 'existing-store')->value('id'),
            'hostname' => 'race-shop.localhost',
            'type' => 'custom',
            'is_primary' => false,
            'status' => 'active',
            'is_apex' => false,
        ]);

        $this->partialMock(HandleSuggestionService::class, function ($mock): void {
            $mock->shouldReceive('isAvailable')
                ->andReturnTrue();
        });

        $user = User::factory()->create();

        $response = $this->actingAs($user)->from('/admin/create-store')->post('/admin/create-store', [
            'store_name' => 'Race Shop',
            'store_handle' => 'race-shop',
        ]);

        $response->assertRedirect('/admin/create-store');
        $response->assertSessionHasErrors(['store_handle']);

        $this->assertDatabaseCount('stores', 1);
    }

    public function test_duplicate_handle_is_rejected(): void
    {
        $existingOwner = User::factory()->create();
        $this->createStoreForUser($existingOwner, 'tokoku');

        $newUser = User::factory()->create();

        $response = $this->actingAs($newUser)->from('/admin/create-store')->post('/admin/create-store', [
            'store_name' => 'Another Tokoku',
            'store_handle' => 'tokoku',
        ]);

        $response->assertRedirect('/admin/create-store');
        $response->assertSessionHasErrors(['store_handle']);

        $this->assertDatabaseCount('stores', 1);
    }

    public function test_taken_handle_returns_suggestions(): void
    {
        $existingOwner = User::factory()->create();
        $this->createStoreForUser($existingOwner, 'tokoku');

        $newUser = User::factory()->create();

        $response = $this->actingAs($newUser)->getJson('/admin/create-store/check-handle?handle=tokoku');

        $response
            ->assertOk()
            ->assertJson([
                'handle' => 'tokoku',
                'available' => false,
            ])
            ->assertJsonCount(5, 'suggestions');
    }

    public function test_handle_is_normalized_on_create_store_submit(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/admin/create-store', [
            'store_name' => 'Toko Ku Official',
            'store_handle' => '  Toko Ku__Official!!!  ',
        ]);

        $response->assertRedirect('/admin/onboarding');

        $this->assertDatabaseHas('stores', [
            'name' => 'Toko Ku Official',
            'handle' => 'toko-ku-official',
        ]);
    }

    public function test_store_settings_can_be_updated_by_store_admin(): void
    {
        $user = User::factory()->create();
        $store = $this->createStoreForUser($user, 'tokoku');
        $logoPath = "s/{$store->id}/branding/logo/tokoku.png";

        $response = $this->actingAs($user)->put('/admin/settings/store', [
            'store_name' => 'Tokoku Updated',
            'contact_email' => 'support@tokoku.local',
            'contact_phone' => '+628123456789',
            'logo_path' => $logoPath,
        ]);

        $response->assertRedirect('/admin/settings/store');

        $this->assertDatabaseHas('stores', [
            'id' => $store->id,
            'name' => 'Tokoku Updated',
            'contact_email' => 'support@tokoku.local',
            'contact_phone' => '+628123456789',
            'logo_path' => $logoPath,
        ]);
    }

    private function createStoreForUser(User $user, string $handle): Store
    {
        $identitySuffix = trim((string) config('app.identity_domain_suffix', 'localhost'));

        if ($identitySuffix === '') {
            $identitySuffix = 'localhost';
        }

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
            'hostname' => $handle.'.'.$identitySuffix,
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
}
