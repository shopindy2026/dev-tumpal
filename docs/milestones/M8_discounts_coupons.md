# M8 Discounts / Coupons

## Goal
Implement the merchant-facing discount and coupon system for the MVP, including:

- merchant discount creation and management UI
- discount validation rules
- storefront / checkout discount application
- order-level discount snapshot truth
- discount removal / revalidation behavior
- clear merchant and customer messaging

This milestone must make discounts operational without drifting into:
- loyalty systems
- advanced promotions engine
- bundles
- shipping discounts
- affiliate/referral systems
- broad pricing experiments

This milestone must sit on top of the accepted M1–M7 foundations.

---

## Why this milestone exists

After M7, the platform already has:
- storefront shell
- customer account/order flows
- payment flow
- shipping settings and shipping selection
- order snapshot foundations
- merchant admin settings foundations

But the commercial checkout layer is still missing one major MVP capability:

- merchants cannot create and manage discount codes
- customers cannot apply coupon codes in a real, validated checkout flow
- orders do not yet snapshot discount truth properly

This milestone fixes that.

---

## Locked product rules this milestone must respect

These rules are already agreed and must remain true:

### 1. Coupon field location
The coupon field belongs on **checkout only**.

Not on:
- cart page
- cart drawer
- product page
- merchant admin storefront widgets

It should be applied in checkout.

### 2. Supported discount types in MVP
Support:
- percentage discount
- fixed amount discount

### 3. Discount scope in MVP
Discount applies to:
- **items subtotal only**

Discount does **not** apply to:
- shipping
- payment fees
- future tax logic unless explicitly added later

### 4. Validation behavior
The system must support clear validation/error messages for:
- invalid code
- expired code
- not started yet
- minimum spend not met
- usage limit reached
- not applicable
- inactive / disabled

### 5. Revalidation rule
If checkout/cart contents change after a discount is applied:
- the discount must be revalidated
- and removed if no longer valid

### 6. Snapshot rule
The order must snapshot:
- applied code
- discount type/value at time of order
- discount amount applied

Do not reconstruct historical discounts from mutable live discount definitions later.

---

## In Scope

### Merchant-facing discount admin
- discount list page
- create discount page
- edit discount page
- discount detail/review page
- activation/status visibility
- usage visibility at MVP level

### Storefront / checkout discount application
- coupon input on checkout
- apply code action
- success state
- removal action
- validation messages
- recalculation of totals
- revalidation on checkout/cart changes

### Order snapshot support
- applied discount snapshot on order
- discount amount reflected in totals
- clear separation from shipping selection and payment flow

---

## Out of Scope

Do not implement:
- shipping discounts
- automatic discounts
- buy X get Y
- bundle discounts
- collection/product-specific complex rule engine unless narrowly needed
- stackable discounts
- customer-segment discounts
- referral codes
- affiliate systems
- gift cards
- store credit
- loyalty points
- promotion scheduling beyond start/end windows
- marketing banner automation
- broad analytics redesign

These can come later.

---

## Required Entity / Data Model Expectations

## 1) discounts
Create or complete a structured discount definition table.

Suggested fields:
- `id`
- `store_id`
- `code`
- `type` (`percent`, `fixed`)
- `value`
- `applies_to` (for MVP likely `subtotal`)
- `minimum_subtotal` nullable
- `usage_limit_total` nullable
- `usage_limit_per_customer` nullable if supported now, otherwise defer
- `starts_at` nullable
- `ends_at` nullable
- `status` (`draft`, `active`, `inactive`, `expired`)
- `is_enabled`
- `notes` nullable
- timestamps

### Important rules
- `code` should be stored normalized for reliable comparison
- discounts belong to one store only
- status should support merchant understanding and backend validation

---

## 2) discount_redemptions
Create or complete a table to record actual redemptions/usages.

Suggested fields:
- `id`
- `discount_id`
- `store_id`
- `order_id`
- `customer_id` nullable
- `code_snapshot`
- `discount_type_snapshot`
- `discount_value_snapshot`
- `discount_amount_snapshot`
- `redeemed_at`
- timestamps

### Purpose
- enforce usage limits
- preserve historical usage truth
- support merchant reporting later

---

## 3) order discount snapshot fields
Ensure order snapshot can preserve:
- discount code snapshot
- discount type snapshot
- discount value snapshot
- discount amount applied
- subtotal before discount
- subtotal after discount

This can be done via:
- columns on `orders`
or
- a related snapshot table such as `order_discounts`

### Recommendation
For MVP, one discount per order is enough, so a small dedicated order snapshot structure or direct order columns are both acceptable.

---

# Full Screen Contract — 1) Merchant Discounts List

## Route
- `/admin/discounts`

## Purpose
This is the merchant-facing list of all coupon/discount definitions.

