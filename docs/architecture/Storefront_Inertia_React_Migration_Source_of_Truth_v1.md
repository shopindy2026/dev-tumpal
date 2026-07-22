# Storefront Inertia + React Migration Source of Truth v1

## Status
This document is the source of truth for migrating the Shopindy customer-facing storefront from Blade-rendered pages to a Laravel + Inertia + React + TypeScript + Vite storefront.

It supersedes Blade as the storefront rendering direction. The migration must be staged, tenant-safe, and compatible with the existing Laravel monolith, Filament admin panels, storefront theme JSON, and draft/published theme workflow, but migrated storefront routes must not keep Blade fallbacks.

## Target Architecture
Shopindy remains a modern Laravel monolith.

Laravel continues to own routing, controllers, middleware, sessions, validation, tenant resolution, authorization, data loading, business logic, and source-of-truth persistence. Inertia connects Laravel responses to React pages. React renders customer-facing storefront and customer account UI. TypeScript gives the storefront a typed presentation layer. Vite builds and serves the frontend assets.

This is explicitly not a headless architecture. There is no separate storefront app, no Next.js storefront, no public API-first rewrite, and no client-side router taking over Laravel route ownership.

## Responsibility Split

### Laravel
Laravel owns:
- central app routing and tenant storefront routing
- hostname-based store resolution through `store_domains`
- middleware for central/admin vs storefront hosts
- merchant/admin auth through `users`
- storefront customer auth through `customers`
- sessions, CSRF, validation, redirects, flash messages, and errors
- controllers that choose the Inertia page and pass page props
- services/actions for commerce logic
- Eloquent queries and data shaping
- theme JSON persistence, draft/publish behavior, and preview authorization

Laravel must not become a thin JSON API backend for the storefront.

### Filament
Filament owns:
- merchant admin panel
- platform admin panel
- admin resources/pages/forms/tables/actions
- theme editor/customizer admin surfaces until a future explicit milestone changes that

Filament must not be moved into React. Admin pages remain in the Filament shell.

### Inertia
Inertia owns:
- the bridge between Laravel controllers and React pages
- page component resolution
- preserving Laravel server-side routing while enabling SPA-like navigation
- transporting validation errors, flash messages, shared props, and redirects

Inertia must not be treated as a REST/GraphQL API layer. Inertia pages are server-routed pages.

### React
React owns:
- storefront page rendering
- customer-facing account rendering
- theme section rendering from Laravel-provided props
- client-side interaction that is presentational or low-risk, such as menus, section toggles, galleries, quantity controls, and filter controls

React must not own checkout rules, inventory truth, payment readiness, tenant resolution, domain rules, billing gates, discount truth, or publish rules.

### TypeScript
TypeScript owns:
- page prop interfaces
- theme section discriminated unions
- shared storefront UI component props
- frontend-only helper types

TypeScript types mirror Laravel payload contracts. They do not define independent business contracts that drift from Laravel.

### Vite
Vite owns:
- React/TypeScript asset bundling
- HMR during development
- production bundles
- optional Inertia SSR bundle when enabled

The Laravel app remains the deployed application. Vite does not define a separate storefront runtime.

### Remaining Blade
Blade is not allowed as a storefront page or theme fallback for routes that have migrated to Inertia.

Blade remains only for non-storefront-rendering surfaces:
- the minimal Inertia root document, such as `resources/views/app.blade.php`
- Filament internals and admin Blade views
- emails and notification templates
- printable documents where Blade is still simplest

The Inertia root document is a transport shell, not a storefront theme/page renderer. There are no remaining Blade storefront routes after this migration; do not add new Blade storefront routes or Blade fallback pages. If a future milestone requires absolutely zero `.blade.php` files for Inertia, replace the root document with a custom Laravel HTML response intentionally; do not reintroduce Blade-rendered storefront pages.

## Proposed Folder Structure

