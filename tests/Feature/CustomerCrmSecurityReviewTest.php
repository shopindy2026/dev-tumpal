<?php

namespace Tests\Feature;

use App\Filament\Exports\CustomerExporter;
use App\Filament\Pages\CustomerDetail;
use App\Filament\Pages\Customers;
use App\Filament\Widgets\CustomerOverviewStats;
use App\Models\Customer;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class CustomerCrmSecurityReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_table_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('warunglain', 'warunglain.localhost');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $ownCustomer = $this->createCustomer($store, [
            'name' => 'Maya Loyal',
            'email' => 'maya-security@example.test',
        ]);
        $foreignCustomer = $this->createCustomer($otherStore, [
            'name' => 'Foreign Shopper',
            'email' => 'foreign-security@example.test',
        ]);

        $this->actingAs($admin);

        $component = Livewire::test(Customers::class)
            ->assertCanSeeTableRecords([$ownCustomer])
            ->assertCanNotSeeTableRecords([$foreignCustomer]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_customer_stats_widget_uses_current_store_even_if_initial_store_id_is_forged(): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('warunglain', 'warunglain.localhost');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $this->createCustomer($store, [
            'name' => 'Only Current Store',
            'email' => 'current-widget@example.test',
        ]);

        foreach (range(1, 11) as $index) {
            $this->createCustomer($otherStore, [
                'name' => 'Foreign Widget '.$index,
                'email' => 'foreign-widget-'.$index.'@example.test',
            ]);
        }

        Livewire::actingAs($admin)
            ->test(CustomerOverviewStats::class, [
                'storeId' => $otherStore->id,
            ])
            ->assertSeeText('1')
            ->assertDontSeeText('11');
    }

    public function test_customers_page_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $customer = $this->createCustomer($store, [
            'name' => 'Current Access Customer',
            'email' => 'current-access@example.test',
        ]);

        $component = Livewire::actingAs($admin)
            ->test(Customers::class)
            ->assertCanSeeTableRecords([$customer]);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $admin->id)
            ->delete();
        auth()->setUser($admin->fresh());

        $this->expectException(NotFoundHttpException::class);

        $component->instance()->getWidgetData();
    }

    public function test_customer_detail_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $customer = $this->createCustomer($store, [
            'name' => 'Current Detail Customer',
            'email' => 'current-detail@example.test',
        ]);

        $component = Livewire::actingAs($admin)
            ->test(CustomerDetail::class, [
                'customer' => (string) $customer->id,
            ])
            ->assertSee('Current Detail Customer');

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $admin->id)
            ->delete();
        auth()->setUser($admin->fresh());

        $this->expectException(NotFoundHttpException::class);

        $method = new \ReflectionMethod(CustomerDetail::class, 'getViewData');
        $method->setAccessible(true);
        $method->invoke($component->instance());
    }

    public function test_customer_exporter_sanitizes_tab_and_carriage_return_csv_cells(): void
    {
        $store = $this->createStore('tokoku');
        $customer = $this->createCustomer($store, [
            'name' => "\tTabbed Name",
            'email' => "\rreturn@example.test",
            'phone_raw' => '-6281234567890',
        ]);

        $exporter = new CustomerExporter(new Export, [
            'name' => 'Name',
            'email' => 'Email',
            'phone' => 'Phone / WhatsApp',
        ], []);

        $row = $exporter($customer);

        $this->assertSame("'Tabbed Name", $row[0]);
        $this->assertSame("'return@example.test", $row[1]);
        $this->assertSame("'-6281234567890", $row[2]);
    }

    public function test_customer_export_download_requires_current_customer_crm_access(): void
    {
        Storage::fake('local');

        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            'customers',
        ]);
        $export = Export::query()->create([
            'user_id' => $staff->id,
            'file_disk' => 'local',
            'file_name' => 'customers-security-review',
            'exporter' => CustomerExporter::class,
            'processed_rows' => 1,
            'total_rows' => 1,
            'successful_rows' => 1,
            'store_id' => $store->id,
            'completed_at' => now(),
        ]);

        Storage::disk('local')->put($export->getFileDirectory().'/headers.csv', "Name\nMaya\n");

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $staff->id)
            ->delete();

        $this->actingAs($staff)
            ->get($this->exportDownloadUrl($export))
            ->assertForbidden();
    }

    public function test_customer_export_download_is_blocked_on_tenant_storefront_hosts(): void
    {
        Storage::fake('local');

        $store = $this->createStore('tokoku');
        $tenantStore = $this->createStore('tenant', 'tenant.localhost');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            'customers',
        ]);
        $export = Export::query()->create([
            'user_id' => $staff->id,
            'file_disk' => 'local',
            'file_name' => 'customers-tenant-host-review',
            'exporter' => CustomerExporter::class,
            'processed_rows' => 1,
            'total_rows' => 1,
            'successful_rows' => 1,
            'store_id' => $store->id,
            'completed_at' => now(),
        ]);

        Storage::disk('local')->put($export->getFileDirectory().'/headers.csv', "Name\nMaya\n");

        $this->actingAs($staff)
            ->get('http://'.$tenantStore->domains()->firstOrFail()->hostname.$this->exportDownloadUrl($export))
            ->assertNotFound();
    }

    public function test_customer_export_download_requires_membership_for_the_export_store(): void
    {
        Storage::fake('local');

        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('warunglain', 'warunglain.localhost');
        $staff = User::factory()->create([
            'email' => 'multi-store-export-staff@example.test',
            'password' => Hash::make('secret1234'),
        ]);
        $this->createMembershipForUser($staff, $store, StoreUser::ROLE_STAFF, ['customers']);
        $this->createMembershipForUser($staff, $otherStore, StoreUser::ROLE_STAFF, ['customers']);
        $export = Export::query()->create([
            'user_id' => $staff->id,
            'file_disk' => 'local',
            'file_name' => 'customers-store-specific-review',
            'exporter' => CustomerExporter::class,
            'processed_rows' => 1,
            'total_rows' => 1,
            'successful_rows' => 1,
            'store_id' => $store->id,
            'completed_at' => now(),
        ]);

        Storage::disk('local')->put($export->getFileDirectory().'/headers.csv', "Name\nMaya\n");

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $staff->id)
            ->delete();

        $this->actingAs($staff)
            ->get($this->exportDownloadUrl($export))
            ->assertForbidden();
    }

    public function test_customer_export_download_expires_after_retention_window(): void
    {
        Storage::fake('local');

        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            'customers',
        ]);
        $export = Export::query()->create([
            'user_id' => $staff->id,
            'file_disk' => 'local',
            'file_name' => 'customers-expired-review',
            'exporter' => CustomerExporter::class,
            'processed_rows' => 1,
            'total_rows' => 1,
            'successful_rows' => 1,
            'store_id' => $store->id,
            'completed_at' => now()->subDays(8),
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDays(8),
        ]);

        Storage::disk('local')->put($export->getFileDirectory().'/headers.csv', "Name\nMaya\n");

        $this->actingAs($staff)
            ->get($this->exportDownloadUrl($export))
            ->assertForbidden();
    }

    public function test_expired_customer_exports_can_be_pruned_with_files(): void
    {
        Storage::fake('local');

        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            'customers',
        ]);
        $expiredExport = Export::query()->create([
            'user_id' => $staff->id,
            'file_disk' => 'local',
            'file_name' => 'customers-expired-prune',
            'exporter' => CustomerExporter::class,
            'processed_rows' => 1,
            'total_rows' => 1,
            'successful_rows' => 1,
            'store_id' => $store->id,
            'completed_at' => now()->subDays(8),
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDays(8),
        ]);
        $freshExport = Export::query()->create([
            'user_id' => $staff->id,
            'file_disk' => 'local',
            'file_name' => 'customers-fresh-prune',
            'exporter' => CustomerExporter::class,
            'processed_rows' => 1,
            'total_rows' => 1,
            'successful_rows' => 1,
            'store_id' => $store->id,
            'completed_at' => now()->subDays(2),
        ]);
        $otherExport = Export::query()->create([
            'user_id' => $staff->id,
            'file_disk' => 'local',
            'file_name' => 'non-customer-expired-prune',
            'exporter' => self::class,
            'processed_rows' => 1,
            'total_rows' => 1,
            'successful_rows' => 1,
            'completed_at' => now()->subDays(8),
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDays(8),
        ]);

        Storage::disk('local')->put($expiredExport->getFileDirectory().'/headers.csv', "Name\nExpired\n");
        Storage::disk('local')->put($freshExport->getFileDirectory().'/headers.csv', "Name\nFresh\n");
        Storage::disk('local')->put($otherExport->getFileDirectory().'/headers.csv', "Name\nOther\n");

        $this->assertSame(0, Artisan::call('customer-exports:prune-expired'));

        $this->assertDatabaseMissing('exports', ['id' => $expiredExport->id]);
        $this->assertDatabaseHas('exports', ['id' => $freshExport->id]);
        $this->assertDatabaseHas('exports', ['id' => $otherExport->id]);
        Storage::disk('local')->assertMissing($expiredExport->getFileDirectory().'/headers.csv');
        Storage::disk('local')->assertExists($freshExport->getFileDirectory().'/headers.csv');
        Storage::disk('local')->assertExists($otherExport->getFileDirectory().'/headers.csv');
    }

    public function test_customer_date_filters_ignore_malformed_input_instead_of_throwing_server_errors(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $this->actingAs($admin)
            ->get('http://localhost/admin/customers?last_order_from=not-a-date&last_order_until=<script>')
            ->assertOk()
            ->assertSee('Customers');
    }

    public function test_unused_filament_import_download_route_fails_closed_instead_of_server_error(): void
    {
        $this->get('http://localhost/filament/imports/1/failed-rows/download')
            ->assertNotFound();
    }

    private function createStore(string $handle, ?string $hostname = null): Store
    {
        $store = Store::query()->create([
            'name' => ucfirst($handle),
            'handle' => $handle,
            'category_primary' => 'other',
            'storefront_mode' => 'catalog',
            'status' => 'published',
            'contact_email' => $handle.'@example.test',
            'contact_phone' => '628123456789',
            'logo_path' => null,
            'hero_product_id' => null,
        ]);

        StoreDomain::query()->create([
            'store_id' => $store->id,
            'hostname' => $hostname ?? $handle.'.localhost',
            'type' => 'identity',
            'is_primary' => true,
            'status' => 'active',
            'is_apex' => false,
        ]);

        return $store;
    }

    /**
     * @param  list<string>|null  $permissions
     */
    private function createMerchantMembership(Store $store, string $role, ?array $permissions = null): User
    {
        $user = User::factory()->create([
            'email' => $store->handle.'-'.$role.'-security@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        StoreUser::query()->create([
            ...$this->membershipAttributes($user, $store, $role, $permissions),
        ]);

        return $user;
    }

    /**
     * @param  list<string>|null  $permissions
     */
    private function createMembershipForUser(User $user, Store $store, string $role, ?array $permissions = null): StoreUser
    {
        return StoreUser::query()->create($this->membershipAttributes($user, $store, $role, $permissions));
    }

    /**
     * @param  list<string>|null  $permissions
     * @return array{store_id: int, user_id: int, role: string, permissions_json: ?array}
     */
    private function membershipAttributes(User $user, Store $store, string $role, ?array $permissions = null): array
    {
        return [
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => $role,
            'permissions_json' => $role === StoreUser::ROLE_ADMIN ? null : ($permissions ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCustomer(Store $store, array $attributes = []): Customer
    {
        $email = (string) ($attributes['email'] ?? fake()->unique()->safeEmail());
        $phone = (string) ($attributes['phone_normalized'] ?? '628'.fake()->unique()->numerify('#########'));

        return Customer::query()->create(array_merge([
            'store_id' => $store->id,
            'user_id' => null,
            'name' => 'Customer '.$email,
            'email' => $email,
            'phone_raw' => $phone,
            'phone_normalized' => $phone,
            'password' => Hash::make('secret1234'),
            'whatsapp_opt_in' => true,
            'email_opt_in' => true,
        ], $attributes));
    }

    private function exportDownloadUrl(Export $export): string
    {
        return URL::signedRoute('filament.exports.download', [
            'authGuard' => 'web',
            'export' => $export,
            'format' => ExportFormat::Csv,
        ], absolute: false);
    }
}
