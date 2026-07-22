# M11F — Platform Landing CMS Backend Foundation

## Milestone name

**M11F — Platform Landing CMS Backend Foundation**

---

# 1. Milestone intent

M11F introduces a **central-only platform landing CMS backend foundation** for platform operators under the existing `/platform/*` panel.

This milestone exists to give the platform owner/operator a structured CMS backend for the **public platform marketing site**, while deliberately keeping the **actual public frontend/UI rendering out of scope for now**.

This milestone is **not** the public Next.js frontend milestone.  
It is the **owner-side CMS authoring, storage, lifecycle, and future-frontend-readiness milestone**.

The backend must be designed so that a future public frontend can have a **Shopify-like site structure** without requiring a redesign of the CMS data model.

That means the backend must be ready for a public site structure that can eventually support:

- homepage
- pricing
- FAQ
- enterprise landing pages
- product landing pages
- feature landing pages
- solution/use-case pages
- reusable marketing blocks
- global header / mega menu / footer navigation
- bilingual ID / EN content
- draft / published content states
- SEO metadata
- frontend-ready payloads for a future Next.js renderer

The milestone must preserve all boundaries established in M11B, M11C, M11D, and M11E:

- platform panel remains central-only
- merchant panel remains under `/admin/*`
- storefront/tenant hosts do not serve platform admin CMS pages
- platform auth remains separate from merchant auth
- auditability remains explicit for content changes and publish actions
- the CMS must remain backend/admin focused
- no collapse of platform CMS concerns into merchant theme/storefront concerns
- no Blade-coupled public rendering assumptions in the content model
- no premature public frontend/UI rendering work inside this milestone

---

# 2. Primary objective

Create a **bounded central-only CMS backend foundation** inside the platform Filament panel where a platform operator can:

- manage landing/marketing page records
- manage structured page sections
- manage global site settings
- manage global navigation and footer content
- manage reusable marketing content libraries
- manage FAQ content
- manage SEO fields
- manage bilingual ID / EN content
- manage draft vs published content states
- publish content safely
- keep the backend content model ready for a future Next.js public frontend

This milestone must remain **backend/admin and content-model focused**.

It must not quietly become:

- the public marketing frontend
- a generic no-code page builder
- a full blog/docs CMS
- a translation system for the whole application
- a feature flag framework
- a visual design system implementation
- a theme builder for merchant storefronts
- a Blade-based public frontend milestone

---

# 3. Shopify-like frontend readiness requirement

The backend architecture in M11F must be designed to support a future **Shopify-like marketing site structure**, even if the initial live rollout only uses a smaller subset of pages.

For this milestone, “Shopify-like site structure readiness” means the backend must be ready for:

## A. A shared global marketing shell
Including:
- top navigation
- grouped navigation / mega menu structures
- CTA buttons
- footer navigation groups
- locale selector configuration
- social / company / support footer content

## B. Multiple public marketing page families
Including future support for:
- homepage
- pricing
- FAQ
- enterprise page(s)
- product landing pages
- feature landing pages
- solution/use-case pages
- generic static marketing pages

## C. Reusable marketing content
Including future reuse of:
- testimonials
- merchant stories
- logo strips
- feature cards
- resource links
- CTA variants

## D. Structured, section-based content composition
Not giant freeform page blobs.

## E. Hybrid pricing management
Where:
- pricing/business truth comes from platform truth/system settings
- supporting pricing copy comes from CMS content

## F. Future Next.js readiness
The CMS backend must be able to emit clean structured published payloads later for a public frontend.

This milestone does **not** need to render the public site yet.  
It must only make the backend ready for that future.

---

# 4. Canonical routes and panel placement

## Canonical route family
```text
/platform/cms
/platform/cms/pages
/platform/cms/pages/{page}
/platform/cms/navigation
/platform/cms/settings
/platform/cms/faq
/platform/cms/library/testimonials
/platform/cms/library/logos
/platform/cms/library/features
/platform/cms/pricing
```

## Required placement
- central-only platform panel
- same platform auth boundary as M11B–M11E
- not mounted under merchant admin
- not duplicated under any `/admin/*` route family
- not exposed through tenant/storefront host routing

## Forbidden route forms
These must **not** exist as active CMS backend entrypoints:

```text
/admin/platform/cms
/admin/cms
/cms
/platform/site-builder
/platform/page-builder
/platform/marketing-builder
```

The canonical user-facing admin route family for this milestone must remain:

```text
/platform/cms*
```

Do not introduce route clutter or alias families in M11F.

---

# 5. Scope boundary

## In scope

### A. Page management backend
A central CMS page system with page records, page types, page metadata, page-level SEO, and content lifecycle state.

### B. Structured section management backend
Per-page ordered sections, with schema-driven structured content.

