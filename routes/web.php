<?php

use App\Http\Controllers\Admin\BannerDismissalController;
use App\Http\Controllers\Admin\BillingController;
use App\Http\Controllers\Admin\CollectionController;
use App\Http\Controllers\Admin\CreateStoreController;
use App\Http\Controllers\Admin\DiscountController;
use App\Http\Controllers\Admin\DomainController;
use App\Http\Controllers\Admin\InventoryAdjustmentController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\MerchantPaymentOnboardingController;
use App\Http\Controllers\Admin\NavigationController;
use App\Http\Controllers\Admin\NotificationSettingsController;
use App\Http\Controllers\Admin\OnboardingPublishController;
use App\Http\Controllers\Admin\OrderOperationsController;
use App\Http\Controllers\Admin\OrderReturnController;
use App\Http\Controllers\Admin\PaymentSettingsController;
use App\Http\Controllers\Admin\PayoutRequestController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\RefundRequestController;
use App\Http\Controllers\Admin\ShippingSettingsController;
use App\Http\Controllers\Admin\StaffManagementController;
use App\Http\Controllers\Admin\StoreSettingsController;
use App\Http\Controllers\Admin\ThemeController;
use App\Http\Controllers\Admin\VariantImageAssignmentController;
use App\Http\Controllers\InternalDomainTlsAllowedController;
use App\Http\Controllers\Marketing\PlatformLandingContentController;
use App\Http\Controllers\Merchant\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Merchant\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Merchant\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Merchant\Auth\GoogleAuthController;
use App\Http\Controllers\Merchant\Auth\NewPasswordController;
use App\Http\Controllers\Merchant\Auth\PasswordResetLinkController;
use App\Http\Controllers\Merchant\Auth\PendingRegistrationVerificationController;
use App\Http\Controllers\Merchant\Auth\RegisteredUserController;
use App\Http\Controllers\Merchant\Auth\VerifyEmailController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\Platform\PlatformBillingInvoiceController;
use App\Http\Controllers\Platform\PlatformPaymentKycReviewController;
use App\Http\Controllers\Platform\PlatformPayoutRequestController;
use App\Http\Controllers\Platform\StoreRiskActionController;
use App\Http\Controllers\Platform\StoreRiskNoteController;
use App\Http\Controllers\Platform\StoreSupportNoteController;
use App\Http\Controllers\RajaOngkirEnterpriseWebhookController;
use App\Http\Controllers\ResendWebhookController;
use App\Http\Controllers\Storefront\CartController as StorefrontCartController;
use App\Http\Controllers\Storefront\CheckoutController;
use App\Http\Controllers\Storefront\CheckoutCouponController;
use App\Http\Controllers\Storefront\CheckoutShippingController;
use App\Http\Controllers\Storefront\CollectionController as StorefrontCollectionController;
use App\Http\Controllers\Storefront\Customer\AccountController as StorefrontAccountController;
use App\Http\Controllers\Storefront\Customer\Auth\AuthenticatedSessionController as StorefrontAuthenticatedSessionController;
use App\Http\Controllers\Storefront\Customer\Auth\NewPasswordController as StorefrontNewPasswordController;
use App\Http\Controllers\Storefront\Customer\Auth\PasswordResetLinkController as StorefrontPasswordResetLinkController;
use App\Http\Controllers\Storefront\Customer\Auth\RegisteredUserController as StorefrontRegisteredUserController;
use App\Http\Controllers\Storefront\Customer\OrderController as StorefrontCustomerOrderController;
use App\Http\Controllers\Storefront\HomeController;
use App\Http\Controllers\Storefront\OrderStatusController;
use App\Http\Controllers\Storefront\PageController as StorefrontPageController;
use App\Http\Controllers\Storefront\ProductController as StorefrontProductController;
use App\Http\Controllers\Storefront\TrackOrderController;
use App\Http\Middleware\EnsureCentralAppHost;
use App\Http\Middleware\EnsureStorefrontAccessible;
use App\Http\Middleware\EnsureStorefrontCustomerSessionMatchesCurrentStore;
use App\Http\Middleware\EnsureTenantStorefrontHost;
use App\Http\Middleware\EnsureUserHasStore;
use App\Http\Middleware\RedirectToPrimaryDomain;
use App\Http\Middleware\ResolveStoreFromHost;
use App\Http\Middleware\TrackStorefrontVisitor;
use App\Models\PayoutRequest;
use App\Services\EnsureStorePaymentCoreDefaultsService;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;

