# M9 Merchant Billing (Subscription Ladder)

## Goal
Implement the merchant billing system that monetizes the platform using the locked subscription ladder and billing rules.

This milestone must make merchant billing operational enough that:

- each store has a subscription state
- the 30-day free trial is enforced
- the intro pricing for the first 3 months is enforced
- standard pricing after intro is enforced
- subscription invoices are generated correctly
- invoice payment links are stable
- merchants can prepay 3 / 6 / 12 months with defined discounts
- overdue banners appear in merchant admin
- checkout is blocked after the grace window if billing is unpaid
- merchant can understand billing status clearly

This milestone must sit on top of the already-built merchant/payment/shipping/order flows.

It must not redesign:
- payment core
- merchant finance ledger
- order payment logic
- storefront checkout architecture
- unrelated platform-admin analytics/risk/CMS work

---

## Why this milestone exists

Your build plan explicitly defines M9 as:

- Merchant Billing (Subscription Ladder)
- 30-day free trial
- intro pricing 3 months
- standard pricing
- invoice generation
- stable links
- prepay 3/6/12 with discounts
- overdue banners
- checkout blocking after grace
- primary tables:
  - subscription_plans
  - store_subscriptions
  - subscription_invoices
  - subscription_prepay_orders
  - billing_overrides
- note:
  - Platform monetization core. 

This is where the platform becomes commercially operational from the platform-owner side while remaining understandable to merchants from the merchant-admin side.

Without this milestone:
- merchants can sell, but the SaaS billing lifecycle is incomplete
- trial/intro/standard plan transitions are not enforced
- unpaid billing behavior cannot be surfaced clearly
- checkout-blocking after grace cannot be driven truthfully
- prepay offers do not exist
- subscription invoices and payment links do not exist in merchant admin

This milestone fixes that.

---

## Locked Product Rules This Milestone Must Respect

### 1. Subscription ladder is fixed
The merchant billing ladder must follow the locked structure:

- **30-day free trial**
- then **intro pricing for the first 3 months**
- then **standard pricing**

This must not be improvised or replaced with a different ladder.

### 2. Billing is separate from customer payments
Merchant billing must remain separate from:
- customer checkout payments
- merchant customer-payment finance ledger
- merchant order-payment ledger

Do not mix subscription invoices into customer order finance UI.

### 3. Stable invoice link rule
Subscription invoices should use a stable payment link per invoice.
Do not regenerate a different payment link every time unless provider rules absolutely require it and your billing architecture already handles that as an exception.

### 4. Prepay options are part of M9
Support:
- 3-month prepay
- 6-month prepay
- 12-month prepay

with the locked discounts already discussed in project memory:
- 6 months = 5% off
- 12 months = 10% off

If your current locked spec also uses 3-month prepay with no additional discount, keep that explicit and truthful.

### 5. Overdue behavior must be truthful
Merchant must see overdue state and overdue banners clearly.
Checkout blocking must happen only according to the locked grace behavior, not arbitrarily.

### 6. Checkout blocking after grace
After the billing grace threshold is exceeded, the store may remain browseable, but checkout must be blocked according to your already-locked platform rules and billing decisions.

### 7. This is still M9
Do not drift into:
- notification template editor
- platform admin analytics
- risk/fraud dashboard
- system settings UI
- full owner-side billing operations console beyond what M9 strictly needs

Those belong later.

---

## Required Billing Ladder Rules

The billing ladder must be explicit and queryable.

## Trial phase
- starts when the store subscription begins
- lasts 7 days
- merchant should see:
  - trial status
  - trial end date
  - next expected charge timing

## Intro phase
- starts immediately after trial ends
- lasts 3 billing months
- uses intro monthly price
- merchant should see:
  - intro pricing status
  - month count remaining if practical
  - next invoice date

## Standard phase
- begins after intro period completes
- uses standard monthly price
- merchant should see:
  - standard pricing status
  - next invoice date
  - overdue state if applicable

### Important rule
Do not derive this loosely in UI only.
The lifecycle should be represented in structured billing state and invoice generation logic.

---

## Required Data / Entity Expectations

## 1) subscription_plans
Create or complete the plans table.