```text
app/
  Http/
    Controllers/
      Storefront/
        HomeController.php
        CollectionController.php
        ProductController.php
        CartController.php
        CheckoutController.php
        PageController.php
        Customer/
          AccountController.php
          Auth/
  Services/
    Storefront/
      StorefrontPagePayloadService.php
      StorefrontThemePayloadService.php
      StorefrontPreviewService.php
  Support/
    CurrentStore.php
    StorefrontThemeResolver.php

resources/
  js/
    app.tsx
    bootstrap.ts
    ssr.tsx
    inertia/
      resolve-page.ts
      shared-props.ts
    storefront/
      app/
        StorefrontApp.tsx
        resolve-theme.ts
        resolve-theme-page.ts
      shared/
        components/
          commerce/
            Money.tsx
            QuantityStepper.tsx
          forms/
            FormError.tsx
            StorefrontForm.tsx
          media/
            ProductImage.tsx
          navigation/
            StorefrontLink.tsx
        types/
          shared.ts
          store.ts
          product.ts
          collection.ts
          cart.ts
          checkout.ts
          customer.ts
          theme.ts
        utils/
          money.ts
          urls.ts
      themes/
        minimal/
          index.ts
          layout/
            ThemeLayout.tsx
            Header.tsx
            Footer.tsx
          pages/
            Home.tsx
            CollectionIndex.tsx
            CollectionShow.tsx
            ProductShow.tsx
            CartShow.tsx
            CheckoutShow.tsx
            PageShow.tsx
            account/
              Login.tsx
              Register.tsx
              Dashboard.tsx
              Orders.tsx
              OrderShow.tsx
          sections/
            AnnouncementBar.tsx
            Hero.tsx
            CollectionsGrid.tsx
            FeaturedProducts.tsx
            BenefitsIcons.tsx
            PromoBanner.tsx
            Testimonials.tsx
            StoryBlock.tsx
            Faq.tsx
            GalleryUgc.tsx
            FooterCta.tsx
          components/
            ProductCard.tsx
            VariantSelector.tsx
            CartLineItem.tsx
        fashion/
          index.ts
          layout/
          pages/
          sections/
          components/
        skincare/
          index.ts
          layout/
          pages/
          sections/
          components/
        beauty-skincare/
          index.ts
          layout/
          pages/
          sections/
          components/
        single-product/
          index.ts
          layout/
          pages/
          sections/
          components/

  css/
    app.css

  views/
    app.blade.php
    storefront/
      shared/
        status/
          coming-soon.blade.php
          unavailable.blade.php
```

Use `resources/js/storefront` for all customer storefront React code. Do not mix admin React concepts into this folder unless a future milestone explicitly approves React admin surfaces.

Each theme must have its own house under `resources/js/storefront/themes/{theme-key}`. A theme house owns its route page components, layout, header/footer, homepage sections, and theme-local presentation components. Shared storefront code is limited to stable cross-theme contracts, primitives, utilities, and form/error helpers.

Do not create folders per tenant. Tenants are database data. Themes are source-code packages.

## Route Split

### Central/Admin Routes
Central host routes remain protected by central-host middleware:

```php
Route::middleware(EnsureCentralAppHost::class)->group(function (): void {
    // merchant auth routes
    // Filament admin panel routes
    // platform routes
    // payment webhooks and internal routes where appropriate
});
```

Filament routes stay central. Merchant and platform admin must never be served from tenant storefront hosts.

### Storefront/Customer Routes
Tenant storefront routes continue to resolve stores by hostname:

```php
Route::middleware([
    EnsureTenantStorefrontHost::class,
    ResolveStoreFromHost::class,
    RedirectToPrimaryDomain::class,
    EnsureStorefrontAccessible::class,
    EnsureStorefrontCustomerSessionMatchesCurrentStore::class,
])->group(function (): void {
    Route::get('/', HomeController::class)->name('storefront.home');
    Route::get('/collections', [CollectionController::class, 'index'])->name('storefront.collections.index');
    Route::get('/collections/{handle}', [CollectionController::class, 'show'])->name('storefront.collections.show');
    Route::get('/products/{handle}', [ProductController::class, 'show'])->name('storefront.products.show');
    Route::get('/cart', [CartController::class, 'show'])->name('storefront.cart.show');
    Route::get('/checkout', [CheckoutController::class, 'show'])->name('storefront.checkout.show');
    Route::get('/pages/{slug}', [PageController::class, 'show'])->name('storefront.pages.show');
});
```

