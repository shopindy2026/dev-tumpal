# Shopindy Merchant Security Skill

Use this when building, reviewing, or fixing merchant admin, platform admin, storefront checkout/cart, products, variants, media, themes, settings, finance, payouts, onboarding, KYC, exports, webhooks, or customer-data features.

## Core Rule

Assume every merchant-controlled value can be tampered with. Never trust route IDs, hidden form fields, Livewire public properties, uploaded paths, selected options, prices, stock, provider payloads, or frontend validation. Re-query and validate on the backend using the current store, then test forged requests.

## What We Checked Before

Past security sweeps covered these merchant-admin surfaces:

- Orders, deliveries, customers, discounts, returns/refunds.
- Products, variants, variant images, product bulk actions, inventory.
- Collections, themes, theme save/publish/media/preview endpoints, navigation, media library.
- Settings pages, create-store onboarding, payment onboarding substeps.
- Finance, payouts, bank accounts, wallets, ledger visibility.
- Staff permissions and self-escalation prevention.
- Raw Blade output, user-authored URLs, file uploads, existing media path reuse.
- KYC/payment sensitive fields, encrypted casts, `$hidden`, logs, and exports.

## Required Automated Sweep

Run broad scans, then inspect results manually:

```bash
rg -n "(findOrFail\(|::find\(|->find\(|whereKey\(|firstOrFail\()" app/Http/Controllers/Admin app/Filament/Pages app/Services -S
rg -n 'public .*\\$[A-Za-z_]*(Id|id)\\b|#\\[Locked\\]' app/Filament/Pages app/Filament/Widgets -S
rg -n "\{!!|!!\}" resources/views app -g "*.blade.php" -S
rg -n 'href="\\s*\\{\\{|src="\\s*\\{\\{|x-bind:(href|src)|:href|:src|dangerouslySetInnerHTML|\\.href\\s*=|\\.src\\s*=' resources/views resources/js app -S
rg -n "(hasFile\(|UploadedFile|file\(|storeAs\(|->store\(|mimes:|mimetypes:|existing_url|logo_path|deleteIfManaged|isStore.*Path|isManagedPath|visibility\()" app tests -S
rg -n "(bank|account_number|rekening|kyc|identity|id_card|document|payout|wallet|ledger|settlement|xendit|encrypted|hidden|Log::|logger\(|info\(|warning\(|error\(|export|csv|download)" app database resources tests -S
```

Treat scan output as suspects, not proof. A `whereKey()` inside a service can be safe when the caller passes a trusted model. A route/form/Livewire ID must be store-scoped again.

## Tenant Scope Rules

- Every merchant-owned read/write must include `store_id` or flow through a trusted parent relationship owned by the current store.
- Do not use plain `Model::find($id)` or `findOrFail($id)` for merchant-owned records from routes, forms, bulk actions, or Livewire state.
- Child records without `store_id`, such as variants, must be scoped through their parent product.
- Bulk endpoints must reject mixed owned/foreign IDs without partial mutation.
- Table actions still need scoped re-query even if the table query is scoped.

## Livewire And Filament

- Add `#[Locked]` to public merchant-scoped IDs and loaded models: `storeId`, `productId`, `orderId`, `customerId`, `collectionId`, selected product filters, and loaded `Store`/record properties.
- `#[Locked]` is tamper protection, not authorization. Still re-query by current store inside actions.
- Add tamper tests using `CannotUpdateLockedPropertyException` where practical.
- Form state arrays are mutable by design; validate every ID inside them on save.

## Media And Uploads

- Validate extension, MIME type, image type, size, and disk.
- Never trust client filenames; generate server-side names.
- Public visibility must be intentional.
- Existing media paths are user input. Re-check ownership before reuse.
- Use `MediaStorageService` helpers such as `isStoreProductMediaPath`, `isStoreThemeImagePath`, and `isStoreLogoPath`.
- Reject paths like `s/{other_store_id}/...`, path traversal, protocol-relative URLs, and unsupported schemes.
- Test cross-store media reuse for product images, variant images, logos, collections, and theme images.

