# M4B Navigation / Menus

## Goal
Implement merchant menu management for storefront navigation.

This milestone allows the merchant to manage:
- Main menu
- Footer menu
- menu items
- link targets
- menu item ordering

This is a **merchant admin** milestone and must align with:
- Filament shell
- Filament component styling
- Filament spacing / buttons / typography

---

## In Scope

### Navigation overview
- show Main menu
- show Footer menu
- open each menu for editing

### Menu editing
- add menu item
- edit menu item
- remove menu item
- reorder menu items

### Link types
- Home
- Collection
- Product
- Page
- Custom URL

### UX requirements
- Filament-aligned page layout
- Filament-aligned cards/sections/forms/buttons
- spacing and typography must feel native to Filament
- no custom mini-app styling inside admin

---

## Out of Scope

Do not implement:
- mega menu
- advanced dropdown preview
- theme editor
- storefront rendering
- cart
- checkout
- payments
- shipping
- billing
- notifications
- platform admin features
- advanced nested menu UI beyond what is safely needed now

---

## Locked Rules

- Merchant must manage **Main menu** and **Footer menu**
- Link types must include:
  - Home
  - Collection
  - Product
  - Page
  - Custom URL
- UI can remain simple even if DB supports future nesting
- Merchant admin pages must align with Filament in both:
  1. shell
  2. component styling

---

## Definition of Done

M4B is complete when:

1. Merchant can open Navigation page
2. Main menu and Footer menu are visible
3. Merchant can edit Main menu
4. Merchant can edit Footer menu
5. Merchant can add menu item
6. Merchant can edit menu item
7. Merchant can remove menu item
8. Merchant can reorder items
9. Link types behave correctly
10. Save shows clear feedback
11. UI is Filament-consistent
12. Tests exist for create/update/remove/reorder/item type behavior

---

# Screen Contract — 1) Navigation Overview Page

## Screen name
Navigation

## Route
Suggested:
- `/admin/navigation`

## Purpose
Provide the merchant with a clear entry point to manage storefront menus.

This page is not a generic settings list. It should feel like a structured merchant admin page.

---

## Page type
- Filament custom page
- rendered inside Filament panel
- sidebar visible
- topbar visible
- Filament page heading/subheading pattern

---

## Layout
### Overall structure
1. Page heading
2. Page subheading
3. Menu cards/list
4. Actions within each menu row/card

### Page width
- standard Filament content width
- not oversized custom full-bleed layout
- spacing should follow Filament rhythm

---

## Header
### Title
`Navigation`

### Subtitle
`Manage the links shown in your storefront menus.`

Do not use oversized hero typography.
Use standard Filament heading/subheading hierarchy.

---

## Menu cards / rows
Show at minimum these two entries:

### 1. Main menu
Description:
`Used in your storefront header navigation.`

### 2. Footer menu
Description:
`Used in your storefront footer links.`

Each card/row must show:
- menu name
- short description
- item count
- edit action

---

## Actions
### Edit action
Use Filament-style action/button/link.

Label:
`Edit`

Do not use custom bright CTA styling.

---

## Empty state
If menus are not initialized or missing:

### Title
`No menus yet`

### Message
`Create or initialize your storefront menus.`

### CTA
`Create menu`

If Main/Footer menus always exist in your implementation, this empty state may not appear.

---

## Spacing / CSS / Typography rules
- cards/rows must use Filament-style card spacing
- action alignment must be clean and consistent
- menu descriptions should use muted admin text hierarchy
- avoid custom dashboard-card shadows/radius that clash with Filament
- no landing-page-style spacing

---

## Responsive behavior
- cards stack vertically on smaller screens
- edit actions remain easy to access
- item counts and descriptions remain readable
- no cramped horizontal overflow

---

# Screen Contract — 2) Edit Menu Page

## Screen name
Edit Menu

## Route
Suggested:
- `/admin/navigation/{menu}`

## Purpose
Allow merchant to manage one menu and its items.

This page is the core UI for menu editing.

---

## Page type
- Filament-aligned merchant admin page
- preferably Filament custom page or Filament form-like page
- must feel native to the admin panel

---

## Layout
### Overall structure
1. Page heading
2. Page subheading
3. Menu info section
4. Menu items section
5. Save action area

### Page spacing
- section spacing should follow Filament rhythm
- no overly large or inconsistent gaps
- actions should align with Filament patterns

---

## Header
### Dynamic title
- `Edit Main menu`
or
- `Edit Footer menu`

### Subtitle
`Manage the links shown in this menu.`

---

## Section 1 — Menu Info

### Field 1
**Menu name**

If menus are fixed, this can be:
- read-only
or
- editable but simple

If editable, keep helper text minimal.

Optional helper:
`Used internally to identify this menu.`

This section should be visually small and secondary compared to menu items.

---

## Section 2 — Menu Items

This is the main section of the page.

### Required capabilities
- add item
- edit item
- remove item
- reorder item

### Section heading
`Menu items`

Optional short helper:
`Add and arrange the links shown in this menu.`