### C. Global marketing site settings backend
Shared site/brand/contact/footer/SEO defaults.

### D. Global navigation backend
Header navigation, grouped menus / mega-menu data, footer groups, locale config.

### E. FAQ backend
Structured FAQ management with bilingual content and ordering/visibility controls.

### F. Reusable content libraries backend
Bounded reusable collections for future marketing pages.

### G. Draft / published content lifecycle
Draft editing and publish actions at backend level.

### H. SEO backend
Page-level and global SEO fields.

### I. Bilingual content support
ID / EN at the CMS content layer.

### J. Future frontend-ready payload design
Backend content model and services must be future-ready for a Next.js renderer, even if actual public API/frontend rendering is deferred.

---

## Out of scope

Do **not** put these into M11F:

- public Next.js homepage rendering
- public Next.js pricing rendering
- public Next.js FAQ rendering
- actual public frontend visual implementation
- public live preview UI
- full visual preview renderer
- generic drag-and-drop page builder
- arbitrary raw HTML/CSS/JS injection
- blog engine
- docs/help-center CMS
- translation engine for the whole application
- merchant storefront theme editing
- merchant CMS
- analytics/risk/settings redesign outside landing CMS scope
- arbitrary page creation without structure
- visual design system implementation
- animation/frontend polish work
- feature flags / experimentation / campaign landing generator

If any of that appears, it is boundary drift and must be rejected from M11F.

---

# 6. Page system contract

M11F must implement a **generalized but bounded page system**.

It must not hardcode the CMS to only:
- homepage
- pricing
- FAQ

because the target future site structure is broader.

## Required page system design
The backend must support a page registry with a stable page model that can represent different public page families.

## Required page types
At minimum, the backend must support these page types:

- `home`
- `pricing`
- `faq`
- `enterprise`
- `product_landing`
- `feature_landing`
- `solution_landing`
- `static_marketing_page`

## Important scope rule
The backend must be able to support these page types, but the milestone does **not** require all of them to be fully activated or populated with live content now.

The initial content rollout may still only use:
- homepage
- pricing
- FAQ

That is acceptable.

## Required page record fields
A page record should support fields such as:

- `page_key`
- `page_type`
- `name`
- `slug`
- `is_enabled`
- `status`
- `layout_type` if needed
- `seo_title_id`
- `seo_title_en`
- `seo_description_id`
- `seo_description_en`
- `og_title_id`
- `og_title_en`
- `og_description_id`
- `og_description_en`
- `og_image`
- `draft_updated_at`
- `draft_updated_by`
- `published_at`
- `published_by`
- timestamps

## Slug rule
For initial MVP-safe backend CMS:
- some slugs may be fixed or tightly controlled
- homepage should remain safe for `/`
- pricing should remain safe for `/pricing`
- FAQ should remain safe for `/faq`

Do not introduce operator freedom that can break core public route structure unless explicitly and safely designed.

---

# 7. Structured section system contract

Each CMS page must be composed from **ordered section instances**.

This milestone must use a **section-based content model**, not giant freeform page blobs.

## Required section fields
A section instance should support fields such as:

- `page_id`
- `section_type`
- `section_key` optional if useful
- `sort_order`
- `is_enabled`
- `draft_settings_json`
- `published_settings_json`
- timestamps

## Required section behavior
The backend must support:

- adding allowed section types to allowed pages
- reordering sections
- enabling/disabling sections
- editing structured section fields
- preserving draft vs published content
- validating section content by schema

## Required section rules
Each section type must have schema-driven content rules.

The operator must **not** edit raw JSON directly.

The admin UI should present:
- text inputs
- textarea/rich text only where appropriate
- repeaters
- media pickers
- toggles
- select inputs
- bilingual field groups

## Required uniqueness/repeatability behavior
The CMS backend must know, per page type and per section type, whether a section is:

- required
- optional
- repeatable
- unique
- removable
- only disable-able

This must not be left vague.

## Required future-readiness rule
Section content must be stored in a way that can be cleanly rendered later by a Next.js frontend through section-type mapping.

This means:
- no Blade-specific assumptions in stored content
- no freeform view-fragment storage
- no embedded PHP assumptions

---

# 8. Required section type readiness

The backend must be ready to support a Shopify-like marketing site structure through a bounded set of structured section types.

At minimum, the content model and section registry should be ready for the following section types:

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
- `merchant_story`
- `resource_links`
- `cta_band`
- `footer_cta`
- `enterprise_hero`
- `product_feature_grid`
- `use_case_cards`

## Important scope note
The backend does **not** need to fully implement every single frontend rendering variant now.

But the page/section system must be designed so these section types can be represented and edited later without redesigning the CMS.

---

