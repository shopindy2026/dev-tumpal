<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Tests\TestCase;

class InertiaReactStorefrontFoundationTest extends TestCase
{
    public function test_inertia_react_storefront_foundation_files_exist(): void
    {
        self::assertTrue(class_exists(HandleInertiaRequests::class));
        self::assertFileExists(resource_path('views/app.blade.php'));
        self::assertFileExists(resource_path('js/app.tsx'));
        self::assertFileExists(resource_path('js/storefront/app/StorefrontApp.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/index.ts'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/Home.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/PageShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/CollectionShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/ProductShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/CartShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/CheckoutShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/CustomerLogin.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/CustomerRegister.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/CustomerForgotPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/CustomerResetPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/OrderTrack.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/OrderStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/AccountDashboard.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/AccountOrders.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/AccountOrderShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/minimal/pages/StorefrontStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/index.ts'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/Home.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/PageShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/CollectionShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/ProductShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/CartShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/CheckoutShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/CustomerLogin.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/CustomerRegister.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/CustomerForgotPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/CustomerResetPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/OrderTrack.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/OrderStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/AccountDashboard.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/AccountOrders.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/AccountOrderShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/fashion/pages/StorefrontStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/index.ts'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/Home.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/PageShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/CollectionShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/ProductShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/CartShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/CheckoutShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/CustomerLogin.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/CustomerRegister.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/CustomerForgotPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/CustomerResetPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/OrderTrack.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/OrderStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/AccountDashboard.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/AccountOrders.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/AccountOrderShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/skincare/pages/StorefrontStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/index.ts'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/Home.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/PageShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/CollectionShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/ProductShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/CartShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/CheckoutShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/CustomerLogin.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/CustomerRegister.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/CustomerForgotPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/CustomerResetPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/OrderTrack.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/OrderStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/AccountDashboard.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/AccountOrders.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/AccountOrderShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/beauty-skincare/pages/StorefrontStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/index.ts'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/Home.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/PageShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/CollectionShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/ProductShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/CartShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/CheckoutShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/CustomerLogin.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/CustomerRegister.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/CustomerForgotPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/CustomerResetPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/OrderTrack.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/OrderStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/AccountDashboard.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/AccountOrders.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/AccountOrderShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/single-product/pages/StorefrontStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/index.ts'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/Home.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/PageShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/CollectionShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/ProductShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/CartShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/CheckoutShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/CustomerLogin.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/CustomerRegister.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/CustomerForgotPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/CustomerResetPassword.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/OrderTrack.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/OrderStatus.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/AccountDashboard.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/AccountOrders.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/AccountOrderShow.tsx'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/pages/StorefrontStatus.tsx'));
    }

    public function test_storefront_themes_define_layout_chrome(): void
    {
        self::assertStringContainsString('Layout', file_get_contents(resource_path('js/storefront/shared/types/theme.ts')));
        $storefrontAppSource = file_get_contents(resource_path('js/storefront/app/StorefrontApp.tsx'));

        self::assertStringContainsString('<Layout storefrontProps={storefrontProps}>', $storefrontAppSource);
        self::assertStringContainsString('scrollSelectedPreviewSection', $storefrontAppSource);
        self::assertStringContainsString('[data-theme-preview-section]', $storefrontAppSource);
        self::assertStringContainsString('selectionVersion', $storefrontAppSource);
        self::assertStringContainsString("scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'nearest' })", $storefrontAppSource);

        foreach (['minimal', 'fashion', 'skincare', 'beauty-skincare', 'single-product', 'velvet-vogue'] as $themeKey) {
            self::assertFileExists(resource_path("js/storefront/themes/{$themeKey}/layout/ThemeLayout.tsx"));
            self::assertStringContainsString('Layout: ThemeLayout', file_get_contents(resource_path("js/storefront/themes/{$themeKey}/index.ts")));
        }
    }

    public function test_every_theme_checkout_uses_the_global_checkout_behavior_contract(): void
    {
        $themeKeys = ['minimal', 'fashion', 'skincare', 'beauty-skincare', 'single-product', 'velvet-vogue'];

        foreach ($themeKeys as $themeKey) {
            $checkoutSource = file_get_contents(resource_path("js/storefront/themes/{$themeKey}/pages/CheckoutShow.tsx"));

            self::assertStringContainsString('CheckoutPage', $checkoutSource, "Theme [{$themeKey}] must use the shared checkout behavior.");
            self::assertStringContainsString('<CheckoutPage', $checkoutSource, "Theme [{$themeKey}] must render the shared checkout entry point.");
            self::assertStringNotContainsString('useCheckoutFlow(', $checkoutSource, "Theme [{$themeKey}] must not create its own checkout state machine.");
        }

        $sharedCheckoutSource = file_get_contents(resource_path('js/storefront/shared/components/checkout/CheckoutPage.tsx'));
        $flowSource = file_get_contents(resource_path('js/storefront/shared/components/checkout/useCheckoutFlow.ts'));
        $submissionFieldsSource = file_get_contents(resource_path('js/storefront/shared/components/checkout/CheckoutSubmissionFields.tsx'));
        $velvetCheckoutSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/pages/CheckoutShow.tsx'));

        self::assertStringContainsString('useCheckoutFlow({ checkout, csrfToken })', $sharedCheckoutSource);
        self::assertStringContainsString('presentation={VelvetVogueCheckoutPresentation}', $velvetCheckoutSource);
        self::assertStringContainsString('<CheckoutSubmissionFields flow={flow} />', $velvetCheckoutSource);
        self::assertStringContainsString('flow.choosePaymentMethod(method.code)', $velvetCheckoutSource);
        self::assertStringContainsString('checkout.routes.couponDestroy', $velvetCheckoutSource);
        self::assertStringContainsString('flow.totalAmount', $velvetCheckoutSource);
        self::assertStringNotContainsString('const shippingAmount = 0', $velvetCheckoutSource);
        self::assertStringNotContainsString('Apple Pay', $velvetCheckoutSource);
        self::assertStringNotContainsString('Google Pay', $velvetCheckoutSource);

        self::assertStringContainsString('checkout.shipping.searchUrl', $flowSource);
        self::assertStringContainsString('checkout.shipping.ratesUrl', $flowSource);
        self::assertStringContainsString('selectedPaymentMethodCode', $flowSource);
        self::assertStringContainsString('selectedRate !== null', $flowSource);

        foreach (['shipping_destination_payload', 'shipping_courier_code', 'shipping_service_code', 'shipping_quote_key', 'shipping_rate_key'] as $field) {
            self::assertStringContainsString("name=\"{$field}\"", $submissionFieldsSource);
        }
    }

    public function test_custom_theme_contract_documents_global_checkout_ownership(): void
    {
        $contractPath = base_path('docs/CustomTheme.md');

        self::assertFileExists($contractPath);

        $contract = file_get_contents($contractPath);

        self::assertStringContainsString('Shopindy themes may change how the storefront looks, but they must not fork commerce behavior.', $contract);
        self::assertStringContainsString('CheckoutSubmissionFields', $contract);
        self::assertStringContainsString('Shipping', $contract);
        self::assertStringContainsString('Discounts', $contract);
        self::assertStringContainsString('Payment', $contract);
        self::assertStringContainsString('Submission', $contract);
    }

    public function test_minimal_homepage_has_real_section_renderers(): void
    {
        $homeSource = file_get_contents(resource_path('js/storefront/themes/minimal/pages/Home.tsx'));

        self::assertStringContainsString('function HeroSection', $homeSource);
        self::assertStringContainsString('function FeaturedProductsSection', $homeSource);
        self::assertStringContainsString('function StorySection', $homeSource);
        self::assertStringContainsString('function FaqSection', $homeSource);
        self::assertStringContainsString('function FooterCtaSection', $homeSource);
        self::assertStringNotContainsString('typeof section.settings.heading', $homeSource);
    }

    public function test_velvet_vogue_lovable_theme_is_registered_with_own_assets_and_pages(): void
    {
        $resolverSource = file_get_contents(resource_path('js/storefront/app/resolve-theme.ts'));
        $homeSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/pages/Home.tsx'));
        $layoutSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/layout/ThemeLayout.tsx'));

        self::assertStringContainsString("'velvet-vogue': velvetVogueTheme", $resolverSource);
        self::assertStringContainsString("key: 'velvet-vogue'", file_get_contents(resource_path('js/storefront/themes/velvet-vogue/index.ts')));
        self::assertStringContainsString('orderedContentSections(homepageSections)', $homeSource);
        self::assertStringContainsString('sections.map((section, index)', $homeSource);
        self::assertStringContainsString('PreviewSelectableSection', $homeSource);
        self::assertStringContainsString('shopindy:theme-preview:select-section', $homeSource);
        self::assertStringContainsString('previewEditorMode', $homeSource);
        self::assertStringContainsString('benefitItems(section)', $homeSource);
        self::assertStringContainsString('Icon name={benefit.icon}', $homeSource);
        self::assertStringContainsString('themeAssetImageUrl', $homeSource);
        self::assertStringContainsString('theme_asset://velvet-vogue/hero-1.jpg', $homeSource);
        self::assertStringNotContainsString('const fallbackProducts', $homeSource);
        self::assertStringNotContainsString('const fallbackSectionOrder', $homeSource);
        self::assertStringNotContainsString('const velvetBenefitDefaults', $homeSource);
        self::assertStringNotContainsString('The Autumn Monolith.', $homeSource);
        self::assertStringNotContainsString('CASHMERE & WOOL', $homeSource);
        self::assertStringNotContainsString('ETHICALLY SOURCED', $homeSource);
        self::assertStringNotContainsString('Email address', $homeSource);
        self::assertStringNotContainsString('divide-x divide-border', $homeSource);
        self::assertStringNotContainsString('absolute bottom-6 left-6 text-background', $homeSource);
        self::assertStringNotContainsString('Shop Now</p>', $homeSource);
        self::assertStringNotContainsString('const hero = sectionOf(homepageSections', $homeSource);
        self::assertStringContainsString('MAISON', $layoutSource);
        self::assertStringContainsString('storeLogoUrl(props)', $layoutSource);
        self::assertStringContainsString('logoUrl ? <img', $layoutSource);
        self::assertStringContainsString('{storeName(props)}', $layoutSource);
        self::assertStringContainsString('announcementSection(storefrontProps)', $layoutSource);
        self::assertStringContainsString('previewAnnouncementEditor', $layoutSource);
        self::assertStringContainsString('flash?.openCart', $layoutSource);
        self::assertStringContainsString('fixed inset-0 z-50 flex justify-end bg-black/20', $layoutSource);
        self::assertStringContainsString('bg-[hsl(42_20%_97%)]', $layoutSource);
        self::assertStringContainsString('SHOPINDY_CART_UPDATED_EVENT', $layoutSource);
        self::assertStringContainsString('submitCartMutation', $layoutSource);
        self::assertStringContainsString('setCartOpen(true)', $layoutSource);
        self::assertStringContainsString('function csrfToken', $layoutSource);
        self::assertStringNotContainsString('name="_method" value="PATCH"', $layoutSource);
        self::assertStringNotContainsString('name="_method" value="DELETE"', $layoutSource);
        self::assertStringContainsString('shopindy:theme-preview:select-section', $layoutSource);
        self::assertStringContainsString('data-theme-preview-section-type="announcement_bar"', $layoutSource);
        self::assertStringContainsString('ANNOUNCEMENT_BAR_HEIGHT - currentY', $layoutSource);
        self::assertStringContainsString('top: `${effectiveAnnouncementOffset}px`', $layoutSource);
        self::assertStringNotContainsString('top-10', $layoutSource);
        self::assertStringNotContainsString('Complimentary global shipping on orders over IDR 300,000', $layoutSource);
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/assets/hero-1.jpg'));
        self::assertFileExists(resource_path('js/storefront/themes/velvet-vogue/assets/product-1.jpg'));

        $productShowSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/pages/ProductShow.tsx'));

        self::assertStringContainsString('submitCartMutation', $productShowSource);
        self::assertStringContainsString('event.preventDefault()', $productShowSource);
        self::assertStringContainsString('name="redirect_to" value="back"', $productShowSource);
        self::assertStringNotContainsString('name="redirect_to" value="cart"', $productShowSource);
    }

    public function test_velvet_vogue_maps_global_brand_colors_to_premium_brand_moments(): void
    {
        $buttonSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/components/Button.tsx'));
        $layoutSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/layout/ThemeLayout.tsx'));
        $homeSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/pages/Home.tsx'));
        $cssSource = file_get_contents(resource_path('css/app.css'));

        self::assertStringContainsString('velvet-bg-primary', $buttonSource);
        self::assertStringContainsString('velvet-border-primary', $buttonSource);
        self::assertStringContainsString('velvet-bg-primary', $layoutSource);
        self::assertStringContainsString('velvet-bg-accent-soft', $homeSource);
        self::assertStringContainsString('var(--store-primary)', $cssSource);
        self::assertStringContainsString('var(--store-accent)', $cssSource);
    }

    public function test_velvet_vogue_sanitizes_theme_controlled_urls_in_the_storefront(): void
    {
        $safeUrlSource = file_get_contents(resource_path('js/storefront/shared/utils/safe-url.ts'));
        $sharedChromeSource = file_get_contents(resource_path('js/storefront/shared/components/layout/StorefrontChrome.tsx'));
        $homeSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/pages/Home.tsx'));
        $layoutSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/layout/ThemeLayout.tsx'));

        self::assertStringContainsString('safeStorefrontHref', $safeUrlSource);
        self::assertStringContainsString("candidate.startsWith('/') && !candidate.startsWith('//')", $safeUrlSource);
        self::assertStringContainsString("parsed.protocol === 'http:' || parsed.protocol === 'https:'", $safeUrlSource);
        self::assertStringContainsString('safeStorefrontHref(sectionText(section, key), fallback)', $homeSource);
        self::assertStringContainsString('safeStorefrontImageUrl(raw)', $homeSource);
        self::assertStringContainsString("href={safeStorefrontHref(item.href, '/')}", $sharedChromeSource);
        self::assertStringContainsString('safeStorefrontImageUrl(global.logoUrl)', $sharedChromeSource);
        self::assertStringContainsString('safeStorefrontHref(sectionText(section, key, fallback), fallback)', $layoutSource);
        self::assertStringContainsString('safeStorefrontImageUrl(global.logoUrl)', $layoutSource);
        self::assertStringNotContainsString("startsWith('http')", $sharedChromeSource.$homeSource.$layoutSource);
    }

    public function test_velvet_vogue_product_page_uses_branded_title_clickable_variants_and_variant_gallery(): void
    {
        $productShowSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/pages/ProductShow.tsx'));
        $iconSource = file_get_contents(resource_path('js/storefront/themes/velvet-vogue/components/Icon.tsx'));

        self::assertStringContainsString("import { Head } from '@inertiajs/react';", $productShowSource);
        self::assertStringContainsString('<Head title={pageTitle} />', $productShowSource);
        self::assertStringContainsString('const pageTitle = `${product.title} | ${storeName}`;', $productShowSource);
        self::assertStringContainsString('{storeName}', $productShowSource);
        self::assertStringContainsString('selectedOptions', $productShowSource);
        self::assertStringContainsString('useState<SelectedOptions>({})', $productShowSource);
        self::assertStringContainsString('const previewVariant = hasSelectedVariantOption', $productShowSource);
        self::assertStringContainsString('onChoose={chooseVariantOption}', $productShowSource);
        self::assertStringContainsString('onChoose(group.key, value.value)', $productShowSource);
        self::assertStringContainsString('function VariantOptionGroup', $productShowSource);
        self::assertStringContainsString('function activeGallery', $productShowSource);
        self::assertStringContainsString('variantImages.length > 0 ? variantImages : productImages', $productShowSource);
        self::assertStringContainsString('name="variant_id" value={selectedVariant.id}', $productShowSource);
        self::assertStringContainsString('ring-2 ring-foreground ring-offset-2', $productShowSource);
        self::assertStringContainsString('aria-label={selected ? `${value.value} selected` : value.value}', $productShowSource);
        self::assertStringContainsString('selected && <Icon name="check" className="h-4 w-4 shrink-0" />', $productShowSource);
        self::assertStringContainsString("'check'", $iconSource);
        self::assertStringNotContainsString('Choose exact option', $productShowSource);
        self::assertStringNotContainsString('<select', $productShowSource);
    }
}