Suggested fields:
- `id`
- `code`
- `name`
- `billing_interval`
- `price_amount`
- `currency`
- `is_intro_plan`
- `intro_duration_months` nullable
- `trial_days` nullable
- `is_active`
- timestamps

### Important rule
Even if the merchant only sees one main plan in MVP, the data model should still let the system represent:
- trial
- intro
- standard
cleanly and predictably.

---

## 2) store_subscriptions
Create or complete the per-store subscription lifecycle record.

Suggested fields:
- `id`
- `store_id`
- `subscription_plan_id`
- `status`
- `trial_starts_at`
- `trial_ends_at`
- `intro_starts_at` nullable
- `intro_ends_at` nullable
- `current_period_starts_at`
- `current_period_ends_at`
- `next_invoice_at`
- `past_due_since` nullable
- `grace_ends_at` nullable
- `blocked_at` nullable
- `cancelled_at` nullable if cancellation exists now, otherwise defer
- `current_phase`
- timestamps

### Suggested merchant-friendly phases
- Trial
- Intro
- Standard
- Past due
- Blocked

### Important rule
Do not reduce everything to one vague `status` string if that makes the ladder hard to reason about.

---

## 3) subscription_invoices
Create or complete subscription invoice records.

Suggested fields:
- `id`
- `store_id`
- `store_subscription_id`
- `invoice_number`
- `phase_snapshot`
- `amount`
- `currency`
- `discount_amount` nullable
- `subtotal_amount`
- `payment_link_url`
- `payment_link_reference`
- `status`
- `issued_at`
- `due_at`
- `paid_at` nullable
- `expired_at` nullable if needed
- `voided_at` nullable
- `billing_period_starts_at`
- `billing_period_ends_at`
- `notes` nullable
- timestamps

### Important rule
Invoice records must preserve the historical billing truth and payment-link truth for that invoice.

---

## 4) subscription_prepay_orders
Create or complete records for prepayment packages.

Suggested fields:
- `id`
- `store_id`
- `store_subscription_id`
- `months_purchased`
- `gross_amount`
- `discount_percentage`
- `discount_amount`
- `net_amount`
- `status`
- `subscription_invoice_id` nullable or linkage strategy as needed
- `starts_from_period`
- `covers_until_period`
- `paid_at` nullable
- timestamps

### Important rule
Prepay must preserve the commercial truth of what months were purchased and how much discount was applied.

---

## 5) billing_overrides
Your build plan explicitly includes `billing_overrides` in M9. 

For M9, you do not need the full owner-side control console yet, but you must make sure the data model can support:
- temporary checkout re-enable
- billing exception / override
- reason
- duration

Suggested fields:
- `id`
- `store_id`
- `type`
- `reason`
- `starts_at`
- `ends_at`
- `created_by_platform_admin_id` nullable until admin model is finalized
- `is_active`
- timestamps

### Important rule
Merchant UI should reflect effective override truth if checkout is currently allowed despite overdue state.

---

# Full Screen Contract — 1) Merchant Billing Overview

## Route
- `/admin/billing`

## Purpose
This is the merchant-facing billing home.

It should answer:
- what plan/lifecycle phase am I in?
- am I in trial, intro, standard, overdue, or blocked?
- when is my next invoice?
- is checkout safe or at risk of blocking?
- what do I need to pay now?
- can I prepay and save?

## Page type
- Filament admin page
- merchant admin shell
- Filament-aligned sections/cards/actions/badges
- not storefront

## Heading
- Title: Billing
- Subtitle: Review your subscription, invoices, and checkout billing status.

## Required section order
1. billing status summary
2. current subscription ladder / phase section
3. outstanding invoice section
4. prepay options section
5. invoice history preview
6. support / next steps

---

## Section 1 — Billing status summary

Show at minimum:
- current billing phase
- current billing status
- next invoice date
- current price / pricing phase
- whether checkout is currently at risk or blocked due to billing

### Merchant-friendly statuses
Support labels such as:
- Trial active
- Intro pricing active
- Standard billing active
- Payment due
- Past due
- Checkout blocked
- Billing override active

### Important rule
Merchant must not have to infer billing risk.
If checkout blocking is approaching or active, say so clearly.

---

## Section 2 — Current subscription ladder / phase section

Show the merchant’s position in the ladder clearly.

