# M8 Completion Patch — Returns + Refunds + Restock Toggle

## Goal
Complete the missing post-purchase merchant operations that belong to M8.

This patch is still **M8 work**.
It is not a new milestone number.

This patch must add the remaining M8 scope implied by the build plan:

- returns list
- create return flow
- refund section
- automatic/manual refund handling
- restock toggle

This patch must sit on top of the already-built:
- M6 payment core
- M6 merchant order operations surfaces
- M6C wallet / payout / finance
- M7 shipping / fulfillment / printing
- M8 discounts system

It must not redesign them.

---

## Why this patch exists

The build plan explicitly says **M8 = Discounts + Returns / Refunds** and lists:
- discounts UI
- checkout discount engine
- **returns list/create flow**
- **refund section with auto/manual modes**
- **restock toggle** 

The discounts half is already completed:
- merchant discount admin
- checkout coupon flow
- order discount snapshots. 

The missing remainder is the merchant-facing post-purchase operations layer:
- returns
- refunds
- restock decisions

Without this patch:
- merchant cannot record returned items in a structured way
- merchant cannot process/reflection refund intent from the order UI
- restock vs non-restock return handling is not operationally visible
- “Post-purchase ops” is not truly complete, even though the build plan says M8 should be that point. 

This patch fixes that.

---

## In Scope

### Merchant-facing returns operations
- returns list
- return detail
- create return from order
- return item rows
- reason and notes
- return status visibility
- restock toggle per return or per return-item according to chosen implementation

### Merchant-facing refund operations
- refund section inside order detail and/or return detail
- request refund flow
- automatic refund path for supported provider/payment methods
- manual refund path for unsupported methods
- refund status visibility
- refund linkage to internal payment/refund truth

### Inventory/post-purchase truth
- returned quantity tracking
- prevent over-returning beyond purchased quantity
- restock toggle must affect inventory truth correctly
- if non-restock, do not increase sellable stock

---

## Out of Scope

Do not implement:
- customer self-service returns portal
- customer-facing “request return” flow
- advanced RMA workflow
- multi-step warehouse inspection workflow
- exchange workflow
- store credit system
- complex partial multi-refund orchestration beyond the MVP-safe internal flow
- finance redesign
- broad admin redesign
- analytics/reporting redesign

Those can come later.

---

## Locked Product Rules

### 1. This is still M8
Do not relabel this as M9 or another new milestone number.
This is the missing post-purchase half of M8.

### 2. Merchant-admin-managed returns in MVP
The merchant creates/manages returns in admin.
Customer self-initiation remains later/future.

### 3. Restock toggle is required
Return handling must explicitly support a restock decision.
Returned items must not always silently go back into sellable stock.

### 4. Refunds must respect payment/refund architecture
This patch must sit on top of the existing refund/payment-core model.
Do not bypass internal refund truth with ad hoc UI-only logic.

### 5. Auto/manual refund modes
Your build plan and payment architecture already support the idea that some refunds can be automatic/provider-backed while others may remain manual depending on the payment method/provider capability. The merchant UI must reflect that operationally, not pretend everything is automatic. 

### 6. Order snapshot truth must remain primary
Return/refund UI should operate on order item snapshots and transaction/refund truth, not mutable live product/pricing state as primary display truth.

---

# Payment / Refund Architecture Alignment Rules

This patch must align with the existing payment/refund architecture you already locked.

Your payment docs already define refund state progression such as:
- REQUESTED
- PENDING
- SUCCEEDED
- FAILED
with webhook/provider finalization behavior. 

Therefore, this patch must not introduce a fake simplified refund model that ignores that lifecycle.

## Required refund operational truth
Merchant-facing UI must clearly distinguish:
- refund requested
- refund pending/processing
- refund succeeded
- refund failed
- manual refund recorded

### Important rule
Do not imply that:
- a refund request means money is already back with the customer
- provider-confirmed refund instantly means the customer’s bank/account statement has already updated

Merchant wording should remain operational and accurate.

---

# Required Data / Entity Expectations

## 1) returns
Create or complete a structured returns table.

Suggested fields:
- `id`
- `store_id`
- `order_id`
- `return_number`
- `status`
- `reason`
- `notes`
- `created_by_user_id`
- `requested_at` nullable
- `processed_at` nullable
- `closed_at` nullable
- timestamps

### Suggested merchant-friendly statuses
- Open
- Processing
- Completed
- Canceled

You may map these to internal enums, but merchant wording must stay clear.

---

## 2) return_items
Create or complete return item rows.

Suggested fields:
- `id`
- `return_id`
- `order_item_id`
- `quantity`
- `reason` nullable
- `notes` nullable
- `restock_to_sellable` boolean
- `processed_at` nullable
- timestamps

### Important rules
- quantity cannot exceed purchased quantity minus already returned quantity
- order item linkage must remain explicit
- restock decision must be explicit
- if item condition buckets exist later, that can extend this; MVP only needs the restock toggle truth