// untuk domain lain bisa connect ke domain kita
Route::middleware(EnsureCentralAppHost::class)->group(function (): void {
    Route::redirect('/', '/merchant/login');

    Route::get('/internal/domains/tls-allowed', InternalDomainTlsAllowedController::class)
        ->middleware('throttle:caddy-ask-endpoint')
        ->name('internal.domains.tls-allowed');

    Route::prefix('api/marketing')->name('marketing.')->group(function (): void {
        Route::get('/shell', [PlatformLandingContentController::class, 'shell'])->name('shell');
        Route::get('/page', [PlatformLandingContentController::class, 'page'])->name('page');
        Route::get('/pricing', [PlatformLandingContentController::class, 'pricing'])->name('pricing');
        Route::get('/faq', [PlatformLandingContentController::class, 'faq'])->name('faq');
    });

    Route::middleware('guest')->prefix('merchant')->name('merchant.')->group(function (): void {
        Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
        Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');

        Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
        Route::post('/register', [RegisteredUserController::class, 'store'])
            ->middleware('throttle:merchant-registration')
            ->name('register.store');
        Route::post('/register/verify', [PendingRegistrationVerificationController::class, 'verify'])
            ->middleware('throttle:pending-registration-verification')
            ->name('registration.verify');
        Route::post('/register/resend', [PendingRegistrationVerificationController::class, 'resend'])
            ->middleware('throttle:pending-registration-resend')
            ->name('registration.resend');
        Route::post('/register/cancel', [PendingRegistrationVerificationController::class, 'cancel'])
            ->middleware('throttle:pending-registration-actions')
            ->name('registration.cancel');

        Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('/login', [AuthenticatedSessionController::class, 'store'])
            ->middleware('throttle:merchant-login')
            ->name('login.store');

        Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
        Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
            ->middleware('throttle:password-reset-requests')
            ->name('password.email');

        Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
        Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');

        // TODO(M2.5): Add Google OAuth entry + callback routes when Socialite and provider credentials are configured.
    });

    Route::post('/merchant/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->middleware('auth')
        ->name('merchant.logout');

    Route::prefix('merchant')->name('merchant.')->group(function (): void {
        Route::get('/verify-email/{id}/{hash}', VerifyEmailController::class)
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');
    });

    Route::get('/merchant/verification-required', EmailVerificationPromptController::class)
        ->middleware('auth')
        ->name('verification.notice');

    Route::middleware('auth')->prefix('merchant')->name('merchant.')->group(function (): void {
        Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
            ->middleware('throttle:6,1')
            ->name('verification.send');
    });

    Route::middleware('auth')
        ->prefix('admin')
        ->name('admin.')
        ->group(function (): void {
            Route::get('/theme', static fn () => redirect('/admin/themes', 301))->name('theme.compat');

            Route::get('/create-store', [CreateStoreController::class, 'create'])
                ->middleware('verified')
                ->name('create-store');
            Route::post('/create-store', [CreateStoreController::class, 'store'])
                ->middleware(['verified', 'throttle:create-store-submissions'])
                ->name('create-store.store');
            Route::get('/create-store/check-handle', [CreateStoreController::class, 'checkHandle'])
                ->middleware(['verified', 'throttle:create-store-handle-checks'])
                ->name('create-store.check-handle');

            Route::middleware([EnsureUserHasStore::class, 'merchant.audit'])->group(function (): void {
                Route::post('/banners/dismiss', [BannerDismissalController::class, 'store'])->name('banners.dismiss');

                Route::post('/onboarding/publish', OnboardingPublishController::class)
                    ->middleware('merchant.module:onboarding')
                    ->name('onboarding.publish');

                Route::middleware('merchant.module:store_settings')->group(function (): void {
                    Route::put('/settings/store', [StoreSettingsController::class, 'update'])->name('settings.store.update');
                });

                Route::middleware('merchant.module:notifications')->group(function (): void {
                    Route::put('/settings/notifications', [NotificationSettingsController::class, 'update'])->name('settings.notifications.update');
                    Route::post('/settings/notifications/templates/{template}', [NotificationSettingsController::class, 'saveTemplate'])->name('settings.notifications.templates.save');
                    Route::post('/settings/notifications/templates/{template}/reset', [NotificationSettingsController::class, 'resetTemplate'])->name('settings.notifications.templates.reset');
                });

                Route::middleware('merchant.module:shipping')->group(function (): void {
                    Route::post('/settings/shipping/origin', [ShippingSettingsController::class, 'saveOrigin'])->name('settings.shipping.origin.store');
                    Route::post('/settings/shipping/package', [ShippingSettingsController::class, 'savePackage'])->name('settings.shipping.package.store');
                    Route::get('/settings/shipping/options/provinces', [ShippingSettingsController::class, 'provinces'])->name('settings.shipping.options.provinces');
                    Route::get('/settings/shipping/options/cities', [ShippingSettingsController::class, 'cities'])->name('settings.shipping.options.cities');
                    Route::get('/settings/shipping/options/districts', [ShippingSettingsController::class, 'districts'])->name('settings.shipping.options.districts');
                    Route::get('/settings/shipping/options/subdistricts', [ShippingSettingsController::class, 'subdistricts'])->name('settings.shipping.options.subdistricts');
                    Route::get('/settings/shipping/destination-search', [ShippingSettingsController::class, 'searchDestinations'])->name('settings.shipping.destination-search');
                    Route::post('/settings/shipping/test-rates', [ShippingSettingsController::class, 'testRates'])->name('settings.shipping.test-rates');
                });

                Route::middleware('merchant.module:billing')->group(function (): void {
                    Route::post('/billing/refresh', [BillingController::class, 'refresh'])->name('billing.refresh');
                    Route::post('/billing/invoices/{invoice}/pay', [BillingController::class, 'payInvoice'])->name('billing.invoices.pay');
                    Route::post('/billing/prepay', [BillingController::class, 'prepay'])->name('billing.prepay.store');
                });

                Route::middleware('merchant.module:discounts')->group(function (): void {
                    Route::post('/discounts', [DiscountController::class, 'store'])->name('discounts.store');
                    Route::put('/discounts/{discount}', [DiscountController::class, 'update'])->name('discounts.update');
                    Route::post('/discounts/{discount}/activate', [DiscountController::class, 'activate'])->name('discounts.activate');
                    Route::post('/discounts/{discount}/deactivate', [DiscountController::class, 'deactivate'])->name('discounts.deactivate');
                });

                Route::middleware('merchant.module:orders')->group(function (): void {
                    Route::post('/orders/{order}/retry-payment', [OrderOperationsController::class, 'retryPayment'])
                        ->name('orders.retry-payment');
                    Route::post('/orders/{order}/fulfillment/packed', [OrderOperationsController::class, 'markPacked'])
                        ->name('orders.fulfillment.packed');
                    Route::post('/orders/{order}/fulfillment/tracking', [OrderOperationsController::class, 'saveTracking'])
                        ->name('orders.fulfillment.tracking');
                    Route::post('/orders/{order}/fulfillment/shipped', [OrderOperationsController::class, 'markShipped'])
                        ->name('orders.fulfillment.shipped');
                    Route::get('/orders/{order}/print/packing-slip', [OrderOperationsController::class, 'printPackingSlip'])
                        ->name('orders.print.packing-slip');
                    Route::get('/orders/{order}/print/address-label', [OrderOperationsController::class, 'printAddressLabel'])
                        ->name('orders.print.address-label');
                    Route::post('/orders/{order}/shipping/enterprise-pickup', [OrderOperationsController::class, 'requestEnterprisePickup'])
                        ->name('orders.shipping.enterprise-pickup');
                    Route::post('/orders/{order}/shipping/refresh', [OrderOperationsController::class, 'refreshEnterpriseShipment'])
                        ->name('orders.shipping.refresh');
                    Route::post('/orders/{order}/shipping/cancel', [OrderOperationsController::class, 'cancelEnterpriseShipment'])
                        ->name('orders.shipping.cancel');
                    Route::get('/orders/{order}/shipping/labels/{label}', [OrderOperationsController::class, 'downloadEnterpriseLabel'])
                        ->name('orders.shipping.label.download');
                });

                Route::middleware('merchant.module:returns')->group(function (): void {
                    Route::post('/orders/{order}/returns', [OrderReturnController::class, 'store'])
                        ->name('orders.returns.store');
                    Route::post('/returns/{returnRecord}/complete', [OrderReturnController::class, 'complete'])
                        ->name('returns.complete');
                    Route::post('/returns/{returnRecord}/cancel', [OrderReturnController::class, 'cancel'])
                        ->name('returns.cancel');
                    Route::post('/transactions/{transaction}/refund-requests', [RefundRequestController::class, 'store'])
                        ->name('transactions.refund-requests.store');
                });

                Route::middleware('merchant.module:collections')->group(function (): void {
                    Route::post('/collections', [CollectionController::class, 'store'])->name('collections.store');
                    Route::put('/collections/{collection}', [CollectionController::class, 'update'])->name('collections.update');
                });

                Route::middleware('merchant.module:navigation')->group(function (): void {
                    Route::put('/navigation/{menu}', [NavigationController::class, 'update'])->name('navigation.update');
                });

                Route::middleware('merchant.module:payments')->group(function (): void {
                    Route::post('/settings/payments/setup', [PaymentSettingsController::class, 'store'])->name('settings.payments.setup.store');
                    Route::post('/settings/payments/status/refresh', [PaymentSettingsController::class, 'refresh'])->name('settings.payments.status.refresh');
                    Route::post('/settings/payments/method-settings', [PaymentSettingsController::class, 'updateMethodSettings'])->name('settings.payments.method-settings.update');
                    Route::post('/settings/payments/onboarding/business', [MerchantPaymentOnboardingController::class, 'saveBusiness'])
                        ->name('settings.payments.onboarding.business.store');
                    Route::post('/settings/payments/onboarding/address', [MerchantPaymentOnboardingController::class, 'saveAddress'])
                        ->name('settings.payments.onboarding.address.store');
                    Route::post('/settings/payments/onboarding/representative', [MerchantPaymentOnboardingController::class, 'saveRepresentative'])
                        ->name('settings.payments.onboarding.representative.store');
                    Route::post('/settings/payments/onboarding/documents', [MerchantPaymentOnboardingController::class, 'uploadDocument'])
                        ->name('settings.payments.onboarding.documents.store');
                    Route::post('/settings/payments/onboarding/review', [MerchantPaymentOnboardingController::class, 'submit'])
                        ->name('settings.payments.onboarding.review.submit');
                });

                Route::middleware('merchant.module:domains')->group(function (): void {
                    Route::post('/settings/domains', [DomainController::class, 'store'])
                        ->middleware('throttle:merchant-domain-actions')
                        ->name('settings.domains.store');
                    Route::post('/settings/domains/{domain}/retry', [DomainController::class, 'retry'])
                        ->middleware('throttle:merchant-domain-actions')
                        ->name('settings.domains.retry');
                    Route::post('/settings/domains/{domain}/set-primary', [DomainController::class, 'setPrimary'])->name('settings.domains.set-primary');
                    Route::delete('/settings/domains/{domain}', [DomainController::class, 'destroy'])->name('settings.domains.destroy');
                });

                Route::middleware('merchant.module:theme')->group(function (): void {
                    Route::get('/theme/preview/{store}', [HomeController::class, 'preview'])
                        ->middleware('signed:relative')
                        ->whereNumber('store')
                        ->name('theme.preview');
                    Route::post('/theme/save-draft', [ThemeController::class, 'saveDraft'])->name('theme.save-draft');
                    Route::post('/theme/publish', [ThemeController::class, 'publish'])->name('theme.publish');
                    Route::post('/theme/apply-preset', [ThemeController::class, 'applyPreset'])->name('theme.apply-preset');
                    Route::post('/theme/media', [ThemeController::class, 'uploadMedia'])
                        ->middleware('throttle:30,1')
                        ->name('theme.media');
                    Route::post('/media', [MediaController::class, 'store'])
                        ->middleware('throttle:30,1')
                        ->name('media.store');
                    Route::delete('/media', [MediaController::class, 'destroy'])
                        ->middleware('throttle:60,1')
                        ->name('media.destroy');
                });

                Route::middleware('merchant.module:products')->group(function (): void {
                    Route::post('/inventory/adjust', [InventoryAdjustmentController::class, 'store'])->name('inventory.adjust');
                    Route::post('/products', [ProductController::class, 'store'])->name('products.store');
                    Route::post('/products/bulk', [ProductController::class, 'bulk'])->name('products.bulk');
                    Route::post('/products/{product}/duplicate', [ProductController::class, 'duplicate'])->name('products.duplicate');
                    Route::post('/products/{product}/archive', [ProductController::class, 'archive'])->name('products.archive');
                    Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
                    Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');
                    Route::put('/products/{product}/variants/{variant}/images', [VariantImageAssignmentController::class, 'update'])
                        ->name('products.variants.images.update');
                });

                Route::middleware('merchant.module:finance')->group(function (): void {
                    Route::post('/payout-requests', [PayoutRequestController::class, 'store'])
                        ->name('payout-requests.store');
                });

                Route::middleware('merchant.module:staff')->group(function (): void {
                    Route::post('/settings/staff', [StaffManagementController::class, 'store'])->name('settings.staff.store');
                    Route::put('/settings/staff/{member}', [StaffManagementController::class, 'update'])->name('settings.staff.update');
                    Route::delete('/settings/staff/{member}', [StaffManagementController::class, 'destroy'])->name('settings.staff.destroy');
                });
            });

        });

    Route::middleware(['auth', 'platform.admin', 'platform.audit'])
        ->prefix('platform')
        ->name('platform.')
        ->group(function (): void {
            Route::get('/payment-kyc-reviews/documents/{document}', [PlatformPaymentKycReviewController::class, 'showDocument'])
                ->whereNumber('document')
                ->name('payment-kyc-reviews.documents.show');
            Route::post('/payment-kyc-reviews/{review}/approve', [PlatformPaymentKycReviewController::class, 'approve'])
                ->whereNumber('review')
                ->name('payment-kyc-reviews.approve');
            Route::post('/payment-kyc-reviews/{review}/reject', [PlatformPaymentKycReviewController::class, 'reject'])
                ->whereNumber('review')
                ->name('payment-kyc-reviews.reject');

            Route::post('/risk/{store}/notes', [StoreRiskNoteController::class, 'store'])
                ->name('risk.notes.store');
            Route::post('/risk/{store}/actions', [StoreRiskActionController::class, 'store'])
                ->name('risk.actions.store');

            Route::post('/stores/{store}/support-notes', [StoreSupportNoteController::class, 'store'])
                ->name('stores.support-notes.store');
            Route::post('/stores/{store}/billing/invoices/{invoice}/check-xendit', [PlatformBillingInvoiceController::class, 'checkXendit'])
                ->whereNumber('invoice')
                ->name('stores.billing.invoices.check-xendit');

            Route::post('/payout-requests/{payoutRequest}/approve-process', [PlatformPayoutRequestController::class, 'process'])
                ->name('payout-requests.approve-process');
            Route::post('/payout-requests/{payoutRequest}/reject', [PlatformPayoutRequestController::class, 'reject'])
                ->name('payout-requests.reject');
            Route::post('/payout-requests/{payoutRequest}/refresh', [PlatformPayoutRequestController::class, 'refresh'])
                ->name('payout-requests.refresh');
        });

    Route::redirect('/admin/platform/payout-requests', '/platform/payout-requests', 301);
    Route::get('/admin/platform/payout-requests/{payoutRequest}', function (PayoutRequest $payoutRequest) {
        return redirect('/platform/payout-requests/'.$payoutRequest->id, 301);
    })->whereNumber('payoutRequest');
});

Route::post('/webhooks/payments/{provider}', [PaymentWebhookController::class, 'store'])
    ->middleware('throttle:60,1')
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->where('provider', EnsureStorePaymentCoreDefaultsService::DEFAULT_PROVIDER)
    ->name('payments.webhooks.store');

Route::post('/webhooks/resend', ResendWebhookController::class)
    ->middleware('throttle:60,1')
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('resend.webhooks.store');

Route::post('/webhooks/shipping/rajaongkir-enterprise', RajaOngkirEnterpriseWebhookController::class)
    ->middleware('throttle:60,1')
    ->withoutMiddleware([VerifyCsrfToken::class])
    ->name('shipping.webhooks.rajaongkir-enterprise');

Route::middleware([
    EnsureTenantStorefrontHost::class,
    ResolveStoreFromHost::class,
    RedirectToPrimaryDomain::class,
    EnsureStorefrontAccessible::class,
    EnsureStorefrontCustomerSessionMatchesCurrentStore::class,
    TrackStorefrontVisitor::class,
])->group(function (): void {
    Route::middleware('storefront.customer.guest')->group(function (): void {
        Route::get('/account/register', [StorefrontRegisteredUserController::class, 'create'])->name('storefront.account.register');
        Route::post('/account/register', [StorefrontRegisteredUserController::class, 'store'])->name('storefront.account.register.store');

        Route::get('/account/login', [StorefrontAuthenticatedSessionController::class, 'create'])->name('storefront.account.login');
        Route::post('/account/login', [StorefrontAuthenticatedSessionController::class, 'store'])->name('storefront.account.login.store');

        Route::get('/account/forgot-password', [StorefrontPasswordResetLinkController::class, 'create'])->name('storefront.account.password.request');
        Route::post('/account/forgot-password', [StorefrontPasswordResetLinkController::class, 'store'])
            ->middleware('throttle:password-reset-requests')
            ->name('storefront.account.password.email');

        Route::get('/account/reset-password/{token}', [StorefrontNewPasswordController::class, 'create'])->name('storefront.account.password.reset');
        Route::post('/account/reset-password', [StorefrontNewPasswordController::class, 'store'])->name('storefront.account.password.store');
    });

    Route::get('/', HomeController::class)->name('storefront.home');
    Route::get('/collections', [StorefrontCollectionController::class, 'index'])->name('storefront.collections.index');
    Route::get('/collections/{handle}', [StorefrontCollectionController::class, 'show'])->name('storefront.collections.show');
    Route::get('/products', static fn () => redirect('/collections'))->name('storefront.products.index');
    Route::get('/products/{handle}', [StorefrontProductController::class, 'show'])->name('storefront.products.show');

    Route::get('/cart', [StorefrontCartController::class, 'show'])->name('storefront.cart.show');
    Route::post('/cart/items', [StorefrontCartController::class, 'add'])->name('storefront.cart.add');
    Route::patch('/cart/items/{lineKey}', [StorefrontCartController::class, 'update'])->name('storefront.cart.update');
    Route::delete('/cart/items/{lineKey}', [StorefrontCartController::class, 'remove'])->name('storefront.cart.remove');

    Route::get('/checkout', [CheckoutController::class, 'show'])->name('storefront.checkout.show');
    Route::get('/checkout/destination-search', [CheckoutShippingController::class, 'searchDestinations'])->name('storefront.checkout.destination-search');
    Route::post('/checkout/shipping-rates', [CheckoutShippingController::class, 'rates'])->name('storefront.checkout.shipping-rates');
    Route::post('/checkout/coupon', [CheckoutCouponController::class, 'store'])->name('storefront.checkout.coupon.store');
    Route::delete('/checkout/coupon', [CheckoutCouponController::class, 'destroy'])->name('storefront.checkout.coupon.destroy');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('storefront.checkout.store');
    Route::get('/pages/{slug}', [StorefrontPageController::class, 'show'])->name('storefront.pages.show');
    Route::get('/track-order', [TrackOrderController::class, 'create'])->name('storefront.orders.track');
    Route::post('/track-order', [TrackOrderController::class, 'store'])->name('storefront.orders.track.submit');
    Route::get('/orders/{orderNumber}', [OrderStatusController::class, 'show'])->name('storefront.orders.status');
    Route::post('/orders/{orderNumber}/retry-payment', [OrderStatusController::class, 'retry'])->name('storefront.orders.retry-payment');

    Route::middleware('storefront.customer.auth')->group(function (): void {
        Route::post('/account/logout', [StorefrontAuthenticatedSessionController::class, 'destroy'])->name('storefront.account.logout');
        Route::get('/account', [StorefrontAccountController::class, 'show'])->name('storefront.account.dashboard');
        Route::get('/account/orders', [StorefrontAccountController::class, 'orders'])->name('storefront.account.orders');
        Route::get('/account/orders/{orderNumber}', [StorefrontCustomerOrderController::class, 'show'])->name('storefront.account.orders.show');
    });
});