### Suggested display
- Trial: ends on {date}
- Intro pricing: month X of 3
- Standard pricing: active from {date}

If practical, show a simple ladder/progress visual:
- Trial
- Intro
- Standard

### Important rule
This should remain merchant-friendly, not “billing-engine” jargon-heavy.

---

## Section 3 — Outstanding invoice section

If there is an unpaid or past-due invoice, show it prominently.

Display:
- invoice number
- amount due
- due date
- phase the invoice belongs to
- current status
- stable payment link CTA

Primary action:
- `Pay invoice`

Secondary actions:
- `View invoice`
- `Refresh billing status` if supported safely

### Important rule
Do not hide the outstanding invoice behind history tables.

---

## Section 4 — Prepay options section

Purpose:
Let merchants see and choose prepay packages.

Display at minimum:
- 3 months
- 6 months
- 12 months

For each option show:
- months covered
- price
- discount if applicable
- clear CTA

### Locked commercial rules
- 6 months = 5% off
- 12 months = 10% off

If 3 months has no extra discount, say so clearly.

### Example CTA
- `Prepay 3 months`
- `Prepay 6 months`
- `Prepay 12 months`

### Important rule
Do not mix prepay choices into confusing finance tables.
This should read like an optional billing action area.

---

## Section 5 — Invoice history preview

Show recent subscription invoices in a concise table or list.

Columns:
- Invoice
- Billing period
- Amount
- Status
- Issued
- Due
- Action

Actions:
- View
- Pay if unpaid
- Open stable payment link if unpaid

---

## Section 6 — Support / next steps

Show:
- what happens if invoice remains unpaid
- when checkout may be blocked
- whether a billing override is currently protecting checkout
- how to contact support if needed

---

# Full Screen Contract — 2) Billing Invoice List

## Route
- `/admin/billing/invoices`

## Purpose
Let merchant review all subscription invoices clearly.

## Heading
- Title: Billing invoices
- Subtitle: Review your subscription invoices and payment status.

## Required section order
1. filters / search
2. invoices table
3. empty state

## Filters
Support:
- invoice number search
- status filter
- date range if practical

## Table columns
At minimum:
- Invoice
- Billing period
- Phase
- Amount
- Status
- Issued
- Due
- Paid
- Action

### Merchant-friendly statuses
- Unpaid
- Paid
- Past due
- Voided
- Expired if you model that separately

## Actions
- View invoice
- Pay invoice if unpaid

---

# Full Screen Contract — 3) Billing Invoice Detail

## Route
- `/admin/billing/invoices/{invoice}`

## Purpose
Provide the merchant one clear invoice detail page.

## Heading
- Title: Invoice {number}
- Subtitle: Review this subscription invoice and payment status.

## Required section order
1. invoice summary
2. billing period summary
3. amount breakdown
4. payment link/status section
5. actions

---

## Section 1 — Invoice summary
Show:
- invoice number
- invoice status
- issued date
- due date
- paid date if paid

## Section 2 — Billing period summary
Show:
- billing period start
- billing period end
- phase snapshot
- whether this invoice belongs to trial/intro/standard/prepay context

## Section 3 — Amount breakdown
Show:
- subtotal
- discount if any
- total

### Important rule
Keep this merchant-friendly.
Do not expose internal provider fee architecture here because this is platform subscription billing, not customer order finance.

## Section 4 — Payment link / status section
If unpaid:
- show stable payment link action prominently
- show amount due

If paid:
- show paid summary

## Section 5 — Actions
- Pay invoice
- Back to invoices
- Back to billing overview

---

# Full Screen Contract — 4) Prepay Selection / Checkout Surface

## Route
Suggested:
- `/admin/billing/prepay`

## Purpose
Provide a dedicated surface for selecting a prepay package and generating the corresponding billing record/payment link.

## Heading
- Title: Prepay subscription
- Subtitle: Pay ahead and save on your subscription.

## Required section order
1. current billing context
2. prepay options
3. prepay summary
4. actions

## Section 1 — Current billing context
Show:
- current plan phase
- next billing date
- whether a current invoice is unpaid
- whether prepay starts immediately after current covered period

## Section 2 — Prepay options
Show cards/rows for:
- 3 months
- 6 months
- 12 months

