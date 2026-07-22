# M6.5 Merchant Payments Settings + Merchant Domains UI

## Goal
Implement the merchant-facing admin UI for payment onboarding/status and domain management.

This milestone provides the correct merchant-facing trigger for real payment provider onboarding and exposes the domain management UI in the admin settings area.

These pages are merchant admin pages and must align with Filament shell and Filament component styling.

---

## In Scope

### Payments
- Payments settings overview
- payment account onboarding/setup form
- payment account status/detail view
- payment methods visibility/status section
- checkout readiness explanation
- platform fee information summary
- correct trigger for real provider account provisioning

## Payment Onboarding Status Transition Rule

This rule is locked.

Submitting the merchant payment onboarding form does **not** mean the payment account is immediately active.

After the merchant submits the payment onboarding form:

- the system may create/update the local provider-account onboarding state
- the system may trigger real provider account provisioning
- but the merchant-facing payment account status must move into an intermediate onboarding state, not directly to active

Allowed intermediate merchant-facing statuses include:
- `Pending review`
- `Pending verification`
- `Needs action`

The system must not mark the payment account as `Active` immediately after form submission unless provider confirmation has already been completed in the same safe flow and the account is truly ready for transactions.

The payment account should move to `Active` only after provider-confirmed readiness is received and processed through the correct callback / webhook / provider-status confirmation path.

### Merchant-facing status meaning

- `Not connected`
  - merchant has not completed payment onboarding yet

- `Pending review`
  - onboarding has been submitted and is waiting for provider/platform-side review or account creation confirmation

- `Pending verification`
  - provider account exists but is not yet fully ready for live payment usage, or more provider-side verification is still pending

- `Needs action`
  - merchant must correct or complete some required information before activation can continue

- `Active`
  - provider account is confirmed ready and can be used for payment transactions

- `Rejected`
  - onboarding was rejected or cannot proceed without a new submission / support action

### Checkout readiness rule

Payment account status and checkout status are related but not identical.

Until the payment account is truly `Active`, the merchant-facing Payments page must clearly explain that checkout remains disabled for payment-enabled flows.

The page must not imply that “submitted” means “ready.”

### Domains
- Domains overview
- domains list/table
- add custom domain form
- domain setup/detail page
- DNS setup instructions
- verification state
- primary domain action
- alias/redirect explanation

---

## Out of Scope
- full wallet/finance ledger UI
- payout approval/execution UI
- refund approval UI
- advanced risk UI
- billing redesign
- storefront domain-routing redesign
- advanced apex automation if still deferred
- full provider re-verification workflow beyond basic status handling

---

## Locked Rules

### Payments
- M6.5 is the correct merchant-facing trigger for real sub-account/provider account provisioning
- generic bootstrap/default setup must not auto-provision real provider accounts
- local provider-account placeholder state may exist before onboarding
- merchant sees platform fee only
- customer sees no fee breakdown
- payment methods are not fully enabled until provider account is active
- checkout may still be blocked depending on payment/billing/platform state
- merchant must be shown clear reason text when checkout is blocked

### Domains
- identity domain always exists
- one primary active domain per store
- aliases redirect to primary
- only active domains may become primary
- custom domains require setup/verification before activation
- provider identity domain remains part of the system model

### Admin UX
- Filament shell
- Filament-aligned sections/forms/tables/actions/badges
- no custom standalone admin mini-app styling

---

# Full Screen Contract — 1) Merchant Payments Settings Overview

## Route
- /admin/settings/payments

## Heading
- Title: Payments
- Subtitle: Connect your payment account and manage checkout availability for your store.

## Required sections
1. top summary/status section
2. payment account setup/progress section
3. payment methods section
4. checkout readiness section
5. platform fee section
6. support/next steps section

## Top summary/status section
Show:
- Payments status
- Checkout status
- Provider
- connected account summary if available
- last updated time if useful

Possible statuses:
- Not connected
- Pending review
- Pending verification
- Active
- Needs action
- Rejected
- Suspended if later needed

Primary actions are state-driven, such as:
- Connect payment account
- Continue setup
- Review payment details
- Refresh status

