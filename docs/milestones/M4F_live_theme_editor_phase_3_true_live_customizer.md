# M4F Live Theme Editor Phase 3 - True Live Customizer

## Goal

Upgrade the secure iframe preview from Phase 2 into a true live customizer experience where merchant edits can update the real storefront preview without requiring a full save/reload cycle.

This phase is a premium post-MVP refinement. It should happen only after Phase 2 iframe preview is stable and secure.

Phase 2 already contains a minimal same-origin live preview bridge for homepage/global-setting edits. Phase 3 expands that into a richer customizer experience instead of replacing the Phase 2 bridge.

## Why This Exists

Phase 2 makes the preview accurate by rendering the real storefront in an iframe, but it still relies on saving or reloading to refresh draft state.

Phase 3 makes the editor feel closer to Shopify or WordPress Customizer by letting the admin editor send safe preview-only changes into the iframe in real time.

## In Scope

### Realtime Preview Bridge

- Add a `postMessage` bridge from `/admin/themes/customize` to the iframe preview.
- The iframe must only accept messages from the expected central admin origin.
- Messages are preview-only and must not persist data.
- Backend validation remains the source of truth when saving or publishing.

### Instant Editing Feedback

- Update the iframe preview without a full reload for:
  - section text/copy
  - section enabled/disabled state
  - section order
  - CTA labels and URLs
  - image URLs
  - global colors
  - font preset
  - button style
  - page width

### Preview Page Switching

- Allow the editor to preview additional storefront pages when explicitly implemented:
  - homepage
  - collection page
  - product page
  - custom page
- Homepage remains the default and must continue to work if other page previews are not available.

### Section Editing UX

- Optional section highlighting inside the iframe.
- Optional click-to-edit behavior where selecting a preview section opens the matching section editor.
- Keep Save draft and Publish changes explicit.

## Out of Scope

Do not implement:

- autosave as the default behavior
- collaborative multi-user editing
- public preview links without authentication and expiry
- checkout theme editing
- arbitrary custom code injection
- theme marketplace
- cross-store preview data access

## Security Rules

- The iframe must validate message origin before applying any preview update.
- The parent editor must target the expected iframe origin.
- Preview messages are not trusted persistence.
- Unsafe URLs must still be rejected by backend validation on save/publish.
- Public storefront routes must continue to ignore draft and preview-only state.
- Do not allow message payloads to inject raw HTML or executable script.

## UX Rules

- The merchant should understand that instant changes are still draft preview changes.
- Save draft remains the checkpoint that persists work.
- Publish remains the only action that affects the live customer storefront.
- If realtime preview fails, the editor should gracefully fall back to Phase 2 reload behavior.

## Definition of Done

M4F is complete when:

1. `/admin/themes/customize` can update the real iframe preview without saving for supported settings.
2. The iframe accepts preview messages only from the expected admin origin.
3. Preview-only updates never mutate database state.
4. Save draft still persists through backend validation.
5. Publish still controls customer-visible storefront state.
6. Public storefront routes never read preview-only state.
7. Tests cover origin validation, preview-only non-persistence, and save/publish separation.
8. UI copy is Bahasa Indonesia while internals remain English.