For each option show:
- months covered
- gross amount
- discount percentage
- discount amount
- final amount

## Section 3 — Prepay summary
When merchant selects an option, show:
- selected months
- pricing breakdown
- when the prepaid coverage begins
- when it ends

## Section 4 — Actions
- Continue to payment link
- Back

### Important rule
The resulting billing truth should become an actual invoice/prepay order record, not just a front-end quote.

---

# Full Screen Contract — 5) Overdue / Blocked Merchant Banner

## Surface
- merchant admin layout / dashboard shell / billing page
- optionally also on key merchant pages if billing state is risky or blocked

## Purpose
Clearly warn merchants about unpaid subscription billing and checkout consequences.

## Required states
At minimum:
- payment due soon
- past due but still inside grace
- checkout blocked after grace
- billing override active

### Example merchant messages
- `Your subscription invoice is due soon. Please pay before {date} to avoid checkout interruption.`
- `Your subscription is past due. Checkout will be blocked after {date} if payment is not received.`
- `Checkout is currently blocked because your subscription is overdue.`
- `A billing override is active temporarily. Please pay your invoice to avoid future checkout interruption.`

### Important rule
These banners must be truthful and derived from actual subscription/invoice/override state.

---

# Full Screen Contract — 6) Checkout Blocking Message (Billing)

## Surface
- storefront checkout entry point / checkout submit flow when store is blocked due to billing

## Purpose
Prevent customer checkout when merchant billing is overdue beyond grace, while leaving browsing behavior aligned with your locked platform rules.

## Required behavior
If billing block applies:
- storefront browsing may still be allowed if that is your locked rule
- checkout must be blocked
- message must be clear and generic enough for customers

### Suggested customer-facing message
- `Checkout is temporarily unavailable for this store.`

Do not expose merchant billing details to customers.

### Merchant-facing truth
Merchant admin should separately see the real reason:
- overdue subscription
- grace ended
- billing block active

---

# Billing Lifecycle / Engine Rules

## Trial
- trial begins when store subscription starts
- trial ends after 7 days
- merchant must see trial end clearly

## Intro
- intro applies for the first 3 months after trial
- pricing for intro invoices must use intro rate
- merchant must understand that intro pricing is temporary

## Standard
- standard pricing begins after intro period completes
- future invoices use standard rate

## Invoice generation
- invoices must be generated with stable identity and stable payment link truth
- invoice states must be queryable
- overdue detection must use due dates and grace logic

## Grace / checkout block
- after invoice due date, merchant may enter past-due state
- after grace ends, checkout block must activate unless a billing override is active
- block behavior must remain separate from customer payment logic

## Prepay
- prepay purchase must extend or cover future billing periods predictably
- discounts must be snapshotted on the prepay record/invoice truth
- do not create ambiguous overlapping coverage

---

# Merchant-Friendly Billing Status Mapping

Merchant-facing labels should be understandable and may include:

- Trial active
- Intro pricing active
- Standard billing active
- Invoice unpaid
- Past due
- Checkout blocked
- Billing override active
- Paid / current

These should map from structured subscription and invoice truth, not ad hoc UI logic.

---

# Platform / Finance Separation Rules

This milestone is merchant billing, not customer payment finance.

Therefore:

Do not mix subscription billing UI into:
- merchant Finance ledger for customer orders
- order payment section
- customer order payments

Subscription billing must have its own merchant billing area.

---

# Suggested Definition of Done

M9 is complete when:

1. merchant has a billing overview page
2. trial / intro / standard ladder is represented clearly
3. subscription invoices are generated and visible
4. invoice detail works
5. stable payment link is shown for unpaid invoice
6. prepay 3/6/12 flow exists
7. overdue banners are visible truthfully
8. checkout block after grace is enforced truthfully
9. billing overrides can be reflected in effective merchant-facing state
10. tests pass
11. no unrelated milestone drift occurs

---

# Deferred / Later

These remain later:
- platform-owner full billing operations console
- notification template editor and billing reminder template management
- advanced analytics around billing
- dunning automation sophistication beyond current required behavior
- multi-plan merchandising beyond the current ladder
- full owner-side override management UI if not required in this milestone

Those belong to later milestones such as M10/M11/M12.