# 9. Global navigation and footer CMS contract

A Shopify-like site structure requires backend support for the **global site shell**.

M11F must therefore include a CMS backend for:

- header navigation
- grouped/mega-menu-ready navigation data
- header CTAs
- footer groups
- locale selector config
- global legal/support/company links

## Required navigation backend capabilities
The backend must support:

- multiple top-level nav groups
- grouped child links
- grouped footer links
- CTA label + URL editing
- ordering
- enabled/disabled visibility
- bilingual labels

## Required navigation data model
At minimum, a navigation/group/item model should support:

- `location` (header/footer)
- `group_key`
- `group_label_id`
- `group_label_en`
- `group_description_id` optional
- `group_description_en` optional
- `sort_order`
- `is_enabled`

And for items:
- `parent_group_id`
- `label_id`
- `label_en`
- `url`
- `page_reference` optional
- `sort_order`
- `is_enabled`
- `item_type` optional (internal page / external link / CTA)

## Mega menu readiness rule
The backend should be ready for grouped top-nav structures even if the first public frontend renders a simpler nav.

Do not hardcode navigation as a flat 5-link list if the target structure is future Shopify-like grouped navigation.

---

# 10. Global site settings contract

M11F must include a CMS backend for **global marketing site settings**.

These settings are shared across the future public marketing site and must not be duplicated into page sections.

## Required settings groups

### A. Brand assets
Fields such as:
- site name
- short brand name
- logo
- favicon
- default share image
- optional tagline

### B. Contact and social links
Fields such as:
- support email
- contact email
- WhatsApp/contact URL
- Instagram
- Facebook
- TikTok
- YouTube
- LinkedIn if needed

### C. Footer defaults
Fields such as:
- footer copyright ID
- footer copyright EN
- footer short description ID
- footer short description EN
- global support/legal/company link references

### D. SEO defaults
Fields such as:
- default meta title pattern/suffix
- default meta description fallback
- default OG image
- noindex/robots defaults if appropriate

### E. Locale settings
Fields such as:
- enabled locales
- default locale
- fallback locale
- locale label text

## Rule
Global site settings must be stored separately from page content.

Do not mix them into one giant page JSON blob.

---

# 11. FAQ backend contract

FAQ must be managed as structured CMS content.

It must not be buried as free text inside page sections only.

## Required FAQ capabilities
The backend must support:

- FAQ item CRUD
- category/group assignment
- ordering
- visibility toggles
- bilingual question/answer fields
- page preview selection behavior for future homepage/pricing FAQ previews

## Required FAQ item fields
At minimum:
- `category`
- `faq_group` optional
- `question_id`
- `question_en`
- `answer_id`
- `answer_en`
- `sort_order`
- `is_visible`
- `is_featured_home`
- `is_featured_pricing`
- timestamps

## Required FAQ usage rule
The backend must be able to support:
- homepage FAQ preview
- pricing FAQ block
- full FAQ page

without duplicating FAQ content across multiple page sections.

---

# 12. Reusable content library contract

A Shopify-like marketing site structure requires reusable content across many future pages.

M11F must therefore include bounded reusable content libraries.

## Required initial libraries

### A. Testimonials / merchant stories library
Fields such as:
- `name`
- `role_or_company`
- `quote_id`
- `quote_en`
- `image`
- `brand_logo`
- `link` optional
- `is_active`
- `sort_order` optional

### B. Logos / proof strip library
Fields such as:
- `name`
- `logo_image`
- `alt_text_id`
- `alt_text_en`
- `url` optional
- `is_active`
- `sort_order`

### C. Feature cards library
Fields such as:
- `feature_key`
- `icon_or_image`
- `title_id`
- `title_en`
- `body_id`
- `body_en`
- `cta_label_id` optional
- `cta_label_en` optional
- `cta_url` optional
- `is_active`

### D. Resource links library
Fields such as:
- `title_id`
- `title_en`
- `url`
- `category`
- `is_active`
- `sort_order`

## Rule
Sections may reference reusable content library items instead of storing duplicated copies inline.

This is important for future product/feature pages and broader site structure.

---

# 13. Pricing backend contract

Pricing content must be handled using a **hybrid model**.

This is mandatory for a future Shopify-like pricing page structure.

## Required distinction

### A. Pricing truth
Comes from platform/system truth, such as:
- trial days
- intro pricing amount
- intro pricing duration
- standard monthly price
- prepay discount rules
- plan availability
- coming-soon status

### B. Pricing marketing copy
Comes from CMS content, such as:
- pricing page headings
- explanatory copy
- feature bullets
- comparison text
- CTA labels
- FAQ/support text

## Rule
The CMS must **not** rely on operators manually typing business-truth pricing values into arbitrary rich-text sections everywhere.

