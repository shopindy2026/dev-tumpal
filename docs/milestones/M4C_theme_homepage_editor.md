# M4C Theme Homepage Editor

## Goal
Implement a merchant admin homepage theme editor.

This milestone allows merchants to:
- choose a homepage preset
- manage homepage sections
- edit section settings
- manage global theme settings
- save draft
- publish homepage changes

This is a merchant admin milestone and must align with:
- Filament shell
- Filament components
- Filament spacing
- Filament typography
- Filament actions/notifications

This milestone is about the **homepage editor inside admin**, not the full storefront rendering milestone.

---

## In Scope

### Theme overview/editor page
- Theme page inside merchant admin
- draft vs published state visibility
- save draft action
- publish action

### Preset selector
Support presets:
- Fashion
- Skincare
- Minimal
- Single Product

### Homepage sections editor
Support:
- list sections
- add section
- remove section
- reorder section
- edit section settings

### Allowed homepage sections
- Announcement bar
- Hero
- Collections grid
- Featured products
- Benefits / icons
- Promo banner
- Testimonials
- Story block
- FAQ
- Gallery / UGC
- Footer CTA

### Section settings editor
- edit one section at a time
- context-specific fields by section type
- save/cancel flow

### Global settings
- Logo
- Brand colors
- Main menu
- Footer menu
- Social links
- WhatsApp number

### Draft / Publish behavior
- save draft separately
- publish draft to live version
- clear success feedback
- clear distinction between draft and published state

---

## Out of Scope

Do not implement:
- full storefront rendering polish
- category/list page editor
- product page editor
- checkout theme editor
- advanced page builder
- theme marketplace
- cart
- checkout
- payments
- shipping
- billing
- notifications
- platform admin features
- M5 or later milestone work

---

## Locked Rules

- homepage editor is section-based
- presets are preconfigured homepage layouts/settings
- theme settings are stored as JSON
- draft and published theme states are separate
- global settings include:
  - logo
  - colors
  - menus
  - socials
  - WhatsApp number
- merchant admin UI must align with Filament in both:
  1. shell
  2. component styling

---

## Definition of Done

M4C is complete when:

1. merchant can open Theme page
2. merchant can see draft/published state clearly
3. merchant can apply a preset
4. merchant can see homepage sections in order
5. merchant can add a section
6. merchant can remove a section
7. merchant can reorder a section
8. merchant can edit section settings
9. merchant can edit global theme settings
10. merchant can save draft
11. merchant can publish
12. tests exist for:
   - preset apply
   - section add/remove/reorder
   - section settings persistence
   - global settings persistence
   - draft save
   - publish behavior
13. UI is Filament-consistent
14. save/publish feedback is obvious and not ambiguous

---

# Full Screen Contract — 1) Theme Overview / Homepage Editor

## Screen name
Theme

## Route
Suggested:
- `/admin/theme`

## Purpose
Provide a single merchant-admin page for editing homepage theme draft and publishing changes.

This page should feel like a **real Filament admin editor page**, not a custom mini-app inside admin.

---

## Page type
Must be:
- inside Filament shell
- sidebar visible
- topbar visible
- Filament-aligned page
- preferably a Filament custom page

---

## Layout

### Overall structure
Desktop-first editor layout with 3 clear areas:

1. Header / status area
2. Main sections editor
3. Sidebar settings area

### Recommended layout
- Main content on the left
- Sidebar on the right

On smaller screens:
- stack vertically
- keep actions visible and usable

---

## Header

### Title
`Theme`

### Subtitle
`Customize your homepage layout and publish changes when ready.`

Use standard Filament heading/subheading hierarchy.

Do not use hero/marketing typography.

---

## Theme state/status row
Show:
- Draft state indicator
- Published state indicator
- optional last updated info if available

### Required labels
- `Draft`
- `Published`

### UX requirement
The page must make it obvious that:
- merchant is editing the **draft**
- published version is what customers currently see
- publish is a separate action

Use Filament-style badges/status indicators.

---

## Top actions
At top-right or a clearly visible action row:

### Actions
1. `Save draft`
2. `Publish`

Use Filament action/button styling.

### Required feedback
Both actions must show:
- loading state
- visible success notification

Messages:
- `Draft saved`
- `Theme published`

