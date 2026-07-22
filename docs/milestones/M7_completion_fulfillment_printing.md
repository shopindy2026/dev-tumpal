# M7 Completion Patch — Fulfillment + Manual Tracking + Packing Slip + Address Label

## Goal
Complete the missing operational merchant order-fulfillment surfaces that belong to M7.

This patch is still **M7 work**.
It is not a new milestone number.

This patch must add the remaining M7 scope implied by the build plan:

- fulfillment statuses
- manual tracking
- printable packing slip
- printable address label

This patch must sit on top of the already-built:
- M6 order/payment core
- M6 completion merchant order list/detail
- M7 shipping settings/rate/readiness foundation
- existing order shipping snapshot structures

It must not redesign them.

---

## Why this patch exists

Your build plan explicitly says M7 includes:

- shipping settings UI
- RajaOngkir Starter integration
- rate test
- shipping snapshots
- **fulfillment statuses**
- **manual tracking**
- **printable packing slip / address label** 

The shipping settings/rates/readiness part is already done.
The missing remainder is the merchant-side operational shipping execution surface.

Without this patch:
- merchants cannot operationally move an order from unfulfilled to packed/shipped
- merchants cannot save tracking details
- merchants cannot print the packing slip
- merchants cannot print the address label
- “Selling ops become complete” is not yet true, even though the build plan says M7 should be the point where that happens. 

This patch fixes that.

---

## In Scope

### Merchant-facing fulfillment operations
- fulfillment status display on order detail
- fulfillment status update actions
- manual tracking number input
- courier / shipping note input as needed
- shipped timestamp recording
- order shipment summary visibility

### Printing
- printable packing slip
- printable address label
- printer-friendly routes/views/documents
- merchant access from order detail

### Shipment/order data strengthening if needed
- order_shipments model/structure refinement
- printable document generation support
- shipment snapshot visibility

---

## Out of Scope

Do not implement:
- courier pickup booking
- AWB generation from provider
- courier label API booking
- split shipment / partial fulfillment
- multiple shipments per order
- advanced warehouse picking flows
- advanced logistics dashboard
- customer-facing shipment management redesign
- returns/refunds UI
- broad admin redesign

Those belong later.

---

## Locked Product Rules

### 1. Single shipment only in MVP
One order is fulfilled as a single shipment.
Do not implement partial fulfillment.

### 2. Fulfillment status progression
The operational fulfillment path should support:
- Unfulfilled
- Packed / In progress
- Shipped

Packed/In progress is optional in the sense that merchants may go straight to Shipped if product/UX allows, but the state should exist because your earlier locked decisions included:
- `Unfulfilled -> Packed/In progress -> Shipped` as the intended merchant workflow. This was already retained in your project memory and aligns with the fulfillment part of M7.

### 3. Manual tracking is acceptable in MVP
Tracking can be entered manually.
Do not require courier booking integration for this patch.

### 4. Printing is internal printable documents
Packing slip and address label are internal printable merchant documents.
Do not treat them as courier-issued labels.

### 5. Shipping snapshot remains the order truth
Packing slip / label and shipment summary should read from stored order shipping/address snapshots, not mutable customer profile or live provider lookup data.

### 6. This is still M7
Do not expand this into returns/refunds, advanced warehouse flows, or billing/admin tooling.

---

# Required Data / Entity Expectations

## 1) order_shipments
Ensure `order_shipments` is strong enough for the M7 fulfillment patch.

Suggested fields at minimum:
- `id`
- `order_id`
- `status`
- `courier_name`
- `tracking_number`
- `tracking_url` nullable
- `notes` nullable
- `packed_at` nullable
- `shipped_at` nullable
- `created_by_user_id` nullable if useful
- timestamps

### Important rules
- one shipment per order in MVP
- order detail should display shipment truth clearly
- if shipment row is created lazily, the system must still preserve clean operational behavior

---

## 2) printable_documents
Your plan explicitly lists `printable_documents` in M7’s primary tables. 

You may implement this as:
- a real `printable_documents` table
or
- generated-on-demand printable routes/views with stable order snapshot inputs

### Recommendation
For MVP, generated-on-demand printable documents are acceptable **if**:
- the content is based on order snapshots
- print routes are store-scoped and safe
- you do not need persistent revision history

If you choose to implement a real table, suggested fields:
- `id`
- `store_id`
- `order_id`
- `type` (`packing_slip`, `address_label`)
- `payload_json`
- timestamps

---

## 3) order detail snapshot dependency
Printing and shipment display must rely on order snapshot structures such as:
- order items snapshot
- order address snapshot
- order shipping line snapshot

Do not use live product data as the primary printable truth.

---

# Full Screen Contract — 1) Order Detail Fulfillment Section

## Route
- `/admin/orders/{order}`

## Purpose
Extend the existing merchant order detail with fulfillment operations.
This is the main M7 operational UI surface.

## Placement
Add this as a dedicated section inside existing merchant order detail.

## Section title
`Fulfillment`

## Required information
Show at minimum:
- fulfillment status
- shipment status if separated internally
- tracking number if present
- courier name if present
- packed timestamp if present
- shipped timestamp if present

### Merchant-friendly statuses
Support clear statuses such as:
- Unfulfilled
- Packed
- Shipped

If you prefer `In progress` instead of `Packed`, keep it consistent and merchant-friendly.
Do not expose raw internal enums.

---

# Full Screen Contract — 2) Fulfillment Actions on Order Detail

## Purpose
Allow merchant to update fulfillment progression.

## Required actions
At minimum:
- Mark as packed
- Mark as shipped