If the public frontend later wants a richer Shopify-like pricing layout, it must still be grounded in trusted platform pricing truth.

## Required backend pricing area
M11F should include a bounded backend pricing management screen or pricing content area that can:
- reference pricing truth
- manage pricing marketing copy
- manage pricing page section content
- stay decoupled from billing logic itself

---

# 14. Bilingual content contract

Bilingual support must be first-class in this milestone.

Do **not** postpone locale-aware schema design.

## Required locales
At minimum:
- Indonesian (`id`)
- English (`en`)

## Recommended storage approach
For bounded MVP-safe backend CMS, use **per-field bilingual storage**, such as:

- `title_id`
- `title_en`
- `body_id`
- `body_en`
- `label_id`
- `label_en`

This is recommended over a more abstract translation engine in this milestone.

## Required bilingual coverage
Bilingual support must apply to:

- page SEO fields
- section content fields
- navigation labels
- footer labels
- FAQ content
- CTA labels
- alt text where appropriate
- reusable library content

## Rule
Do not build the CMS in a single-language way that would force schema redesign later.

---

# 15. Draft / published lifecycle contract

M11F must include a real backend draft/publish model.

This is important because a future Shopify-like marketing site structure should not rely on blind live edits.

## Required lifecycle states
At minimum:
- draft
- published
- unpublished or disabled where appropriate

## Required metadata
At minimum:
- `draft_updated_at`
- `draft_updated_by`
- `published_at`
- `published_by`

## Required content behavior
The backend must support draft editing separately from published content.

That can be implemented via:
- draft vs published JSON fields
- draft vs published section payloads
- publish-copy workflow

But the milestone must support the concept cleanly.

## Rule
Do not implement a backend that only supports direct live mutation with no publish boundary, unless explicitly forced by a simpler MVP compromise.  
For M11F, draft/publish readiness is required.

## Important scope note
M11F does **not** need to include the final public visual preview UI.  
But the content lifecycle must still be ready for future preview/publish behavior.

---

# 16. Media handling contract

The CMS backend must support media references for marketing content.

## Required media support
At minimum:
- logo
- hero image
- section illustrations
- OG image
- testimonial/merchant images if used
- logo strip images

## Required metadata
Where relevant, media should support:
- alt text ID
- alt text EN

## Rule
Use the platform’s existing storage/media approach consistently if possible.

Do not invent a separate strange media subsystem just for landing CMS unless necessary.

---

# 17. SEO contract

M11F must include page-level and global SEO backend support.

## Required page-level SEO fields
At minimum:
- meta title ID / EN
- meta description ID / EN
- OG title ID / EN
- OG description ID / EN
- OG image
- noindex toggle if needed
- canonical override only if truly required

## Required global SEO fields
At minimum:
- default title suffix/pattern
- default meta description fallback
- default OG image

## Rule
SEO is a first-class backend concern for marketing pages.  
Do not relegate it to ad hoc text fields scattered in sections.

---

# 18. Frontend-readiness / content delivery contract

Even though public frontend rendering is out of scope, the backend must be designed for a future Next.js frontend.

## Required backend readiness
The CMS backend must be able to assemble clean structured published payloads for future use.

### Required payload families

#### A. Page payload
A future frontend should be able to request:
- page metadata
- SEO
- ordered enabled sections
- locale-specific content
- references/resolved reusable content where relevant

#### B. Global shell payload
A future frontend should be able to request:
- header navigation groups/items
- footer groups/items
- global brand assets
- global CTA/contact/social data
- locale config

#### C. FAQ payload
A future frontend should be able to request:
- visible FAQ items
- category/grouped FAQ views
- featured subsets for homepage/pricing

## Rule
Do not design the CMS in a Blade-coupled way.

The backend must be structured so a future Next.js renderer can consume it cleanly without reverse-engineering admin storage.

---

# 19. Admin screen contract

## A. Route
```text
/platform/cms
```

## Title
**Platform CMS**

## Subtitle
**Manage public marketing pages, navigation, reusable content, FAQ, and global site settings.**

## Sections in exact order
1. CMS overview
2. page summary
3. reusable content summary
4. quick links
5. publish/update summary

---

## B. Route
```text
/platform/cms/pages
```

## Title
**Landing pages**

## Subtitle
**Manage structured content for public marketing pages.**

## Sections in exact order
1. filters
2. pages table
3. empty/help state

### Pages table minimum columns
- Page
- Type
- Slug
- Status
- Languages
- Last updated
- Last published
- Action

---

## C. Route
```text
/platform/cms/pages/{page}
```

## Title
**Edit page {name}**

## Subtitle
**Manage page settings, SEO, sections, and publish state.**

