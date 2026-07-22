# Merchant SaaS Security Skill

Use this when building or reviewing merchant admin, storefront, products, variants, media uploads, cart, checkout, finance, theme, export, integration, or customer-data features.

## Core Rule

Assume every merchant-controlled value can be tampered with. Validate on the backend first, scope every read/write to the current store, and never let sensitive fields leak through serialization, exports, logs, notifications, or saved theme settings.

## Required Checks

- Confirm every merchant-scoped query includes the current `store_id` or uses a trusted store relationship.
- Never trust hidden form fields, selected IDs, route IDs, or frontend-only validation. Re-query important records by current `store_id`.
- Add tests for forged requests, cross-store IDs, unsafe URLs, missing permissions, and edge-case validation.
- Use `{{ }}` in Blade. Only use raw HTML / `HtmlString` when every dynamic value inside it is escaped with `e()`.
- Keep code and database identifiers in English. UI copy can be localized separately.

## Livewire And Filament State

Livewire public properties can be changed by a forged request unless they are protected.

- Add `#[Locked]` to merchant-scoped IDs such as `storeId`, `productId`, `orderId`, `customerId`, and any loaded `Store` property that decides ownership.
- Treat `#[Locked]` as tamper protection, not authorization. Still re-query records by the current store inside save, update, delete, upload, assignment, reorder, and bulk actions.
- Do not use plain `Model::find($id)` or `findOrFail($id)` for merchant-owned records in admin flows. Scope through `where('store_id', $storeId)` or a trusted parent relationship.
- Add a tamper test when adding a Livewire/Filament property that controls merchant data. For Livewire locked state, assert forged updates fail with `CannotUpdateLockedPropertyException` where practical.

## Products, Variants, And Cart Actions

Products are a high-risk surface because they combine merchant ownership, public storefront reads, media, stock, pricing, and cart mutations.

- Scope product reads and writes to the current store before exposing, updating, deleting, publishing, assigning media, or changing inventory.
- If a child model such as a variant does not carry `store_id`, scope through its parent product before mutating it.
- On product save, verify the product still belongs to the current store even if mount or route checks already ran.
- On add-to-cart or checkout, never trust product IDs, variant IDs, selected options, prices, or stock from the client. Re-query the active product and variant for the storefront's resolved store, then calculate price and availability server-side.
- Limit repeaters and generated arrays such as variant options, specs, gallery images, and combinations. Reject oversized payloads before expensive processing.

## Product And Variant Media

Merchant-controlled media paths can be used to steal or display another merchant's uploads if they are accepted as strings.

- New uploaded product and variant images must be validated for extension, MIME type, size, disk, and visibility.
- Store merchant-owned product media under a store-scoped path such as `s/{store_id}/...`.
- When accepting an existing managed media path, confirm the path belongs to the current store. Reject paths such as `s/{other_store_id}/...`.
- Do not allow a merchant to assign another store's product image or variant image by submitting a storage path.
- If legacy external image URLs are intentionally supported, keep that compatibility explicit and test it separately from managed storage paths.
- Prefer a central media helper, such as `MediaStorageService`, for path ownership checks instead of duplicating string rules in controllers and Livewire pages.

## User-Authored URLs

Treat theme customizer links, CTA URLs, menu links, social links, image URLs, and saved storefront settings as executable input if they are later rendered into `href` or `src`.

Do not rely on `FILTER_VALIDATE_URL` alone. A syntactically valid URL is not automatically safe.

Allowed shapes:

```text
/collections
/products/example
#section-id
https://example.com/page
http://example.com/page
```

Rejected shapes:

```text
javascript://alert(1)
javascript:alert(1)
data:text/html,...
//evil.example
ftp://example.com/file
```

Backend validation must allow only safe anchors, same-origin paths that do not start with `//`, and absolute `http` / `https` URLs. Frontend validation is only a UX helper.

For React storefront themes:

- Use `safeStorefrontHref()` for every dynamic `href` from theme settings, menus, products, collections, pages, or backend payloads.
- Use `safeStorefrontImageUrl()` for every dynamic image `src` from theme settings, uploaded media, products, collections, pages, or backend payloads.
- Hardcoded internal links and bundled static theme assets can be rendered directly.
- Every new/imported theme must pass a source scan proving merchant-controlled URLs are not rendered directly into `href` or `src`.
- If React uses `dangerouslySetInnerHTML`, sanitize the HTML on the backend before it reaches the Inertia payload.

## Finance And Payouts

- Encrypt sensitive bank fields with Laravel encrypted casts.
- Add sensitive attributes to `$hidden` so `toArray()`, JSON responses, debug dumps, and notifications do not expose full account numbers.
- Store/display only masked account numbers where possible, such as last four digits.
- For payout requests, always re-check ownership, active bank account status, payout min/max, available balance, and provider readiness on the backend.
- Use row locking or an equivalent atomic check before moving wallet balances.
- Never send raw bank data to logs, export files, notifications, or audit text.

## Exports And Customer Data

- Scope exports to the current merchant store, including when filters are applied.
- Prevent CSV formula injection by escaping cells that start with `=`, `+`, `-`, `@`, tab, or carriage return.
- Export only fields merchants genuinely need.
- Prefer queued exports with expiring download links for large or sensitive datasets.

## File And Asset Inputs

- Validate extension, MIME type, size, and storage disk.
- Public visibility must be intentional. Private is safer by default.
- Never trust client filenames; generate server-side names.
- Validate existing managed file paths as carefully as new uploads. A stored path is still user input when it arrives from a form or request.
- For external image URLs, use the same safe URL policy as theme links unless a stricter allowlist is needed.

## Before Finishing

- Run targeted tests for the changed security surface.
- Run dependency/security checks when relevant.
- Scan changed Blade files for raw output.
- Scan changed models for sensitive fields missing encryption or `$hidden`.
- Scan changed controllers/actions for cross-tenant query gaps.
- For product/media work, add cross-store tests proving one merchant cannot view, update, delete, assign, or reuse another merchant's product, variant, inventory, or media path.
- Run formatter commands after PHP edits, and clearly say when Sail is unavailable and local PHP was used instead.
