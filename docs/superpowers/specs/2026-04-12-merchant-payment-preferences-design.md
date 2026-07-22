# Merchant Payment Preferences Design

## Goal

Add real per-store payment-family preferences to merchant payment settings without changing the current Owned Xendit runtime semantics.

## Approved product behavior

- Preferences are stored per merchant store, never globally.
- Supported Owned payment families remain:
  - Virtual Accounts
  - Direct Debit
  - E-wallets
  - QR Codes
- Merchant controls use truthful wording:
  - `Preferred`
  - `Not preferred`
- These settings do not mean hard provider-side disablement.
- Shopindy continues to support the full Owned family set.
- Hosted provider surfaces may still show supported methods beyond merchant preferences depending on provider behavior.
- Merchant-facing wording must stay honest about that limitation.

## Data model

Create one store-scoped source of truth for payment-family preferences.

Recommended shape:

- table keyed by `store_id`
- one boolean per family:
  - `prefers_virtual_accounts`
  - `prefers_direct_debit`
  - `prefers_e_wallets`
  - `prefers_qr_codes`

Default for a new store:

- all four fields `true`

Why this shape:

- merchant-scoped
- queryable
- easy to show consistently in merchant UI, platform UI, and tests
- safer than hiding durable settings inside provider metadata

## Service boundaries

Add a bounded shared service seam for payment preferences truth.

Responsibilities:

- ensure a store has a preference record
- read current per-store family preferences
- update per-store family preferences
- reset preferences to default
- expose merchant/platform-friendly labels and summaries

This service should sit beside the existing Owned payment truth services and should not replace runtime provider logic.

## Merchant admin UX

Refine `/admin/settings/payments` to replace the current fake `Enabled / Disabled` cards.

Required UI:

- keep payment account status separate from method preferences
- add a `Payment method preferences` section
- show the four Owned families
- each family offers:
  - `Preferred`
  - `Not preferred`
- helper text explains:
  - preferences are for this store only
  - supported methods may still appear in hosted provider pages depending on provider behavior
- primary CTA:
  - `Save preferences`
- secondary CTA:
  - `Reset to default`

Merchant UX must not imply:

- these controls activate the Xendit account
- these controls guarantee removal from hosted provider pages
- these controls are global across merchants

## Platform diagnostics UX

Platform store profile should surface the merchant’s saved payment-family preferences for supportability.

Platform view remains descriptive only in this patch.

## Runtime scope

Runtime behavior remains unchanged in this phase:

- Session remains default checkout flow
- Payment Request remains secondary
- current Owned channel/runtime semantics stay intact
- no refund, payout, or ledger behavior changes

Preferences are persisted and displayed truthfully now.
If runtime ordering hints are added later, they should use the same store-scoped preference seam.

## Validation and save behavior

- all four preference inputs are boolean
- save action persists the merchant’s current store only
- reset action restores all four families to `true`
- store scoping is mandatory on every read/write path

## Testing

Add or update tests for:

- per-store preference persistence
- one store’s preferences not affecting another store
- merchant payment settings shows `Preferred / Not preferred` correctly
- reset-to-default behavior
- platform store profile shows the same saved preferences
- existing payment status/readiness behavior remains unchanged
- existing checkout/runtime tests remain green

## Out of scope

- hard provider-side method disablement
- storefront checkout filtering promises
- broader payment runtime redesign
- schema cleanup unrelated to this feature
- refund, payout, ledger, or webhook redesign
