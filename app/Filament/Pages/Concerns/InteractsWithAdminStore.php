<?php

namespace App\Filament\Pages\Concerns;

use App\Filament\Pages\BasePaymentOnboardingPage;
use App\Filament\Pages\Billing;
use App\Filament\Pages\BillingInvoiceDetail;
use App\Filament\Pages\BillingInvoices;
use App\Filament\Pages\BillingPrepay;
use App\Filament\Pages\CollectionCreate;
use App\Filament\Pages\CollectionEdit;
use App\Filament\Pages\Collections;
use App\Filament\Pages\CustomerDetail;
use App\Filament\Pages\Customers;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Deliveries;
use App\Filament\Pages\DeliveryDetail;
use App\Filament\Pages\DiscountCreate;
use App\Filament\Pages\DiscountDetail;
use App\Filament\Pages\DiscountEdit;
use App\Filament\Pages\Discounts;
use App\Filament\Pages\Domains;
use App\Filament\Pages\DomainsAdd;
use App\Filament\Pages\DomainsBuy;
use App\Filament\Pages\DomainsDetail;
use App\Filament\Pages\EditNotificationTemplate;
use App\Filament\Pages\EditStaffMember;
use App\Filament\Pages\FinanceLedger;
use App\Filament\Pages\ManagedDomainDetail;
use App\Filament\Pages\Media;
use App\Filament\Pages\Navigation;
use App\Filament\Pages\NavigationEdit;
use App\Filament\Pages\Notifications;
use App\Filament\Pages\NotificationTemplates;
use App\Filament\Pages\Onboarding;
use App\Filament\Pages\OrderDetail;
use App\Filament\Pages\OrderRefundCreate;
use App\Filament\Pages\OrderReturnCreate;
use App\Filament\Pages\Orders;
use App\Filament\Pages\PaymentOnboarding;
use App\Filament\Pages\PaymentOnboardingAddress;
use App\Filament\Pages\PaymentOnboardingBusiness;
use App\Filament\Pages\PaymentOnboardingDocuments;
use App\Filament\Pages\PaymentOnboardingRepresentative;
use App\Filament\Pages\PaymentOnboardingReview;
use App\Filament\Pages\PaymentOnboardingStatus;
use App\Filament\Pages\Payments;
use App\Filament\Pages\PayoutDetail;
use App\Filament\Pages\PayoutRequestCreate;
use App\Filament\Pages\PayoutRequests;
use App\Filament\Pages\ProductCreate;
use App\Filament\Pages\ProductEdit;
use App\Filament\Pages\Products;
use App\Filament\Pages\ReturnDetail;
use App\Filament\Pages\Returns;
use App\Filament\Pages\ShippingOrigin;
use App\Filament\Pages\ShippingPackage;
use App\Filament\Pages\ShippingSettings;
use App\Filament\Pages\ShippingStatus;
use App\Filament\Pages\ShippingTestRates;
use App\Filament\Pages\Staff;
use App\Filament\Pages\StoreSettings;
use App\Filament\Pages\Theme;
use App\Filament\Pages\ThemeCustomize;
use App\Filament\Pages\Wallet;
use App\Models\Store;
use App\Models\StoreUser;
use App\Services\MerchantAccessService;
use App\Support\AdminStoreResolver;
use Filament\Notifications\Notification;
use UnitEnum;