Optional:
- Revert packed if you have a safe and simple rule
- avoid overbuilding rollback logic unless clearly needed

## Action visibility rules
### Mark as packed
Visible when:
- order is paid
- fulfillment is currently unfulfilled
- order is not already shipped

### Mark as shipped
Visible when:
- order is paid
- fulfillment is unfulfilled or packed
- tracking data requirements are satisfied based on your chosen UX rule

### Important rule
Do not allow unpaid orders to be fulfilled as shipped unless you intentionally support that business rule, which you generally should not for MVP operational safety.

---

# Full Screen Contract — 3) Manual Tracking Entry

## Route
- inside `/admin/orders/{order}` fulfillment section
or
- dedicated lightweight modal/form route if preferred

## Purpose
Allow merchant to enter shipment tracking details manually.

## Required fields
- Courier name
- Tracking number
- Tracking URL (optional)
- Notes (optional)

### Important note
Tracking URL is optional because many merchants may only paste tracking number in MVP.

## Actions
- Save tracking
- Save & mark as shipped
- Cancel

## Behavior
- merchant can save tracking before or while marking shipped
- tracking details become visible on order detail
- order shipment snapshot should remain stable after save

---

# Full Screen Contract — 4) Packing Slip Print

## Route
Suggested:
- `/admin/orders/{order}/print/packing-slip`

## Purpose
Provide a printer-friendly internal packing slip for merchant order packing.

## Page type
- printer-friendly document view
- not normal admin card layout
- minimal clean printable layout
- still store-scoped and authenticated

## Required content
At minimum:
- store name
- order number
- order date
- customer name
- shipping address snapshot
- item list with:
  - item name snapshot
  - variant snapshot
  - quantity
  - SKU snapshot if available
- shipping method snapshot
- optional merchant note area if useful

## Important rule
Do not turn this into an invoice/tax document unless explicitly needed.
This is a packing slip.

## Print behavior
- browser-print friendly
- no unnecessary admin chrome if possible
- predictable margins/spacing

---

# Full Screen Contract — 5) Address Label Print

## Route
Suggested:
- `/admin/orders/{order}/print/address-label`

## Purpose
Provide a printer-friendly internal address label for package labeling.

## Page type
- printer-friendly document view
- compact layout
- minimal admin chrome
- store-scoped and authenticated

## Required content
At minimum:
- recipient name
- recipient phone
- full shipping address snapshot
- postal code
- order number/reference
- optional sender/store summary if your label layout supports it

### Important rule
This is not a courier API label.
It is an internal printable address label.

---

# Full Screen Contract — 6) Orders List Fulfillment Visibility

## Route
- `/admin/orders`

## Purpose
The orders list should now surface enough fulfillment information for operational use.

## Required column update
Ensure orders table includes a visible fulfillment column/state, not just a placeholder.

### Suggested column
- Fulfillment

### Suggested values
- Unfulfilled
- Packed
- Shipped

This helps merchant quickly identify work to do.

---

# Full Screen Contract — 7) Shipment Summary on Order Detail

## Route
- `/admin/orders/{order}`

## Purpose
Give merchant a stable summary of shipment data already recorded.

## Required information
Show:
- courier name
- tracking number
- tracking URL if present
- packed date/time if present
- shipped date/time if present

## Important rule
Shipment summary must read from the stored shipment/order snapshot structures, not inferred live provider data.

---

# Printing UX Rules

## Merchant-facing print actions
From order detail, merchant should have clearly visible actions such as:
- Print packing slip
- Print address label

These should be visible when the order exists and has enough snapshot data to print.

## Access rules
- store-scoped
- merchant-authenticated
- prevent foreign-store access
- direct URL access must still check store ownership

## Document truth rules
Packing slip and address label must use:
- order snapshots
- address snapshots
- item snapshots

Do not use mutable live customer/product data as the primary printable truth.

---

# Fulfillment / Shipment Operational Rules

## Allowed order state for fulfillment actions
At minimum, fulfillment progression should require the order to be paid.

If your business rules allow a different path, it must be explicit and justified.
Default recommendation:
- do not allow shipment actions on unpaid/expired orders

## Shipment creation/update
You may:
- lazily create `order_shipments` when merchant first saves tracking or first marks packed/shipped
or
- eagerly create a shipment row for paid orders if your implementation prefers

Either is acceptable as long as:
- one order has one shipment in MVP
- the operational flow remains truthful and simple

## Manual tracking behavior
- tracking can be added before marking shipped
- or saved together with mark-shipped action
- tracking remains editable if not over-constrained by your implementation

---

# Fullfillment Status Mapping Rules

Merchant-facing fulfillment display should be simple and operational.

Suggested mapping:
- no shipment / not processed -> Unfulfilled
- packed_at exists but shipped_at not yet -> Packed
- shipped_at exists -> Shipped

If you use a stored status enum instead, ensure it stays aligned with timestamps and merchant-visible truth.

---

# Suggested Definition of Done

This M7 completion patch is complete when:

1. order detail has a fulfillment section
2. merchant can mark order packed
3. merchant can enter tracking details manually
4. merchant can mark order shipped
5. orders list shows fulfillment state clearly
6. merchant can print packing slip
7. merchant can print address label
8. print documents use order snapshots, not live mutable data
9. shipment/order status remains store-scoped and safe
10. tests pass
11. no unrelated milestone drift occurs

---

# Deferred / Later

These remain later:
- pickup booking
- courier-generated labels
- AWB generation
- partial fulfillment
- multiple shipments
- advanced warehouse workflows
- logistics dashboard
- returns/refunds operations

Those belong to later milestones or the remaining M8 work.
