# Hybrid Storefront Payment Flow Design

## Goal

Replace the current storefront payment handoff-only experience with a hybrid Shopindy-owned payment flow where:

- merchant payment settings become real per-store method enablement controls
- storefront checkout shows specific payment methods inside Shopindy
- customer must choose one specific payment method before checkout submit
- Shopindy creates a payment runtime constrained to the selected method
- methods that can be rendered locally from Xendit action payloads stay on Shopindy
- methods that still require provider redirect or authorization continue through Xendit handoff

This design improves checkout control and merchant configurability while staying honest about what Xendit Owned sub-accounts can and cannot support inside Shopindy.

## Important contract note

This is an explicit evolution from the current locked Owned runtime contract.

Current contract:

- `Session` is the default checkout flow
- `Payment Request` is secondary only where needed

Planned contract after this design:

- customer still checks out through Shopindy first
- `Session` remains the active runtime for redirect-style methods
- `Payment Request` becomes the active runtime for locally renderable methods such as:
  - `QRIS`
  - only the Virtual Account flows that return local instruction payloads safely enough to render on Shopindy

This is a bounded hybrid flow, not a full payment architecture rewrite.

## Xendit capability constraints

This design is based on current Xendit documentation for xenPlatform Owned sub-accounts:

- Session `PAYMENT_LINK` is Xendit-hosted
- Xendit Components is not the universal answer here because it is currently limited to cards
- cards are not the relevant Owned Indonesia path
- Payment Request payloads can return local instruction actions such as:
  - QR string presentation
  - virtual account number presentation
- some methods still require redirect or provider-side authorization flows

Practical result:

- Shopindy can safely render `QRIS` locally
- Shopindy can render only the Virtual Account flows that return stable present-to-customer instruction payloads
- many `E-wallet` and `Direct Debit` methods must still hand off to Xendit

If Xendit does not return the local instruction data required for a method, Shopindy must fall back to redirect behavior rather than guessing.

## Locked product decisions

### Merchant payment settings

Merchant payment settings become real per-store runtime controls.

Requirements:

- settings are scoped by `store_id`
- no global merchant setting may affect another merchant
- settings manage exact Xendit method codes, not broad preference families
- every new merchant starts with all currently platform-allowed methods enabled by default
- merchant must not be allowed to disable every method
- at least one payment method must remain enabled

### Checkout behavior

Storefront checkout must render the customer’s payment-method picker inside `/checkout`.

Requirements:

- methods are shown at specific method level, not family level
- customer must select one method before submit
- the visible list comes from the merchant’s enabled methods
- customer cannot submit checkout without a valid selected method
- Shopindy must reject stale or invalid methods if the merchant disables one between page load and submit

### Post-submit route flow

Customer flow is:

- `/checkout`
- then `/orders/{orderNumber}` as the canonical post-submit payment page

Because the user explicitly wants the order payment page to feel like the primary next step, the UX contract is:

- checkout submit must feel seamless
- no blank interim page
- redirect-style methods show a short `Payment processing` view and then continue

To preserve existing route compatibility safely:

- `/orders/{orderNumber}` remains the canonical payment page route in code
- if a singular `/order/{orderNumber}` marketing or UX alias is desired later, it can redirect to the canonical plural route

### Redirect-style method behavior

For methods that still require Xendit-hosted continuation:

- first fresh arrival on `/orders/{orderNumber}` after checkout submit shows a lightweight `Payment processing` state
- the page auto-redirects once to Xendit
- later visits to the same order page must not auto-loop
- later visits show a normal Shopindy payment page with:
  - selected method
  - current payment status
  - `Continue payment`

### Locally rendered method behavior

For methods that can be rendered safely inside Shopindy:

- `/orders/{orderNumber}` becomes the full customer-visible payment instruction page
- Shopindy must render the provider-backed instruction payload directly
- no Xendit hosted jump is required if the provider payload is sufficient

Examples:

- `QRIS`
  - show QR image generated from provider QR string or provider QR asset
  - show amount due
  - show expiry
  - show payment status
- supported `Virtual Account`
  - show bank/method label
  - show virtual account number
  - show amount due
  - show expiry
  - show payment steps

## Payment method matrix