These controllers return Inertia pages once migrated. Do not keep a Blade fallback for the same storefront route.

### Current Storefront Migration State
As of this migration slice:
- `GET /` is rendered by Inertia page `Home`
- `GET /pages/{slug}` is rendered by Inertia page `PageShow`
- `GET /collections` is rendered by Inertia page `CollectionShow`
- `GET /collections/{handle}` is rendered by Inertia page `CollectionShow`
- `GET /products/{handle}` is rendered by Inertia page `ProductShow`
- `GET /cart` is rendered by Inertia page `CartShow`
- `GET /checkout` is rendered by Inertia page `CheckoutShow`
- `GET /track-order` is rendered by Inertia page `OrderTrack`
- `GET /orders/{orderNumber}` is rendered by Inertia page `OrderStatus`
- `GET /account/login` is rendered by Inertia page `CustomerLogin`
- `GET /account/register` is rendered by Inertia page `CustomerRegister`
- `GET /account/forgot-password` is rendered by Inertia page `CustomerForgotPassword`
- `GET /account/reset-password/{token}` is rendered by Inertia page `CustomerResetPassword`
- `GET /account` is rendered by Inertia page `AccountDashboard`
- `GET /account/orders` is rendered by Inertia page `AccountOrders`
- `GET /account/orders/{orderNumber}` is rendered by Inertia page `AccountOrderShow`
- coming-soon and suspended storefront status responses are rendered by Inertia page `StorefrontStatus`

Current selectable React theme houses:
- `minimal`
- `fashion`
- `skincare`
- `beauty-skincare` from Laravel preset key `beauty_skincare`
- `single-product` from Laravel preset key `single_product`

Do not add Blade templates back for the migrated routes above.

## Migration Strategy

### Phase 0: Architecture Lock
Create this source-of-truth document and make future agents read it before storefront work. No runtime behavior changes in this phase.

### Phase 1: Inertia Foundation
Install and configure:
- `inertiajs/inertia-laravel`
- `@inertiajs/react`
- `@inertiajs/vite`
- `@vitejs/plugin-react`
- `react`
- `react-dom`
- `typescript`
- related React/TypeScript types

Create:
- `resources/views/app.blade.php`
- `resources/js/app.tsx`
- Inertia middleware
- shared props for current store, theme globals, cart summary, customer, flash, and errors

Do not add new Blade storefront fallback behavior. All customer-facing storefront GET routes are now migrated to Inertia.

### Phase 2: Shared Storefront Payloads
Introduce Laravel services that shape page props for React:
- `StorefrontThemePayloadService`
- `StorefrontNavigationPayloadService`
- `StorefrontProductPayloadService`
- `StorefrontCartPayloadService`

Controllers should stay thin:

```php
public function __invoke(StorefrontThemePayloadService $payloads): Response
{
    return Inertia::render('storefront/Home', $payloads->home($this->currentStore()));
}
```

The services must use existing domain services and Eloquent rules. Do not duplicate query/business rules in React.

### Phase 3: Migrate Low-Risk Pages First
Start with pages that mostly render existing data:
1. Home
2. Static store pages
3. Collections index
4. Collection show

Product variants, cart, checkout, and customer auth/account routes are now part of the Inertia storefront path. Do not add fallback dual rendering for them.

### Phase 4: Product and Cart
Migrate:
1. Product show
2. Cart show
3. Cart add/update/remove interactions

Use Laravel form posts, Inertia form helpers, and normal Laravel validation/redirects. Do not make cart a standalone client store of truth.

### Phase 5: Customer Account Pages
Storefront customer auth and account pages are now migrated:
1. Login/register/forgot/reset
2. Account dashboard
3. Orders list
4. Order detail
5. Guest track order
6. Order status

Keep customer auth on Laravel guards and sessions.

### Phase 6: Checkout
`GET /checkout` is now migrated to Inertia. Keep the Laravel POST endpoints and services as the authority because checkout has the highest business risk:
- payment readiness
- billing blocks
- shipping quotes
- discounts
- inventory/current price truth
- order creation

React may render and progressively enhance the form, but Laravel remains the checkout authority.