## Sections in exact order
1. page settings
2. SEO settings
3. sections list
4. section editor
5. publish actions
6. audit / last updated context

### Page settings minimum fields
- page name
- page type
- slug
- status
- locale visibility / support
- enabled state

### SEO settings minimum fields
- meta title ID / EN
- meta description ID / EN
- OG title ID / EN
- OG description ID / EN
- OG image
- noindex if supported

### Sections list minimum capabilities
- view ordered sections
- add allowed section
- reorder sections
- enable/disable section
- edit section
- remove section if allowed

### Publish actions minimum capabilities
- save draft
- publish
- show last published context

---

## D. Route
```text
/platform/cms/navigation
```

## Title
**Navigation**

## Subtitle
**Manage header navigation, grouped menu structure, and footer links.**

## Sections in exact order
1. header navigation
2. grouped/mega-menu structure
3. footer groups
4. CTA links
5. locale selector config
6. save actions

---

## E. Route
```text
/platform/cms/settings
```

## Title
**Site settings**

## Subtitle
**Manage shared platform landing site settings and brand defaults.**

## Sections in exact order
1. brand assets
2. contact and social links
3. footer defaults
4. SEO defaults
5. locale settings
6. save actions

---

## F. Route
```text
/platform/cms/faq
```

## Title
**FAQ**

## Subtitle
**Manage structured public FAQ content for the platform marketing site.**

## Sections in exact order
1. filters
2. FAQ list
3. FAQ editor
4. ordering / visibility controls

### FAQ list minimum columns
- Category
- Question summary
- Visible
- Featured Home
- Featured Pricing
- Sort order
- Last updated
- Action

---

## G. Route
```text
/platform/cms/library/testimonials
```

## Title
**Testimonials**

## Subtitle
**Manage reusable testimonial and merchant story content.**

## Sections in exact order
1. filters
2. testimonials table
3. editor
4. ordering / visibility controls

---

## H. Route
```text
/platform/cms/library/logos
```

## Title
**Logos**

## Subtitle
**Manage reusable proof-strip and logo content.**

## Sections in exact order
1. filters
2. logos table
3. editor
4. ordering / visibility controls

---

## I. Route
```text
/platform/cms/library/features
```

## Title
**Features library**

## Subtitle
**Manage reusable feature card content for future landing pages.**

## Sections in exact order
1. filters
2. features table
3. editor
4. ordering / visibility controls

---

## J. Route
```text
/platform/cms/pricing
```

## Title
**Pricing content**

## Subtitle
**Manage pricing page content while keeping pricing truth aligned with platform settings.**

## Sections in exact order
1. pricing truth summary
2. pricing copy/content
3. pricing FAQ / support content
4. save actions
5. help note

---

# 20. Editing behavior contract

The CMS editing experience must feel like:
- structured editing
- schema-driven forms
- safe content management

It must **not** feel like:
- raw JSON editing
- giant blob editing only
- arbitrary raw HTML everywhere
- developer-only page configuration screens

## Required editing behavior
For page and section editing, the operator must be able to:
- edit bilingual fields
- edit structured repeaters
- upload/select media
- reorder sections/items
- toggle visibility
- save draft
- publish content
- see update/publish context

## Rule
Schema-specific section forms are required.

Do not expose a generic giant freeform “section content” field and call that sufficient.

---

# 21. Validation and structural rules contract

The backend CMS must enforce structural rules so future public pages remain consistent.

## Required validation themes
- valid URLs for CTA/link fields
- required bilingual fields where appropriate
- required hero/critical content for required page types
- valid image/media references
- sort order consistency
- allowed section types per page type
- uniqueness rules for unique sections
- repeatability rules for repeatable sections

## Required structural rules
Examples:
- homepage may require exactly one hero
- pricing page may require at least one pricing-related section
- FAQ page should use the FAQ data source
- required sections cannot be removed unless policy explicitly allows it
- invalid section/page combinations must be blocked

These rules must live in backend validation/services, not only in operator convention.

---

# 22. Service-layer contract

M11F must use dedicated services so CMS pages remain thin.

## Recommended services

### A. `PlatformLandingPageService`
Responsibilities:
- page retrieval
- page metadata update
- page section retrieval/update
- page assembly for admin/editor use

### B. `PlatformLandingSectionService`
Responsibilities:
- validate allowed section types
- reorder sections
- update draft/published section content
- enforce uniqueness/repeatability rules

### C. `PlatformLandingNavigationService`
Responsibilities:
- header/footer/grouped nav data management
- CTA link management
- locale nav configuration

### D. `PlatformLandingSettingsService`
Responsibilities:
- global site settings
- brand/contact/social/footer/SEO defaults

