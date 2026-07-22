# M11G — Platform Landing Frontend Renderer (Next.js)

## Milestone name

**M11G — Platform Landing Frontend Renderer (Next.js)**

---

# 1. Milestone intent

M11G introduces the **public platform marketing frontend renderer** for the platform website, implemented in **Next.js**, and powered by the backend CMS foundation established in M11F.

This milestone exists to turn the structured backend CMS content into a **premium public marketing website** with a **Shopify-like site structure, page rhythm, navigation behavior, and overall frontend composition**, while preserving your own branding and content.

This milestone is **not** a generic React app, not a freeform website builder, and not a CMS backend milestone.  
It is specifically the **public-facing frontend rendering milestone** that consumes CMS-driven published content and renders:

- homepage
- pricing page
- FAQ page
- global site shell
- Shopify-like navigation/footer structure
- polished section rendering
- bilingual ID/EN public pages
- SEO and metadata output
- conversion-oriented public CTAs

The milestone must preserve all boundaries established earlier:

- CMS editing remains in the central-only platform Filament panel
- public frontend remains separate from platform admin
- merchant admin remains under `/admin/*`
- platform admin remains under `/platform/*`
- public marketing pages must consume structured published content
- frontend must not recouple content to Blade assumptions
- no drift into merchant storefront rendering
- no drift into generic page-builder frontend
- no drift into blog/docs/help-center rendering unless explicitly added later

---

# 2. Core design target

The frontend target for M11G is a **Shopify-like marketing site structure and behavior**, meaning:

- global high-quality marketing shell
- premium SaaS landing-page feel
- strong header/nav and footer structure
- large, editorial-style hero sections
- modular, section-based page composition
- grouped product/value navigation
- repeated CTA rhythm
- polished marketing motion and interaction patterns
- dedicated page families for homepage, pricing, FAQ, and future expansion

This target refers to:

- site architecture
- visual hierarchy
- page composition
- interaction structure
- navigation behavior
- premium SaaS polish level

It does **not** mean:
- exact text duplication
- exact graphics duplication
- exact branded asset copying
- exact CSS cloning
- exact illustration reuse

The correct target is:
**same-class premium frontend structure and behavior, with your own branding and content.**

---

# 3. Primary objective

Create a **public Next.js marketing frontend** that:

- renders published CMS content from M11F
- uses a shared global shell
- implements homepage, pricing, and FAQ as the first public pages
- is architecturally ready for future enterprise/product/feature pages
- supports bilingual ID/EN rendering
- uses a Shopify-like page rhythm and navigation structure
- presents a polished premium SaaS interface
- uses clean structured payload consumption
- remains clearly separated from admin/platform/merchant surfaces

This milestone must remain **public frontend only**.

It must not quietly become:

- CMS backend redesign
- merchant storefront theme/frontend work
- admin redesign
- analytics/risk/settings milestone overlap
- generic drag-and-drop builder frontend
- blog/docs renderer
- arbitrary page designer
- visual cloning exercise detached from CMS structure

---

# 4. Technology requirement

M11G must use **Next.js** as the public frontend framework.

## Required frontend stack direction
- Next.js App Router
- component-based section rendering
- route-based page rendering
- metadata integration for SEO
- locale-aware public routing or locale-aware rendering strategy
- structured server-side or hybrid data fetching from published CMS payloads
- performance-conscious rendering

## Rule
Do not implement this milestone as:
- plain Blade public pages
- plain React without framework structure
- ad hoc SPA shell with manual routing
- one giant client-side rendered marketing app

This milestone is specifically the **Next.js frontend renderer milestone**.

---

# 5. Canonical public route scope

## Required initial public routes
```text
/
/pricing
/faq
```

## Required locale-aware readiness
The frontend must be ready to support ID/EN content and locale-aware behavior.

The exact locale route strategy may be one of these:

### Option A — prefixed locales
```text
/id
/en
/id/pricing
/en/pricing
/id/faq
/en/faq
```

