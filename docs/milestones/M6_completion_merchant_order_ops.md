# M6 Completion Patch — Merchant Order List + Order Detail + Payment Ops Truth

## Goal
Complete the missing merchant-facing operational order UI that is implied by M6 but not yet fully surfaced in merchant admin.

This patch is still **M6 work**.
It is not a new milestone number.
It exists to complete the operational merchant order layer for:

- order list
- order detail
- payment status visibility
- payment attempt visibility
- expired / unpaid / paid operational handling
- retry / new payment link flow visibility
- inventory reservation release / consume truth in the merchant order lifecycle

This patch must sit on top of the already-built:
- M6A payment core
- M6B Xendit adapter
- M6.5 merchant payment settings + domains
- M6C wallet / payout / finance
- M6.6/M6.7/M6.8 managed onboarding layers

It must not redesign them.

---

## Why this patch exists

The build plan says M6 includes:
- Orders
- Customer Payments
- Webhooks
- Finance Ledger
with:
- order creation
- inventory reservations
- hosted payment redirect
- payment attempts
- webhook handling
- paid/expired logic
- payment retry/update-order flow
- merchant Finance ledger UI. :contentReference[oaicite:2]{index=2}

Most of the backend/payment architecture is already in place.
But the merchant still needs the actual operational order surfaces to use those flows correctly.

Without this patch:
- merchant cannot manage orders comfortably
- payment retry/update-order flow is hidden or fragmented
- order/payment information is not centralized in the merchant order UI
- inventory reservation correctness exists in backend logic but is not reflected clearly in the operational order lifecycle

This patch fixes that.

---

## In Scope

### Merchant-facing order operations UI
- merchant order list
- merchant order detail
- payment section inside order detail
- payment attempt visibility
- unpaid / expired / paid visibility
- retry / new payment link action where allowed
- link from order detail to finance/payment truth where useful

### Inventory reservation operational truth
- show reservation state / stock hold context clearly enough for merchant operations
- preserve release-on-expiry / consume-on-paid correctness
- ensure merchant order operations do not break reservation truth

### Payment lifecycle operational truth
- current payment status
- latest visible attempt
- paid timestamp
- expiry timestamp/countdown if relevant
- retry availability where allowed
- expired payment handling in merchant admin context

---

## Out of Scope

Do not implement in this patch:
- fulfillment statuses
- manual tracking
- packing slip
- address label
- returns/refunds UI
- shipping settings redesign
- finance ledger redesign
- broad admin redesign
- customer-facing order UI redesign
- advanced analytics/reporting

Those belong to later completion of M7 and M8.

---

## Locked Principles

### 1. This is still M6
Do not relabel this as M9 or another new milestone.
This is completing the merchant order-ops surface implied by M6.

### 2. Merchant order UI must reflect internal payment truth
Do not expose raw provider states directly.
Merchant sees clear operational statuses derived from internal payment core state.

### 3. Inventory reservation truth must remain correct
Operational order screens must not introduce shortcuts that corrupt:
- reservation creation
- reservation release on expiry/cancel
- reservation consumption on payment success

### 4. Payment retry must remain safe
Retry/new payment link flow must continue using:
- same order
- same intent where appropriate
- new payment attempt
and must not rewrite history destructively.

### 5. Historical order truth must stay snapshotted
Order detail should show snapshot data, not mutable live catalog assumptions.

---

# Operational Inventory Reservation Rules

This patch must explicitly preserve and surface the order-side implications of inventory reservations.

## Backend truth that must remain true
- reservations are created when order is created
- reservations are released when payment attempt/order expires or order is canceled according to business rules
- reservations are consumed when payment is successfully confirmed
- stock_on_hand is reduced on successful payment confirmation
- retry/new payment link reuses the order and should not corrupt reservation rows
- if stock is no longer available when retrying after expiry, the system must not fake success

These rules are already aligned with your payment architecture notes and build plan direction. 

## Merchant-facing truth required in this patch
The merchant order UI does not need to become an inventory dashboard, but it must show enough order-side truth to avoid confusion.

At minimum, the merchant should be able to understand:
- whether the order is awaiting payment
- whether stock is still reserved
- whether payment expired
- whether the order is paid and the reservation has been consumed into stock deduction
- whether retry/new payment link is still possible

---

# Full Screen Contract — 1) Merchant Orders List

## Route
- `/admin/orders`

## Purpose
This is the merchant-facing operational list of all store orders.

