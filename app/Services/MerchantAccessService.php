<?php

namespace App\Services;

use App\Models\StoreUser;
use App\Support\CurrentMerchantMembershipResolver;
use Illuminate\Contracts\Auth\Authenticatable;

class MerchantAccessService
{
    public const MODULE_DASHBOARD = 'dashboard';

    public const MODULE_PRODUCTS = 'products';

    public const MODULE_COLLECTIONS = 'collections';

    public const MODULE_THEME = 'theme';

    public const MODULE_NAVIGATION = 'navigation';

    public const MODULE_ORDERS = 'orders';

    public const MODULE_CUSTOMERS = 'customers';

    public const MODULE_RETURNS = 'returns';

    public const MODULE_DISCOUNTS = 'discounts';

    public const MODULE_FINANCE = 'finance';

    public const MODULE_SHIPPING = 'shipping';

    public const MODULE_DOMAINS = 'domains';

    public const MODULE_PAYMENTS = 'payments';

    public const MODULE_BILLING = 'billing';

    public const MODULE_STAFF = 'staff';

    public const MODULE_NOTIFICATIONS = 'notifications';

    public const MODULE_STORE_SETTINGS = 'store_settings';

    public const MODULE_ONBOARDING = 'onboarding';

    /**
     * @var list<string>
     */
    private const STAFF_TOGGLE_MODULES = [
        self::MODULE_DASHBOARD,
        self::MODULE_PRODUCTS,
        self::MODULE_COLLECTIONS,
        self::MODULE_THEME,
        self::MODULE_NAVIGATION,
        self::MODULE_ORDERS,
        self::MODULE_CUSTOMERS,
        self::MODULE_RETURNS,
        self::MODULE_DISCOUNTS,
        self::MODULE_FINANCE,
        self::MODULE_SHIPPING,
    ];

    /**
     * @var list<string>
     */
    private const ADMIN_ONLY_MODULES = [
        self::MODULE_DOMAINS,
        self::MODULE_PAYMENTS,
        self::MODULE_BILLING,
        self::MODULE_STAFF,
        self::MODULE_NOTIFICATIONS,
        self::MODULE_STORE_SETTINGS,
        self::MODULE_ONBOARDING,
    ];

    /**
     * @var array<string, string>
     */
    private const MODULE_LABELS = [
        self::MODULE_DASHBOARD => 'Dashboard',
        self::MODULE_PRODUCTS => 'Products',
        self::MODULE_COLLECTIONS => 'Collections',
        self::MODULE_THEME => 'Themes',
        self::MODULE_NAVIGATION => 'Navigation / Menus',
        self::MODULE_ORDERS => 'Orders',
        self::MODULE_CUSTOMERS => 'Customers / CRM',
        self::MODULE_RETURNS => 'Returns / Refunds',
        self::MODULE_DISCOUNTS => 'Discounts',
        self::MODULE_FINANCE => 'Finance / Payment Ledger',
        self::MODULE_SHIPPING => 'Shipping Settings',
        self::MODULE_DOMAINS => 'Domains',
        self::MODULE_PAYMENTS => 'Payments Settings',
        self::MODULE_BILLING => 'Billing',
        self::MODULE_STAFF => 'Staff Management',
        self::MODULE_NOTIFICATIONS => 'Notifications / Templates',
        self::MODULE_STORE_SETTINGS => 'Store Settings / Policies',
        self::MODULE_ONBOARDING => 'Onboarding',
    ];