trait InteractsWithAdminStore
{
    /**
     * @var array<class-string, string>
     */
    protected static array $modulePermissionMap = [
        Dashboard::class => MerchantAccessService::MODULE_DASHBOARD,
        Onboarding::class => MerchantAccessService::MODULE_ONBOARDING,
        Products::class => MerchantAccessService::MODULE_PRODUCTS,
        ProductCreate::class => MerchantAccessService::MODULE_PRODUCTS,
        ProductEdit::class => MerchantAccessService::MODULE_PRODUCTS,
        Collections::class => MerchantAccessService::MODULE_COLLECTIONS,
        CollectionCreate::class => MerchantAccessService::MODULE_COLLECTIONS,
        CollectionEdit::class => MerchantAccessService::MODULE_COLLECTIONS,
        Theme::class => MerchantAccessService::MODULE_THEME,
        ThemeCustomize::class => MerchantAccessService::MODULE_THEME,
        Media::class => MerchantAccessService::MODULE_THEME,
        Navigation::class => MerchantAccessService::MODULE_NAVIGATION,
        NavigationEdit::class => MerchantAccessService::MODULE_NAVIGATION,
        Orders::class => MerchantAccessService::MODULE_ORDERS,
        OrderDetail::class => MerchantAccessService::MODULE_ORDERS,
        Deliveries::class => MerchantAccessService::MODULE_ORDERS,
        DeliveryDetail::class => MerchantAccessService::MODULE_ORDERS,
        Customers::class => MerchantAccessService::MODULE_CUSTOMERS,
        CustomerDetail::class => MerchantAccessService::MODULE_CUSTOMERS,
        Returns::class => MerchantAccessService::MODULE_RETURNS,
        ReturnDetail::class => MerchantAccessService::MODULE_RETURNS,
        OrderReturnCreate::class => MerchantAccessService::MODULE_RETURNS,
        OrderRefundCreate::class => MerchantAccessService::MODULE_RETURNS,
        Discounts::class => MerchantAccessService::MODULE_DISCOUNTS,
        DiscountCreate::class => MerchantAccessService::MODULE_DISCOUNTS,
        DiscountEdit::class => MerchantAccessService::MODULE_DISCOUNTS,
        DiscountDetail::class => MerchantAccessService::MODULE_DISCOUNTS,
        Wallet::class => MerchantAccessService::MODULE_FINANCE,
        FinanceLedger::class => MerchantAccessService::MODULE_FINANCE,
        PayoutRequests::class => MerchantAccessService::MODULE_FINANCE,
        PayoutDetail::class => MerchantAccessService::MODULE_FINANCE,
        PayoutRequestCreate::class => MerchantAccessService::MODULE_FINANCE,
        ShippingSettings::class => MerchantAccessService::MODULE_SHIPPING,
        ShippingOrigin::class => MerchantAccessService::MODULE_SHIPPING,
        ShippingPackage::class => MerchantAccessService::MODULE_SHIPPING,
        ShippingStatus::class => MerchantAccessService::MODULE_SHIPPING,
        ShippingTestRates::class => MerchantAccessService::MODULE_SHIPPING,
        Domains::class => MerchantAccessService::MODULE_DOMAINS,
        DomainsAdd::class => MerchantAccessService::MODULE_DOMAINS,
        DomainsBuy::class => MerchantAccessService::MODULE_DOMAINS,
        DomainsDetail::class => MerchantAccessService::MODULE_DOMAINS,
        ManagedDomainDetail::class => MerchantAccessService::MODULE_DOMAINS,
        Payments::class => MerchantAccessService::MODULE_PAYMENTS,
        BasePaymentOnboardingPage::class => MerchantAccessService::MODULE_PAYMENTS,
        PaymentOnboarding::class => MerchantAccessService::MODULE_PAYMENTS,
        PaymentOnboardingBusiness::class => MerchantAccessService::MODULE_PAYMENTS,
        PaymentOnboardingAddress::class => MerchantAccessService::MODULE_PAYMENTS,
        PaymentOnboardingRepresentative::class => MerchantAccessService::MODULE_PAYMENTS,
        PaymentOnboardingDocuments::class => MerchantAccessService::MODULE_PAYMENTS,
        PaymentOnboardingReview::class => MerchantAccessService::MODULE_PAYMENTS,
        PaymentOnboardingStatus::class => MerchantAccessService::MODULE_PAYMENTS,
        Notifications::class => MerchantAccessService::MODULE_NOTIFICATIONS,
        NotificationTemplates::class => MerchantAccessService::MODULE_NOTIFICATIONS,
        EditNotificationTemplate::class => MerchantAccessService::MODULE_NOTIFICATIONS,
        Billing::class => MerchantAccessService::MODULE_BILLING,
        BillingInvoices::class => MerchantAccessService::MODULE_BILLING,
        BillingInvoiceDetail::class => MerchantAccessService::MODULE_BILLING,
        BillingPrepay::class => MerchantAccessService::MODULE_BILLING,
        StoreSettings::class => MerchantAccessService::MODULE_STORE_SETTINGS,
        Staff::class => MerchantAccessService::MODULE_STAFF,
        EditStaffMember::class => MerchantAccessService::MODULE_STAFF,
    ];

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        $group = parent::getNavigationGroup();