It must never feel like nothing happened.

---

# Full Screen Contract — 2) Preset Selector Section

## Section name
Preset

## Purpose
Allow merchant to start from a homepage preset.

---

## Placement
Near the top of the Theme page, before the sections editor.

---

## UI structure
Use a Filament-style section/card.

### Heading
`Preset`

### Helper text
`Choose a starting layout for your homepage.`

---

## Preset options
Show at minimum:
- Fashion
- Skincare
- Minimal
- Single Product

### Presentation
Can be:
- select + apply action
or
- Filament-style radio cards

### Recommendation
Choose the simplest Filament-consistent pattern.

---

## Apply behavior
When merchant applies a preset:
- current draft section layout/settings are replaced
- ask for confirmation if draft already has content

### Confirmation text
`Apply this preset to your draft homepage? Existing draft section layout will be replaced.`

### Success feedback
`Preset applied`

Use Filament confirmation/notification style.

---

# Full Screen Contract — 3) Homepage Sections Editor

## Section name
Homepage sections

## Purpose
Manage draft homepage sections and their order.

---

## Placement
Main content area of Theme page.

---

## Heading
`Homepage sections`

### Helper text
`Add, remove, reorder, and edit the sections shown on your homepage.`

---

## Section list
Show all current draft sections in order.

Each section row/card must show:
1. Section type name
2. short summary or enabled status
3. reorder controls
4. edit action
5. remove action

### Example section names
- Announcement bar
- Hero
- Collections grid
- Featured products
- Benefits
- Promo banner
- Testimonials
- Story block
- FAQ
- Gallery
- Footer CTA

---

## Add section action
Button:
`Add section`

Use Filament action/button styling.

### Add section behavior
Open modal/drawer to select a section type.

Allowed section types:
- Announcement bar
- Hero
- Collections grid
- Featured products
- Benefits / icons
- Promo banner
- Testimonials
- Story block
- FAQ
- Gallery / UGC
- Footer CTA

Do not expose arbitrary/custom section types.

---

## Reorder behavior
Preferred safe MVP pattern:
- `Move up`
- `Move down`

Drag/drop is acceptable only if very stable and Filament-consistent.

### Recommendation
Prefer move up/down.

---

## Remove behavior
Use Filament danger action.

### Confirmation
`Remove this section from your draft homepage?`

---

## Empty state
If no sections exist:

### Title
`No sections in your draft homepage`

### Message
`Add a section or apply a preset to start building your homepage.`

### CTA
`Add section`

Use Filament-style empty state layout.

---

# Full Screen Contract — 4) Section Settings Editor

## Screen name
Section Settings Editor

## Purpose
Edit one homepage section’s settings.

---

## Interaction pattern
Use a **drawer**.

### Why drawer
Section settings can be longer than a small modal and should preserve page context.

---

## Drawer behavior
When clicking `Edit` on a section:
- open drawer
- show section name
- show fields relevant to that section only
- allow save/cancel

---

## Section settings by type

### Announcement bar
Fields:
- Text
- Link label (optional)
- Link URL (optional)
- Enabled toggle

### Hero
Fields:
- Heading
- Subheading
- Primary CTA label
- Primary CTA URL
- Secondary CTA label (optional)
- Secondary CTA URL (optional)
- Image URL or placeholder media field
- Enabled toggle

### Collections grid
Fields:
- Heading
- Selected collections
- Max items or layout count if needed
- Enabled toggle

### Featured products
Fields:
- Heading
- Selected products or source collection
- Max items if needed
- Enabled toggle

### Benefits / icons
Fields:
- Heading (optional)
- Repeater/list of icon + short text items
- Enabled toggle

### Promo banner
Fields:
- Title
- Text
- CTA label
- CTA URL
- Image URL or placeholder media field
- Enabled toggle

### Testimonials
Fields:
- Heading
- Repeater/list of testimonial items
- Enabled toggle

### Story block
Fields:
- Heading
- Text
- Image URL or placeholder media field
- Enabled toggle

### FAQ
Fields:
- Heading
- Repeater/list of question/answer items
- Enabled toggle

### Gallery / UGC
Fields:
- Heading
- image/item list
- Enabled toggle

### Footer CTA
Fields:
- Heading
- Text
- CTA label
- CTA URL
- Enabled toggle