### Option B — default locale unprefixed with alternate locale prefixed
Example:
```text
/
/pricing
/faq
/en
/en/pricing
/en/faq
```

Either approach is acceptable as long as:
- locale handling is explicit
- SEO and metadata remain consistent
- content selection is deterministic
- the structure can scale later

## Important scope rule
M11G must only implement the initial public routes above **for live rendering** unless the milestone explicitly expands later.

However, the frontend architecture must be ready for future routes such as:
- `/enterprise`
- `/features/...`
- `/products/...`
- `/solutions/...`

Do not hardcode the frontend in a way that makes those future page families awkward or impossible.

---

# 6. Out of scope

Do **not** put these into M11G:

- CMS backend redesign
- admin page redesign
- merchant storefront redesign
- blog/docs/help-center frontend
- feature-flag experimentation framework
- analytics instrumentation platform
- ad campaign page generator
- generic no-code page builder frontend
- public visual preview mode if not explicitly required
- drag-and-drop editing in the public site
- copying Shopify’s branded copy/assets verbatim
- merchant customer-facing storefront pages
- platform auth/admin frontend work beyond what is necessary for public rendering separation

If any of that appears, it is boundary drift and must be rejected from M11G.

---

# 7. Page family scope for M11G

## Live-rendered in this milestone
The actual pages that must be built now are:

- Homepage
- Pricing page
- FAQ page

## Frontend architecture readiness required now
The frontend system must still be structurally ready for future public page families:

- Enterprise page
- Product landing pages
- Feature landing pages
- Solution/use-case landing pages
- Generic static marketing pages

That means:
- page renderer architecture must not assume only 3 pages forever
- section renderer architecture must be extensible
- nav/footer must be scalable
- layout system must support additional page families cleanly

---

# 8. Global frontend shell contract

The public frontend must use a **shared global shell** similar in structure and behavior to a Shopify-class marketing site.

## Required shell components
- announcement bar
- sticky/global header
- grouped primary navigation
- CTA buttons
- mobile navigation drawer
- footer
- locale-aware links/behavior
- metadata/SEO per page

## Rule
The shell must feel consistent across:
- homepage
- pricing
- FAQ
- future pages

Do not build isolated one-off layouts for each page unless the page family specifically needs a variation.

---

# 9. Header/navigation contract

The public header is one of the most important parts of the frontend.

It must feel like a premium marketing nav that can scale to Shopify-like information architecture.

## Required desktop header structure
### Left
- platform logo

### Center / primary nav
At minimum, prepare for grouped nav items like:
- Why Platform
- Products
- Pricing
- Enterprise
- optional Resources later

Even if not all destination pages are live yet, the nav structure should be designed to scale toward that.

### Right
- Log in
- Start free / Try now CTA

## Required header behavior
- sticky or semi-sticky premium nav behavior
- clean hover/focus states
- grouped dropdown capability / mega-menu-ready structure
- responsive collapse for mobile
- CTA remains strong and visible

## Mega-menu rule
The header/nav implementation must be ready for grouped dropdowns or mega-menu style structures driven by CMS navigation data.

Even if the first public rollout renders a simpler subset, do not build the nav as a permanently flat, simplistic set of links.

## Required mobile nav behavior
- slide-in drawer or equivalent clean mobile menu
- grouped accordion sections for nested nav
- visible CTA
- close/back behavior
- locale-aware links

---

# 10. Footer contract

The footer must feel broad, structured, and company-grade.

## Required footer structure
- multiple grouped link columns
- company/support/legal/product/resource style grouping support
- social links
- locale selector or locale-awareness support if appropriate
- copyright / legal base row

## Footer rule
Footer must be driven by CMS-backed navigation/settings content, not hardcoded text.

Even if the first rollout uses a smaller set of groups, the footer architecture must scale to a larger Shopify-like footer later.

---

# 11. Homepage frontend contract

The homepage must feel like a premium SaaS commerce-platform homepage.

It should follow a Shopify-like section rhythm and conversion structure.

## Required homepage route
```text
/
```
or locale-aware equivalent

## Required homepage section order

