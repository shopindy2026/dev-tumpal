# M7 Shipping Settings + Shipping Rate / Readiness Foundation

## Goal
Implement the merchant-facing shipping settings and the backend shipping-rate/readiness foundation required for real checkout shipping selection in the MVP.

This milestone must make shipping truthful enough that:
- merchants can configure a valid shipping origin
- products have the shipping data needed for rate calculation
- checkout can calculate and display shipping methods from real shipping settings
- selected shipping service is snapshotted into the order
- shipping readiness is clearly explained to merchants
- later fulfillment and shipment operations have a stable base

This milestone must not redesign:
- payment core
- merchant finance
- storefront theme architecture
- unrelated admin areas

It must sit on top of the accepted M1–M6.8 foundations.

---

## Why this milestone exists

After the M6 family, the platform already has:
- storefront shell
- customer accounts and order status
- payment core
- Xendit adapter
- merchant payment onboarding
- merchant finance/wallet/payouts
- truthful managed sub-account readiness

But checkout and fulfillment are still incomplete unless shipping becomes real.

Without shipping foundation:
- merchants cannot configure shipping origin properly
- customers cannot choose a real shipping service
- order shipping lines remain too weak
- shipping readiness cannot be explained honestly
- fulfillment later has no strong shipping baseline

This milestone fixes that.

---

## External provider reality this milestone should respect

RajaOngkir’s current API V2 documentation supports two shipping-cost integration approaches:

1. **Step-by-Step Method**
   - province
   - city
   - district
   - optional subdistrict
   - suitable for structured dropdown forms
   - compatible with cost calculation using district IDs or subdistrict IDs. 

2. **Direct Search Method**
   - intended for search/autocomplete-style UI
   - user searches directly for destination
   - result includes complete location details down to subdistrict level
   - intended to reduce API calls and support modern UX
   - direct-search flow uses subdistrict ID for cost calculation. 

RajaOngkir also documents domestic cost calculation and has a broader delivery/pickup API line, but this milestone must stay inside shipping settings, rate lookup, readiness truth, and checkout shipping selection — not shipment booking/pickup workflows yet. 

---

## Locked provider-integration direction for this milestone

This direction is locked for M7:

### Merchant admin origin setup
Use **step-by-step hierarchical selection**:
- Province
- City
- District
- Subdistrict (optional or recommended depending on final provider calculation path)

Reason:
- lower-frequency settings workflow
- easier to validate
- safer for official store origin correctness
- aligns well with RajaOngkir’s documented step-by-step method for structured forms. 

### Customer checkout destination
Use **direct search / autocomplete destination selection**.

Reason:
- better customer UX
- fewer API calls
- modern search interface
- returns detailed destination data down to subdistrict level
- supports direct cost calculation input using provider-compatible destination identity. 

### Important calculation rule
Because RajaOngkir’s direct-search method is designed around subdistrict-level destination resolution, the checkout shipping flow must preserve the provider destination identity needed for cost calculation, especially the resolved subdistrict ID from the chosen search result. 

---

## In Scope

### Merchant-facing shipping settings
- shipping settings overview
- shipping origin setup
- shipping package defaults / readiness rules
- shipping rate test flow
- shipping-readiness explanation

### Checkout shipping foundation
- destination direct-search/autocomplete resolution
- provider-compatible destination normalization
- rate lookup foundation from current merchant shipping settings
- shipping method selection in checkout
- selected shipping method snapshot into order_shipping_lines
- honest checkout blocking if shipping cannot be calculated

### Catalog shipping-readiness support
- weight requirement enforcement for shippable products
- dimension fields available but optional
- shipping-readiness checks against catalog data

### Internal shipping structures
- store shipping settings
- store shipping origin
- rate lookup service layer
- destination resolution service layer
- rate test service
- order shipping line snapshot strengthening

---

## Out of Scope

Do not implement:
- full shipment booking with courier pickup
- AWB generation/printing flow
- courier label generation flow
- multi-origin optimization
- split shipment / partial fulfillment
- advanced shipping rules engine
- shipping discount engine
- storefront redesign
- finance redesign
- returns workflow redesign
- advanced logistics dashboard

Those can come later.

---

## Locked Principles

### 1. Shipping readiness must be truthful
The system must not imply that shipping is ready if:
- store origin is incomplete
- product weights are missing
- destination cannot be resolved
- provider response is unavailable
- shipping methods cannot actually be returned