---

## Save behavior
Primary button:
`Save section`

Secondary:
`Cancel`

### Success feedback
- drawer closes or remains clearly updated
- visible notification:
  `Section updated`

---

## Validation behavior
- field-level validation
- invalid URL errors near relevant fields
- required fields validated cleanly

---

## Filament consistency
- use Filament form controls where practical
- use Filament drawer/modal styling
- no custom builder-app styling

---

# Full Screen Contract — 5) Global Theme Settings

## Section name
Global settings

## Purpose
Manage theme-wide branding/contact settings.

---

## Placement
Sidebar of Theme page.

### Heading
`Global settings`

### Helper text
`Update the shared branding and contact settings used across your storefront.`

---

## Fields

### Logo
- placeholder media input or URL field if real upload is not ready
- helper: `Used in your storefront branding.`

### Brand colors
At minimum:
- Primary color
- Secondary/accent color (optional)

Keep simple.

### Menus
Selectors for:
- Main menu
- Footer menu

These should use menus created in M4B.

### Social links
At minimum:
- Instagram
- Facebook (optional)
- TikTok (optional)
- YouTube (optional)

Keep minimal if schema is simpler.

### WhatsApp number
Label:
`WhatsApp number`

Helper:
`Used for storefront contact and click-to-chat.`

---

## Save behavior
Global settings save as part of theme draft save.

Do not create a confusing separate save flow.

### Recommended rule
`Save draft` saves all theme changes including global settings.

---

# Full Screen Contract — 6) Draft / Publish UX

## Rule
Merchant edits **draft theme only**.

Published theme is separate.

---

## Required UI clarity
Merchant must clearly understand:
- draft is editable
- publish is separate
- published is what customers currently see live

---

## Save draft
### Behavior
- save current draft theme JSON/settings
- stay on page
- show loading state
- Filament success notification:
  `Draft saved`

---

## Publish
### Behavior
- publish current draft to live theme
- ask for confirmation before applying live
- show loading state
- Filament success notification:
  `Theme published`

### Confirmation text
`Publish your current draft homepage changes?`

---

## Not acceptable
- silent save/publish
- ambiguous action results
- page that feels like nothing happened after click

---

# Filament / CSS / Spacing / Typography Rules

These are mandatory.

## Shell alignment
- inside Filament panel
- sidebar visible
- topbar visible

## Component alignment
Use Filament-style:
- headings/subheadings
- cards/sections
- forms/inputs/selects/repeaters/toggles
- buttons/actions
- badges/status chips
- notifications
- drawer/modal patterns

## Spacing
- section spacing consistent
- no giant landing-page gaps
- no cramped builder rows
- actions aligned cleanly
- sidebar and main content balanced

## Typography
- Filament page hierarchy
- muted helper text where needed
- no marketing hero typography
- section headings should feel like admin editor headings

## CSS / visual tone
- match Filament neutral palette
- no custom bright CTA styles
- no mismatched card radius/shadows
- no “separate theme builder app” look inside admin

---

# Agent Workflow Requirement

Use the 3-agent workflow exactly:

1. `design-ui-designer`
   - restates exact screen contracts
   - explicitly defines Filament alignment, spacing, typography, button states, and drawer behavior

2. `engineering-senior-developer`
   - reviews against:
     - LOCKED_UX_SPEC_v1
     - ERD v2
     - MVP_Build_Plan_v2
     - filament-consistency standard
   - rejects scope drift or weak UI interpretation

3. `engineering-frontend-developer`
   - implements approved M4C UI and behavior
   - prefers Filament-native patterns

4. `engineering-senior-developer`
   - final review:
     - milestone boundary compliance
     - Filament consistency
     - draft/publish clarity
     - tests still passing

---

# Implementation Rules

- Do not implement M5 or later milestone work
- Do not expand into full storefront rendering polish
- Do not invent extra builder systems unless necessary
- Keep implementation minimal and safe
- Keep existing milestones working

---

# Expected Codex Output

At the end of implementation, Codex should return:

1. screen contract restated by `design-ui-designer`
2. review notes from `engineering-senior-developer`
3. files changed by `engineering-frontend-developer`
4. final review from `engineering-senior-developer`
5. tests run and results
6. TODOs
7. assumptions made