It should answer:
- what discounts exist
- which ones are active
- which ones are scheduled
- which ones are expired/inactive
- basic usage visibility
- easy entry into create/edit/detail flows

## Page type
- Filament admin page
- merchant admin shell
- Filament table/actions/badges/filters
- not storefront

## Heading
- Title: Discounts
- Subtitle: Create and manage coupon codes for your store.

## Required section order
1. summary actions
2. filters/search area
3. discounts table
4. empty state if needed

## Summary actions
Primary action:
- `Create discount`

Optional secondary actions:
- quick filter chips or tabs for Active / Scheduled / Inactive / Expired if useful

## Filters/search area
Support at minimum:
- search by code
- status filter
- type filter

Optional:
- date filter
- enabled/disabled filter

## Discounts table columns
At minimum:
- Code
- Type
- Value
- Minimum subtotal
- Usage
- Start date
- End date
- Status
- Action

### Column details
#### Code
Display the actual code clearly, uppercase if that is your normalized display style.

#### Type
Examples:
- Percent
- Fixed amount

#### Value
Examples:
- 10%
- Rp 25.000

#### Minimum subtotal
Show:
- None
or
- threshold amount

#### Usage
Show:
- used count
- limit if present
Example:
- `12 / 100`
- `No limit`

#### Start date / End date
Show scheduled window clearly.

#### Status
Use merchant-friendly badges such as:
- Draft
- Active
- Scheduled
- Inactive
- Expired

#### Action
At minimum:
- View
- Edit

## Empty state
If no discounts exist:
- Title: `No discounts yet`
- Subtitle: `Create your first coupon code to offer discounts at checkout.`

---

# Full Screen Contract — 2) Create Discount

## Route
- `/admin/discounts/create`

## Purpose
Allow merchant to create a coupon code with MVP-safe rules.

## Heading
- Title: Create discount
- Subtitle: Set up a coupon code that customers can apply at checkout.

## Required section order
1. discount basics
2. discount value
3. applicability rules
4. usage limits
5. schedule
6. review/help
7. actions

---

## Section 1 — Discount basics

### Fields
- Code
- Status / enabled state if needed

### Code rules
- merchant enters coupon code
- show helper text explaining customers will enter this code at checkout
- normalize safely for matching
- validate uniqueness within store

### Helper text
`Customers will enter this code at checkout.`

---

## Section 2 — Discount value

### Fields
- Discount type
  - Percentage
  - Fixed amount
- Discount value

### Rules
- Percentage discount must validate sensible bounds
- Fixed discount must be a positive currency amount
- Merchant-friendly input and helper text required

### Helper text examples
- Percentage: `For example, enter 10 for 10% off the items subtotal.`
- Fixed: `Enter a fixed amount to subtract from the items subtotal.`

---

## Section 3 — Applicability rules

### Fields
- Applies to
- Minimum subtotal

### MVP lock
`Applies to` should be fixed or clearly limited to:
- Items subtotal only

If the field exists visibly, it should not suggest unsupported scope types.

### Minimum subtotal
Optional field.
Helper text:
`Customers must meet this items subtotal before the code can be applied.`

---

## Section 4 — Usage limits

### Fields
- Total usage limit
- Per-customer usage limit (only if truly implemented now; otherwise omit)

### Important rule
Do not expose a per-customer limit field unless the backend really enforces it.

### Helper text
- `Leave blank for no limit.`
- `Usage is counted when an order is created successfully with this discount.`

---

## Section 5 — Schedule

### Fields
- Start date/time
- End date/time

### Rules
- both optional
- if start is in future, discount behaves as scheduled/not started
- if end passes, discount becomes expired/not valid

### Helper text
- `Leave blank to make the discount available immediately.`
- `Leave blank for no end date.`

---

## Section 6 — Review / help

Show a small summary:
- code
- type/value
- minimum subtotal
- schedule
- usage limit

Also show a short reminder:
- applies to items subtotal only
- customers apply code at checkout

---

## Section 7 — Actions

Actions:
- Save draft
- Save & activate
- Cancel / Back

### Important rule
Do not force every new discount to become active immediately.

---

# Full Screen Contract — 3) Edit Discount

## Route
- `/admin/discounts/{discount}/edit`

## Purpose
Allow merchant to modify an existing discount safely.

## Heading
- Title: Edit discount
- Subtitle: Update your coupon settings and availability.

## Required behavior
Reuse the same main sections as Create Discount:
1. discount basics
2. discount value
3. applicability rules
4. usage limits
5. schedule
6. review/help
7. actions

### Important rule
Editing must not corrupt historical orders/redemptions.
Historical orders must keep their own discount snapshots.

## Actions
- Save changes
- Deactivate / Activate if appropriate
- Back

---

# Full Screen Contract — 4) Discount Detail / Review

## Route
- `/admin/discounts/{discount}`

