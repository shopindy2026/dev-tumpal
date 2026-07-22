<?php

namespace Tests\Feature;

use App\Filament\Exports\CustomerExporter;
use App\Filament\Pages\Customers as CustomersPage;
use App\Filament\Widgets\CustomerOverviewStats;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Models\Export;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerCrmFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_admin_can_view_customer_crm_list_for_current_store(): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('warunglain', 'warunglain.localhost');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $vipCustomer = $this->createCustomer($store, [
            'name' => 'Maya Loyal',
            'email' => 'maya@example.test',
            'email_opt_in' => true,
        ]);
        $inactiveCustomer = $this->createCustomer($store, [
            'name' => 'Rafi Quiet',
            'email' => 'rafi@example.test',
            'email_opt_in' => false,
        ]);
        $foreignCustomer = $this->createCustomer($otherStore, [
            'name' => 'Foreign Shopper',
            'email' => 'foreign@example.test',
        ]);

        foreach ([1, 2, 3, 4, 5] as $index) {
            $this->createOrder($store, $vipCustomer, [
                'order_number' => 'VIP-'.$index,
                'payment_status' => Order::PAYMENT_STATUS_PAID,
                'total_amount' => 250_000,
                'created_at' => now()->subDays($index),
            ]);
        }

        $this->createOrder($store, $inactiveCustomer, [
            'order_number' => 'OLD-1',
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'total_amount' => 120_000,
            'created_at' => now()->subDays(70),
        ]);
        $this->createOrder($otherStore, $foreignCustomer, [
            'order_number' => 'OTHER-1',
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'total_amount' => 999_000,
        ]);

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/customers'))
            ->assertOk()
            ->assertSee('Pelanggan')
            ->assertSee('Cari dan segmentasikan pelanggan untuk kebutuhan CRM.')
            ->assertSee('Export CSV')
            ->assertDontSee('Customer summary')
            ->assertDontSee('Customers table')
            ->assertSee('Maya Loyal')
            ->assertSee('maya@example.test')
            ->assertSee('VIP')
            ->assertSee('Repeat buyer')
            ->assertSee('Email eligible')
            ->assertSee('Rafi Quiet')
            ->assertSee('Tidak aktif 60+ hari')
            ->assertSee('Opt-out')
            ->assertDontSee('Foreign Shopper')
            ->assertDontSee('OTHER-1');
    }

    public function test_customer_exporter_outputs_crm_columns_without_sensitive_auth_fields(): void
    {
        Carbon::setTestNow('2026-05-13 12:00:00');

        $store = $this->createStore('tokoku');
        $customer = $this->createCustomer($store, [
            'name' => 'Maya Loyal',
            'email' => 'maya@example.test',
            'phone_raw' => '081234567890',
            'phone_normalized' => '6281234567890',
            'email_opt_in' => true,
            'whatsapp_opt_in' => true,
        ]);

        foreach ([1, 2] as $index) {
            $this->createOrder($store, $customer, [
                'order_number' => 'TOKO-'.$index,
                'payment_status' => Order::PAYMENT_STATUS_PAID,
                'total_amount' => 300_000,
                'discount_code_snapshot' => $index === 2 ? 'SAVE10' : null,
                'created_at' => now()->subDays($index),
            ]);
        }

        $exporter = new CustomerExporter(new Export, $this->customerExportColumnLabels(), []);

        $row = $exporter($customer);

        $this->assertSame([
            'Maya Loyal',
            'maya@example.test',
            '081234567890',
            'Email eligible',
            'Yes',
            'Yes',
            'Repeat buyer',
            '2',
            '600000',
            '300000',
            '2026-05-11',
            '2026-05-12',
            '1',
            'SAVE10',
            'No suppression record',
        ], $row);
        $this->assertStringNotContainsString('secret1234', implode('|', $row));
        $this->assertStringNotContainsString('password', strtolower(implode('|', $row)));

        Carbon::setTestNow();
    }

    public function test_customer_exporter_sanitizes_formula_like_customer_values(): void
    {
        $store = $this->createStore('tokoku');
        $customer = $this->createCustomer($store, [
            'name' => '=cmd',
            'email' => '+maya@example.test',
            'phone_raw' => '@6281234567890',
        ]);

        $exporter = new CustomerExporter(new Export, $this->customerExportColumnLabels(), []);
        $row = $exporter($customer);

        $this->assertSame("'=cmd", $row[0]);
        $this->assertSame("'+maya@example.test", $row[1]);
        $this->assertSame("'@6281234567890", $row[2]);
    }

    public function test_customers_table_has_filament_export_action_that_respects_table_search(): void
    {
        Bus::fake();

        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $maya = $this->createCustomer($store, [
            'name' => 'Maya Loyal',
            'email' => 'maya-table-export@example.test',
        ]);
        $rafi = $this->createCustomer($store, [
            'name' => 'Rafi Quiet',
            'email' => 'rafi-table-export@example.test',
        ]);

        $this->actingAs($admin);

        Livewire::test(CustomersPage::class)
            ->assertActionExists(
                TestAction::make('exportCustomers')->table(),
                fn (ExportAction $action): bool => $action->getExporter() === CustomerExporter::class,
            )
            ->assertActionHasLabel(TestAction::make('exportCustomers')->table(), 'Export CSV')
            ->searchTable('Maya')
            ->assertCanSeeTableRecords([$maya])
            ->assertCanNotSeeTableRecords([$rafi])
            ->callAction(TestAction::make('exportCustomers')->table(), data: [
                'columnMap' => $this->customerExportColumnMap(),
            ]);

        $this->assertDatabaseHas('exports', [
            'exporter' => CustomerExporter::class,
            'store_id' => $store->id,
            'total_rows' => 1,
        ]);
    }

    public function test_customer_list_uses_filament_stats_widget_layout_like_orders_and_deliveries(): void
    {
        $page = app(CustomersPage::class);
        $widget = app(CustomerOverviewStats::class);

        $this->assertSame(12, $page->getHeaderWidgetsColumns());
        $this->assertSame([
            'default' => 12,
            'xl' => 10,
        ], $widget->getColumnSpan());
        $this->assertSame([
            'default' => 1,
            'xl' => 2,
        ], $widget->getColumnStart());
    }

    public function test_customer_admin_keeps_user_menu_in_sidebar_and_notifications_in_topbar(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/customers'))
            ->assertOk()
            ->assertSee('fi-topbar-database-notifications-btn', false)
            ->assertSee('fi-sidebar-footer', false)
            ->assertSee('fi-user-menu', false)
            ->assertDontSee('fi-sidebar-database-notifications-btn', false);
    }

    public function test_customer_detail_shows_metrics_and_is_store_scoped(): void
    {
        Carbon::setTestNow('2026-05-13 12:00:00');

        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('warunglain', 'warunglain.localhost');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $customer = $this->createCustomer($store, [
            'name' => 'Nadia Buyer',
            'email' => 'nadia@example.test',
            'phone_raw' => '+62 812 0000',
            'phone_normalized' => '628120000',
        ]);
        $foreignCustomer = $this->createCustomer($otherStore, [
            'name' => 'Other Buyer',
            'email' => 'other-buyer@example.test',
        ]);

        $this->createOrder($store, $customer, [
            'order_number' => 'TOKO-1001',
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'total_amount' => 250_000,
            'discount_code_snapshot' => null,
            'created_at' => now()->subDays(20),
        ]);
        $this->createOrder($store, $customer, [
            'order_number' => 'TOKO-1002',
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'total_amount' => 350_000,
            'discount_code_snapshot' => 'SAVE10',
            'created_at' => now()->subDays(3),
        ]);
        $this->createOrder($store, $customer, [
            'order_number' => 'TOKO-1003',
            'payment_status' => Order::PAYMENT_STATUS_PENDING,
            'total_amount' => 999_000,
            'created_at' => now()->subDay(),
        ]);

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/customers/'.$customer->id))
            ->assertOk()
            ->assertSee('Customer profile')
            ->assertSee('Back to Customers')
            ->assertSee('Customer details')
            ->assertSee('Purchase summary')
            ->assertSee('Nadia Buyer')
            ->assertSee('nadia@example.test')
            ->assertSee('+62 812 0000')
            ->assertSee('Repeat buyer')
            ->assertSee('Email eligible')
            ->assertSee('Pelanggan bisa menerima automasi email merchant saat retention diaktifkan.')
            ->assertSee('Suppression status')
            ->assertSee('No suppression record')
            ->assertSee('Suppression records will become enforceable before retention automations start sending.')
            ->assertSee('Paid orders')
            ->assertSee('2')
            ->assertSee('Total spent')
            ->assertSee('IDR 600,000')
            ->assertSee('Average order value')
            ->assertSee('IDR 300,000')
            ->assertSee('Last discount used')
            ->assertSee('SAVE10')
            ->assertSee('Recent orders')
            ->assertSee('TOKO-1002')
            ->assertDontSee('IDR 999,000')
            ->assertSee('Retention history')
            ->assertSee('No retention emails sent yet')
            ->assertSee('Retention email activity will appear here once enabled.');

        $this->assertMerchantPageNotFound(
            $this->actingAs($admin)->get($this->centralUrl('/admin/customers/'.$foreignCustomer->id))
        );

        Carbon::setTestNow();
    }

    public function test_customer_crm_access_is_staff_permission_gated(): void
    {
        $store = $this->createStore('tokoku');
        $ordersStaff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            'orders',
        ], [
            'email' => 'orders-staff@example.test',
        ]);
        $crmStaff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            'customers',
        ], [
            'email' => 'crm-staff@example.test',
        ]);

        $this->assertMerchantPageNotFound(
            $this->actingAs($ordersStaff)->get($this->centralUrl('/admin/customers'))
        );

        $this->flushSession();

        $this->actingAs($crmStaff)
            ->get($this->centralUrl('/admin/customers'))
            ->assertOk()
            ->assertSee('Pelanggan');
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

    private function createMerchantMembership(Store $store, string $role, ?array $permissions = null, array $userAttributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'email' => $store->handle.'-'.$role.'@example.test',
            'password' => Hash::make('secret1234'),
        ], $userAttributes));

        StoreUser::query()->create([
            'store_id' => $store->id,
            'user_id' => $user->id,
            'role' => $role,
            'permissions_json' => $role === StoreUser::ROLE_ADMIN ? null : ($permissions ?? []),
        ]);

        return $user;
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createOrder(Store $store, Customer $customer, array $attributes = []): Order
    {
        $createdAt = $attributes['created_at'] ?? now();
        unset($attributes['created_at']);

        $totalAmount = (int) ($attributes['total_amount'] ?? 100_000);
        $order = Order::query()->create(array_merge([
            'store_id' => $store->id,
            'customer_id' => $customer->id,
            'order_number' => 'ORD-'.$customer->id.'-'.fake()->unique()->numerify('####'),
            'customer_email_snapshot' => $customer->email,
            'customer_phone_snapshot' => (string) $customer->phone_raw,
            'currency' => 'IDR',
            'status' => 'open',
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'fulfillment_status' => 'unfulfilled',
            'items_subtotal_amount' => $totalAmount,
            'discount_code_snapshot' => null,
            'discount_type_snapshot' => null,
            'discount_value_snapshot' => null,
            'discount_amount' => 0,
            'items_subtotal_after_discount_amount' => $totalAmount,
            'shipping_amount' => 0,
            'total_amount' => $totalAmount,
        ], $attributes));

        $order->forceFill([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ])->save();

        return $order;
    }

    private function centralUrl(string $path): string
    {
        return 'http://localhost'.$path;
    }

    private function assertMerchantPageNotFound(TestResponse $response): void
    {
        $response->assertNotFound();
        $this->assertNotSame('', trim($response->getContent()));
        $response->assertDontSee('No access');
    }

    /**
     * @return array<string, array{isEnabled: bool, label: string}>
     */
    private function customerExportColumnMap(): array
    {
        return [
            'name' => ['isEnabled' => true, 'label' => 'Name'],
            'email' => ['isEnabled' => true, 'label' => 'Email'],
            'phone' => ['isEnabled' => true, 'label' => 'Phone / WhatsApp'],
            'email_status' => ['isEnabled' => true, 'label' => 'Email status'],
            'email_opt_in' => ['isEnabled' => true, 'label' => 'Email opt-in'],
            'whatsapp_opt_in' => ['isEnabled' => true, 'label' => 'WhatsApp opt-in'],
            'segments' => ['isEnabled' => true, 'label' => 'Segments'],
            'paid_orders_count' => ['isEnabled' => true, 'label' => 'Paid orders'],
            'total_spent' => ['isEnabled' => true, 'label' => 'Total spent'],
            'average_order_value' => ['isEnabled' => true, 'label' => 'Average order value'],
            'first_order_at' => ['isEnabled' => true, 'label' => 'First order date'],
            'last_order_at' => ['isEnabled' => true, 'label' => 'Last order date'],
            'days_since_last_order' => ['isEnabled' => true, 'label' => 'Days since last order'],
            'last_discount_code' => ['isEnabled' => true, 'label' => 'Last discount used'],
            'suppression_status' => ['isEnabled' => true, 'label' => 'Suppression status'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function customerExportColumnLabels(): array
    {
        return collect($this->customerExportColumnMap())
            ->mapWithKeys(fn (array $column, string $name): array => [$name => $column['label']])
            ->all();
    }
}