### Phase 7: Remove Old Blade Storefront Pages
The old `resources/views/storefront` Blade tree has been removed. Keep email/print Blade only for non-storefront-rendering surfaces.

## Gradual Migration Rules
The migration must be route-by-route.

Each storefront GET route should now be in `inertia` state. `legacy-blade` is no longer an accepted state for customer-facing storefront routes.

Do not run parallel canonical implementations for the same tenant route. When a route moves to Inertia, remove the Blade rendering path for that route.

## Recommended Page Migration Order
1. `GET /` home
2. `GET /pages/{slug}`
3. `GET /collections`
4. `GET /collections/{handle}`
5. `GET /products/{handle}`
6. `GET /cart`
7. `GET /checkout`
8. cart mutations
9. customer auth pages
10. account dashboard/order pages
11. track order/order status
12. checkout submit and payment handoff

This order moves from lowest business risk to highest.

## Tenant Resolution During Migration
Tenant resolution does not move to React.

The current request must still flow through:
- `EnsureTenantStorefrontHost`
- `ResolveStoreFromHost`
- `RedirectToPrimaryDomain`
- `EnsureStorefrontAccessible`
- customer/session safety middleware

React receives the resolved store as props. React must never infer the active store from `window.location.host` for business decisions.

Shared Inertia props should include a safe current-store projection:

```php
[
    'store' => [
        'id' => $store->id,
        'name' => $store->name,
        'handle' => $store->handle,
        'status' => $store->status,
        'primaryDomain' => $primaryDomain,
    ],
]
```

Only include fields needed for rendering. Do not leak provider secrets, internal risk notes, payment configuration, or admin-only data.

## Theme Rendering Model
Theme rendering remains Shopify-like but Laravel-owned.

The theme system has three layers:
1. Theme state in Laravel: `store_themes`
2. Theme payload shaping in Laravel services
3. Theme-house presentation in React components

The active live storefront renders from `published_settings_json`. Draft rendering is only allowed in authenticated preview mode.

React chooses the theme house and page renderer from the Laravel-provided theme key and page name:

```tsx
const themeHouses = {
  minimal: MinimalTheme,
  fashion: FashionTheme,
  skincare: SkincareTheme,
  'beauty-skincare': BeautySkincareTheme,
  'single-product': SingleProductTheme,
} satisfies Record<string, ThemeHouse>;

const theme = themeHouses[props.theme.key];
const Page = theme.pages[props.page.name];
const Layout = theme.Layout;

return (
  <Layout storefrontProps={props}>
    <Page {...props} />
  </Layout>
);
```

Laravel still decides the theme key and the page name. React only maps approved keys to theme-house exports. This lets each theme live in its own folder while preserving one Laravel-owned route, payload, auth, validation, and business-logic system.

Every theme house must define a `Layout`. The layout owns storefront chrome for that theme: header, menu, logo/store name, account/login entry, cart entry, mobile menu, and footer. The layout must use Laravel-provided `store`, `navigation`, `customer`, `cart`, and `theme.global` props; it must not fetch tenant data itself.

Do not silently fall back to another theme house. Every active theme must define the page components it supports. Missing theme/page mappings should fail during development and tests so the theme can be completed deliberately.

Each theme house may define its own page composition:
- `minimal/pages/ProductShow.tsx`
- `fashion/pages/ProductShow.tsx`
- `skincare/pages/ProductShow.tsx`
- `beauty-skincare/pages/ProductShow.tsx`
- `single-product/pages/ProductShow.tsx`

These page files can look different, but they must accept the same page prop contracts for the same route. They must not query tenant data, decide checkout readiness, validate discounts, reserve inventory, or own payment/shipping/billing rules.

## Mapping Theme JSON to React
Existing JSON shape should remain recognizable:

```json
{
  "preset_key": "minimal",
  "sections": [
    {
      "id": "section_hero",
      "type": "hero",
      "settings": {
        "heading": "Create a clean homepage",
        "subheading": "Start simple",
        "primary_cta_label": "Shop now",
        "primary_cta_url": "/collections",
        "enabled": true
      }
    }
  ]
}
```

Laravel normalizes this into a React-safe payload:

```php
[
    'theme' => [
        'key' => 'minimal',
        'presetKey' => 'minimal',
        'globals' => $globalSettings,
        'sections' => $resolvedSections,
        'isPreview' => false,
    ],
]
```

TypeScript should model sections as discriminated unions:

```ts
export type ThemeSection =
  | HeroSection
  | AnnouncementBarSection
  | CollectionsGridSection
  | FeaturedProductsSection
  | BenefitsIconsSection
  | PromoBannerSection
  | TestimonialsSection
  | StoryBlockSection
  | FaqSection
  | GalleryUgcSection
  | FooterCtaSection;

export interface HeroSection {
  id: string;
  type: 'hero';
  settings: {
    heading: string;
    subheading: string;
    primaryCtaLabel: string;
    primaryCtaUrl: string;
    secondaryCtaLabel: string;
    secondaryCtaUrl: string;
    imageUrl: string;
  };
}
```

Unknown sections should render nothing and report safely in development. They must not break the storefront.

## Preview Mode
Preview mode must be authenticated, signed, and store-scoped.

Recommended rules:
- only merchant users with access to the store may preview draft theme state
- preview URLs must be generated from central/admin surfaces
- preview requests on tenant hosts must validate a signed URL or short-lived preview token
- preview mode must not publish
- preview mode must not alter customer sessions, carts, orders, or analytics as if it were normal traffic
- preview props must include `theme.isPreview = true`

Example route shape:

```php
Route::get('/__preview/theme', StorefrontPreviewController::class)
    ->middleware(['signed', 'auth', 'can:preview-storefront,store']);
```

If preview must happen on the tenant hostname, use a short-lived server-side preview token keyed by `store_id`, `user_id`, and expiration. Do not trust arbitrary `?preview=draft`.

## Avoiding Accidental Headless Architecture
Do not introduce:
- a separate storefront repository
- a separate Node/Next server for storefront routing
- GraphQL or REST endpoints as the primary storefront contract
- client-side route definitions that replace Laravel routes
- browser-owned tenant resolution
- browser-owned checkout or payment readiness rules

Acceptable supporting JSON endpoints are narrow interaction endpoints already owned by Laravel, such as shipping destination search or live shipping rate lookup.

## Avoiding Business Logic Duplication
Business logic belongs in Laravel services/actions.

React may:
- show/hide UI based on server-provided booleans
- format prices from server-provided integer amounts
- manage local UI state
- submit forms
- optimistically update low-risk display only when Laravel remains authoritative

React must not:
- calculate final checkout totals as source of truth
- decide if checkout is allowed
- decide if a discount is valid
- reserve inventory
- decide payment runtime flow
- decide if a store is published/suspended
- resolve tenant store by host

If React needs a decision, Laravel should pass it as a prop:

```php
'checkout' => [
    'canSubmit' => $checkoutState->canSubmit,
    'blockedReason' => $checkoutState->blockedReason,
]
```

## Inertia Data Passing Pattern
Controllers should pass complete page props, not raw Eloquent models.

Good:

```php
return Inertia::render('storefront/ProductShow', [
    'product' => $this->products->showPayload($store, $handle),
    'theme' => $this->themes->currentPayload($store),
    'cart' => $this->cart->summary($store),
]);
```

Avoid:

```php
return Inertia::render('storefront/ProductShow', [
    'product' => Product::where('slug', $handle)->first(),
]);
```

Use arrays, DTOs, resources, or payload services to keep contracts explicit.

## TypeScript Props Organization
Use shared page prop types:

```ts
export interface SharedStorefrontProps {
  store: StoreSummary;
  theme: StorefrontThemePayload;
  cart: CartSummary;
  customer: StorefrontCustomerSummary | null;
  flash: FlashMessages;
}
```

Each page owns its page-specific props:

```ts
export interface ProductShowProps extends SharedStorefrontProps {
  product: ProductDetail;
  relatedProducts: ProductCard[];
}
```

Rules:
- keep types in `resources/js/storefront/shared/types`
- use discriminated unions for theme sections
- use `amount` integer fields for money and format in frontend helpers
- keep backend field names stable and documented
- do not let ad hoc `any` props spread through pages