---

## 3) refunds
You already have the core refund architecture in payment/finance work. This patch should use it, not replace it. 

Ensure the merchant-facing UI can create or reflect refund rows with at minimum:
- refund number
- requested amount
- approved amount if used
- succeeded amount
- status
- reason
- notes
- timestamps

### Important rule
The UI should connect to the internal refund entity and status lifecycle, not invent separate merchant-only refund records.

---

# Full Screen Contract — 1) Returns List

## Route
- `/admin/returns`

## Purpose
This is the merchant-facing list of return records.

It should answer:
- what returns exist
- which returns are open
- which returns are being processed
- which returns are completed/canceled
- how to open return detail quickly

## Page type
- Filament admin page
- merchant admin shell
- Filament table/actions/filters/badges
- not storefront

## Heading
- Title: Returns
- Subtitle: Review and manage returned items and related refund actions.

## Required section order
1. summary actions / filters
2. returns table
3. empty state if needed

## Summary actions / filters
Support at minimum:
- return number search
- order number search if practical
- status filter
- date range if practical

Primary action:
- returns are generally created from an order
- therefore a global `Create return` button is optional, but if present it must require selecting an order
- simplest MVP: encourage creation from order detail instead

## Returns table columns
At minimum:
- Return
- Order
- Date
- Status
- Items
- Refund status summary
- Action

### Column details
#### Return
Show:
- return number

#### Order
Show:
- order number

#### Date
Show:
- created at

#### Status
Merchant-friendly badges:
- Open
- Processing
- Completed
- Canceled

#### Items
Show:
- item count / total returned quantity summary

#### Refund status summary
Show concise status summary such as:
- No refund
- Refund requested
- Refund pending
- Refund succeeded
- Refund failed
- Manual refund recorded

#### Action
At minimum:
- View

## Empty state
- No returns yet
- Returned items and refund operations will appear here.

---

# Full Screen Contract — 2) Create Return From Order

## Route
Suggested:
- `/admin/orders/{order}/returns/create`

## Purpose
Allow merchant to create a return from an existing order.

This is the primary creation flow for M8.

## Heading
- Title: Create return
- Subtitle: Select the returned items and decide whether they should be restocked.

## Required section order
1. order summary
2. return items selection
3. return details
4. refund section entry
5. review/actions

---

## Section 1 — Order summary
Show:
- order number
- order date
- customer snapshot
- payment status
- fulfillment status
- basic totals summary if helpful

This gives the merchant context.

---

## Section 2 — Return items selection
This is the most important section.

For each eligible order item, show:
- item name snapshot
- variant snapshot
- purchased quantity
- already returned quantity
- remaining returnable quantity
- return quantity input
- restock toggle
- optional per-item reason/notes if supported

### Required rules
- return quantity cannot exceed remaining returnable quantity
- zero quantity means item not included
- at least one item with non-zero return quantity is required to create return
- restock toggle must be explicit for returned items

### Restock toggle wording
Merchant-friendly label:
- `Restock this item`

Helper text:
- `Turn this on if the returned item should go back into sellable stock.`

If item condition/damaged-state is not implemented yet, do not fake it.
Keep the restock choice simple and explicit.

---

## Section 3 — Return details
Fields:
- Return reason
- Internal notes

### Helper text
- Return reason: customer-facing/business-facing short reason
- Internal notes: staff-only notes for handling this return

---

## Section 4 — Refund section entry
This section should ask whether merchant wants to:
- create return only
- or create return and proceed with refund handling

### Suggested controls
- Refund now / create refund request
- Handle refund later

### Important rule
Do not force refund at return creation if merchant wants to record return first and process refund later.

---

## Section 5 — Review / actions
Actions:
- Create return
- Create return & continue to refund
- Cancel / Back

---

# Full Screen Contract — 3) Return Detail

## Route
- `/admin/returns/{return}`

## Purpose
Provide the merchant a single operational detail page for one return.

## Heading
- Title: Return {number}
- Subtitle: Review returned items, restock decisions, and refund progress.

## Required section order
1. top summary
2. linked order summary
3. returned items
4. return notes/reason
5. refund section
6. actions

---

## Section 1 — Top summary
Show:
- return number
- status
- created date
- processed/closed date if relevant

## Section 2 — Linked order summary
Show:
- order number
- customer snapshot
- payment status

Include action:
- View order

## Section 3 — Returned items
Show for each returned item:
- item snapshot
- variant snapshot
- returned quantity
- restock toggle result / restock status
- per-item reason/notes if used

## Section 4 — Return notes / reason
Show:
- reason
- notes

## Section 5 — Refund section
This should summarize refund state linked to this order/payment truth.

Show:
- whether refund exists
- refund amount
- refund status
- refund mode (automatic/manual)
- timestamps where relevant