## User-Authored URLs And HTML

- Theme/menu/social/CTA/image URLs must allow only safe anchors, same-origin paths not starting with `//`, and absolute `http`/`https`.
- Reject `javascript:`, `data:`, `ftp:`, protocol-relative URLs, and malformed URLs.
- React storefront dynamic links/images should go through `safeStorefrontHref()` and `safeStorefrontImageUrl()`.
- `dangerouslySetInnerHTML` is allowed only for backend-sanitized HTML.
- Blade raw output `{!! !!}` is allowed only when every dynamic value inside is escaped with `e()` or the content is a trusted expression, not merchant HTML.

## Products, Inventory, Cart, Checkout

- Product create/edit/delete/archive/duplicate/bulk endpoints must scope product IDs to current store.
- Variant IDs must belong to the product being edited.
- Inventory adjustments must re-query variant through the current store's product.
- Cart and checkout must recalculate product, variant, option availability, stock, price, discounts, shipping, and payment amount server-side.
- Never trust client-submitted prices, totals, stock, selected options, or shipping rates.

## Finance, Payouts, KYC

- Encrypt sensitive fields with Laravel encrypted casts and add them to `$hidden`.
- Hide provider raw payloads from serialization if they can contain KYC/provider details.
- Display/store masked bank account numbers where possible.
- Payout creation must re-check current store ownership, active bank account status, min/max amount, available balance, and provider readiness.
- Use row locking or equivalent atomic checks before moving wallet balances.
- Never place raw KTP, document numbers, bank account numbers, provider KYC payloads, or webhook payloads in logs, exports, notifications, or audit text unless explicitly redacted.

Fields already hardened in past work:

- `PayoutBankAccount::account_number`
- `PayoutRequest::bank_account_number`
- `MerchantPaymentOnboardingProfile::ktp_number`
- `MerchantPaymentOnboardingRepresentative::id_document_number`
- `MerchantPaymentOnboardingDocument::storage_path`
- Provider KYC/status payloads hidden from model serialization.

Deployment warning: when adding encrypted casts to existing plaintext columns, ship and run the migration before serving code that reads the encrypted cast. Otherwise Laravel can throw `The payload is invalid.`

## Exports

- Scope exports to current merchant store.
- Attach `store_id` to export records where applicable.
- Prevent CSV formula injection by escaping cells starting with `=`, `+`, `-`, `@`, tab, or carriage return.
- Export only necessary fields.
- Use expiring/authorized downloads and cleanup for sensitive exports.

## Staff Permissions

- Staff cannot grant themselves owner-level permissions.
- Staff cannot mutate another store's staff records.
- Staff create/update/delete must enforce both current store and actor permission.
- Tests should cover self-escalation, cross-store mutation, owner protection, and module permission boundaries.

## Webhooks

- Verify provider signatures and expected provider account/store context.
- Enforce idempotency with event keys.
- Reject replayed or mismatched events.
- Validate metadata IDs belong to expected payment/order/refund/payout context.
- Avoid logging raw payloads unless redacted and intentionally retained.

## Testing Pattern

For every security-sensitive change:

- Add a forged request test.
- Add a cross-store ID test.
- Add a Livewire locked-state test when a public property controls merchant data.
- Add unsafe URL and foreign media-path tests when links or uploads are touched.
- Add serialization tests for sensitive models.
- Run targeted tests and formatter.

Use this final checklist before finishing:

- Merchant IDs scoped to current store.
- Public Livewire IDs locked.
- Existing media paths ownership-checked.
- Raw Blade manually reviewed.
- Dynamic URLs safe-rendered.
- Sensitive fields encrypted and hidden.
- Logs/exports/audits do not leak secrets.
- Migrations run successfully, especially encryption migrations.
- Targeted tests prove the fix.