### Group 1: locally rendered in Shopindy

These methods should use Payment Request and stay on Shopindy when provider action data supports it:

- `QRIS`
- supported Virtual Account methods that return local present-to-customer data

Safe rule:

- a method is locally renderable only if the provider response contains the exact instruction payload Shopindy needs
- if that payload is missing or ambiguous, Shopindy must not fake a local instruction screen

### Group 2: redirect-style provider handoff

These methods continue through Session and Xendit-hosted continuation:

- many `E-wallet` methods
- many `Direct Debit` methods
- any other method where Xendit requires redirect or provider-side authorization

### Runtime selection rule

At payment creation time:

- if selected method is classified as local-renderable and the provider response supports local rendering, use Payment Request
- otherwise use Session and hosted continuation

This decision must come from a shared bounded service seam, not from scattered view/controller conditionals.

## Merchant admin UX

### Payments settings page

Replace the current family-level preference controls with exact method enablement controls.

Required UI:

- section heading: `Payment methods`
- explanatory helper copy:
  - these settings control which payment methods customers can choose during Shopindy checkout
  - they are per-store only
- group methods visually by family for readability:
  - Virtual Accounts
  - Direct Debit
  - E-wallets
  - QR Codes
- each exact method is shown with:
  - label
  - enabled state
- CTA:
  - `Save payment methods`
- validation:
  - if merchant disables all methods, show `At least one payment method must remain enabled.`

Truthfulness rules:

- this UI now represents real runtime selection control for that store
- it must not be described as only a preference layer anymore
- it still does not imply that every enabled method will be rendered locally inside Shopindy

### Platform/admin visibility

Platform store diagnostics should show the same store-specific enabled methods so support can explain:

- what the merchant enabled
- which methods are currently local-rendered vs redirect-style

Platform view remains descriptive only in this phase.

## Customer checkout UX

### Checkout form

Storefront `/checkout` adds a real `Payment method` step.

Required behavior:

- list only merchant-enabled methods
- render exact method choices as radio-card style options
- preserve selected value on validation error
- default to the first enabled method if no prior input exists

Each option should show:

- method label
- method family label where useful

Validation:

- `payment_method_code` is required
- it must be enabled for the current store
- it must be platform-supported

### Submit behavior

On submit:

- create order
- create payment intent / payment attempt as today
- persist the selected payment method on the active attempt
- decide runtime path based on selected method classification
- redirect customer to `/orders/{orderNumber}`

The checkout page itself must not try to render provider instructions after submit.

## Order payment page UX

### Canonical page

`/orders/{orderNumber}` becomes the canonical post-submit payment page.

This page must support three honest states:

1. local instruction page
2. redirect processing page
3. standard order payment status page

### Local instruction page

For locally renderable methods:

- show selected method clearly
- show amount due
- show expiry
- show current payment status badge
- show provider-backed payment instructions

For `QRIS`:

- large QR display
- amount due
- expiry
- “Paid / Waiting for payment / Expired” status

For supported Virtual Account:

- bank/method
- VA number
- copy button
- amount due
- expiry
- method steps

### Redirect processing page

For redirect-style methods on first arrival:

- do not show a blank page
- show a minimal polished state such as:
  - `Payment processing`
  - `Redirecting you to secure payment...`
- trigger auto-redirect to Xendit after a short delay
- include a visible fallback button in case auto-redirect fails

### Revisit behavior

If the customer returns later:

- do not auto-redirect again automatically
- show the standard order payment page
- include:
  - selected method
  - payment status
  - `Continue payment`
  - expiry, if still unpaid

## Data model

### Store payment method settings

Add a store-scoped source of truth for enabled exact method codes.

Recommended table:

- `store_payment_method_settings`

Recommended columns:

- `id`
- `store_id`
- `method_code`
- `is_enabled`
- timestamps

Constraints:

- unique on `store_id` + `method_code`
- all reads and writes must be store-scoped

Default behavior:

- if a store has no rows yet, Shopindy materializes the current platform-allowed methods as enabled

### Existing family preference model

The current family-preference layer is no longer the active runtime truth once this design is implemented.

Safe direction:

- stop using it in merchant payment settings and checkout
- keep cleanup of obsolete family-preference schema/data as a separate bounded cleanup task if needed

### Payment attempt additions

The active payment attempt should persist enough truth to support the hybrid flow clearly.

Required fields or equivalents:

- selected method code
- runtime flow used for the attempt
  - `session`
  - `payment_request`
- local instruction payload snapshot where needed
- redirect once marker or equivalent flow-control truth

Existing identifiers should continue to be preserved for refund/payout/webhook coherence.

## Shared service seams

Create bounded shared seams so this truth does not drift again.

### Method catalog service

Responsibilities:

- read platform-supported exact method codes from config
- map codes to:
  - customer label
  - merchant label
  - family
  - runtime class
    - local-renderable
    - redirect-style
- expose grouped method lists for merchant UI and checkout UI

### Store payment method settings service

Responsibilities:

- ensure store rows exist
- read enabled methods for a store
- update enabled methods safely
- enforce at least one enabled method
- provide grouped merchant/platform summaries

### Storefront payment runtime resolver

Responsibilities:

- accept order/store/selected method
- determine whether to create:
  - Session
  - Payment Request
- determine whether the resulting order page should:
  - render local instructions
  - auto-redirect once
  - show standard payment status

This resolver should keep controller logic thin.

## Runtime flow

### Session path

For redirect-style methods:

- create a Session
- restrict `allowed_payment_channels` to the one selected method
- preserve `for-user-id` and split rule behavior
- redirect customer to `/orders/{orderNumber}`
- first order-page load auto-continues to the Session checkout URL

### Payment Request path

For local-renderable methods:

- create Payment Request using the selected method
- persist provider instruction payload needed for local rendering
- render Shopindy-owned payment instructions on `/orders/{orderNumber}`

Safe fallback rule:

- if the response does not include the required present-to-customer payload, fall back to redirect-style provider continuation
- do not invent QR, VA number, or steps without provider-backed data

## Status and finalization truth

This design must not change the source-of-truth rules for payment completion.

Still true:

- redirect or local instruction rendering is not payment success
- success/failure remains driven by provider/runtime/webhook truth
- order payment status projection remains consistent with the existing payment core

Local rendering changes the customer experience, not the payment finalization authority.

## Notification and support truth

Order emails, status pages, and customer support views should remain honest:

- selected method should be visible
- local instruction orders should link back to the Shopindy order payment page
- redirect-style orders may still link back to the Shopindy order payment page, which can continue payment

Notification copy must not imply that every method stays entirely inside Shopindy.

## Testing

Add or update tests for at least:

1. merchant payment settings persist exact method enablement per store
2. merchant cannot disable every method
3. one store’s enabled methods do not affect another store
4. checkout shows only merchant-enabled methods
5. checkout requires a selected method
6. checkout rejects a method disabled for that store
7. Session path restricts `allowed_payment_channels` to the selected method
8. Payment Request path is used for `QRIS`
9. locally renderable Virtual Account path is used only when provider payload supports it
10. redirect-style methods auto-redirect only on first fresh arrival
11. later revisits to the order page do not auto-loop
12. QRIS order page renders Shopindy-owned QR instructions
13. supported VA order page renders Shopindy-owned VA instructions
14. existing payment status/finalization behavior remains green
15. refund, payout, and webhook tests affected by the new runtime resolver remain green

## Out of scope

- refund redesign
- payout redesign
- ledger redesign
- broad webhook redesign
- merchant/platform finance redesign
- generalized storefront theme overhaul unrelated to checkout/payment flow
- universal self-hosted rendering for all methods
- guessing unsupported local instruction payloads

## Safer-minimal decisions

- keep `/orders/{orderNumber}` as canonical to minimize breakage
- keep Session for redirect-style methods
- use Payment Request only where provider payload safely supports local rendering
- fall back to redirect when instruction payload is incomplete
- keep merchant method enablement strictly per store
- keep at least one method enabled at all times

## TODOs for later phases

- decide whether a user-facing `/order/{orderNumber}` alias should exist in addition to the canonical plural route
- expand locally renderable method support only after confirming exact Xendit payload shapes per method
- clean up or remove the old family-preference table once exact-method settings are live and stable