### 2. Checkout must not fake shipping
Shipping method selection should only use real shipping calculation or a clearly-defined truthful fallback if a later safe fallback exists.
This milestone should prefer real calculation and honest blocking over fake shipping service lists.

### 3. Product shipping data matters
Shipping readiness depends on catalog quality:
- weight is required
- dimensions are optional
- products without required shipping data should block real shipping readiness where applicable

### 4. Shipping settings must stay merchant-friendly
Merchants should understand:
- where orders ship from
- which origin is used
- whether shipping is ready
- what they need to fix if it is not

### 5. Shipping selection must be snapshotted
Chosen shipping service and price must be snapshotted into order shipping lines at checkout.
Do not rely on recalculating history from mutable live provider data later.

### 6. Do not drift into later fulfillment booking
This milestone is shipping settings + rates + checkout readiness.
Not pickup-order booking, label generation, or full logistics operations.

---

# Required Data Model / Entity Expectations

## 1) store_shipping_settings
Create or complete a structured store shipping settings model.

Suggested fields:
- `id`
- `store_id`
- `domestic_shipping_enabled`
- `origin_contact_name`
- `origin_phone`
- `origin_address_line_1`
- `origin_address_line_2`
- `origin_postal_code`
- `origin_province_id`
- `origin_province_name`
- `origin_city_id`
- `origin_city_name`
- `origin_district_id`
- `origin_district_name`
- `origin_subdistrict_id` nullable
- `origin_subdistrict_name` nullable
- `weight_unit`
- `dimensions_enabled`
- `default_package_length` nullable
- `default_package_width` nullable
- `default_package_height` nullable
- `is_ready`
- `last_readiness_check_at`
- `last_readiness_error`
- timestamps

### Important rules
- origin city/district data should be explicit
- subdistrict support should be future-proofed even if optional for the earliest admin UX
- `is_ready` must be computed or maintained truthfully, not hand-waved

---

## 2) destination resolution structure
Because checkout uses direct search, the system should persist or carry a normalized provider-compatible destination object during checkout calculation.

Implementation may use:
- transient session/state payload
- checkout request payload
- optional cached snapshot table

At minimum the normalized destination data should preserve:
- province ID/name
- city ID/name
- district ID/name if returned/needed
- subdistrict ID/name
- postal code if available
- provider raw location payload snapshot if helpful for debugging

### Important rule
Do not rely only on a free-text city string once a shipping option is selected.
The provider-compatible destination identity must be preserved.

---

## 3) shipping quote / shipping rate snapshot support
Depending on implementation, add a table such as:
- `shipping_quote_snapshots`
or
- rely on transient/service-side rate calculation with order snapshot persistence only

If persisted, suggested fields:
- `id`
- `store_id`
- `quote_key`
- `origin_payload_json`
- `destination_payload_json`
- `items_payload_json`
- `provider_code`
- `response_payload_json`
- `expires_at`
- timestamps

### Purpose
- optional caching
- debugging provider results
- rate-test support
- easier recovery of checkout issues

This can remain implementation-dependent if not essential.

---

## 4) strengthen order_shipping_lines
Ensure `order_shipping_lines` is strong enough to store the real selected shipping method snapshot.

Suggested fields:
- `id`
- `order_id`
- `provider_code`
- `courier_code`
- `courier_name`
- `service_code`
- `service_name`
- `service_description` nullable
- `shipping_type` nullable
- `etd_min_days` nullable
- `etd_max_days` nullable
- `price`
- `currency`
- `origin_snapshot_json`
- `destination_snapshot_json`
- `rate_payload_json`
- timestamps

### Important rule
This is the historical order snapshot.
Do not rely on live RajaOngkir lookups to reconstruct old orders.

---

# Full Screen Contract — 1) Merchant Shipping Settings Overview

## Route
- `/admin/settings/shipping`

## Purpose
This is the merchant-facing home for shipping readiness and shipping origin configuration.

It should answer:
- Is my store ready to calculate shipping?
- Where do orders ship from?
- What is still missing?
- Can customers select shipping at checkout?

## Page type
- Filament admin page
- merchant admin shell
- Filament-aligned sections/cards/actions/badges
- not storefront

## Heading
- Title: Shipping
- Subtitle: Configure your shipping origin and make your store ready for checkout shipping.

## Required section order
1. shipping readiness summary
2. origin summary
3. package/readiness rules
4. rate test entry section
5. support / next steps