## Payment methods section
Show:
- QRIS
- Virtual Account
- Cards
or the supported method groups for current MVP

Before account activation:
- visible but disabled
- helper text explaining they become available after activation

After activation:
- show enabled state and/or toggles if in scope

## Checkout readiness section
Show:
- storefront published / not published
- payment account active / not active
- billing blocked / not blocked if already wired
- overall checkout readiness summary

## Platform fee section
Show merchant-facing platform fee summary only.
Do not expose provider fee as merchant UI detail in MVP.

---

# Full Screen Contract — 2) Merchant Payment Onboarding Form

## Route
- /admin/settings/payments/setup

## Heading
- Title: Set up your payment account
- Subtitle: Enter your payment account details so your store can accept customer payments.

## Section order
1. Business identity
2. Contact email
3. Review & submit

## Fields
### Business identity
- Business name
Helper: This name is used for your payment account setup.

### Contact email
- Email
Helper: This email is used for your payment account setup and provider communications.

## CTA
- Submit for setup
- Cancel

## Behavior
On success:
- trigger real provider account provisioning flow
- set merchant-visible provider status appropriately
- show success message
- redirect to Payments overview or status detail

---

# Full Screen Contract — 3) Payment Account Status Detail

## Route
- /admin/settings/payments/status

## Heading
- Title: Payment account status
- Subtitle: Review the current status of your payment account setup.

## Show
- provider
- account status
- connected account ID (secondary)
- submitted email
- submitted business name
- last status update
- next recommended action

Possible actions:
- Continue setup
- Refresh status
- Contact support
- Back to Payments

---

# Full Screen Contract — 4) Merchant Domains Overview

## Route
- /admin/settings/domains

## Heading
- Title: Domains
- Subtitle: Manage the domains connected to your storefront.

## Required sections
1. top summary card
2. connected domains list/table
3. redirect explanation section

## Top summary card
Show:
- identity domain
- primary domain
- custom domain count

## Domains table
Columns:
- hostname/domain
- type
- status
- primary/alias badge
- last updated
- actions

Actions:
- Set as primary
- View setup instructions
- Remove
- Retry verification if applicable

Top action:
- Add domain

---

# Full Screen Contract — 5) Add Custom Domain Form

## Route
- /admin/settings/domains/add

## Heading
- Title: Add custom domain
- Subtitle: Connect a domain to your storefront and verify it before using it as primary.

## Fields
- Domain

Helper:
- Enter the custom domain or subdomain you want to connect.
- Subdomains such as shop.yourdomain.com are the simplest option for setup.

## CTA
- Add domain
- Cancel

## Behavior
On submit:
- create local domain record
- set initial verification/setup status
- redirect to domain setup/detail view

---

# Full Screen Contract — 6) Domain Setup / Detail Page

## Route
- /admin/settings/domains/{domain}

## Heading
- Title: Domain setup
- Subtitle: Complete the DNS setup for this domain to activate it.

## Required sections
1. status area
2. DNS setup instructions
3. verification section
4. primary domain action section

## DNS setup instructions
Show the merchant-facing DNS records/instructions for MVP.
If subdomain CNAME is default, show that clearly.
If apex/root remains advanced, explain that clearly.

## Verification section
Show:
- verification state
- last check time
- retry/check-again action

## Primary action rules
- only active domains may be set as primary
- if inactive, show explanatory helper text

---

# Shared Admin UX Rules

- Use Filament shell and Filament component feel
- Keep spacing, buttons, badges, helper text, and validation consistent
- Do not make these pages feel like storefront pages
- Do not make them feel like custom standalone dashboards

---

## Definition of Done

M6.5 is complete when:

1. merchant has a Payments Settings page
2. merchant can trigger real provider account provisioning from the correct setup flow
3. merchant can see payment account status clearly
4. merchant can understand checkout readiness clearly
5. merchant has Domains overview/add/detail pages
6. merchant can view/set primary domain where allowed
7. pages feel aligned with Filament admin
8. tests pass

---

## Deferred / Later
- full wallet/finance ledger UI
- payout approval/execution UI
- refund approval UI
- advanced risk/review UI
- advanced apex domain automation if still deferred
