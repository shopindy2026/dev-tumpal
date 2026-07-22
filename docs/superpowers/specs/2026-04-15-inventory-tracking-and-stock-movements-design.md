# Inventory Tracking and Stock Movements Design

## Goal

Add truthful inventory tracking persistence, stock movement audit history, and a merchant-facing inventory screen without changing the existing reservation, payment, retry, or return business rules.

## Scope

This design covers one feature delivered in two implementation phases:

1. Inventory truth and movement recording
2. Merchant inventory UI and history page

The feature must support both:

- product-level inventory tracking toggle
- variant-level stock movement detail

## Source-of-Truth Alignment

This design follows the locked M3 and later milestone rules already present in the repo:

- M3 product form defines `Track inventory` as a product-level toggle, default ON
- non-variant products use the simple stock quantity field
- variant products keep stock at the variant row
- existing order/payment rules already reserve stock on checkout, release reservation on expiry, consume stock on successful payment, and optionally restock on return completion

This feature must not redesign those rules. It only makes them persisted, auditable, and visible.

## Core Decisions

### 1. Product-level toggle, variant-level truth

`track_inventory` stays a product-level field to match the locked M3 UI.

Movement history stores:

- `store_id`
- `product_id`
- `variant_id` nullable

That allows:

- simple products to be tracked at product level while still using the default variant stock row
- variant products to keep precise variant inventory history
- product-level reporting and filtering without losing variant detail

### 2. Stock movement ledger

Add a `stock_movements` table as an immutable inventory audit log.

Each movement row records:

- store
- product
- variant when applicable
- event type
- signed quantity delta
- stock before / after
- reserved before / after
- actor user when a real actor exists
- reference type / reference id for related order, payment attempt, return, or manual adjustment
- note / metadata payload
- timestamp

Rows are append-only. History is never edited or deleted in normal merchant UI.

### 3. Supported event types

The initial event catalog is:

- `manual_add`
- `manual_remove`
- `reservation_created`
- `reservation_released`
- `reservation_reactivated`
- `stock_consumed_paid`
- `restocked_return`

These cover the existing live inventory mutation points already present in the application.

### 4. Actor recording

`actor_user_id` is recorded only when there is a real user in context.

Examples:

- merchant manual add/remove: merchant user id recorded
- merchant product save that changes stock: merchant user id recorded
- return completion triggered by merchant action: merchant user id recorded
- webhook/system expiry/finalize flows: actor remains null unless a real actor is explicitly available

The system must not invent fake human actors for background processes.

## Phase 1: Inventory Truth and Movement Recording

### Schema changes

Add persistent inventory tracking support:

- `products.track_inventory`
- optional `product_variants.track_inventory_override` is out of scope for this feature and should not be added

Add `stock_movements` table with:

- `id`
- `store_id`
- `product_id`
- `variant_id` nullable
- `actor_user_id` nullable
- `event_type`
- `quantity_delta`
- `stock_before`
- `stock_after`
- `reserved_before`
- `reserved_after`
- `reference_type` nullable
- `reference_id` nullable
- `notes` nullable
- `metadata_json` nullable
- timestamps

Recommended indexes:

- `store_id, created_at`
- `product_id, created_at`
- `variant_id, created_at`
- `actor_user_id, created_at`
- `event_type, created_at`
- `reference_type, reference_id`

### Recording seams

Movement rows must be written at these existing mutation points:

1. Product create/edit save
   - when simple product stock changes
   - when variant stock values change
   - only for actual stock deltas
   - event type: `manual_add` or `manual_remove`

2. Checkout reservation
   - when `reserved_quantity` increases
   - event type: `reservation_created`

3. Retry payment reservation reactivation
   - when `reserved_quantity` increases after no active pending attempt exists
   - event type: `reservation_reactivated`

4. Payment expiry
   - when `reserved_quantity` decreases because reservation is released
   - event type: `reservation_released`

5. Successful payment finalization
   - when `stock_on_hand` decreases and `reserved_quantity` decreases
   - event type: `stock_consumed_paid`

6. Return completion with restock
   - when `stock_on_hand` increases due to `restock_to_sellable`
   - event type: `restocked_return`

### Service boundary

Introduce a dedicated inventory movement service so each mutation path does not hand-roll ledger rows.

Responsibilities:

- accept current locked variant/product state
- apply signed delta semantics consistently
- capture before/after stock and reserved values
- write movement rows in the same transaction as the inventory mutation

This service should not own business decisions like whether reservation is allowed. Existing services keep those rules.

## Phase 2: Merchant Inventory UI

### Page shape

Add one Filament merchant admin page under `Catalog`:

- title: `Inventory`
- subheading: merchant-facing explanation that stock and movement history are reviewed here

The page contains two sections:

1. Current stock
2. Inventory history

### Current stock section

This section lists products and variants with:

- product
- variant label
- SKU / code where relevant
- track inventory status
- stock on hand
- reserved quantity
- available quantity
- actions:
  - `Add stock`
  - `Remove stock`
  - optional jump to product edit

Filtering:

- search by product title / kode barang / SKU
- filter by tracking on/off
- filter by stock state
- filter by product type

Manual adjustment behavior:

- available only from the Inventory page
- not from Product edit
- requires quantity
- optional reason/note
- updates the underlying stock row
- writes a `stock_movements` row

### Inventory history section

This section lists movement rows with:

- product
- variant
- event type
- adjustment quantity
- resulting stock
- resulting reserved quantity
- actor
- reference context
- timestamp

Filtering:

- search by product / variant / SKU / reference
- event type
- actor
- date range

### Filament alignment

The page must stay aligned with the repo’s Filament consistency standard:

- Filament page shell
- Filament sections
- Filament-like filters and actions
- no standalone custom admin design system

## Non-Goals

This feature does not include:

- multi-location inventory
- warehouse model
- bulk stock import/export
- inventory history deletion or editing
- variant-level tracking toggle UI
- FIFO/cost-of-goods logic
- purchase orders / supplier receiving
- inventory screen edits from product edit page

## Testing Strategy

### Phase 1 tests

- product `track_inventory` persists on create and edit
- simple product stock change writes correct manual movement
- variant stock change writes correct manual movement
- checkout reservation writes `reservation_created`
- retry re-reservation writes `reservation_reactivated`
- expiry writes `reservation_released`
- successful payment writes `stock_consumed_paid`
- restocked return writes `restocked_return`
- actor user is present for merchant actions and null for system/webhook actions
- movement rows remain store-scoped

### Phase 2 tests

- inventory page renders inside merchant Filament shell
- current stock table lists product and variant rows safely scoped to current store
- add/remove stock actions update stock and write movement history
- history filters work for event type and actor
- cross-store rows are not visible

## Implementation Split

### Plan 1

Persistence and recording:

- schema
- model/service support
- stock mutation recording across current business flows
- tests

### Plan 2

Merchant inventory page:

- current stock section
- manual add/remove actions
- inventory history section
- tests