### E. `PlatformLandingFaqService`
Responsibilities:
- FAQ CRUD
- FAQ ordering/visibility
- featured/home/pricing FAQ selection support

### F. `PlatformLandingLibraryService`
Responsibilities:
- reusable content library CRUD
- testimonial/logo/feature/resource content support

### G. `PlatformLandingPublishService`
Responsibilities:
- publish action
- draft-to-published copy
- publish validation
- publish metadata

### H. Optional `PlatformLandingPayloadService`
Responsibilities:
- assemble future frontend-ready published payloads
- global shell payload
- page payload
- FAQ payload

## Forbidden patterns
- page classes directly owning content model logic
- giant all-in-one controller/service for every CMS concern
- duplicate page/section rules scattered across forms and controllers
- Blade-specific rendering assumptions embedded in stored CMS content

---

# 23. Data model contract

M11F must use explicit relational models/tables for the CMS backend foundation.

## Recommended models/tables

### A. `platform_site_pages`
Represents public marketing pages.

Suggested fields:
- `id`
- `page_key`
- `page_type`
- `name`
- `slug`
- `status`
- `is_enabled`
- `seo_title_id`
- `seo_title_en`
- `seo_description_id`
- `seo_description_en`
- `og_title_id`
- `og_title_en`
- `og_description_id`
- `og_description_en`
- `og_image`
- `draft_updated_at`
- `draft_updated_by`
- `published_at`
- `published_by`
- timestamps

### B. `platform_site_sections`
Represents ordered page section instances.

Suggested fields:
- `id`
- `page_id`
- `section_type`
- `section_key` nullable
- `sort_order`
- `is_enabled`
- `draft_settings_json`
- `published_settings_json`
- timestamps

### C. `platform_site_settings`
Represents global marketing/site settings.

Suggested fields:
- `id`
- `key`
- `group`
- `value`
- `value_type`
- timestamps

### D. `platform_faq_items`
Represents FAQ entries.

Suggested fields:
- `id`
- `category`
- `faq_group` nullable
- `question_id`
- `question_en`
- `answer_id`
- `answer_en`
- `sort_order`
- `is_visible`
- `is_featured_home`
- `is_featured_pricing`
- timestamps

### E. `platform_navigation_groups`
Represents nav/footer groups.

Suggested fields:
- `id`
- `location`
- `group_key`
- `label_id`
- `label_en`
- `description_id` nullable
- `description_en` nullable
- `sort_order`
- `is_enabled`
- timestamps

### F. `platform_navigation_items`
Represents nav/footer links/items.

Suggested fields:
- `id`
- `group_id`
- `label_id`
- `label_en`
- `url`
- `page_reference` nullable
- `item_type`
- `sort_order`
- `is_enabled`
- timestamps

### G. `platform_testimonials`
Suggested fields:
- `id`
- `name`
- `role_or_company`
- `quote_id`
- `quote_en`
- `image`
- `brand_logo`
- `link` nullable
- `is_active`
- `sort_order`
- timestamps

### H. `platform_logo_items`
Suggested fields:
- `id`
- `name`
- `logo_image`
- `alt_text_id`
- `alt_text_en`
- `url` nullable
- `is_active`
- `sort_order`
- timestamps

### I. `platform_feature_cards`
Suggested fields:
- `id`
- `feature_key`
- `icon_or_image`
- `title_id`
- `title_en`
- `body_id`
- `body_en`
- `cta_label_id` nullable
- `cta_label_en` nullable
- `cta_url` nullable
- `is_active`
- timestamps

### J. Optional `platform_resource_links`
Suggested fields:
- `id`
- `title_id`
- `title_en`
- `url`
- `category`
- `is_active`
- `sort_order`
- timestamps

## Important rule
This milestone should **not** collapse the entire CMS into one giant site JSON blob.

Use relational structure plus structured JSON only where it makes sense for section settings payloads.

---

# 24. Draft/publish implementation detail contract

The backend must support separate draft and published content.

## Acceptable implementations
### A. Draft/published section payloads
`draft_settings_json` and `published_settings_json` on section rows.

### B. Draft/published page fields
Draft/published-aware page metadata/publish state.

### C. Publish-copy workflow
A dedicated publish action copies draft state to published state.

## Required behavior
- editing updates draft data
- publish copies/promotes draft to published
- publish records who and when
- admin can clearly see whether draft exists / page is published
- future frontend can safely rely on published payloads only

## Rule
Do not build the CMS only around “save = live immediately” if you can avoid it.

M11F should establish a real publish boundary.

---

# 25. Access control contract

Use the same platform operator source of truth as M11B–M11E:

```text
users.is_platform_admin
```

## Required access rules
- guest user cannot access `/platform/cms*`
- merchant user cannot access `/platform/cms*`
- platform operator can access `/platform/cms*`
- tenant/storefront hosts cannot serve `/platform/cms*`
- merchant panel remains untouched