---

## Add menu item action
Primary section action:
`Add menu item`

Use Filament action/button styling.

Placement:
- top-right of section header
or
- clearly visible under section heading

Do not hide it in an unclear place.

---

## Existing menu item list
Each item row/card should show:

1. Label
2. Link type
3. Target summary
4. Reorder controls
5. Edit action
6. Remove action

### Example target summary
- Home
- Collection: Summer Sale
- Product: Lip Serum
- Page: Shipping Policy
- URL: /contact

---

## Item row layout
Rows should feel like Filament:
- clean vertical rhythm
- proper padding
- muted secondary text for type/target
- action controls aligned consistently

No custom builder-style rows that clash with Filament.

---

## Reorder controls
Preferred safe implementation:
- `Move up`
- `Move down`

These can be icons or small actions.

Drag/drop is allowed only if stable and visually aligned.

Recommendation:
- prefer move up/down for MVP stability

---

## Remove action
Use Filament danger action style.

Label:
`Remove`

Optional confirmation:
`Remove this menu item?`

---

## Save action
Main page action:
`Save changes`

Use Filament primary action styling.

Placement:
- top-right page action
or
- bottom action row
Either is acceptable if clear and consistent.

---

## Success feedback
After save:
- remain on page
- show Filament notification

Message:
`Menu updated`

This must feel obvious.
The user should not wonder whether save worked.

---

## Validation behavior
- label required
- link type required
- target required when relevant
- custom URL required for custom URL type
- validation errors appear directly near the relevant fields
- avoid generic top-only error handling if field-level errors are practical

---

## Spacing / CSS / Typography rules
- section cards must align with Filament spacing
- action buttons must align with Filament spacing
- rows must fit cleanly inside page width
- helper text must use admin-muted text styling
- headings should use Filament hierarchy
- no custom bold/oversized typography

---

## Responsive behavior
- menu item rows may stack into vertical cards on small screens
- add/save actions must remain visible
- edit/remove/reorder controls must remain usable
- no awkward overflow

---

# Screen Contract — 3) Menu Item Editor

## Screen name
Menu Item Editor

## Purpose
Create or edit one menu item.

This can be implemented as:
- modal
- drawer
- inline expandable editor

Choose the approach that is:
- Filament-consistent
- clear
- stable
- easy to maintain

---

## Required fields

### Field 1 — Label
Label:
`Label`

Required

Helper text:
`Text shown in the storefront menu.`

---

### Field 2 — Link type
Label:
`Link type`

Required

Options:
- Home
- Collection
- Product
- Page
- Custom URL

Use Filament select/radio pattern as appropriate.

---

### Field 3 — Conditional target field

#### If Home
- no extra target field

#### If Collection
- show collection selector

#### If Product
- show product selector

#### If Page
- show page selector

#### If Custom URL
- show text input:
  - label: `URL`
  - helper text: `Use a full URL or valid relative path.`

---

## Field order
Must be exactly:
1. Label
2. Link type
3. Conditional target field

---

## CTA
Primary action:
`Save item`

Use Filament action/button style.

Optional cancel action:
`Cancel`

---

## Success behavior
After saving:
- item appears or updates in menu item list
- UI feedback is clear
- modal/drawer closes if that pattern is used
- page should not feel stuck or unclear

---

## Validation
- label required
- link type required
- relevant target required
- field-level validation shown near the relevant control

---

## Filament consistency rules
- use Filament modal/drawer/forms if practical
- use Filament input/select/action styles
- spacing inside editor must feel like Filament
- no custom mini-app modal styling

---

# Filament Consistency Rules for M4B

These are mandatory.

## Shell alignment
- page must be inside Filament shell
- sidebar visible
- topbar visible
- standard Filament page layout

## Component alignment
- use Filament buttons/actions
- use Filament cards/sections
- use Filament forms/inputs/selects
- use Filament notifications
- use Filament-like muted text hierarchy
- use Filament spacing rhythm

## Not acceptable
- custom bright CTA buttons
- custom cards with different visual language
- misaligned table/list width
- awkward spacing between sections
- menu editor that feels like a separate app inside Filament

---

# Agent Workflow Requirement

Use the 3-agent workflow exactly:

1. `design-ui-designer`
   - restates exact screen contracts
   - explicitly defines Filament alignment, spacing, typography, and button expectations

2. `engineering-senior-developer`
   - reviews against:
     - LOCKED_UX_SPEC_v1
     - ERD v2
     - MVP_Build_Plan_v2
     - filament-consistency standard
   - rejects drift or weak UI interpretation

3. `engineering-frontend-developer`
   - implements approved M4B UI/behavior
   - prefers Filament-native patterns

4. `engineering-senior-developer`
   - final review:
     - milestone boundary compliance
     - Filament consistency
     - spacing/buttons/forms/typography alignment
     - tests still passing

---

# Implementation Rules

- Do not implement M4C theme editor here
- Do not implement storefront menu rendering polish here
- Do not implement payments/shipping/billing here
- Do not invent extra menu systems unless necessary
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