## Purpose
Let merchant review one discount clearly without immediately editing it.

## Heading
- Title: Discount
- Subtitle: Review this coupon’s settings, status, and usage.

## Required section order
1. top summary
2. rules summary
3. usage summary
4. schedule summary
5. actions

## Top summary
Show:
- code
- status
- type/value
- minimum subtotal

## Rules summary
Show:
- applies to items subtotal only
- total usage limit
- per-customer limit only if supported

## Usage summary
Show:
- total redemptions
- remaining availability if limit exists
- note that historical orders keep their own discount snapshot

## Schedule summary
Show:
- start
- end
- effective timing status

## Actions
- Edit
- Activate / Deactivate if appropriate
- Back to list

---

# Full Screen Contract — 5) Checkout Coupon Section

## Route
- storefront checkout page

## Purpose
Allow the customer to apply a coupon code during checkout.

## Locked location rule
The coupon input belongs on checkout only.

## Required placement
Place coupon input within the checkout summary/totals area or another clear checkout totals section, but keep it logically tied to order summary and totals.

## Required elements
- coupon input field
- Apply button
- applied success state
- Remove action
- validation / error messaging
- discount line item in totals

## Behavior
### Initial state
- input empty
- no discount line shown

### Apply flow
1. customer enters code
2. clicks Apply
3. system validates code against:
   - store
   - enabled status
   - schedule
   - subtotal threshold
   - usage limits
   - applicability
4. if valid:
   - discount becomes applied
   - totals recalculate
   - discount line item appears
   - success state shown
5. if invalid:
   - clear merchant-safe / customer-safe error message shown

### Applied state
Show:
- applied code
- discount amount
- remove action

### Remove flow
- removes discount
- recalculates totals
- hides applied state line

---

## Required customer-facing error messages
At minimum support:

- `This code is invalid.`
- `This code is not active yet.`
- `This code has expired.`
- `This code has reached its usage limit.`
- `This code requires a higher subtotal.`
- `This code cannot be applied to your current checkout.`

These can be refined in wording, but must remain clear.

---

# Full Screen Contract — 6) Checkout Totals With Discount

## Route
- storefront checkout page (same page as checkout flow)

## Purpose
Reflect discount truth in the totals section.

## Required totals rows
At minimum:
- Items subtotal
- Discount
- Shipping
- Total

### Rules
- Discount subtracts only from items subtotal
- Shipping remains separate
- Discount line should be shown clearly as a negative value
- Total should update immediately after successful apply/remove

### Important rule
Do not blur shipping discount with item discount.
This milestone supports items subtotal discount only.

---

# Full Screen Contract — 7) Revalidation Behavior

## Scope
checkout/cart/order draft state

## Purpose
Ensure discounts remain truthful when checkout state changes.

## Required revalidation triggers
At minimum:
- item quantity changes
- cart item changes
- subtotal changes enough to break minimum threshold
- checkout refresh/reload
- shipping selection changes only if your current pricing totals pipeline reruns full checkout validation (even though shipping itself does not change discount scope)

## Required behavior
If discount becomes invalid after a change:
- remove applied discount
- recalculate totals
- show clear message that the discount is no longer applicable

### Example message
`Your discount code was removed because your checkout no longer meets the requirements.`

---

# Validation / Business Rules

## Supported types
- percentage
- fixed amount

## Applies-to scope
- items subtotal only

## Allowed schedule states
- draft
- active
- scheduled/not started
- expired
- inactive

## Usage rules
- total usage count must be enforceable
- per-customer usage only if truly implemented

## Order snapshot rules
When an order is created with a discount:
- snapshot code
- snapshot discount type
- snapshot discount value
- snapshot actual applied amount

Do not rely on future discount table state to reconstruct history.

---

# Merchant / Customer Truth Rules

## Merchant truth
Merchant admin must understand:
- whether discount is active
- when it starts/ends
- how often it has been used
- that it only affects items subtotal

## Customer truth
Customer must understand:
- code applied or not
- why it failed
- how much discount was applied
- that shipping is still charged separately

---

# Suggested Definition of Done

M8 is complete when:

1. merchant can list discounts
2. merchant can create discounts
3. merchant can edit discounts
4. merchant can review discount usage/status
5. customer can apply coupon code on checkout
6. discount validates correctly
7. discount recalculates totals correctly
8. discount can be removed
9. discount revalidates when checkout/cart changes
10. order snapshots preserve discount truth
11. tests pass
12. no unrelated milestone drift occurs

---

# Deferred / Later

These can remain later:
- shipping discounts
- automatic discounts
- stackable discounts
- bundle promotions
- advanced segment rules
- referral/affiliate/gift card/store credit systems
- analytics-heavy promo dashboards

The important thing now is:
- truthful merchant discount admin
- truthful checkout coupon application
- truthful order discount snapshot