### 1. Announcement bar
A slim promotional or informational top strip.

Expected behavior:
- dismissible only if product requires it later; optional in first milestone
- can show promo / trial / launch note
- may contain CTA

### 2. Global header
Shared site shell header.

### 3. Hero
This is the most important section.

Required behavior:
- large headline
- strong supporting copy
- primary CTA
- optional secondary CTA
- strong visual/media presence
- high whitespace
- premium editorial layout

The hero must feel high-end and conversion-focused.

### 4. Commerce/value framing section
A broad framing section that explains the platform promise:
- why own store
- why your platform
- why this is a better growth/control path

### 5. Visual/store showcase section
A product/merchant showcase area:
- storefront examples
- device mockups
- commerce experience visuals
- brand/merchant proof

### 6. Growth-stage or business-type positioning section
A section that speaks to multiple merchant profiles:
- small merchant
- growing brand
- single-product seller
- scaling business

### 7. Core capability grouping section
Grouped benefit/capability sections such as:
- build
- sell
- manage
- market
- get paid
- expand

This should be more structured than a random feature-card grid.

### 8. Operations/performance proof section
A section explaining reliability, checkout readiness, shipping/payments integration, operational simplicity, or platform confidence.

### 9. Integration/ecosystem/extensibility section
Even if smaller than Shopify’s ecosystem/developer story, the page should leave room for a platform/ecosystem narrative.

### 10. Pricing teaser section
A short section that points users to the pricing page.

### 11. FAQ teaser section
A preview of FAQ content that points users to the full FAQ page.

### 12. Final CTA section
A strong closing conversion band.

### 13. Footer
Shared footer.

## Homepage design rules
- large visual pacing
- strong vertical rhythm
- premium whitespace
- alternating content density
- strong CTA repetition
- not a cramped template page
- section transitions should feel deliberate and polished

---

# 12. Pricing page frontend contract

The pricing page must feel like a premium SaaS pricing page with clear structure and strong conversion flow.

## Required pricing route
```text
/pricing
```
or locale-aware equivalent

## Required pricing section order

### 1. Global header
Shared site shell header.

### 2. Pricing hero
Required behavior:
- clear page headline
- subheadline
- trial/intro pricing framing
- CTA
- premium spacing

### 3. Pricing cards
Required behavior:
- plan presentation layout
- clear pricing rhythm
- strong CTA per card or plan area
- support for current actual offering plus future plan placeholders if product strategy needs it

### 4. Included features / feature comparison
A section that shows what is included.

### 5. Marketplace vs own-store / value comparison section
This is important for your positioning and should be strong on pricing too.

### 6. Social proof or merchant confidence section
Optional but recommended.

### 7. Pricing FAQ section
Prominent accordion/grouped FAQ section.

### 8. Final CTA section
Strong repeated CTA.

### 9. Footer
Shared footer.

## Pricing data rule
Frontend pricing rendering must respect the CMS/backend hybrid truth:
- display copy from CMS
- pricing truth from trusted pricing/system settings payloads
- do not hardcode business truth into the frontend

## Pricing design rules
- very clear plan hierarchy
- premium, readable card layout
- not cluttered with excessive tiny details
- support trust-building content and clarifications
- distinct visual pacing between plan cards, feature explanations, FAQ, and CTA

---

# 13. FAQ page frontend contract

The FAQ page must be structured, readable, and scalable.

## Required FAQ route
```text
/faq
```
or locale-aware equivalent

## Required FAQ section order

### 1. Global header
Shared site shell header.

### 2. FAQ hero/introduction
Required behavior:
- page title
- short explanatory copy
- optional CTA or support link

### 3. FAQ category navigation
Required behavior:
- category filter list, anchors, tabs, or grouped navigation
- easy scanning
- mobile-readable structure

### 4. FAQ content area
Required behavior:
- accordion or grouped question/answer structure
- clean typographic hierarchy
- category grouping support

### 5. Support/contact CTA
A “still need help?” style section.

### 6. Footer
Shared footer.

