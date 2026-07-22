<?php

namespace Tests\Feature;

use App\Filament\Pages\Analytics;
use App\Filament\Pages\Billing;
use App\Filament\Pages\Collections;
use App\Filament\Pages\Customers;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Deliveries;
use App\Filament\Pages\Discounts;
use App\Filament\Pages\Domains;
use App\Filament\Pages\EditStaffMember;
use App\Filament\Pages\FinanceLedger;
use App\Filament\Pages\Inventory;
use App\Filament\Pages\Navigation;
use App\Filament\Pages\Notifications;
use App\Filament\Pages\Onboarding;
use App\Filament\Pages\Orders;
use App\Filament\Pages\Payments;
use App\Filament\Pages\PayoutRequests;
use App\Filament\Pages\Products;
use App\Filament\Pages\Returns;
use App\Filament\Pages\Settings as SettingsHub;
use App\Filament\Pages\ShippingSettings;
use App\Filament\Pages\Staff;
use App\Filament\Pages\StoreSettings;
use App\Filament\Pages\Theme;
use App\Filament\Pages\Wallet;
use App\Filament\Widgets\MerchantDashboardProcessingOrders;
use App\Models\Store;
use App\Models\StoreDomain;
use App\Models\StoreUser;
use App\Models\User;
use App\Services\MerchantAccessService;
use App\Support\CurrentMerchantMembershipResolver;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use ReflectionMethod;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class MerchantStaffPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_admin_can_view_staff_management_screen(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/settings/staff'))
            ->assertOk()
            ->assertSee('Staff')
            ->assertSee(__('merchant.pages.staff.subheading'))
            ->assertSee('Back to Settings')
            ->assertSee('/admin/settings', false)
            ->assertSee('Staff summary')
            ->assertSee('Team members table')
            ->assertSee('Invite or add staff')
            ->assertSee('Staff permission model note')
            ->assertSee('Actions and safety note');
    }

    public function test_store_admin_sidebar_uses_the_requested_navigation_group_and_page_order(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $this->actingAs($admin);

        $panel = Filament::getPanel('admin');

        $this->assertSame([
            __('merchant.navigation.groups.store'),
            __('merchant.navigation.groups.sales'),
            __('merchant.navigation.groups.catalog'),
            __('merchant.navigation.groups.finance'),
            __('merchant.navigation.groups.storefront'),
            __('merchant.navigation.groups.store_settings'),
        ], array_map(
            static fn (string|NavigationGroup $group): string => $group instanceof NavigationGroup
                ? (string) $group->getLabel()
                : $group,
            $panel->getNavigationGroups(),
        ));

        $this->assertSidebarPageNavigation(Dashboard::class, __('merchant.navigation.groups.store'), 0);
        $this->assertSidebarPageNavigation(Onboarding::class, __('merchant.navigation.groups.store'), 1);
        $this->assertSidebarPageNavigation(Analytics::class, __('merchant.navigation.groups.store'), 2);
        $this->assertSidebarPageNavigation(Orders::class, __('merchant.navigation.groups.sales'), 1);
        $this->assertSidebarPageNavigation(Deliveries::class, __('merchant.navigation.groups.sales'), 2);
        $this->assertSidebarPageNavigation(Customers::class, __('merchant.navigation.groups.sales'), 3);
        $this->assertSidebarPageNavigation(Discounts::class, __('merchant.navigation.groups.sales'), 4);
        $this->assertSidebarPageNavigation(Returns::class, __('merchant.navigation.groups.sales'), 5);
        $this->assertSidebarPageNavigation(Products::class, __('merchant.navigation.groups.catalog'), 1);
        $this->assertSidebarPageNavigation(Collections::class, __('merchant.navigation.groups.catalog'), 2);
        $this->assertSidebarPageNavigation(Inventory::class, __('merchant.navigation.groups.catalog'), 3);
        $this->assertSidebarPageNavigation(FinanceLedger::class, __('merchant.navigation.groups.finance'), 1);
        $this->assertSame(__('merchant.navigation.items.finance_overview'), FinanceLedger::getNavigationLabel());
        $this->assertSidebarPageNavigation(Theme::class, __('merchant.navigation.groups.storefront'), 1);
        $this->assertSidebarPageNavigation(Navigation::class, __('merchant.navigation.groups.storefront'), 2);
        $this->assertSidebarPageNavigation(SettingsHub::class, __('merchant.navigation.groups.store_settings'), 1);

        $this->assertPageHiddenFromSidebar(Wallet::class);
        $this->assertPageHiddenFromSidebar(PayoutRequests::class);
        $this->assertPageHiddenFromSidebar(Payments::class);
        $this->assertPageHiddenFromSidebar(Domains::class);
        $this->assertPageHiddenFromSidebar(ShippingSettings::class);
        $this->assertPageHiddenFromSidebar(Notifications::class);
        $this->assertPageHiddenFromSidebar(Billing::class);
        $this->assertPageHiddenFromSidebar(Staff::class);
        $this->assertPageHiddenFromSidebar(StoreSettings::class);
    }

    /**
     * @param  class-string  $pageClass
     */
    private function assertSidebarPageNavigation(string $pageClass, string $group, int $sort): void
    {
        $this->assertSame($group, $pageClass::getNavigationGroup());
        $this->assertSame($sort, $pageClass::getNavigationSort());
        $this->assertTrue($pageClass::shouldRegisterNavigation());
    }

    /**
     * @param  class-string  $pageClass
     */
    private function assertPageHiddenFromSidebar(string $pageClass): void
    {
        $this->assertFalse($pageClass::shouldRegisterNavigation(), $pageClass.' should not register in the sidebar.');
    }

    public function test_staff_sidebar_shows_only_allowed_modules(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
            MerchantAccessService::MODULE_ORDERS,
        ]);

        $this->actingAs($staff)
            ->get($this->centralUrl('/admin/products'))
            ->assertOk()
            ->assertSee('/admin/products', false)
            ->assertSee('/admin/orders', false)
            ->assertDontSee('/admin/collections', false)
            ->assertDontSee('/admin/settings/payments', false)
            ->assertDontSee('/admin/settings/domains', false)
            ->assertDontSee('/admin/billing', false)
            ->assertDontSee('/admin/settings/staff', false)
            ->assertDontSee('/admin/settings/notifications', false)
            ->assertDontSee('/admin/settings/store', false);
    }

    public function test_dashboard_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createStore('dashboard-lock-store');
        $otherStore = $this->createStore('dashboard-lock-other-store');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $component = Livewire::actingAs($admin)->test(Dashboard::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('store', $otherStore);
    }

    public function test_dashboard_widgets_lock_store_scope_and_hide_links_for_dashboard_only_staff(): void
    {
        $store = $this->createStore('dashboard-widget-lock-store');
        $otherStore = $this->createStore('dashboard-widget-lock-other');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_DASHBOARD,
        ]);

        $this->actingAs($staff)
            ->get($this->centralUrl('/admin'))
            ->assertOk()
            ->assertSee('Performa Penjualan')
            ->assertSee('Pengumuman')
            ->assertDontSee('/admin/orders', false)
            ->assertDontSee('/admin/inventory', false)
            ->assertDontSee('analytics-tab=products', false);

        $component = Livewire::actingAs($staff)->test(MerchantDashboardProcessingOrders::class, [
            'storeId' => $store->id,
        ]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('storeId', $otherStore->id);
    }

    public function test_store_admin_settings_hub_groups_settings_cards(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/settings'))
            ->assertOk()
            ->assertSee('Settings')
            ->assertSee(__('merchant.pages.settings.subheading'))
            ->assertSee(__('Store'))
            ->assertSee(__('Account'))
            ->assertSee(__('Payments'))
            ->assertSee(__('Domains'))
            ->assertSee(__('Shipping'))
            ->assertSee(__('Notifications'))
            ->assertSee(__('Store settings'))
            ->assertSee(__('Billing'))
            ->assertSee(__('Staff'))
            ->assertSee('/admin/settings/payments', false)
            ->assertSee('/admin/settings/domains', false)
            ->assertSee('/admin/settings/shipping', false)
            ->assertSee('/admin/settings/notifications', false)
            ->assertSee('/admin/settings/store', false)
            ->assertSee('/admin/billing', false)
            ->assertSee('/admin/settings/staff', false);
    }

    public function test_settings_hub_rechecks_current_store_access_between_livewire_requests(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $component = Livewire::actingAs($admin)->test(SettingsHub::class);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $admin->id)
            ->delete();

        auth()->setUser($admin->fresh());

        $this->expectException(NotFoundHttpException::class);

        $method = new ReflectionMethod(SettingsHub::class, 'getViewData');
        $method->setAccessible(true);
        $method->invoke($component->instance());
    }

    public function test_store_settings_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('other', 'other.localhost');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $component = Livewire::actingAs($admin)->test(StoreSettings::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('store', $otherStore);
    }

    public function test_store_settings_rechecks_current_store_access_before_saving(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $component = Livewire::actingAs($admin)
            ->test(StoreSettings::class)
            ->fillForm([
                'store_name' => 'Tampered Tokoku',
                'contact_email' => 'tampered@example.test',
                'contact_phone' => null,
                'remove_logo' => false,
            ]);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $admin->id)
            ->delete();

        auth()->setUser($admin->fresh());

        try {
            $component->instance()->save();
            $this->fail('Expected stale store settings access to abort.');
        } catch (NotFoundHttpException) {
            $this->assertSame('Tokoku', $store->fresh()->name);
        }
    }

    public function test_settings_hub_filters_cards_for_staff_permissions(): void
    {
        $store = $this->createStore('tokoku');
        $shippingStaff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_SHIPPING,
        ]);

        $this->actingAs($shippingStaff)
            ->get($this->centralUrl('/admin/settings'))
            ->assertOk()
            ->assertSee(__('Shipping'))
            ->assertSee('/admin/settings/shipping', false)
            ->assertDontSee(__('Payments'))
            ->assertDontSee(__('Domains'))
            ->assertDontSee(__('Billing'))
            ->assertDontSee(__('Staff'))
            ->assertDontSee('/admin/settings/payments', false)
            ->assertDontSee('/admin/settings/domains', false)
            ->assertDontSee('/admin/billing', false)
            ->assertDontSee('/admin/settings/staff', false);

        $catalogStaff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
        ], [
            'email' => 'tokoku-catalog-staff@example.test',
        ]);

        $this->actingAs($catalogStaff);

        $this->assertPageHiddenFromSidebar(SettingsHub::class);
    }

    public function test_hidden_finance_and_settings_child_pages_stay_directly_accessible_to_admins(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        foreach ([
            '/admin/finance/wallet',
            '/admin/finance/payouts',
            '/admin/settings/payments',
            '/admin/settings/domains',
            '/admin/settings/shipping',
            '/admin/settings/notifications',
            '/admin/billing',
            '/admin/settings/staff',
            '/admin/settings/store',
        ] as $url) {
            $this->actingAs($admin)
                ->get($this->centralUrl($url))
                ->assertOk();
        }
    }

    public function test_staff_accessing_disallowed_products_page_gets_404_not_blank_page(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_ORDERS,
        ]);

        $this->assertMerchantPageNotFound(
            $this->actingAs($staff)->get($this->centralUrl('/admin/products'))
        );
    }

    public function test_staff_accessing_disallowed_orders_page_gets_404_not_blank_page(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
        ]);

        $this->assertMerchantPageNotFound(
            $this->actingAs($staff)->get($this->centralUrl('/admin/orders'))
        );
    }

    public function test_staff_accessing_disallowed_finance_page_gets_404_not_blank_page(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_ORDERS,
        ]);

        $this->assertMerchantPageNotFound(
            $this->actingAs($staff)->get($this->centralUrl('/admin/finance/ledger'))
        );
    }

    public function test_staff_accessing_admin_only_domains_page_gets_404_not_blank_page(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
            MerchantAccessService::MODULE_ORDERS,
        ]);

        $this->assertMerchantPageNotFound(
            $this->actingAs($staff)->get($this->centralUrl('/admin/settings/domains'))
        );
    }

    public function test_staff_accessing_admin_only_payments_settings_page_gets_404_not_blank_page(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
            MerchantAccessService::MODULE_ORDERS,
        ]);

        $this->assertMerchantPageNotFound(
            $this->actingAs($staff)->get($this->centralUrl('/admin/settings/payments'))
        );
    }

    public function test_staff_accessing_admin_only_billing_page_gets_404_not_blank_page(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
            MerchantAccessService::MODULE_ORDERS,
        ]);

        $this->assertMerchantPageNotFound(
            $this->actingAs($staff)->get($this->centralUrl('/admin/billing'))
        );
    }

    public function test_staff_accessing_admin_only_staff_management_page_gets_404_not_blank_page(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
            MerchantAccessService::MODULE_ORDERS,
        ]);

        $this->assertMerchantPageNotFound(
            $this->actingAs($staff)->get($this->centralUrl('/admin/settings/staff'))
        );
    }

    public function test_staff_management_store_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('other', 'other.localhost');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $component = Livewire::actingAs($admin)->test(Staff::class);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('store', $otherStore);
    }

    public function test_staff_management_rechecks_current_store_access_before_listing_members(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $component = Livewire::actingAs($admin)->test(Staff::class);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $admin->id)
            ->delete();

        auth()->setUser($admin->fresh());

        $this->expectException(NotFoundHttpException::class);

        $method = new ReflectionMethod(Staff::class, 'membersTableQuery');
        $method->setAccessible(true);
        $method->invoke($component->instance());
    }

    public function test_manual_action_routes_are_blocked_for_disallowed_module(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_ORDERS,
        ]);

        $this->actingAs($staff)
            ->post($this->centralUrl('/admin/products'), [])
            ->assertNotFound();

        $this->actingAs($staff)
            ->post($this->centralUrl('/admin/billing/refresh'), [])
            ->assertNotFound();
    }

    public function test_staff_direct_action_routes_cannot_escalate_or_mutate_staff_memberships(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
            MerchantAccessService::MODULE_ORDERS,
        ]);
        $membership = $staff->storeUsers()->where('store_id', $store->id)->firstOrFail();
        $invitee = User::factory()->create([
            'email' => 'staff-forged-invite@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        $this->actingAs($staff)
            ->post($this->centralUrl('/admin/settings/staff'), [
                'email' => $invitee->email,
                'role' => StoreUser::ROLE_ADMIN,
                'permissions' => [
                    MerchantAccessService::MODULE_STAFF,
                    MerchantAccessService::MODULE_BILLING,
                ],
            ])
            ->assertNotFound();

        $this->actingAs($staff)
            ->put($this->centralUrl('/admin/settings/staff/'.$membership->id), [
                'role' => StoreUser::ROLE_ADMIN,
                'permissions' => [
                    MerchantAccessService::MODULE_STAFF,
                    MerchantAccessService::MODULE_BILLING,
                ],
            ])
            ->assertNotFound();

        $this->actingAs($staff)
            ->delete($this->centralUrl('/admin/settings/staff/'.$membership->id))
            ->assertNotFound();

        $this->assertDatabaseMissing('store_users', [
            'store_id' => $store->id,
            'user_id' => $invitee->id,
        ]);
        $this->assertDatabaseHas('store_users', [
            'id' => $membership->id,
            'role' => StoreUser::ROLE_STAFF,
        ]);
    }

    public function test_sidebar_hidden_module_direct_url_returns_404(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
        ]);

        $this->assertMerchantPageNotFound(
            $this->actingAs($staff)->get($this->centralUrl('/admin/discounts'))
        );
    }

    public function test_current_store_membership_session_controls_access_per_store(): void
    {
        $user = User::factory()->create([
            'email' => 'shared-merchant@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        $storeA = $this->createStore('storea', 'storea.localhost');
        $storeB = $this->createStore('storeb', 'storeb.localhost');

        StoreUser::query()->create([
            'store_id' => $storeA->id,
            'user_id' => $user->id,
            'role' => StoreUser::ROLE_ADMIN,
            'permissions_json' => null,
        ]);

        StoreUser::query()->create([
            'store_id' => $storeB->id,
            'user_id' => $user->id,
            'role' => StoreUser::ROLE_STAFF,
            'permissions_json' => [MerchantAccessService::MODULE_ORDERS],
        ]);

        $response = $this->withSession([CurrentMerchantMembershipResolver::SESSION_KEY => $storeB->id])
            ->actingAs($user)
            ->get($this->centralUrl('/admin/products'));

        $this->assertMerchantPageNotFound($response);

        $this->withSession([CurrentMerchantMembershipResolver::SESSION_KEY => $storeA->id])
            ->actingAs($user)
            ->get($this->centralUrl('/admin/products'))
            ->assertOk();
    }

    public function test_cross_store_staff_edit_surface_is_not_accessible(): void
    {
        $admin = User::factory()->create();
        $storeA = $this->createStore('storea', 'storea.localhost');
        $storeB = $this->createStore('storeb', 'storeb.localhost');

        StoreUser::query()->create([
            'store_id' => $storeA->id,
            'user_id' => $admin->id,
            'role' => StoreUser::ROLE_ADMIN,
            'permissions_json' => null,
        ]);

        $foreignMember = StoreUser::query()->create([
            'store_id' => $storeB->id,
            'user_id' => User::factory()->create(['email' => 'staff-b@example.test'])->id,
            'role' => StoreUser::ROLE_STAFF,
            'permissions_json' => [MerchantAccessService::MODULE_PRODUCTS],
        ]);

        $this->withSession([CurrentMerchantMembershipResolver::SESSION_KEY => $storeA->id])
            ->actingAs($admin)
            ->get($this->centralUrl('/admin/settings/staff/'.$foreignMember->id.'/edit'))
            ->assertNotFound();
    }

    public function test_cross_store_staff_action_routes_cannot_mutate_foreign_memberships(): void
    {
        $admin = User::factory()->create();
        $storeA = $this->createStore('storea', 'storea.localhost');
        $storeB = $this->createStore('storeb', 'storeb.localhost');

        StoreUser::query()->create([
            'store_id' => $storeA->id,
            'user_id' => $admin->id,
            'role' => StoreUser::ROLE_ADMIN,
            'permissions_json' => null,
        ]);

        $foreignMember = StoreUser::query()->create([
            'store_id' => $storeB->id,
            'user_id' => User::factory()->create(['email' => 'foreign-staff-action@example.test'])->id,
            'role' => StoreUser::ROLE_STAFF,
            'permissions_json' => [MerchantAccessService::MODULE_PRODUCTS],
        ]);

        $this->withSession([CurrentMerchantMembershipResolver::SESSION_KEY => $storeA->id])
            ->actingAs($admin)
            ->put($this->centralUrl('/admin/settings/staff/'.$foreignMember->id), [
                'role' => StoreUser::ROLE_ADMIN,
                'permissions' => [],
            ])
            ->assertNotFound();

        $this->withSession([CurrentMerchantMembershipResolver::SESSION_KEY => $storeA->id])
            ->actingAs($admin)
            ->delete($this->centralUrl('/admin/settings/staff/'.$foreignMember->id))
            ->assertNotFound();

        $this->assertDatabaseHas('store_users', [
            'id' => $foreignMember->id,
            'store_id' => $storeB->id,
            'role' => StoreUser::ROLE_STAFF,
            'permissions_json' => json_encode([MerchantAccessService::MODULE_PRODUCTS]),
        ]);
    }

    public function test_edit_staff_member_record_scope_cannot_be_tampered_through_livewire_public_state(): void
    {
        $store = $this->createStore('tokoku');
        $otherStore = $this->createStore('other', 'other.localhost');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
        ], [
            'email' => 'staff-a@example.test',
        ]);
        $member = $staff->storeUsers()->where('store_id', $store->id)->firstOrFail();
        $foreignStaff = $this->createMerchantMembership($otherStore, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_ORDERS,
        ], [
            'email' => 'staff-b@example.test',
        ]);
        $foreignMember = $foreignStaff->storeUsers()->where('store_id', $otherStore->id)->firstOrFail();

        $component = Livewire::actingAs($admin)
            ->test(EditStaffMember::class, ['member' => (string) $member->id]);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $component->set('memberRecord', $foreignMember);
    }

    public function test_edit_staff_member_rechecks_current_store_access_before_saving(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
        ]);
        $member = $staff->storeUsers()->where('store_id', $store->id)->firstOrFail();

        $component = Livewire::actingAs($admin)
            ->test(EditStaffMember::class, ['member' => (string) $member->id])
            ->fillForm([
                'role' => StoreUser::ROLE_STAFF,
                'permissions' => [MerchantAccessService::MODULE_ORDERS],
            ]);

        StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $admin->id)
            ->delete();

        auth()->setUser($admin->fresh());

        try {
            $component->instance()->save();
            $this->fail('Expected stale staff edit access to abort.');
        } catch (NotFoundHttpException) {
            $this->assertSame([MerchantAccessService::MODULE_PRODUCTS], $member->fresh()->permissions_json);
        }
    }

    public function test_cannot_demote_last_store_admin(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $membership = $admin->storeUsers()->firstOrFail();

        $this->actingAs($admin)
            ->from($this->centralUrl('/admin/settings/staff/'.$membership->id.'/edit'))
            ->put($this->centralUrl('/admin/settings/staff/'.$membership->id), [
                'role' => StoreUser::ROLE_STAFF,
                'permissions' => [MerchantAccessService::MODULE_DASHBOARD],
            ])
            ->assertRedirect($this->centralUrl('/admin/settings/staff/'.$membership->id.'/edit'))
            ->assertSessionHasErrors('role');

        $this->assertSame(StoreUser::ROLE_ADMIN, $membership->fresh()->role);
    }

    public function test_cannot_remove_last_store_admin(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $membership = $admin->storeUsers()->firstOrFail();

        $this->actingAs($admin)
            ->from($this->centralUrl('/admin/settings/staff'))
            ->delete($this->centralUrl('/admin/settings/staff/'.$membership->id))
            ->assertRedirect($this->centralUrl('/admin/settings/staff'))
            ->assertSessionHasErrors('role');

        $this->assertDatabaseHas('store_users', [
            'id' => $membership->id,
            'role' => StoreUser::ROLE_ADMIN,
        ]);
    }

    public function test_store_admin_can_add_staff_and_update_permissions_for_this_store_only(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $invitee = User::factory()->create([
            'email' => 'staff-member@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        $this->actingAs($admin)
            ->post($this->centralUrl('/admin/settings/staff'), [
                'email' => $invitee->email,
                'role' => StoreUser::ROLE_STAFF,
                'permissions' => [
                    MerchantAccessService::MODULE_PRODUCTS,
                    MerchantAccessService::MODULE_ORDERS,
                ],
            ])
            ->assertRedirect($this->centralUrl('/admin/settings/staff'))
            ->assertSessionHas('status', 'Team member added.');

        $membership = StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $invitee->id)
            ->firstOrFail();

        $this->assertSame(StoreUser::ROLE_STAFF, $membership->role);
        $this->assertSame([
            MerchantAccessService::MODULE_PRODUCTS,
            MerchantAccessService::MODULE_ORDERS,
        ], $membership->permissions_json);

        $this->actingAs($admin)
            ->put($this->centralUrl('/admin/settings/staff/'.$membership->id), [
                'role' => StoreUser::ROLE_STAFF,
                'permissions' => [MerchantAccessService::MODULE_SHIPPING],
            ])
            ->assertRedirect($this->centralUrl('/admin/settings/staff/'.$membership->id.'/edit'))
            ->assertSessionHas('status', 'Team access updated.');

        $this->assertSame([MerchantAccessService::MODULE_SHIPPING], $membership->fresh()->permissions_json);
    }

    public function test_staff_role_permissions_ignore_admin_only_modules_from_forged_payloads(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $invitee = User::factory()->create([
            'email' => 'staff-admin-only-permissions@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        $this->actingAs($admin)
            ->post($this->centralUrl('/admin/settings/staff'), [
                'email' => $invitee->email,
                'role' => StoreUser::ROLE_STAFF,
                'permissions' => [
                    MerchantAccessService::MODULE_PRODUCTS,
                    MerchantAccessService::MODULE_STAFF,
                    MerchantAccessService::MODULE_BILLING,
                    MerchantAccessService::MODULE_PAYMENTS,
                ],
            ])
            ->assertRedirect($this->centralUrl('/admin/settings/staff'));

        $membership = StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $invitee->id)
            ->firstOrFail();

        $this->assertSame([MerchantAccessService::MODULE_PRODUCTS], $membership->permissions_json);
    }

    public function test_filament_staff_page_can_add_staff_using_existing_service_rules(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $invitee = User::factory()->create([
            'email' => 'filament-staff@example.test',
            'password' => Hash::make('secret1234'),
        ]);

        Livewire::actingAs($admin)
            ->test(Staff::class)
            ->fillForm([
                'email' => $invitee->email,
                'role' => StoreUser::ROLE_STAFF,
                'permissions' => [
                    MerchantAccessService::MODULE_PRODUCTS,
                    MerchantAccessService::MODULE_ORDERS,
                ],
            ])
            ->call('inviteMember')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/settings/staff');

        $membership = StoreUser::query()
            ->where('store_id', $store->id)
            ->where('user_id', $invitee->id)
            ->firstOrFail();

        $this->assertSame(StoreUser::ROLE_STAFF, $membership->role);
        $this->assertSame([
            MerchantAccessService::MODULE_PRODUCTS,
            MerchantAccessService::MODULE_ORDERS,
        ], $membership->permissions_json);
    }

    public function test_filament_edit_staff_page_can_update_permissions_using_existing_service_rules(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);
        $staff = $this->createMerchantMembership($store, StoreUser::ROLE_STAFF, [
            MerchantAccessService::MODULE_PRODUCTS,
        ]);
        $membership = $staff->storeUsers()->where('store_id', $store->id)->firstOrFail();

        Livewire::actingAs($admin)
            ->test(EditStaffMember::class, ['member' => (string) $membership->id])
            ->fillForm([
                'role' => StoreUser::ROLE_STAFF,
                'permissions' => [MerchantAccessService::MODULE_SHIPPING],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin/settings/staff/'.$membership->id.'/edit');

        $this->assertSame(
            [MerchantAccessService::MODULE_SHIPPING],
            $membership->fresh()->permissions_json,
        );
    }

    public function test_store_admin_allowed_pages_are_unaffected(): void
    {
        $store = $this->createStore('tokoku');
        $admin = $this->createMerchantMembership($store, StoreUser::ROLE_ADMIN);

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/products'))
            ->assertOk();

        $this->actingAs($admin)
            ->get($this->centralUrl('/admin/settings/staff'))
            ->assertOk();
    }

    public function test_staff_can_authenticate_centrally_and_is_redirected_to_first_allowed_module(): void
    {
        $store = $this->createStore('tokoku');
        $staff = $this->createMerchantMembership(
            $store,
            StoreUser::ROLE_STAFF,
            [MerchantAccessService::MODULE_PRODUCTS],
            [
                'email' => 'staff-login@example.test',
                'password' => Hash::make('secret1234'),
            ],
        );

        $this->post($this->centralUrl('/merchant/login'), [
            'email' => 'staff-login@example.test',
            'password' => 'secret1234',
        ])->assertRedirect('/admin/products');

        $this->assertAuthenticatedAs($staff);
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
}
