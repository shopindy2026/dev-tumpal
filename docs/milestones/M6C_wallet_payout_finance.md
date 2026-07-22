# M6C Wallet / Payout / Finance

## Goal
Implement the merchant-facing and platform-admin-facing operational finance layer on top of the already-built payment core and Xendit adapter.

This milestone makes money movement visible and actionable inside admin while preserving the existing architecture:

Storefront/Admin -> Payment Core -> Xendit Adapter -> Background Jobs / Finance Operations

This milestone must not redesign:
- the payment core from M6A
- the Xendit adapter from M6B
- the merchant payment onboarding flow from M6.5

Instead, it must sit on top of them.

---

## What M6C solves
Before M6C, the system already has:
- payment intents
- payment attempts
- transactions
- refunds
- merchant wallets
- wallet ledger entries
- payout requests
- webhook inbox
- Xendit adapter
- merchant payment onboarding/settings

But merchants still do not have the full operational finance surfaces to:
- see wallet balances clearly
- understand pending vs available funds
- request payouts through a real admin flow
- see transaction / refund / payout movements in a finance ledger
- understand refund impact on wallet
- understand hold / manual-review / negative-balance scenarios

M6C completes that layer.

---

## In Scope

### Merchant-facing finance surfaces
- wallet overview page
- finance ledger page
- payout request create flow
- payout request detail/status visibility
- merchant-friendly balance explanations
- merchant-friendly refund finance visibility
- hold/manual-review visibility if surfaced

### Platform/admin operational finance wiring
- platform approval/execution path for payout requests
- provider-backed payout execution through existing M6B adapter path
- pending -> available release automation
- provider-confirmed refund wallet/ledger effects
- negative balance handling after payout/refund scenarios
- richer reconciliation/recovery support on top of existing webhook/reconcile foundations

### Projection / visibility rules
- merchant sees platform fee only
- customer still sees no fee breakdown
- merchant-facing balances and finance rows must derive from internal source-of-truth entities
- raw provider terminology must not be dumped directly into merchant UI

---

## Out of Scope

Do not implement:
- storefront finance UI
- customer-facing payout/refund self-service UI
- full advanced risk operations dashboard
- full platform accounting/export suite unless explicitly needed
- subscription billing redesign
- unrelated merchant admin redesign
- multi-provider finance abstraction beyond existing adapter boundaries
- advanced BI dashboards beyond the finance surfaces required here

---

## Locked Rules

### Source of truth
- `wallet_ledger_entries` is immutable source of truth
- `merchant_wallets` is snapshot/cache only
- `orders.payment_status` remains projection only
- `transactions` remain finalized accounting objects

### Wallet posting / release
- successful payment posts to `pending_balance`
- settlement remains metadata/reconciliation only
- release to `available_balance` uses transaction snapshot fields and wallet policy
- release must not depend solely on mutable current store policy
- release must not depend solely on settlement timing

### Merchant visibility
- merchant sees platform fee only
- customer sees no fee breakdown
- merchant must understand the difference between pending, available, on hold, withdrawn, and net balance

### Payout workflow
- merchant/store admin can request payout
- platform admin is final approver and executor in MVP
- payout request creation does not mean payout completed
- provider-side payout execution must be reflected back into internal payout status and wallet/ledger state

### Refund workflow
- merchant/store admin can request refund
- platform admin approves/executes in MVP
- final wallet/ledger impact follows provider-confirmed refund outcome
- provider-confirmed refund may occur before the end customer sees bank/account reflection
- refund can create negative balance situations if funds were already withdrawn

### Hold / manual-review
- `on_hold` and `manual_review` states remain valid parts of the finance model
- they may be surfaced to merchants in a controlled, understandable way

---

## Full Screen Contract — 1) Merchant Wallet Overview

## Route
- `/admin/finance/wallet`

## Page type
- Filament admin page
- merchant admin shell
- Filament-native sections/cards/badges/actions
- not storefront
- not custom mini-dashboard styling

## Heading
- Title: Wallet
- Subtitle: View your store balances and understand when funds become available.

## Required section order
1. top wallet summary
2. balance explanations
3. payout readiness section
4. recent finance activity preview
5. support / next steps

## Top wallet summary
Show merchant-facing balance cards/rows for:
- Pending balance
- Available balance
- On hold balance
- Withdrawn balance
- Net balance

### Rules
- all amounts are store-scoped
- `merchant_wallets` snapshot is acceptable for read UI
- values must still be explainable by ledger
- use merchant-friendly wording

### Helper copy guidance
- Pending balance: funds received from customer payments that are not yet available for payout
- Available balance: funds that are ready to be paid out
- On hold balance: funds temporarily held for review or policy reasons
- Withdrawn balance: funds already paid out
- Net balance: overall balance position after all wallet movements

