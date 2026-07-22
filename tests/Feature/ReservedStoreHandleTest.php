<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use App\Services\HandleSuggestionService;
use App\Services\StoreHandlePolicy;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReservedStoreHandleTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_configured_exact_handle_is_reserved_after_normalization(): void
    {
        $policy = app(StoreHandlePolicy::class);
        $normalizedHandles = [];

        foreach (config('reserved_store_handles.exact', []) as $handle) {
            $normalized = $policy->normalize((string) $handle);

            self::assertNotSame('', $normalized);
            self::assertTrue($policy->isReserved((string) $handle), "{$handle} should be reserved.");
            self::assertNotContains($normalized, $normalizedHandles, "{$handle} duplicates another configured handle.");
            $normalizedHandles[] = $normalized;
        }
    }

    public function test_normalization_cannot_bypass_exact_or_brand_protection(): void
    {
        $policy = app(StoreHandlePolicy::class);

        foreach ([
            ' ADMIN!!! ',
            'AdMiN___',
            'Shopindy Support',
            'my_shopindy_store',
            'official--shopindy',
            'shop__indy-security',
        ] as $handle) {
            self::assertTrue($policy->isReserved($handle), "{$handle} should be reserved.");
        }
    }

    public function test_similar_legitimate_merchant_handles_remain_allowed(): void
    {
        $policy = app(StoreHandlePolicy::class);

        foreach ([
            'batik-official',
            'admin-fashion',
            'supportlokal',
            'toko-resmi',
            'shop-indonesia',
        ] as $handle) {
            self::assertFalse($policy->isReserved($handle), "{$handle} should remain allowed.");
        }
    }

    public function test_live_availability_and_final_submission_reject_reserved_handle_neutrally(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/admin/create-store/check-handle?handle=ADMIN!!!')
            ->assertOk()
            ->assertJsonPath('handle', 'admin')
            ->assertJsonPath('available', false)
            ->assertJsonCount(5, 'suggestions');

        $this->actingAs($user)
            ->from('/admin/create-store')
            ->post('/admin/create-store', [
                'store_name' => 'Impersonation Attempt',
                'store_handle' => 'Shopindy Support',
            ])
            ->assertRedirect('/admin/create-store')
            ->assertSessionHasErrors([
                'store_handle' => 'This store URL is unavailable.',
            ]);

        $this->assertDatabaseCount('stores', 0);
    }

    public function test_suggestions_for_reserved_input_are_safe_and_available(): void
    {
        $policy = app(StoreHandlePolicy::class);
        $suggestions = app(HandleSuggestionService::class)->suggest('shopindy');

        self::assertCount(5, $suggestions);
        self::assertSame($suggestions, array_values(array_unique($suggestions)));

        foreach ($suggestions as $suggestion) {
            self::assertStringStartsWith('toko', $suggestion);
            self::assertFalse($policy->isReserved($suggestion));
        }
    }

    public function test_direct_model_write_cannot_bypass_reserved_handle_policy(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Reserved store handles cannot be persisted.');

        Store::query()->create([
            'name' => 'Fake Support',
            'handle' => 'support',
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
        ]);
    }

    public function test_audit_command_reports_legacy_conflict_without_modifying_it(): void
    {
        DB::table('stores')->insert([
            'name' => 'Legacy Admin',
            'handle' => 'admin',
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'coming_soon',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('stores:audit-reserved-handles')
            ->expectsOutput('Found 1 stores using reserved handles. No records were changed.')
            ->assertFailed();

        $this->assertDatabaseHas('stores', [
            'name' => 'Legacy Admin',
            'handle' => 'admin',
        ]);
    }

    public function test_audit_command_succeeds_when_no_conflicts_exist(): void
    {
        Store::factory()->create(['handle' => 'batik-nusantara']);

        $this->artisan('stores:audit-reserved-handles')
            ->expectsOutput('No stores use reserved handles.')
            ->assertSuccessful();
    }
}