## FAQ rules
- content must be sourced from structured FAQ payloads
- homepage/pricing FAQ preview and full FAQ page must remain aligned
- do not hardcode FAQ directly into the page component

---

# 14. Future page family frontend readiness contract

Even though only homepage, pricing, and FAQ are live-rendered now, M11G must be built so future pages can slot in without redesign.

## Future page families the renderer must be ready for
- enterprise
- product landing
- feature landing
- solution landing
- static marketing page

## Required readiness behavior
- reusable section renderer architecture
- reusable page layout wrapper(s)
- scalable nav structure
- scalable CMS payload consumption
- clear section-to-component mapping system

Do not build the frontend around 3 hardcoded pages with one-off component trees that cannot scale.

---

# 15. Section renderer contract

The frontend must use a **structured section renderer** that maps CMS section types to Next.js components.

## Required rendering pattern
For each page:
- fetch published structured payload
- resolve section list
- render sections in order
- map `section_type` -> React/Next.js component
- pass structured section props into section components

## Example mapping concept
- `hero` -> `HeroSection`
- `logo_strip` -> `LogoStripSection`
- `comparison_section` -> `ComparisonSection`
- `pricing_cards` -> `PricingCardsSection`
- `faq_preview` -> `FaqPreviewSection`
- `cta_band` -> `CtaBandSection`

## Rule
Do not build page-specific hardcoded content trees that ignore the CMS section model.

The renderer must respect the CMS architecture created in M11F.

---

# 16. Supported section types in the frontend milestone

M11G should implement a practical first-wave rendering set for the live pages.

## Required first-wave section renderer support
At minimum, the frontend should be ready to render these section types if used on live pages:

- `announcement_bar`
- `hero`
- `logo_strip`
- `trust_strip`
- `feature_grid`
- `comparison_section`
- `stats_proof`
- `media_showcase`
- `pricing_preview`
- `pricing_cards`
- `pricing_comparison`
- `faq_preview`
- `faq_full_list`
- `testimonial_block`
- `resource_links`
- `cta_band`
- `footer_cta`

## Future support readiness
The renderer architecture must also be easy to extend for:
- `enterprise_hero`
- `product_feature_grid`
- `use_case_cards`
- other future page-family sections

---

# 17. Visual design language contract

The frontend must aim for a **Shopify-class premium SaaS marketing feel**.

## Required visual characteristics
- large, expressive typography
- high whitespace
- strong hierarchy
- confident headline treatment
- editorial rhythm between sections
- layered surfaces/cards where appropriate
- premium motion and interaction polish
- structured but not cramped layout density
- modern conversion-focused CTA design
- responsive premium feel across desktop/tablet/mobile

## Required design tone
- modern
- premium
- polished
- product-led
- commerce/platform-oriented
- confident but not noisy

## Forbidden design direction
- template-marketplace visual cheapness
- cramped admin-like sections
- generic bootstrap-like brochure layout
- visually flat low-polish landing page
- random styling per page with no system cohesion

---

# 18. Motion and interaction contract

The frontend should feel polished, not static and lifeless.

## Required interaction quality
- smooth hover states
- polished nav dropdown/drawer transitions
- good button states
- tasteful section entrance/reveal motion
- premium scrolling feel
- stable layout transitions

## Rule
Motion must enhance clarity and quality.

Do not over-animate or make the site feel gimmicky.

## Important scope note
This milestone should establish the main motion language, but not become an animation playground.

---

# 19. Responsive behavior contract

The site must be designed mobile-first or at least mobile-competent while still preserving a premium desktop experience.

## Required breakpoints behavior
- desktop: full header/nav, richer spacing, wider section layouts
- tablet: adaptive layout, preserved readability
- mobile: drawer nav, stacked sections, CTA visibility, readable cards, manageable whitespace

## Required responsive UX rules
- no broken hero layouts on mobile
- no giant mega-menu assumptions on mobile
- no unreadable pricing cards on smaller screens
- FAQ must remain easily navigable on mobile
- footer must remain structured, not chaotic

---