## Reusable Storefront Components
Theme houses own their own visual components. Shared storefront components should be boring, stable primitives that do not make theme-specific visual decisions.

Shared components may include:
- `Money`
- `FormError`
- `StorefrontForm`
- `QuantityStepper`
- `ProductImage`
- `StorefrontLink`

Theme-house components should include:
- `ThemeLayout`
- `Header`
- `Footer`
- `ProductCard`
- `VariantSelector`
- `CartLineItem`
- `CheckoutSection`
- section components such as `HeroSection`, `FeaturedProductsSection`, `FaqSection`

Theme-specific components may override presentation and page composition, not business behavior.

Recommended theme-house section pattern:

```tsx
export function ThemeSectionRenderer({ section }: { section: ThemeSection }) {
  switch (section.type) {
    case 'hero':
      return <HeroSection section={section} />;
    case 'featured_products':
      return <FeaturedProductsSection section={section} />;
    default:
      return null;
  }
}
```

## SSR Guidance
Start without SSR for the first migration phase unless SEO/perceived-performance testing proves it is needed immediately.

Reasons:
- lower deployment complexity
- fewer moving parts while route migration is active
- easier parity testing against Blade

Add Inertia SSR later for public storefront pages if needed. When SSR is enabled:
- keep Filament/admin excluded from SSR
- require Node in production
- run the SSR server as a supervised process
- build both client and SSR bundles
- keep all browser-only code behind hydration-safe guards

Do not use SSR as a reason to introduce Next.js.

## Risks and Pitfalls

### Risk: Accidental Headless Drift
Mitigation: Laravel routes and controllers remain canonical. No client route ownership.

### Risk: Business Logic Moves Into React
Mitigation: page props carry Laravel decisions. React renders decisions and submits forms.

### Risk: Tenant Leakage
Mitigation: every payload service accepts the resolved `Store` and scopes by `store_id`.

### Risk: Theme Drift
Mitigation: keep JSON schema Laravel-owned and TypeScript mirrored. Add tests around payload shape.

### Risk: Duplicate Blade and React Behavior
Mitigation: migrate route-by-route and remove old canonical views once accepted.

### Risk: Checkout Regression
Mitigation: checkout migrates last. Keep current Laravel validation, payment, shipping, billing, and inventory services.

### Risk: Heavy Storefront Bundles
Mitigation: code split by page/theme where practical, keep components lean, lazy load non-critical media, and follow `/docs/standards/storefront-performance.md`.

### Risk: Preview Security
Mitigation: signed URLs or server-side preview tokens only. Never unauthenticated draft previews.

## Testing Expectations
Each migrated route needs tests for:
- tenant host resolves correct store
- central host does not serve storefront tenant pages
- published theme state renders
- draft state does not leak to live storefront
- preview can render draft only for authorized merchant
- foreign store data cannot appear in props
- route still handles coming soon/suspended status correctly
- critical forms preserve Laravel validation and errors

For React components, add frontend tests only where interaction complexity justifies them. Backend feature tests remain the primary guard for tenant/business correctness.

## Practical First Implementation Slice
The first implementation milestone should be:
1. install Inertia React TypeScript dependencies
2. add Inertia root shell
3. add shared storefront props middleware
4. migrate homepage directly to Inertia with no Blade fallback
5. map published theme sections into React components
6. verify live home uses published JSON
7. verify draft does not leak
8. migrate the next route only after the current route is accepted

This creates a working bridge without rewriting checkout, cart, product variants, or customer account flows.

## Official References
- Inertia describes this architecture as a modern monolith with server-side routing and controllers, no client-side routing requirement, and no required API layer: https://inertiajs.com/docs
- Inertia Laravel setup uses a root Blade template with `@vite`, `<x-inertia::head />`, and `<x-inertia::app />`: https://inertiajs.com/docs/server-side-setup
- Inertia SSR is optional, requires Node in production, and can exclude routes such as admin pages: https://inertiajs.com/server-side-rendering
- Laravel Vite supports React plugins, TypeScript/TSX entry points, and Laravel-managed asset bundling: https://laravel.com/docs/12.x/vite
