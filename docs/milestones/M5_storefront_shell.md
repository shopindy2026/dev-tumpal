# M5 Storefront Browse / Product / Cart / Checkout Shell

## Goal
Implement the customer-facing storefront shell for the MVP default storefront.

This milestone builds the live storefront experience that uses:
- published homepage theme data
- published menus
- products
- collections
- storefront settings

This is **not** admin UI.
This is the **customer-facing storefront theme**.

The implementation should start from one strong default storefront base:
- **Minimal** is the baseline implementation

Then the storefront should be able to adapt based on preset/theme settings for:
- Fashion
- Skincare
- Single Product

Do not build four entirely separate storefront apps.
Build one strong default storefront system with preset-driven variation.

---

## In Scope

### Homepage rendering
- render published homepage theme sections
- support preset-driven visual differences
- render:
  - announcement bar
  - hero
  - featured collections
  - featured products
  - benefits/trust strip
  - promo banner
  - testimonials/social proof
  - story section
  - gallery / UGC
  - footer CTA

### Collection/list page
- product grid
- sort
- filter UI
- quick add
- pagination or load more

### Product page
- image gallery
- variant selector
- sticky add-to-cart bar
- buy now
- related products
- product specs/metafields

### Cart
- cart drawer or cart page
- quantity controls
- remove item
- order summary
- coupon field
- strong checkout CTA

### Checkout shell
- one-page checkout layout
- customer info section
- shipping address section
- shipping method section
- payment method placeholder section
- order summary section
- trustworthy layout hierarchy

---

## Out of Scope

Do not implement in M5:
- real payment gateway processing
- real webhook lifecycle
- final shipping rate backend logic
- post-purchase notifications
- customer account auth flow beyond what already exists in milestone plan
- advanced wishlist/reviews/recommendations engine
- advanced SEO/analytics
- full multi-theme runtime engine beyond MVP preset adaptation
- checkout completion logic tied to payment provider

That belongs in later milestones.

---


## Locked Rules

- M5 is the customer-facing storefront shell.
- Minimal preset is the default implementation baseline.
- Fashion, Skincare, and Single Product are visual/pattern adaptations of the same storefront system and are not part of this first M5 implementation pass.
- Customer storefront must be **mobile-first in usability** and **premium on mobile**, not merely responsive.
- Desktop polish is important, but mobile experience must be first-class.
- The storefront must feel like premium ecommerce, not SaaS UI and not admin UI.
- Use theme settings and preset rules rather than building fully separate storefront systems.
- Homepage, collection page, product page, cart, and checkout shell must all remain comfortable, readable, and conversion-friendly on small screens.
---

## Mobile Quality Standard

The Minimal storefront must look **excellent on mobile**, not merely “work on mobile.”

### Mobile requirements
- layouts must collapse gracefully
- spacing must remain premium and breathable on small screens
- headings and body text must remain readable without feeling oversized or cramped
- buttons and CTAs must remain thumb-friendly
- sticky controls must feel helpful, not intrusive
- product cards must remain easy to scan
- collection filters/sort controls must remain usable on touch devices
- cart and checkout flows must remain clear and low-friction
- no part of the storefront should feel like a compressed desktop layout

### Acceptance rule
M5 is not accepted if the storefront is only desktop-polished but weak on mobile.


## Definition of Done

M5 is complete when:

1. Homepage renders from published theme data
2. Collection/list page works
3. Product detail page works
4. Cart works
5. Checkout shell works
6. Fashion variant order on product page is Color -> Size
7. Product specs/metafields display clearly
8. Sticky add-to-cart behavior works on mobile/product page
9. Quick add exists on list page
10. Coupon field exists in cart/checkout shell
11. UI is consistent with the selected preset reference
12. Tests exist for core storefront rendering and interactions

---

# Full Screen Contract — 1) Homepage

## Route
- `/`

## Purpose
Render the published homepage theme for the store.

## General layout
- customer-facing storefront page
- not admin-like
- generous whitespace
- premium ecommerce hierarchy
- desktop-first layout but mobile-first usability

## Required sections
Homepage must support rendering these sections when present in published theme:

1. Announcement bar
2. Hero
3. Featured collections
4. Featured products
5. Benefits / trust strip
6. Promo banner
7. Testimonials / social proof
8. Brand / story section
9. Gallery / UGC
10. Footer CTA