# 20. Locale and bilingual frontend contract

The frontend must support bilingual content rendering based on the backend’s ID/EN fields.

## Required behavior
- locale selection chooses the correct content fields
- metadata should reflect active locale
- nav/footer labels should reflect active locale
- page body content should reflect active locale
- fallback behavior must be defined if some content field is missing

## Rule
Do not build the frontend in a single-language way and bolt locale support on later.

The renderer must be locale-aware from the start.

---

# 21. SEO and metadata frontend contract

The public frontend must render proper page metadata using the CMS/backend SEO fields.

## Required SEO behavior
- meta title
- meta description
- OG title
- OG description
- OG image
- canonical logic where appropriate
- locale-aware metadata support

## Required source behavior
Metadata must come from:
- page payload SEO fields
- global defaults where necessary

Do not hardcode metadata separately from the CMS payload system.

---

# 22. Data fetching and payload consumption contract

The frontend must consume structured **published** payloads from the backend foundation.

## Required payload families for M11G
- page payload
- global shell payload
- FAQ payload where relevant
- pricing truth/presentation payload mix where relevant

## Rule
The frontend must consume published, structured data only.

Do not:
- read admin draft fields directly in public rendering
- bypass the publish boundary
- recouple the frontend to raw DB shape assumptions
- fallback into hardcoded content when CMS data exists

## Important future-readiness rule
The frontend should consume payloads through a clean service/client layer, not sprinkle fetch/parsing logic throughout the component tree.

---

# 23. Shared data and render services contract

The frontend should use dedicated data/payload/client helpers, not scattered fetch logic.

## Recommended frontend services/utilities

### A. `cmsClient` or equivalent
Responsibilities:
- fetch published page payloads
- fetch global shell payload
- fetch FAQ payload subsets/full lists

### B. `pagePayloadMapper`
Responsibilities:
- map raw payload to page/section props
- normalize locale-specific content
- keep rendering components clean

### C. `seoMapper`
Responsibilities:
- map page/global SEO payloads into Next.js metadata output

### D. `navigationMapper`
Responsibilities:
- map CMS nav/footer payload into frontend nav models

### E. `pricingMapper`
Responsibilities:
- combine pricing truth + pricing content into render-safe pricing props

## Forbidden patterns
- hardcoded page data in frontend source
- widget-like one-off fetches inside many components
- section components each reinventing locale/payload logic
- pricing UI hardcoding numbers that should come from truth payload

---

# 24. Homepage-specific component expectations

The homepage should likely include reusable components such as:

- `AnnouncementBar`
- `GlobalHeader`
- `HeroSection`
- `ValueFramingSection`
- `StoreShowcaseSection`
- `GrowthStageSection`
- `CapabilityGroupSection`
- `OperationsProofSection`
- `IntegrationSection`
- `PricingTeaserSection`
- `FaqTeaserSection`
- `FinalCtaSection`
- `GlobalFooter`

These names are illustrative.  
The actual component naming can differ.

The important thing is:
- components are section-driven
- components are reusable
- components are premium and polished
- page assembly follows the CMS section structure where appropriate

---

# 25. Pricing-page-specific component expectations

The pricing page should likely include reusable components such as:

- `PricingHeroSection`
- `PricingCardsSection`
- `IncludedFeaturesSection`
- `ValueComparisonSection`
- `PricingProofSection`
- `PricingFaqSection`
- `FinalCtaSection`
- `GlobalFooter`

It must feel conversion-optimized and product-led.

---

# 26. FAQ-page-specific component expectations

The FAQ page should likely include reusable components such as:

- `FaqHeroSection`
- `FaqCategoryNav`
- `FaqAccordionGroup`
- `SupportCtaSection`
- `GlobalFooter`

The FAQ experience should feel clean, categorized, and easy to scan.

---

# 27. Navigation data rendering contract

The frontend nav must be driven from CMS-backed navigation data from M11F.

## Required frontend nav capabilities
- render grouped primary nav
- render header CTAs
- render mobile nav
- render footer groups
- handle locale-aware link labels
- support future expansion for enterprise/product/feature pages