It should answer:
- what orders exist
- which orders need attention
- which orders are unpaid / expired / paid
- what payment state each order is in
- how to open the order detail quickly

## Page type
- Filament admin page
- merchant admin shell
- Filament table/actions/filters/badges
- not storefront

## Heading
- Title: Orders
- Subtitle: Review and manage customer orders for your store.

## Required section order
1. summary actions / filters
2. orders table
3. empty state if needed

## Summary / filters area
Support at minimum:
- search by order number
- payment status filter
- order status filter
- date range filter if reasonable
- customer keyword search if practical

### Suggested quick filters / tabs
- All
- Unpaid
- Awaiting payment
- Expired
- Paid
- Refunded / partially refunded later if already visible in internal order/payment state

## Orders table columns
At minimum:
- Order
- Date
- Customer
- Payment status
- Order status
- Fulfillment status placeholder/base value
- Total
- Action

### Column details

#### Order
Show:
- order number
- secondary short reference if useful

#### Date
Show:
- created at

#### Customer
Show snapshot data such as:
- customer name
- email or phone secondary if useful

#### Payment status
Use merchant-friendly internal mapping such as:
- Unpaid
- Awaiting Payment
- Payment Expired
- Paid
- Partially Refunded
- Refunded

This should come from internal order/payment projection, not raw provider wording. 

#### Order status
Show current order lifecycle state.
Keep it consistent with your existing order model.

#### Fulfillment status placeholder/base value
Even though full fulfillment belongs to M7, the orders list may still show base state such as:
- Unfulfilled

Do not implement full fulfillment operations in this patch.

#### Total
Show order total snapshot.

#### Action
At minimum:
- View

## Empty state
If no orders exist:
- Title: `No orders yet`
- Subtitle: `Customer orders will appear here once your store starts selling.`

---

# Full Screen Contract — 2) Merchant Order Detail

## Route
- `/admin/orders/{order}`

## Purpose
This is the merchant-facing operational detail page for one order.

It must centralize:
- customer/order snapshot
- item lines
- totals
- shipping snapshot
- payment section
- retry/new payment link availability
- enough reservation/payment truth for safe merchant operations

## Heading
- Title: `Order {number}`
- Subtitle: operational summary line showing date and current merchant-friendly state

## Required section order
1. top summary card
2. customer snapshot
3. order items
4. totals summary
5. shipping summary
6. payment section
7. inventory reservation / stock hold note
8. finance/payment linkage
9. actions

---

## Section 1 — Top summary card

Show:
- order number
- created date/time
- payment status
- order status
- fulfillment status base state
- total amount

### Important rule
Status badges must be merchant-friendly and internally accurate.

---

## Section 2 — Customer snapshot

Show:
- customer name snapshot
- email snapshot
- phone/WhatsApp snapshot if available

Do not rely on mutable customer profile data only if order snapshot data exists.

---

## Section 3 — Order items

Show:
- item name snapshot
- variant snapshot
- SKU snapshot if available
- quantity
- unit price snapshot
- line total snapshot

### Important rule
Use order-item snapshot data, not live product names/prices as primary display truth.

---

## Section 4 — Totals summary

Show at minimum:
- items subtotal
- discount if applied
- shipping
- total

If discount snapshot exists, show it clearly.
Keep this aligned with your checkout/order snapshot truth.

---

## Section 5 — Shipping summary

Show:
- shipping address snapshot
- selected shipping service snapshot
- courier/service
- ETA if stored
- shipping amount

This stays read-only in this M6 patch.
Do not drift into full shipment operations yet.

---

# Full Screen Contract — 3) Payment Section Inside Order Detail

## Purpose
This is one of the most important sections of the patch.

It should let merchant understand:
- whether the customer still needs to pay
- whether the payment has expired
- whether the order is paid
- whether retry/new payment link is available
- what the latest payment attempt is doing

## Section title
`Payment`

## Required information
Show at minimum:
- current payment status
- latest payment attempt status if relevant
- payment method if known
- payment amount
- paid timestamp if paid
- expiry timestamp / expired note if unpaid-expired
- latest visible payment reference summary if useful
- whether retry/new payment link is available

### Merchant-friendly state examples
- Awaiting Payment
- Payment Expired
- Paid
- Partially Refunded
- Refunded

### Important rule
Do not dump raw Xendit/provider status strings directly.

---

# Full Screen Contract — 4) Payment Attempt / Retry Detail

## Purpose
Provide operational detail about payment attempts relevant to the order.