## Section order
Use published theme order.
Do not hardcode a different order if the editor already controls it.

## UX rules
- announcement bar should feel lightweight and dismissible if appropriate later
- hero must be high visual priority
- collection and product sections should be easy to scan
- trust/benefits strip should be concise
- CTA sections should be visually clear but not noisy

## Responsive behavior
- homepage must remain strong on mobile
- section spacing should compress gracefully
- buttons should remain thumb-friendly
- hero and product cards must not feel cramped

---

# Full Screen Contract — 2) Collection / List Page

## Route
Suggested:
- `/collections/{handle}`

## Purpose
Allow customers to browse products within a collection.

## Layout
- page title / collection heading
- optional description
- sticky sort/filter controls
- product grid
- pagination or load more

## Required UI
### Product grid
- strong image-first layout
- clear title
- price
- optional compare-at price
- quick add action

### Sort / Filter controls
- sticky on mobile
- multi-select filters
- clean drawer or sidebar pattern depending on screen size

### Quick add
- if no variants: add directly
- if variants exist: open quick variant picker

### Pagination
- can be paginated or load more
- must feel clean and premium

## Responsive behavior
- mobile-first browsing must feel smooth
- sticky filter/sort is required in spirit
- grid density should remain readable

---

# Full Screen Contract — 3) Product Detail Page

## Route
Suggested:
- `/products/{handle}`

## Purpose
Allow customer to evaluate and purchase a product.

## Required UI
### Image gallery
- main image/gallery area
- thumbnails or gallery navigation
- strong product imagery

### Variant selector
- Fashion order: Color -> Size
- Skincare order: Size/Volume -> Type
- Single-product stores may simplify this depending on product structure

### Purchase actions
- Add to cart
- Buy now
- sticky add-to-cart bar on mobile

### Related products
- collection-based or manual related products area

### Specs / details
- show product specs/metafields clearly
- not hidden in poor hierarchy

## UX rules
- product page must feel premium and conversion-aware
- variant selection must be clear
- buy CTA must be obvious
- sticky bar should not feel intrusive

---

# Full Screen Contract — 4) Cart

## Route
Suggested:
- `/cart`
or cart drawer + `/cart`

## Purpose
Allow customer to review and modify the cart before checkout.

## Required UI
- product line items
- quantity controls
- remove item
- order summary
- coupon field
- checkout CTA

## UX rules
- line items must be easy to scan
- totals must be clear
- checkout CTA should be visually strong
- cart should not feel cluttered

---

# Full Screen Contract — 5) Checkout Shell

## Route
Suggested:
- `/checkout`

## Purpose
Provide the one-page checkout shell layout before final payment integration milestone.

## Required sections
1. Customer info
2. Shipping address
3. Shipping method
4. Payment method placeholder
5. Order summary

## UX rules
- clean, trustworthy visual hierarchy
- summary always understandable
- form sections easy to scan
- not overloaded with unnecessary decoration
- mobile checkout must remain usable

## Important
This is still a shell in M5.
Do not overbuild payment integration here.

---

# Preset Adaptation Rule

## Minimal
Base storefront implementation.
Use this as the structural baseline.

## Fashion
Adapt Minimal with:
- stronger hero/editorial imagery
- more visual emphasis on product photos
- more refined spacing/typography
- Color -> Size selector emphasis

## Skincare
Adapt Minimal with:
- softer trust/benefit presentation
- stronger ingredients/how-to-use/specs hierarchy
- cleaner informational tone

## Single Product
Adapt Minimal with:
- more landing-page-like homepage
- stronger hero + benefit + proof + FAQ flow
- stronger sticky purchase emphasis

Do not fork into four separate storefront systems.

---

# Testing Expectations

Add tests for:
- homepage rendering from published theme
- collection page rendering
- product page rendering
- cart interactions
- checkout shell rendering
- quick add / variant selection behavior where practical
- preset-based storefront adaptation hooks where practical

---

# Expected Codex Output

At the end of implementation, Codex should return:
1. screen contract restated by design-ui-designer
2. review notes from engineering-senior-developer
3. files changed by engineering-frontend-developer
4. final review from engineering-senior-developer
5. tests run and results
6. TODOs
7. assumptions made
