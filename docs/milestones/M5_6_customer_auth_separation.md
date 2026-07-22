# M5.6 Customer Auth Separation Refactor

## Goal
Separate storefront customer authentication from admin-side authentication.

Target model:

- `users` = platform owner/staff + merchant owner/staff
- `customers` = storefront shoppers

This milestone exists to prevent customer identities from being treated like merchant/admin identities and to cleanly separate storefront auth from admin auth before M6.

This is an architecture refactor milestone, not a UI redesign milestone.

---

## Problem Statement
The current implementation allows storefront customer auth to be too closely tied to `users`, which creates the risk that:

- customer identities can authenticate through the wrong auth flow
- merchant/admin auth and customer auth are not cleanly isolated
- future permissions and lifecycle logic become unsafe or confusing

This must be corrected now, before M6 expands order/payment behavior.

---

## In Scope

### Auth separation
- storefront customer auth must use `customers`
- merchant/platform/staff auth must continue using `users`

### Customer model refactor
- make `customers` fully auth-capable
- stop relying on `users` for storefront customer identity

### Guard/provider refactor
- add/adjust customer guard/provider to authenticate `customers`
- keep admin/merchant auth on `users`

### Storefront auth flow refactor
- customer register
- customer login
- forgot password
- reset password
- account access middleware
- customer session behavior

All storefront customer auth flows must authenticate against `customers`, not `users`.

### Backfill / migration safety
- safely handle existing mixed customer identity data
- preserve account/order/tracking UX
- preserve historical order snapshots

### Authorization safety
- customer must not be able to log into merchant admin via storefront auth
- merchant/platform auth must remain unchanged and separate

---

## Out of Scope

Do not implement:
- deep customer profile UI
- address book UI
- customer social login
- returns request UI
- wishlist/reviews
- M6 payment lifecycle
- merchant/admin auth redesign
- platform RBAC redesign
- large UI redesigns of M5.5 pages

---

## Locked Rules

- `users` remains the auth table for platform owner/staff and merchant owner/staff.
- `customers` becomes the auth table/model for storefront customers.
- storefront customer auth must not depend on `users` after this refactor.
- merchant/platform auth must remain on `users`.
- customer account/order/tracking UX from M5.5 must continue to work.
- guest tracking must continue to work.
- historical order snapshots must remain intact.
- if transitional compatibility fields exist, treat them as transitional only, not the final auth source.

---

## Target Data Model

### 1. users
Use for all admin-side identities only:

- platform owner
- platform staff
- merchant owner
- merchant staff

These users may be platform-scoped and/or store-scoped via related tables, but they remain admin-side identities.

### 2. customers
Use for storefront shopper identities only.

Customers should become auth-capable and own storefront authentication.

### Required customer auth-capable fields
The `customers` table should support storefront authentication with fields such as:

- `id`
- `store_id`
- `name`
- `email`
- `email_verified_at` nullable
- `phone`
- `phone_normalized`
- `password`
- `remember_token`
- timestamps as needed by the chosen auth flow

If some of these fields already exist, update them carefully rather than duplicating.

### Unique rules
Per store:
- email should be unique where present
- normalized phone should be unique where present

These rules should align with earlier locked customer identity rules.

---

## Transitional / Compatibility Note
If `customers.user_id` or any equivalent linkage currently exists and was used to tie storefront auth to `users`, that relationship must no longer be the auth dependency after this milestone.

It may remain temporarily for migration/backfill compatibility only if needed, but storefront auth must not depend on it.

---

## Orders / Customer Relationship Rule

Orders should continue to:
- belong to a `customer_id` when a known customer exists
- keep snapshot fields for historical safety:
  - order email snapshot
  - order phone snapshot
  - shipping/address snapshot
  - totals snapshot

This milestone should not remove historical snapshot safety.

---

## Guest Checkout / Guest Tracking Rule

Guest checkout remains allowed.

Guest order tracking must continue to work using:
- order number
- email or normalized phone/WhatsApp

If guest orders can be linked to customers safely, do so conservatively.
Do not break guest lookup behavior.

---

## Backfill / Migration Strategy

This milestone should use a safe staged approach.

### Required migration goal
Move storefront customer auth identity into `customers` without breaking current account/order/tracking behavior.

### Safe strategy
- identify existing storefront-auth customer identities that currently rely on `users`
- create/find matching `customers` rows by store + email (and/or phone when safe)
- copy auth-relevant values where needed, including password hash if applicable
- preserve order/customer linkage
- stop using `users` as the customer auth source

### Important rule
Do not invent risky or destructive merging logic.
Keep backfill conservative and predictable.

---

## Auth Guard / Provider Target

### Admin-side auth
Keep using `users`.

This includes:
- platform owner
- platform staff
- merchant owner
- merchant staff

### Customer-side auth
Use `customers`.

Storefront pages must authenticate customers via the customer guard/provider only.

---

## Security / Gating Rules

### Merchant admin login
Must authenticate against `users` and require:
- platform admin/staff role
or
- valid `store_users` membership / merchant access

### Customer login
Must authenticate against `customers` only.

### Customer pages
Must require customer guard/session where appropriate.

### Critical safety rule
A storefront customer must not be able to use customer credentials to become a merchant/admin user through the wrong auth path.

---

## Controller / Flow Rules

### Storefront auth controllers
The following storefront controllers/flows must authenticate against `customers`, not `users`:

- customer register
- customer login
- forgot password
- reset password
- account access middleware
- customer session persistence
- verification banner logic

### Merchant/admin flows
Must remain unchanged on `users`.

Do not accidentally refactor merchant/platform auth into the customer system.

---

## UI/UX Rule for This Milestone

This is primarily an auth/data separation refactor.
Do not redesign the storefront account/order pages unnecessarily.

The customer-facing pages from M5.5 should remain:
- storefront-themed
- lightweight
- mobile-friendly
- functionally consistent

Only change UI where needed to support the auth refactor safely.

---

## Definition of Done

M5.6 is complete when:

1. customer registration creates/authenticates `customers`, not `users`
2. customer login authenticates `customers`, not `users`
3. merchant/platform login remains on `users`
4. customer cannot log into merchant admin using storefront credentials
5. storefront account pages still work
6. guest tracking still works
7. order history and order detail still work
8. migration/backfill safely handles existing mixed customer identity data
9. tests pass
10. no M6 payment/webhook lifecycle scope is introduced

---

## Required Tests

### Auth separation
- storefront customer registration creates a `customers` identity
- storefront customer login authenticates `customers`
- merchant login still authenticates `users`
- customer auth does not grant merchant/admin access

### Account/order behavior
- account dashboard still works for authenticated customers
- order history still works
- order detail still works

### Guest tracking
- guest track order by order number + email still works
- guest track order by order number + normalized phone still works

### Backfill / migration behavior
- existing customer identities that previously relied on `users` are handled safely
- password/auth continuity works if migrated from prior structure

### Multi-tenant safety
- customer access remains store-scoped
- foreign-store orders/customers are not exposed

---

## Notes
- This is an architecture correction, not a detour.
- It is safer to do this before M6 than after M6.
- Two tables is the intended final model:
  - `users`
  - `customers`

---

## Deferred / Later
- deeper customer profile management later
- address book UI later
- customer social login later
- richer customer merge/deduplication logic later
- optional phone-based customer login later