## Balance explanations section
### Title
`How your balances work`

Explain clearly:
- payments first enter pending
- pending becomes available based on release rules
- refunds and holds may affect wallet movement
- withdrawn represents completed payouts
- on hold may apply for manual review or policy reasons

Do not dump internal raw enum names without explanation.

## Payout readiness section
### Title
`Payout readiness`

Show:
- available amount
- whether merchant can request payout
- whether payout requests are manual approval in MVP
- clear status if payout is blocked, such as:
  - no available balance
  - payment account not active
  - pending review/hold issues
  - billing/platform restriction if such rules are later wired

Primary action:
- `Request payout`

If blocked:
- action disabled or replaced with explanation text

## Recent finance activity preview
### Title
`Recent activity`

Show a preview list/table of latest wallet/finance movements such as:
- payment received
- pending released
- payout requested
- payout completed
- refund processed
- hold applied/released

Include link/action:
- `View full finance ledger`

## Support / next steps
Explain:
- payout requests are approved manually in MVP
- refunds can affect wallet balances
- contact support if funds appear stuck longer than expected

## Mobile behavior
- cards stack cleanly
- balance labels remain readable
- action buttons remain visible
- recent activity preview stacks safely

---

## Full Screen Contract — 2) Merchant Finance Ledger

## Route
- `/admin/finance/ledger`

## Purpose
Give the merchant a readable finance history across transactions, releases, payouts, refunds, and holds.

## Heading
- Title: Finance
- Subtitle: Review payment, payout, refund, and balance movements for your store.

## Required sections
1. summary filters area
2. finance ledger table
3. empty state if needed

## Summary / filters area
Provide merchant-friendly filters such as:
- date range
- type
- status
- keyword / reference search if practical

### Suggested type filters
- Payments
- Releases
- Refunds
- Payouts
- Holds
- Adjustments if admin adjustments are later surfaced

### Suggested status filters
- Pending
- Completed
- Failed
- On hold
- Manual review

## Ledger table columns
At minimum:
- date/time
- type
- reference
- gross amount if relevant
- platform fee if relevant
- net amount / movement amount
- status
- notes / short description

### Important UI rule
Do not show provider fee as merchant-facing row detail in MVP.
Platform fee is okay.
Internal provider metadata should remain secondary or hidden unless clearly useful.

## Row behavior
Rows should be understandable without raw provider jargon.

Examples:
- Payment received
- Pending funds released
- Refund processed
- Payout requested
- Payout completed
- Funds placed on hold
- Hold released

## Empty state
Example:
- `No finance activity yet`
- `Payment, payout, refund, and balance movements will appear here.`

## Mobile behavior
- table/card stack remains usable
- reference strings wrap safely
- filter controls stack cleanly

---

## Full Screen Contract — 3) Merchant Payout Request Form

## Route
- `/admin/finance/payouts/request`

## Purpose
Allow merchant/store admin to request payout from available balance.

## Heading
- Title: Request payout
- Subtitle: Submit a payout request from your available balance.

## Required section order
1. payout availability summary
2. payout destination details
3. amount section
4. review & submit

## Payout availability summary
Show:
- available balance
- payout processing note
- manual approval note

Helper text:
- `Payout requests are reviewed before funds are sent.`

## Payout destination details
Fields based on payout data model:
- Bank / channel code
- Account holder name
- Account number

### Validation rules
- required
- merchant-friendly field errors
- explain that account holder name should match destination account records

## Amount section
Field:
- amount

Validation:
- required
- numeric
- must be greater than zero
- must not exceed allowed available balance according to current policy
- if reserve/hold logic needs buffer, explain clearly

## Review & submit
Show:
- destination summary
- amount
- note that this is a request, not instant payout

Primary CTA:
- `Submit payout request`

Secondary:
- `Cancel`

## Success behavior
- payout request created
- merchant redirected to payout detail/list
- show status like `Requested`

## Important rule
Do not show payout as completed immediately after request creation.

---

## Full Screen Contract — 4) Merchant Payout Requests List

## Route
- `/admin/finance/payouts`

## Heading
- Title: Payouts
- Subtitle: Review your payout requests and their current status.

## Table columns
- request date
- payout number/reference
- amount
- destination summary
- status
- last update
- action

## Statuses to support
Examples:
- Requested
- Approved
- Processing
- Paid
- Failed
- Rejected
- Canceled

## Actions
- View detail

Primary page action:
- `Request payout`

---

## Full Screen Contract — 5) Merchant Payout Detail

## Route
- `/admin/finance/payouts/{payout}`

## Heading
- Title: Payout
- Subtitle: Review the status and details of this payout request.