## Required information
At minimum:
- latest active or latest relevant payment attempt
- attempt status
- expiry time if pending
- whether superseded/expired attempts exist as history/context
- clear note that retry creates a new payment attempt on the same order, not a new order

### Optional helpful display
- payment attempt history list/table if already easy to support safely
- created at
- expired at
- paid at

### Important rule
Merchant should not be confused into thinking each retry is a separate order.

---

# Full Screen Contract — 5) Retry / Generate New Payment Link Action

## Purpose
Expose the M6 retry/update-order capability clearly and safely.

## Allowed state
Show this action only when business rules allow it, for example:
- unpaid
- latest attempt expired
- order still payable
- stock still sufficient if your backend supports reactivation only when stock is available

## Action label
Use merchant-friendly language such as:
- `Generate new payment link`

## Behavior
On action:
- do not create a new order
- reuse the same order
- reuse the same payment intent if that is your architecture
- create a new payment attempt
- preserve old attempts as history
- only proceed if stock/reservation rules still allow it

## Important merchant note
Show a clear note if retry is not possible due to stock issues or order state.

---

# Full Screen Contract — 6) Inventory Reservation / Stock Hold Note

## Purpose
Make the reservation/stock truth visible enough for operations without becoming a full stock dashboard.

## Section title
`Stock reservation`

## Required behavior
Show a small operational note derived from internal truth, such as:

- `Stock is reserved while payment is pending.`
- `The reservation was released after payment expired.`
- `Stock was consumed when payment was confirmed.`

### Important rule
Do not expose raw internal reservation row jargon.
Keep it merchant-friendly but truthful.

### If retry is blocked due to stock
Show a clear note such as:
- `A new payment link cannot be generated because the reserved stock is no longer available.`

This is especially important for M6 operational truth.

---

# Full Screen Contract — 7) Finance / Payment Linkage Section

## Purpose
M6 explicitly includes merchant Finance ledger UI, so order detail should connect to that truth.

## Section title
`Payment summary`

## Required behavior
Show:
- payment amount
- payment status
- transaction summary if payment succeeded
- optional link to related finance ledger entry / finance page

### Important rule
This section should help merchant understand the financial/payment state of the order, not duplicate the full finance ledger.

---

# Full Screen Contract — 8) Merchant Order Actions

## Actions to support in this patch
At minimum:
- Back to Orders
- Generate new payment link (when allowed)

Do not add fulfillment/printing actions yet in this patch.
Those belong to the remaining M7 work.

---

# Payment / Order State Truth Rules

## Merchant-facing payment mapping
Order/payment presentation should continue to follow internal state mapping rather than raw provider wording.

Examples:
- UNPAID -> Unpaid
- PAYMENT_PENDING -> Awaiting Payment
- UNPAID_EXPIRED -> Payment Expired
- PAID -> Paid
- PARTIALLY_REFUNDED -> Partially Refunded
- REFUNDED -> Refunded 

## Retry truth
- Retry/new payment link must create a new attempt
- old attempts remain historical
- old attempts must not be overwritten
- intent remains payable unless business rules cancel the order. :contentReference[oaicite:6]{index=6}

## Reservation truth
- reservation exists while payment pending
- reservation release must happen on expiry/cancel according to business rule
- reservation consumption must happen on paid confirmation
- merchant UI must reflect that operationally

---

# Inventory Reservation Correctness Checklist For This Patch

This patch must explicitly verify that the order operations flow still preserves:

1. reservation exists after order creation when payment is pending
2. reservation is not consumed just because payment attempt exists
3. reservation is released on expiry/cancel according to business rules
4. reservation is consumed on successful payment confirmation
5. retry/new payment link does not duplicate or corrupt reservation logic
6. retry fails safely when stock is no longer available
7. merchant order UI reflects these outcomes truthfully

---

# Suggested Definition of Done

This M6 completion patch is complete when:

1. merchant has an orders list page
2. merchant has an order detail page
3. merchant can see payment status clearly on the order
4. merchant can see latest payment attempt / expiry context clearly
5. merchant can generate a new payment link when business rules allow
6. merchant can understand reservation/stock hold truth at an operational level
7. order detail links clearly enough to finance/payment truth
8. inventory reservation release / consume behavior remains correct
9. tests pass
10. no unrelated milestone drift occurs

---

# Deferred / Later

These remain later:
- fulfillment statuses
- tracking input
- packing slip
- address label
- returns/refunds UI
- advanced order analytics
- advanced support tooling

Those belong to remaining M7/M8 work.