## Rule
Do not hardcode the entire header/footer in the Next.js frontend if M11F provides CMS-backed nav/footer readiness.

---

# 28. Pricing-truth rendering contract

The frontend pricing page must consume:

- trusted pricing truth from backend/system settings side
- pricing marketing/support copy from CMS side

## Required frontend behavior
- show current pricing truth accurately
- allow CMS-driven supporting copy and layout framing
- avoid duplicating pricing values in multiple hardcoded components
- remain flexible if system pricing values change later

## Rule
Pricing page frontend must never become a separate pricing truth source.

---

# 29. Published-content boundary contract

M11G must respect the publish boundary introduced in M11F.

## Required behavior
- page rendering uses published payloads
- draft changes do not leak into public rendering
- preview behavior is out of scope unless explicitly added later
- global content handling should be aligned with backend foundation state and current publish assumptions

## Important note
If M11F’s global/shared content areas do not yet have a unified publish boundary, M11G must handle that truthfully rather than assuming a fully staged whole-site publish model exists.

---

# 30. Performance and rendering stance

The frontend should be built with strong performance discipline.

## Required performance priorities
- fast initial load
- stable layout rendering
- optimized media usage
- good caching/revalidation strategy as appropriate
- avoid heavy client-side rendering where not needed

## Rule
Do not build the marketing site as an unnecessarily heavy client-only experience.

M11G should favor performant rendering patterns appropriate for a public marketing website.

---

# 31. Accessibility and UX baseline contract

The frontend must meet a reasonable accessibility and usability baseline.

## Required baseline behaviors
- keyboard-navigable nav and mobile drawer
- readable text contrast
- meaningful alt text support where CMS provides it
- accessible accordion behavior for FAQ
- visible focus states
- button/link clarity
- semantic section/page structure where practical

Do not defer all accessibility thinking.

---

# 32. Initial live pages and rollout contract

## Required live pages in M11G
- Homepage
- Pricing
- FAQ

## Required future-readiness
The architecture must support future rollout of:
- enterprise page
- product landing pages
- feature landing pages
- solution pages

without redesigning the page renderer.

## Rule
You do not need to visually build every future page now, but the architecture must not lock you out of them.

---

# 33. Non-goals / hard exclusions

The following are explicitly out of scope for M11G:

- merchant storefront rendering
- merchant storefront theme system
- admin/Filament frontend redesign
- blog/docs/help center public frontend
- generic page-builder frontend
- animation-heavy showcase work disconnected from real content structure
- AI-generated personalization
- experimentation/feature-flag UI
- analytics instrumentation platform
- public preview editor UI
- full CMS backend redesign

If they appear, M11G has drifted.

---

# 34. Test contract

Create dedicated frontend/integration tests as appropriate for your stack.

At minimum, ensure there is meaningful verification for:

## Required access/routing tests
### Test 1
Public homepage route renders successfully

### Test 2
Public pricing route renders successfully

### Test 3
Public FAQ route renders successfully

### Test 4
Admin/platform routes are not confused with public routes

## Required payload/rendering tests
### Test 5
Homepage renders published CMS content sections in expected order

### Test 6
Pricing page renders trusted pricing truth + CMS copy without conflict

### Test 7
FAQ page renders structured FAQ content correctly

### Test 8
Header/footer render from CMS-backed navigation/settings payloads

### Test 9
Locale-aware content selection works correctly

### Test 10
Metadata output reflects page/global SEO payloads correctly

## Required regression tests
### Test 11
Public rendering does not consume draft content accidentally

### Test 12
Renderer remains extensible for future page families without hardcoded 3-page-only assumptions

### Test 13
Responsive navigation behavior works for desktop/mobile states

### Test 14
Critical pages remain stable after cache/build changes

---

# 35. Manual QA contract

Before marking M11G pass, manually verify:

## A. Public route flow
- `/`
- `/pricing`
- `/faq`
- locale variants as applicable

## B. Shell quality
- header
- mobile drawer
- footer
- CTA visibility
- nav structure
- locale behavior