        return is_string($group) ? static::translateMerchantNavigationText($group) : $group;
    }

    public static function getNavigationLabel(): string
    {
        return static::translateMerchantNavigationText(parent::getNavigationLabel());
    }

    private static function translateMerchantNavigationText(string $text): string
    {
        return match ($text) {
            'Store' => __('merchant.navigation.groups.store'),
            'Sales' => __('merchant.navigation.groups.sales'),
            'Catalog' => __('merchant.navigation.groups.catalog'),
            'Finance' => __('merchant.navigation.groups.finance'),
            'Storefront' => __('merchant.navigation.groups.storefront'),
            'Settings', 'Store settings' => __('merchant.navigation.groups.store_settings'),
            'Dashboard' => __('merchant.navigation.items.dashboard'),
            'Onboarding' => __('merchant.navigation.items.onboarding'),
            'Orders' => __('merchant.navigation.items.orders'),
            'Analytics' => __('merchant.navigation.items.analytics'),
            'Delivery' => __('merchant.navigation.items.delivery'),
            'Customers' => __('merchant.navigation.items.customers'),
            'Discounts' => __('merchant.navigation.items.discounts'),
            'Returns' => __('merchant.navigation.items.returns'),
            'Products' => __('merchant.navigation.items.products'),
            'Collections' => __('merchant.navigation.items.collections'),
            'Inventory' => __('merchant.navigation.items.inventory'),
            'Overview' => __('merchant.navigation.items.finance_overview'),
            'Wallet' => __('merchant.navigation.items.wallet'),
            'Payouts' => __('merchant.navigation.items.payouts'),
            'Themes' => __('merchant.navigation.items.themes'),
            'Customize' => __('merchant.navigation.items.customize'),
            'Media' => __('merchant.navigation.items.media'),
            'Navigation' => __('merchant.navigation.items.navigation'),
            'Payments' => __('merchant.navigation.items.payments'),
            'Domains' => __('merchant.navigation.items.domains'),
            'Shipping' => __('merchant.navigation.items.shipping'),
            'Notifications' => __('merchant.navigation.items.notifications'),
            'Billing' => __('merchant.navigation.items.billing'),
            'Staff' => __('merchant.navigation.items.staff'),
            default => __($text),
        };
    }

    protected function resolveAdminStore(): ?Store
    {
        return app(AdminStoreResolver::class)->resolve(auth()->user());
    }

    protected function resolveAdminMembership(): ?StoreUser
    {
        return app(AdminStoreResolver::class)->resolveMembership(auth()->user());
    }

    protected function currentMountedStoreOrFail(?Store $mountedStore): Store
    {
        $store = $this->resolveAdminStore();

        abort_unless(
            $store instanceof Store
                && $mountedStore instanceof Store
                && $store->id === $mountedStore->id,
            404,
        );

        return $store;
    }

    public function mountCanAuthorizeAccess(): void
    {
        $module = static::resolvedModulePermission();

        if ($module === null) {
            return;
        }

        abort_unless(
            app(MerchantAccessService::class)->currentUserCanAccessModule($module),
            404,
        );
    }

    public static function shouldRegisterNavigation(): bool
    {
        if (property_exists(static::class, 'shouldRegisterNavigation') && static::$shouldRegisterNavigation === false) {
            return false;
        }

        $module = static::resolvedModulePermission();

        return $module === null
            ? auth()->check()
            : app(MerchantAccessService::class)->currentUserCanAccessModule($module);
    }

    public static function canAccess(): bool
    {
        $module = static::resolvedModulePermission();

        $canAccess = $module === null
            ? auth()->check()
            : app(MerchantAccessService::class)->currentUserCanAccessModule($module);

        abort_unless($canAccess, 404);

        return true;
    }

    protected static function resolvedModulePermission(): ?string
    {
        if (property_exists(static::class, 'modulePermission') && static::$modulePermission !== null) {
            return static::$modulePermission;
        }

        foreach (static::$modulePermissionMap as $class => $module) {
            if (is_a(static::class, $class, true)) {
                return $module;
            }
        }

        return null;
    }

    protected function dispatchSessionNotifications(): void
    {
        if (session()->has('status')) {
            Notification::make()
                ->success()
                ->title((string) session('status'))
                ->send();
        }

        if (session()->has('error')) {
            Notification::make()
                ->danger()
                ->title((string) session('error'))
                ->send();
        }
    }
}