    /**
     * @var array<string, string>
     */
    private const MODULE_URLS = [
        self::MODULE_DASHBOARD => '/admin',
        self::MODULE_PRODUCTS => '/admin/products',
        self::MODULE_COLLECTIONS => '/admin/collections',
        self::MODULE_THEME => '/admin/themes',
        self::MODULE_NAVIGATION => '/admin/navigation',
        self::MODULE_ORDERS => '/admin/orders',
        self::MODULE_CUSTOMERS => '/admin/customers',
        self::MODULE_RETURNS => '/admin/returns',
        self::MODULE_DISCOUNTS => '/admin/discounts',
        self::MODULE_FINANCE => '/admin/finance/ledger',
        self::MODULE_SHIPPING => '/admin/settings/shipping',
        self::MODULE_DOMAINS => '/admin/settings/domains',
        self::MODULE_PAYMENTS => '/admin/settings/payments',
        self::MODULE_BILLING => '/admin/billing',
        self::MODULE_STAFF => '/admin/settings/staff',
        self::MODULE_NOTIFICATIONS => '/admin/settings/notifications',
        self::MODULE_STORE_SETTINGS => '/admin/settings/store',
        self::MODULE_ONBOARDING => '/admin/onboarding',
    ];

    public function __construct(
        private readonly CurrentMerchantMembershipResolver $membershipResolver,
    ) {}

    public function currentMembership(?Authenticatable $user): ?StoreUser
    {
        return $this->membershipResolver->resolve($user);
    }

    public function currentUserCanAccessModule(string $module): bool
    {
        return $this->canAccessModule(
            $this->membershipResolver->resolve(auth()->user()),
            $module,
        );
    }

    public function canAccessModule(?StoreUser $membership, string $module): bool
    {
        if (! $membership instanceof StoreUser || $membership->store === null) {
            return false;
        }

        if ($membership->isAdmin()) {
            return true;
        }

        if (in_array($module, self::ADMIN_ONLY_MODULES, true)) {
            return false;
        }

        return in_array($module, $this->normalizePermissions($membership->permissions_json), true);
    }

    /**
     * @return array<string, string>
     */
    public function staffToggleModuleOptions(): array
    {
        return collect(self::STAFF_TOGGLE_MODULES)
            ->mapWithKeys(fn (string $module): array => [$module => self::MODULE_LABELS[$module]])
            ->all();
    }

    public function labelFor(string $module): string
    {
        return self::MODULE_LABELS[$module] ?? ucfirst(str_replace('_', ' ', $module));
    }

    /**
     * @return list<string>
     */
    public function normalizePermissions(mixed $permissions): array
    {
        if (! is_array($permissions)) {
            return [];
        }

        return collect($permissions)
            ->filter(fn (mixed $permission): bool => is_string($permission))
            ->map(fn (string $permission): string => trim($permission))
            ->filter(fn (string $permission): bool => in_array($permission, self::STAFF_TOGGLE_MODULES, true))
            ->unique()
            ->values()
            ->all();
    }

    public function accessSummary(StoreUser $membership): string
    {
        if ($membership->isAdmin()) {
            return 'Full access';
        }

        $labels = collect($this->normalizePermissions($membership->permissions_json))
            ->map(fn (string $module): string => $this->labelFor($module))
            ->values();

        if ($labels->isEmpty()) {
            return 'No modules enabled';
        }

        if ($labels->count() <= 3) {
            return $labels->implode(', ');
        }

        return $labels->take(3)->implode(', ').' +'.($labels->count() - 3).' more';
    }

    public function dashboardUrlFor(?StoreUser $membership): ?string
    {
        if ($this->canAccessModule($membership, self::MODULE_DASHBOARD)) {
            return self::MODULE_URLS[self::MODULE_DASHBOARD];
        }

        return null;
    }

    public function defaultAdminDestination(?Authenticatable $user): string
    {
        $membership = $this->membershipResolver->resolve($user);

        if (! $membership instanceof StoreUser) {
            return '/admin/create-store';
        }

        if ($membership->isAdmin()) {
            return self::MODULE_URLS[self::MODULE_ONBOARDING];
        }

        foreach (self::STAFF_TOGGLE_MODULES as $module) {
            if ($this->canAccessModule($membership, $module)) {
                return self::MODULE_URLS[$module];
            }
        }

        return self::MODULE_URLS[self::MODULE_DASHBOARD];
    }
}