## C. Page quality
- homepage looks premium and conversion-focused
- pricing page looks premium and structured
- FAQ page is readable and categorized
- page rhythm feels coherent and Shopify-class inspired

## D. Content truthfulness
- published content only
- pricing truth is correct
- FAQ content matches CMS
- nav/footer match CMS

## E. Responsive behavior
- hero is strong on desktop and mobile
- pricing cards remain readable
- FAQ remains usable on mobile
- footer remains organized

## F. SEO/metadata behavior
- titles/descriptions/OG fields map correctly
- locale-aware metadata behaves correctly if implemented

---

# 36. File-level likely impact map

Likely new files:
- Next.js app routes/layouts for homepage, pricing, FAQ
- shared shell components
- nav/footer components
- section renderer system
- section components
- CMS payload client/services
- SEO mapping utilities
- locale helpers
- pricing payload mappers
- FAQ rendering components

Likely touched files:
- shared frontend configuration
- integration layer for CMS payload fetching
- image/media config as needed

## Forbidden cleanup drift
Do not mix unrelated refactors into M11G, such as:
- CMS backend redesign
- merchant storefront work
- analytics/risk/settings work
- generic docs/blog rendering
- experimental route systems unrelated to public marketing frontend

---

# 37. Pass / fail definition

## M11G passes only if all are true

### Public frontend structure
- homepage, pricing, and FAQ render as public Next.js pages
- shared shell exists and feels coherent
- navigation/footer are scalable and CMS-driven
- structure is premium and Shopify-class inspired

### Architectural truth
- frontend consumes structured published CMS payloads
- no Blade-coupled assumptions
- pricing truth stays separate from CMS pricing copy
- locale-aware rendering exists
- future page-family extensibility is preserved

### UX quality
- responsive behavior is strong
- CTA flow is clear
- page rhythm is premium
- FAQ is usable
- pricing is trustworthy and readable

### Regression/boundary
- no admin/public route confusion
- no merchant storefront overlap
- no backend CMS redesign smuggled into the milestone

## M11G fails if any of these occur
- frontend is hardcoded in a way that ignores CMS payload structure
- homepage/pricing/FAQ are rendered as one-off static content pages detached from CMS
- pricing truth is duplicated or inconsistent
- navigation/footer are hardcoded despite CMS readiness
- frontend is visually low-polish and does not meet the premium SaaS design target
- milestone drifts into unrelated systems

---

# 38. Exact milestone wording for engineering handoff

Use this exact wording:

**M11G is limited to a public Next.js frontend renderer for the platform marketing site. It must render the homepage, pricing page, and FAQ page using structured published CMS content from M11F, with a Shopify-like site structure, premium SaaS marketing layout rhythm, scalable navigation/footer behavior, bilingual ID/EN readiness, truthful pricing rendering, and clean separation from admin and merchant surfaces. It must not expand into CMS backend redesign, merchant storefront rendering, generic page-builder tooling, or unrelated platform systems.**

---

# 39. Exact milestone wording for final acceptance

Use this exact closeout condition:

**M11G closes only when the public homepage, pricing page, and FAQ page are rendered in Next.js with a shared premium marketing shell, structured CMS-driven section rendering, Shopify-like frontend structure and behavior, truthful pricing/FAQ/navigation/footer content consumption, locale-aware readiness, and no disruption to existing platform or merchant surfaces.**

---

# 40. Recommended immediate next step after approving this contract

Send this milestone file to engineering/design and require the implementation response to be structured as:

1. frontend structure contract restated by design-ui-designer
2. implementation notes from engineering-senior-developer
3. files changed by engineering-frontend-developer
4. final review from engineering-senior-developer
5. tests run and results
6. TODOs
7. assumptions made

Do not allow them to:
- reduce the target to a generic landing page
- ignore CMS payload structure
- hardcode header/footer if CMS-backed shell data exists
- conflate pricing truth with pricing copy
- build a frontend that is not clearly Shopify-class inspired in structure and quality
