# M4E Live Theme Editor Phase 2 - Secure Iframe Preview

## Goal

Upgrade the live theme editor preview from a lightweight admin-rendered preview to a real storefront preview loaded in an iframe, similar to Shopify and WordPress customizer.

This phase should happen only after M4D Phase 1 is stable.

This phase started as **Phase 2A**: real iframe preview with explicit save/reload behavior.

The editor now includes a small safe live-preview bridge for current homepage and global-setting edits. Larger customizer features such as page switching, click-to-edit, and richer section hydration remain in Phase 3.

## Why This Exists

Phase 1 gives merchants a fast visual editing experience, but the preview is still an approximation rendered inside the admin page.

Phase 2 makes the preview more accurate by rendering the actual storefront theme runtime with draft data, while keeping unpublished draft content private.

## In Scope

### Secure preview route

- Add a secure draft preview route or signed preview URL.
- Preview must be accessible only to the authenticated merchant/admin who owns the store.
- Preview links must expire.
- Preview must not be guessable.
- Preview must not expose draft theme data publicly.

### Iframe preview

- Embed the secure preview URL inside `/admin/themes/customize`.
- The iframe should render the real storefront homepage using draft theme settings.
- Support homepage preview first.
- Support desktop/mobile preview widths from the editor.
- Clearly label preview state as draft.
- Send preview-only homepage/global-setting changes into the secure iframe without persisting them.

### Draft rendering

- Storefront preview rendering must use draft theme JSON only for authorized preview requests.
- Public storefront routes must continue using published theme JSON.
- Published storefront behavior must not change.

### Refresh behavior

- Minimum acceptable behavior:
  - iframe reloads after Save draft or Preview draft.
- Later enhancement if needed:
  - postMessage updates from editor to iframe for smoother live updates.

## Out of Scope

Do not implement:

- public draft preview links without expiry
- unauthenticated preview access
- real-time collaborative editing
- theme marketplace
- page builders beyond homepage theme preview
- product/category/checkout theme editors
- broad storefront redesign

## Security Rules

- Draft preview authorization must be checked server-side.
- Do not rely on iframe visibility or hidden fields for security.
- Preview route must verify:
  - authenticated admin user
  - current store ownership/access
  - preview signature/token validity
  - token expiry
- Public storefront routes must never read draft settings accidentally.
- Add tests proving another merchant cannot open a store's draft preview.
- Add tests proving expired/invalid preview links are rejected.

## UX Rules

- Merchant should feel they are previewing the real storefront.
- The iframe must not make the editor feel slow or fragile.
- If preview cannot load, show a clear Filament-style error state.
- Keep Save draft and Publish changes explicit.

## Definition of Done

M4E is complete when:

1. `/admin/themes/customize` can load a real storefront draft preview iframe.
2. Draft preview uses draft settings only for authorized preview requests.
3. Public storefront still uses published settings only.
4. Preview URL is signed or tokenized and expires.
5. Cross-store preview access is rejected.
6. Invalid and expired preview links are rejected.
7. Desktop/mobile preview widths work with the iframe.
8. Tests cover authorized preview, unauthorized preview, expired preview, and public storefront separation.
9. UI copy is Bahasa Indonesia while internals remain English.