## Required enforcement layers
- panel access
- page access
- mutation access
- publish actions
- library/settings/FAQ actions

Do not rely only on hidden navigation.

---

# 26. Audit logging contract

Every meaningful CMS mutation must be platform-audited.

## Required audited events
At minimum:
- page draft updated
- page published
- section reordered
- section added/removed/enabled/disabled
- FAQ item created/updated/visibility changed
- navigation updated
- site settings updated
- pricing content updated
- reusable library item created/updated/visibility changed

## Required audit contents
- actor
- target object/page where relevant
- action/event name
- old/new state where relevant
- timestamp

## Preferred action naming examples
- `cms.page.updated`
- `cms.page.published`
- `cms.section.reordered`
- `cms.settings.updated`
- `cms.navigation.updated`
- `cms.faq.updated`
- `cms.library.updated`

Choose one consistent naming convention.

## No-op behavior
- no noisy audit for no-op save
- no false audit claiming publish when nothing was published

---

# 27. Screen-by-screen backend scope summary

This milestone’s backend must provide operator screens for:

- CMS dashboard
- landing pages list
- page editor
- navigation editor
- site settings editor
- FAQ manager
- testimonials manager
- logos manager
- features library manager
- pricing content manager

This is the right backend shape for future Shopify-like marketing frontend readiness.

It is broader than a tiny 3-page landing editor, but still backend-focused and bounded.

---

# 28. Performance/caching stance

M11F may read CMS content live from the database in admin/backend contexts if bounded and performant enough.

## Acceptable MVP-safe behavior
- live admin reads
- service-layer assembly
- no public delivery caching yet if frontend is not built

## Allowed future TODO
- cached published payloads
- publish-time payload snapshots
- preview tokens/endpoints
- public API resource optimization

## Rule
Do not prematurely overbuild delivery caching before the public frontend is in scope.

---

# 29. Non-goals / hard exclusions

The following are explicitly out of scope for M11F:

- public Next.js rendering
- visual page preview UI
- full drag-and-drop page builder
- arbitrary HTML/CSS/JS injection
- blog/docs CMS
- merchant storefront CMS
- merchant storefront theme work
- app-wide translation engine
- ad campaign builder
- experimentation system
- analytics/risk/settings milestone drift
- public frontend polish
- visual design system implementation

If they appear, M11F has drifted.

---

# 30. Test contract

Create dedicated feature tests, for example:

```text
tests/Feature/PlatformLandingCmsTest.php
```

Additional focused suites are acceptable if split by concern.

## Required access tests

### Test 1
Guest visiting `/platform/cms`
- expected: redirect to `/platform/login`

### Test 2
Merchant user visiting `/platform/cms`
- expected: denied / no page render

### Test 3
Platform operator visiting `/platform/cms`
- expected: 200
- expected: correct title/subtitle visible

### Test 4
Tenant/storefront host requesting `/platform/cms*`
- expected: platform CMS pages not served on tenant host

## Required page/backend rendering tests

### Test 5
Pages index renders expected page rows/types

### Test 6
Page editor renders settings, SEO, sections, publish areas

### Test 7
Navigation editor renders header/footer/grouping controls

### Test 8
Settings editor renders brand/contact/footer/SEO/locale groups

### Test 9
FAQ manager renders FAQ list/editor

### Test 10
Reusable content library pages render correctly

## Required persistence tests

### Test 11
Updating page draft metadata persists draft fields only

### Test 12
Updating section draft content persists correctly

### Test 13
Reordering sections persists correctly

### Test 14
Publishing a page promotes draft content to published content and records metadata

### Test 15
Updating global settings persists correctly

### Test 16
Updating navigation groups/items persists correctly

### Test 17
Updating FAQ items persists correctly

### Test 18
Updating reusable library items persists correctly

### Test 19
Pricing content updates do not mutate platform pricing truth unexpectedly

## Required structural rule tests

### Test 20
Invalid section type for a page type is rejected

### Test 21
Unique required section rules are enforced

### Test 22
Required bilingual fields are validated where applicable

### Test 23
No-op save/publish does not create noisy audit entries

## Required audit tests

### Test 24
Page publish writes correct audit entry

### Test 25
Navigation/settings/FAQ/library updates write correct audit entries

## Required regression tests

### Test 26
Platform core ops remains unaffected

### Test 27
Platform settings remains unaffected

### Test 28
Platform risk remains unaffected

### Test 29
Platform analytics remains unaffected

### Test 30
Merchant panel remains unaffected

---

# 31. Manual QA contract

Before marking M11F pass, manually verify:

## A. Central operator flow
- `/platform/login`
- `/platform/cms`
- `/platform/cms/pages`
- `/platform/cms/pages/{page}`
- `/platform/cms/navigation`
- `/platform/cms/settings`
- `/platform/cms/faq`
- `/platform/cms/library/testimonials`
- `/platform/cms/library/logos`
- `/platform/cms/library/features`
- `/platform/cms/pricing`

## B. Negative access
- guest cannot access
- merchant cannot access
- tenant/storefront host cannot serve page family

## C. Editing truthfulness
- page draft saves correctly
- section order/visibility changes correctly
- FAQ ordering/visibility changes correctly
- reusable libraries save correctly
- navigation/footer changes save correctly
- site settings save correctly

## D. Publish behavior
- draft changes do not overwrite published state until publish
- publish action updates published payload/state correctly
- publish metadata updates correctly

## E. Structural correctness
- invalid section/page combinations are blocked
- required sections behave correctly
- bilingual fields behave correctly
- pricing copy does not overwrite pricing truth

## F. Cache behavior
If route/config/view caching is used, verify the CMS admin pages still work correctly after cache rebuild.

---

# 32. File-level likely impact map

Likely new files:
- platform CMS dashboard/page classes
- page editor/page index classes
- navigation/settings/FAQ/library/pricing page classes
- models for pages/sections/settings/faq/navigation/library items
- services for pages/sections/navigation/settings/faq/library/publish/payload
- migrations for CMS backend tables
- tests for CMS backend behavior

Likely touched existing files:
- platform panel provider for page registration
- platform audit logging integration
- pricing truth integration seam where pricing content references system truth
- media/storage integration only where necessary

## Forbidden cleanup drift
Do not mix unrelated refactors into M11F, such as:
- public frontend rendering work
- merchant theme/storefront work
- analytics/risk/settings redesign
- generic translation engine
- arbitrary page builder work

---

# 33. Pass / fail definition

## M11F passes only if all are true

### Access and boundary
- `/platform/cms*` exists only in the central platform panel
- platform operator can access
- merchant cannot access
- guest redirected correctly
- tenant/storefront host does not serve it

### Backend CMS architecture
- generalized page system exists
- structured section system exists
- global navigation/settings/FAQ/library systems exist
- draft/publish exists
- bilingual content support exists
- future frontend-readiness is preserved

### Truthfulness
- pricing truth remains separated from marketing copy
- FAQ is structured data
- nav/footer are CMS-backed
- stored content is not Blade-coupled
- section/page constraints are enforced

### Regression
- existing platform surfaces remain intact
- merchant panel remains intact
- no public frontend work leaked into the milestone

## M11F fails if any of these occur
- backend is still effectively hardcoded to only 3 pages with no future-ready page model
- navigation/footer remain hardcoded and not CMS-backed
- pricing truth is duplicated loosely in content fields
- draft/publish is missing
- bilingual support is missing from core content structures
- CMS content is stored in a way tightly coupled to Blade rendering assumptions
- milestone drifts into public frontend implementation or generic page-builder tooling

---

# 34. Exact milestone wording for engineering handoff

Use this exact wording:

**M11F is limited to a central-only `/platform/cms*` backend foundation for the platform landing CMS. It must provide a future-ready CMS backend for a Shopify-like marketing site structure, including generalized page records, structured sections, navigation/footer management, global site settings, FAQ management, reusable content libraries, bilingual ID/EN content, SEO support, and draft/publish behavior. It must remain backend/admin only for this milestone and must not expand into public frontend rendering, generic page-builder tooling, or merchant storefront CMS. The backend content model must be designed so a future Next.js public frontend can consume it cleanly without redesigning the CMS.**

---

# 35. Exact milestone wording for final acceptance

Use this exact closeout condition:

**M11F closes only when `/platform/cms*` is central-only, operator-only, tenant-safe, structurally ready for a future Shopify-like marketing site, able to manage pages/sections/navigation/settings/FAQ/reusable content with bilingual draft/publish behavior, truthful about pricing/business truth separation, and proven not to disturb existing platform or merchant behavior.**

---

# 36. Recommended immediate next step after approving this contract

Send this milestone file to engineering/design and require the implementation response to be structured as:

1. screen contract restated by design-ui-designer
2. implementation notes from engineering-senior-developer
3. files changed by engineering-frontend-developer
4. final review from engineering-senior-developer
5. tests run and results
6. TODOs
7. assumptions made

Do not allow them to:
- shrink the scope back into a tiny 3-page-only CMS
- skip navigation/footer CMS readiness
- skip reusable content libraries
- collapse pricing truth into loose marketing copy
- hardcode the backend around Blade-specific assumptions
- drift into the actual public Next.js frontend inside this milestone