Include action if appropriate:
- Request refund
- Record manual refund
- View refund detail (if using separate refund page or section)

## Section 6 — Actions
Depending on state:
- Continue processing
- Mark completed
- Cancel return
- Request refund
- Back to returns

---

# Full Screen Contract — 4) Refund Section on Order Detail

## Route
- inside `/admin/orders/{order}`

## Purpose
Because merchant operational work often starts from order detail, order detail should include a refund section or post-purchase section that links to return/refund truth.

## Section title
`Refunds`

## Required information
Show:
- refund status summary
- total refunded amount if any
- latest refund request/status if any
- whether the payment method supports automatic/provider refund path or only manual handling in current system logic

### Important rule
Do not imply all payment methods support automatic refund if they do not.

## Actions
At minimum:
- Create return
- Request refund
- Record manual refund
- View related return / refund

---

# Full Screen Contract — 5) Refund Request Flow

## Route
Suggested:
- `/admin/orders/{order}/refunds/create`
or integrated form from order detail / return detail

## Purpose
Allow merchant to initiate a refund operationally.

## Heading
- Title: Refund
- Subtitle: Choose how much to refund and how it should be handled.

## Required section order
1. transaction/payment summary
2. refund amount
3. refund mode
4. reason/notes
5. review/actions

---

## Section 1 — Transaction/payment summary
Show:
- order number
- payment status
- paid amount
- already refunded amount
- remaining refundable amount
- payment method

### Important rule
Refund request amount must not exceed refundable amount according to your internal rules.

---

## Section 2 — Refund amount
Field:
- refund amount

Validation:
- positive
- not greater than remaining refundable amount

---

## Section 3 — Refund mode
Merchant-facing modes:
- Automatic refund
- Manual refund

### Important rule
Only show Automatic refund if the current payment method/path supports provider-backed automatic refund in your current architecture.

If not supported:
- show Manual refund only
or
- show Automatic disabled with clear explanation

### Merchant helper text
- Automatic refund: `The system will request the refund through the payment provider.`
- Manual refund: `You will refund the customer outside the system and record it here.`

---

## Section 4 — Reason / notes
Fields:
- Reason
- Internal notes

---

## Section 5 — Review / actions
Actions:
- Submit refund request
- Record manual refund
- Cancel / Back

### Important rule
Do not mark refund as succeeded immediately just because merchant clicked request if the path is provider-backed and asynchronous.

---

# Full Screen Contract — 6) Manual Refund Recording

## Purpose
Allow merchant to record a refund that happened outside the provider-supported automatic path.

## Required information
Capture:
- refund amount
- reason
- notes
- optional reference / transaction note

### Merchant-friendly result
Status examples:
- Manual refund recorded
or
- Refunded (manual)

### Important rule
Manual refund must still connect to the internal refund truth and finance/refund lifecycle cleanly enough that later reporting is consistent.

---

# Full Screen Contract — 7) Restock Toggle Operational Truth

## Purpose
Make the restock decision visible and effective.

## Required behavior
When a returned item has:
- `Restock this item = true`
then inventory should be returned to sellable stock according to your stock model.

When:
- `Restock this item = false`
then inventory should not be returned to sellable stock.

### Important rule
Do not silently restock all returns.
Do not silently ignore restock choice.

### Merchant-facing truth
The return detail should make it obvious which items were restocked and which were not.

---

# Inventory / Return Correctness Rules

This patch must explicitly preserve:

1. cannot return more quantity than was purchased minus already returned
2. refund amount cannot exceed safe refundable amount
3. return creation does not by itself lie about refund completion
4. automatic/provider refunds remain asynchronous where the architecture says so
5. manual refunds remain explicit manual records
6. restock toggle changes inventory truth appropriately
7. return/refund UI uses order/payment snapshot truth, not mutable live catalog/payment assumptions

---

# Merchant-Friendly Status Mapping

## Return statuses
Merchant-facing:
- Open
- Processing
- Completed
- Canceled

## Refund statuses
Merchant-facing examples:
- No refund
- Refund requested
- Refund pending
- Refund succeeded
- Refund failed
- Manual refund recorded

These should map from internal refund state truth without dumping raw provider jargon.

---

# Suggested Definition of Done

This M8 completion patch is complete when:

1. merchant has a returns list
2. merchant can create a return from an order
3. merchant can choose returned quantities safely
4. merchant can use a restock toggle explicitly
5. merchant can view return detail
6. merchant can request refund or record manual refund
7. refund section reflects automatic/manual truth correctly
8. refund status is shown clearly
9. inventory restock behavior follows the toggle correctly
10. tests pass
11. no unrelated milestone drift occurs

---

# Deferred / Later

These remain later:
- customer self-service return request flow
- exchanges
- deep warehouse inspection workflow
- store credit
- advanced returns analytics
- complex refund orchestration dashboards

Those belong later.