## Shipping readiness summary
Show:
- Shipping status
- Checkout shipping status
- origin summary
- last readiness check if useful

### Merchant-facing statuses
Support merchant-friendly labels such as:
- Not set up
- Incomplete
- Ready
- Needs action
- Provider issue

### Example messages
- `Shipping is not ready yet. Complete your shipping origin and product shipping data.`
- `Shipping is ready. Customers can calculate and select shipping at checkout.`
- `Shipping is blocked because required origin or product weight data is missing.`

## Origin summary
Show:
- contact name
- phone
- address summary
- province/city/district/subdistrict summary
- action to edit origin

## Package / readiness rules section
Show the rules clearly:
- product weight is required
- dimensions are optional
- subdistrict support may improve location accuracy
- shipping methods depend on valid origin and destination

## Rate test entry section
Provide a quick CTA:
- `Test shipping rates`

### Helper text
`Check whether your current origin and product settings return shipping options successfully.`

## Support / next steps
Give merchant next actions if not ready:
- set origin
- add missing product weights
- test rates again

---

# Full Screen Contract — 2) Shipping Origin Setup

## Route
- `/admin/settings/shipping/origin`

## Purpose
Let merchant configure the store’s shipping origin used for checkout rate calculation.

## Heading
- Title: Shipping origin
- Subtitle: Set the address and location your orders are shipped from.

## Required section order
1. sender/contact info
2. address details
3. location selection
4. save actions

## Section 1 — Sender / contact info
Fields:
- Contact name
- Phone number

## Section 2 — Address details
Fields:
- Address line 1
- Address line 2
- Postal code

## Section 3 — Location selection
For merchant admin, this milestone explicitly locks **step-by-step hierarchical selection**:
- Province
- City
- District
- Subdistrict

### Important UX rules
- Province must be selected before City
- City must be selected before District
- District must be selected before Subdistrict
- dependent dropdown/search options must refresh safely
- saving partial invalid combinations is not allowed as “ready”

### Helper text
- `Select the location your store ships from.`
- `This location is used to calculate shipping at checkout.`
- `Subdistrict improves location accuracy and should be selected when available.`

## Section 4 — Save actions
Actions:
- Save draft
- Save & check readiness
- Cancel / Back

## Important behavior
After save/check:
- run shipping readiness validation
- return merchant to Shipping overview with updated status

---

# Full Screen Contract — 3) Shipping Package Defaults / Rules

## Route
- `/admin/settings/shipping/package`

## Purpose
Allow merchant to review the package assumptions used for rate calculation and understand weight/dimension rules.

## Heading
- Title: Package defaults
- Subtitle: Review the package data used for shipping calculations.

## Fields / settings
- Weight unit
- Dimensions enabled toggle
- Default package length (optional)
- Default package width (optional)
- Default package height (optional)

## Important helper text
- `Product weight is required for real shipping calculation.`
- `Dimensions are optional in the MVP, but can improve accuracy for some shipping scenarios.`
- `Package defaults can be used where your shipping calculation needs fallback package dimensions.`

## Actions
- Save
- Back

---

# Full Screen Contract — 4) Shipping Rate Test

## Route
- `/admin/settings/shipping/test-rates`

## Purpose
Allow merchant to verify that current shipping origin and a sample destination return valid rates.

## Heading
- Title: Test shipping rates
- Subtitle: Check shipping options using your current store shipping setup.

## Required section order
1. origin summary
2. sample destination input
3. package/weight summary
4. rate results
5. troubleshooting/help

## Origin summary
Read-only summary of current store origin.

## Sample destination input
For this milestone, the destination test input should use **direct search / autocomplete**, not hierarchical dropdowns.

### Required behavior
- merchant types destination query
- system queries provider-compatible search endpoint/flow
- results show enough detail for merchant to choose the correct destination
- chosen result preserves provider-compatible destination identity, especially subdistrict-level destination identity where applicable

### Important rule
The selected destination result must not degrade into plain text after selection.
The test flow must keep the resolved provider destination identity.

## Package / weight summary
Merchant must be able to input or choose:
- sample total weight
- optional dimensions if enabled

## Rate results
Show returned rate options clearly:
- courier
- service
- estimated delivery
- price

### Important behavior
- loading state during lookup
- empty state if no results
- explicit error if provider/search/rate lookup fails

