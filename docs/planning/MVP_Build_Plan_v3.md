# MVP Build Plan v3

## Purpose
This document is the current milestone sequence for the Shopindy MVP.

It supersedes earlier versions where the payment milestone was simpler.
The updated payment architecture requires M6 to be split into focused phases.

---

## Accepted / Completed Milestones

### M1 — Tenant / Domain Resolution
Complete.

### M2 — Create-Store Onboarding + Store Settings Foundation
Complete.

### M2 UI refinement
Complete.

### M2.5 — Merchant Auth & Registration
Complete.

### M3 — Products / Variants / Images / Specs
Complete.

### M4A — Collections
Complete.

### M4B — Navigation / Menus
Complete.

### M4C — Theme Homepage Editor
Complete.

### M5 — Storefront Shell (Minimal)
Complete.

### M5.5 — Customer Accounts + Guest Tracking + Order Status UX
Complete.

### M5.6 — Customer Auth Separation Refactor
Complete.

### M5.x — Storefront Theme Architecture Refactor
Complete.

---

## Payment MVP Cut (Locked for Current Architecture)

These MVP payment constraints are explicitly locked:

- 1 provider only: Xendit
- 1 fee profile per store
- webhook inbox + idempotent processing is required
- internal wallet exists with pending / available / withdrawn as the minimum visible operational buckets
- `on_hold` may still exist in schema for risk/manual-review handling even if not yet surfaced prominently in merchant UI
- payout requests exist with manual approval
- refunds exist with provider-confirmed finalization / webhook finalization
- payment core must exist before adapter-specific integration is treated as complete

These points come directly from the current payment blueprint direction and should not be reinterpreted into a thinner shortcut flow.

---

## Next Milestones

## M6A — Payment Core Domain
Purpose:
Build the payment core domain and order-payment lifecycle without requiring live Xendit access yet.

### Scope
- `payment_provider_accounts`
- `store_payment_fee_profiles`
- `store_wallet_policies`
- `payment_intents`
- `payment_attempts`
- `transactions`
- `refunds`
- `merchant_wallets`
- `wallet_ledger_entries`
- `payout_requests`
- `webhook_events`
- state enums / state machines
- checkout submit → order → reserve stock → intent → attempt flow
- retry flow using same order + same intent + new attempt
- order payment projection
- pending balance posting
- no live Xendit dependency required

### Locked payment rules for M6A
- merchant sees platform fee only
- customer sees no fee breakdown
- old transactions keep old snapped fee values
- storefront shows only latest customer-visible active attempt
- superseded attempts are never shown as current instructions
- merchant can request refund/payout
- platform admin final approver/executor in MVP
- paid confirmation posts to pending balance
- settlement is metadata only
- release follows wallet policy, not settlement-only trigger

---

## M6B — Xendit Adapter Integration
Purpose:
Connect the payment core to Xendit through a provider adapter.

### Scope
- sub-account/provider-account linkage
- create provider payment attempt / invoice / hosted payment
- provider webhook processing
- expiry sync
- refund API / refund webhook integration
- provider status sync/recovery jobs
- create transfer capability if the adapter/provider flow requires it
- create payout capability on behalf of sub-accounts

### Not in scope
- full wallet/payout UI
- unrelated storefront redesign

---

## M6C — Wallet / Payout / Finance
Purpose:
Complete merchant finance operations on top of payment core.

### Scope
- merchant wallet balances UI
- wallet ledger UI
- payout request UI/workflow completion
- pending → available release jobs
- merchant finance ledger/reporting UI
- admin reconciliation / recovery tools

---

## Later / Deferred

### Storefront theme work
- M4D live theme editor Phase 1: admin-rendered two-pane live preview
- M4E live theme editor Phase 2: secure iframe storefront draft preview
- Fashion storefront adaptation
- Skincare storefront adaptation
- Single Product storefront adaptation

### Merchant/admin later work
- merchant Google OAuth
- automated collection rules
- full store_pages content editor
- deeper platform ops tools

### Customer later work
- customer address book UI
- richer profile management
- returns request UI
- customer social login if needed

---

## Locked Architectural Rules

### Identity
- `users` = platform owner/staff + merchant owner/staff
- `customers` = storefront shoppers

### Storefront
- Minimal is the active baseline storefront
- theme resolver + fallback to Minimal are already in place
- storefront must remain lightweight and mobile-friendly

### Payments
- checkout submit → create order → reserve stock → create payment intent → create payment attempt
- retry = same order + same intent + new attempt
- customer-visible payment instructions come from latest active visible attempt only
- `orders.payment_status` is projection only
- `transactions` are finalized accounting objects
- `merchant_wallets` is snapshot/cache only
- `wallet_ledger_entries` is immutable source of truth
- paid posts to pending balance
- settlement is reconciliation metadata only
- wallet release uses policy snapshot fields

---

