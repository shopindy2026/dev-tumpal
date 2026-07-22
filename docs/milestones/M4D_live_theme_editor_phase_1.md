# M4D Live Theme Editor Phase 1

## Goal

Upgrade `/admin/themes/customize` from a form-first homepage editor into a live theme editor experience similar in direction to Shopify or WordPress customizer, but without a real storefront iframe yet.

This phase focuses on the merchant editing experience:

- settings on the left
- live preview canvas on the right
- immediate preview updates from unsaved draft state
- existing save draft and publish behavior preserved

## Why This Exists

M4C completed the functional homepage editor: merchants can edit sections, save drafts, and publish.

The current UX still feels too much like admin forms and not enough like a premium theme editor. This phase makes theme editing feel visual and live while keeping implementation safe and manageable.

## In Scope

### Editor layout

- Keep canonical route `/admin/themes/customize`.
- Render inside the Filament admin shell.
- Use a two-pane desktop layout:
  - left editing rail
  - right live preview canvas
- Stack cleanly on smaller screens.
- Keep the page visually aligned with Filament and the existing merchant admin style.

### Live preview canvas

- Render a lightweight preview inside the admin page using current Alpine state.
- Preview must update immediately when the merchant edits:
  - section order
  - section enabled/disabled state
  - section text/copy
  - CTA labels and links
  - image URLs
  - global colors
  - logo URL where practical
- Add desktop/mobile preview width controls.
- Preview should clearly say it is a draft preview, not the live storefront.

### Editing rail

- Keep existing homepage section types:
  - announcement bar
  - hero
  - collections grid
  - featured products
  - benefits/icons
  - promo banner
  - testimonials
  - story block
  - FAQ
  - gallery/UGC
  - footer CTA
- Keep add, remove, reorder, and edit behavior.
- Keep global settings.
- Preserve existing draft/publish actions.

### Language

- Merchant-facing UI must use Bahasa Indonesia.
- Code, class names, route names, database fields, and internal identifiers remain English.

## Out of Scope

Do not implement:

- iframe-based real storefront preview
- signed preview tokens
- cross-domain preview sessions
- customer-facing storefront redesign
- new theme engine
- advanced drag-and-drop canvas editing
- collection page editor
- product page editor
- checkout theme editor
- theme marketplace
- autosave

## UX Rules

- The merchant must understand they are editing a draft.
- Preview must feel immediate, but Save draft and Publish remain explicit actions.
- The preview can be a faithful lightweight approximation, not the actual storefront runtime.
- Do not make the admin page feel like a separate app outside Filament.
- Keep the live canvas premium and focused, not crowded with debug/admin details.

## Security Rules

- Backend validation remains the source of truth.
- Frontend preview is not trusted persistence.
- User-authored URLs must follow the safe URL policy:
  - allow safe anchors
  - allow same-origin paths not starting with `//`
  - allow absolute `http` and `https`
  - reject `javascript:`, `data:`, protocol-relative URLs, and unsupported schemes
- Keep all collection/product/menu references scoped to current `store_id`.
- Do not expose unpublished storefront preview through a public URL in this phase.

## Definition of Done

M4D is complete when:

1. `/admin/themes/customize` uses a two-pane live editor layout.
2. Merchant can edit section content and see the preview update without saving.
3. Merchant can toggle desktop/mobile preview widths.
4. Existing Save draft behavior still persists draft JSON.
5. Existing Publish behavior still copies draft to published settings and publishes storefront when requirements pass.
6. Existing unsafe URL and cross-store validation tests still pass.
7. New tests cover the presence of live editor UI, draft preview labels, and desktop/mobile preview controls.
8. UI copy is Bahasa Indonesia while internals remain English.
9. The page remains Filament shell aligned.