## Troubleshooting / help
If no rates are returned, show possible reasons such as:
- origin incomplete
- destination invalid
- weight missing/invalid
- courier/provider issue

---

# Full Screen Contract — 5) Checkout Shipping Section

## Route
- storefront checkout page (existing checkout shell)

## Purpose
Make shipping selection a real part of checkout once shipping settings are ready.

## Locked destination approach
For this milestone, checkout destination resolution should use **direct search / autocomplete**.

This is explicitly locked for customer checkout.

## Required behavior
At checkout:
1. customer enters shipping destination query in a search/autocomplete control
2. system returns provider-compatible destination results
3. customer selects one destination result
4. system preserves the chosen destination identity, especially the provider-compatible subdistrict destination identity needed for cost calculation
5. system calculates shipping options
6. customer selects one shipping service
7. selected service is snapshotted into `order_shipping_lines`
8. checkout cannot continue without valid destination selection and valid shipping selection

## UI rules
- loading state while searching destination
- loading state while calculating rates
- clear destination-empty state
- clear rate-empty/error state
- no fake placeholder “shipping method” if provider response is not ready
- if shipping cannot be calculated, explain why clearly

## Important rule
Shipping selection must happen before pay-now.
This matches your earlier locked checkout UX.

---

# Full Screen Contract — 6) Merchant Shipping Readiness Detail

## Route
- `/admin/settings/shipping/status`
or integrated into the overview page as a detail section

## Purpose
Show exactly what is blocking shipping readiness.

## Required information
Show:
- shipping setup status
- origin completeness
- product shipping-data completeness
- provider/rate test status
- recommended next actions

## Example blocking items
- no origin district selected
- no origin subdistrict selected
- some active products are missing weight
- provider returned no rates for test destination
- shipping is disabled

---

# Shipping Readiness Rules

## Shipping is ready only when all required truths are satisfied
At minimum:
- domestic shipping is enabled
- origin is structurally complete
- required product shipping data exists
- rate calculation can succeed for valid destination input
- checkout shipping section can return real methods

## Shipping is not ready if:
- origin is missing
- weight data is missing
- destination cannot be resolved
- provider is unavailable or returns no usable methods
- merchant disabled shipping

## Important anti-fake rule
Do not show “Ready” if shipping methods cannot actually be returned at checkout.

---

# RajaOngkir Integration Rules for This Milestone

## 1. Merchant admin origin setup must use hierarchical selection
This is the locked admin-side UX for M7:
- Province
- City
- District
- Subdistrict

This matches RajaOngkir’s documented step-by-step method and is safer for official store-origin settings. 

## 2. Checkout destination must use direct search/autocomplete
This is the locked customer-side UX for M7.
It must produce provider-compatible destination identity suitable for cost calculation. RajaOngkir explicitly documents direct search as the modern search-oriented method and indicates direct-search flow uses subdistrict-level resolution for calculation. 

## 3. Shipping rate test should also use direct search destination input
This keeps admin rate testing closer to real checkout behavior while still leaving origin setup hierarchical.

## 4. Weight must be treated as required
This is a product rule and a real calculation dependency.
Do not silently fabricate weight.

## 5. Dimensions remain optional in MVP
But the data model should support them for later improvement and possible volumetric handling.

## 6. Do not drift into pickup/order-booking yet
RajaOngkir’s delivery/order APIs may support pickup-order capabilities, but that belongs to later shipment-booking milestones, not this foundation milestone. 

---

# Suggested Definition of Done

M7 is complete when:

1. merchant can configure shipping origin in admin using hierarchical origin selection
2. merchant can see truthful shipping readiness state
3. merchant can test shipping rates using direct-search destination input
4. product shipping readiness (especially weight) is enforced truthfully
5. checkout uses direct-search destination resolution
6. checkout can calculate real shipping options
7. customer can select shipping method before paying
8. selected shipping method is snapshotted into `order_shipping_lines`
9. checkout blocks if shipping cannot be calculated
10. tests pass
11. no unrelated milestone drift occurs

---

# Deferred / Later

These can remain later:
- full shipment booking / pickup-order integration
- label generation
- AWB issuance and printing
- advanced courier rules
- multi-origin shipping
- split shipment / partial fulfillment
- shipping-discount engine
- deep logistics ops dashboard

The important thing now is:
- truthful shipping settings
- truthful shipping readiness
- real checkout shipping selection
- stable order shipping snapshot foundation