## Required sections
1. payout summary
2. destination details
3. status timeline / notes
4. finance impact note

## Payout summary
Show:
- payout number
- amount
- status
- requested date
- processed/completed date if relevant

## Destination details
Show:
- channel/bank code
- account holder name
- account number (masked if appropriate)

## Status timeline / notes
Show key steps:
- requested
- approved
- processing
- paid / failed / rejected

Keep this merchant-friendly.

## Finance impact note
Explain that:
- submitted payout request may reserve funds
- completed payout moves funds into withdrawn
- failed/rejected payout should not remain treated as withdrawn

---

## Full Screen Contract — 6) Platform Admin Payout Approval Surface

## Route
Suggested:
- `/admin/platform/payout-requests`
- `/admin/platform/payout-requests/{payout}`

## Purpose
Allow platform admin to review and execute merchant payout requests.

## Heading
- Title: Payout requests
- Subtitle: Review and process merchant payout requests.

## Required list columns
- store
- payout number
- amount
- status
- requested by
- requested at
- action

## Detail page actions
Depending on state:
- Approve & process
- Reject
- Refresh provider status

## Important rule
Platform approval/execution is the final authority in MVP.
Merchant cannot self-finalize payouts.

---

## Full Screen Contract — 7) Merchant Refund Finance Visibility

## Route
This may be inside:
- `/admin/finance/ledger`
and/or
- existing order detail / refunds sections

## Purpose
Make refund financial impact visible to merchants without turning M6C into a full return-management redesign.

## Required behavior
When refunds are provider-confirmed:
- ledger row appears
- wallet effect is visible
- merchant understands whether available/pending/net changed
- if refund creates hold or negative position, show clear explanation

## Important message rule
Do not imply that provider-confirmed refund means the customer’s bank statement updated instantly.
Use merchant-safe wording.

---

## Full Screen Contract — 8) Hold / Manual Review Visibility

## Route
Can be surfaced on:
- wallet overview
- ledger rows
- payout readiness section

## Purpose
Allow merchant to understand when funds are on hold or manual review is affecting availability.

## Required behavior
If on-hold/manual-review amounts exist:
- show them clearly
- explain that the funds are temporarily unavailable
- do not expose confusing internal-only risk jargon

---

## Backend / Finance Rules for M6C

### Release logic
Release from pending to available must:
- use transaction snapshot fields
- respect `release_mode_snapshot`
- respect `release_delay_days_snapshot`
- respect `requires_manual_review_snapshot`
- set/update `release_status`
- write immutable ledger entries
- update wallet snapshot

### Refund finance effects
Provider-confirmed refunds must:
- update refund state
- write appropriate ledger movement(s)
- update wallet snapshot
- support negative balance scenarios if funds were already paid out

### Negative balance handling
Negative balance must be supported.
Do not hide it by forcing impossible wallet states.

### Payout execution
When platform admin approves/processes payout:
- call existing payout adapter/service path
- persist provider refs
- update payout request state correctly
- write appropriate wallet ledger movements
- update wallet snapshot
- move funds toward withdrawn only on correct finalization path

### Reconciliation
Reconciliation/recovery support should improve here, but this milestone does not require a full analytics/recon dashboard.
It should still support:
- refresh provider status
- safe retry/recovery where needed
- webhook + polling consistency

---

## Official Xendit-aligned rules to preserve

The provider docs support and reinforce these implementation expectations:
- `for-user-id` is used for sub-account payouts through xenPlatform. :contentReference[oaicite:1]{index=1}
- webhook authenticity should be verified with `x-callback-token`. :contentReference[oaicite:2]{index=2}
- refund requests are asynchronous and final status should be checked via webhook/status updates rather than assumed synchronously. :contentReference[oaicite:3]{index=3}
- payout status can be queried later by payout ID, supporting reconciliation/recovery flows. :contentReference[oaicite:4]{index=4}
- Managed sub-accounts may require verification before they can accept payments, which supports the existing merchant status/readiness split from M6.5. :contentReference[oaicite:5]{index=5}

---

## Definition of Done

M6C is complete when:

1. merchant can view wallet balances clearly
2. merchant can view finance ledger clearly
3. merchant can request payout through admin UI
4. platform admin can approve/process payout requests
5. provider-backed payout execution path is wired into final workflow
6. pending -> available release logic is operational
7. provider-confirmed refunds affect wallet/ledger correctly
8. negative balance handling is supported
9. merchant-facing finance messaging is clear and not provider-jargon-heavy
10. tests pass
11. no unrelated milestone drift occurs

---

## Deferred / Later
- advanced finance analytics dashboard
- richer export/reporting tools
- advanced risk review UI
- deeper automated payout/release policies
- multi-provider finance handling
