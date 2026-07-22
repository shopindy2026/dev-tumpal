# M3 Products / Variants / Images / Specs

## Goal
Enable merchants to create and manage real products.

This milestone should allow a merchant to:
1. view a Products list page
2. create a product
3. edit a product
4. add product images
5. add variants with up to 3 connected variant groups
6. assign images to variants
7. add specs/metafields for extra product details
8. save products as draft or active
9. optionally mark a product as the homepage main product when store mode is single_product

---

## In Scope

### Product list
- Products index/list page
- Search
- Basic filters
- Empty state
- Add product CTA

### Product create/edit
- Product title
- Description
- Product type
- Price
- Cost price
- Compare-at price
- Stock
- Weight
- Status
- Media gallery
- Variant builder
- Specs/metafields
- Single-product main-product assignment if relevant

### Variant behavior
- Up to 3 connected variant groups:
  - `Warna`
  - `Ukuran`
  - `Lainnya`
- Groups are added from an `Add variant` flow with a confirm action
- Applied groups render as connected tabs in the product form
- Option rows can include an optional image
- Generate connected combinations across all active groups
- Per-variant stock, price, cost price, compare-at price, weight, and kode varian

### Product media
- Product-level image gallery
- Multiple images per variant
- Optional images on variant option values
- Product image fallback if no variant-specific or option-value images exist

### Specs / metafields
Fashion examples:
- Material
- Fit / Model
- Length
- Care instructions

Skincare examples:
- Ingredients
- How to use
- Notes / Warnings

### Single product mode
- If the store uses `single_product`, product form must allow setting this product as the homepage main product

---

## Out of Scope

Do not implement:
- Collections management UI
- Theme editor changes
- Storefront rendering of products
- Cart
- Checkout
- Payments
- Shipping rules calculation
- Discounts
- Product reviews
- Bulk import/export
- Advanced SEO fields
- Tags/rules engine
- Search engine integrations

Collections are M4, not M3.

---

## Locked Business Rules

- MVP supports true inventory variants with up to 3 connected groups:
  - `Warna`
  - `Ukuran`
  - `Lainnya`
- Multiple images per variant are supported
- If no variant images exist, product-level images are used as fallback
- If a selected variant path has no final-variant image, storefront may use the matching option-value image before falling back to product images
- Weight is required
- Cost price is required
- Dimensions are optional and can remain out of M3 UI
- Single-product mode uses `hero_product_id`

---

## Definition of Done

M3 is complete when:

1. Merchant can open the Products list page
2. Merchant can create a simple product with:
   - title
   - price
   - cost price
   - stock
   - weight
   - status
3. Merchant can enable variants
4. Merchant can add up to 3 connected variant groups:
   - `Warna`
   - `Ukuran`
   - `Lainnya`
5. Merchant can generate variant combinations from the active groups
6. Merchant can set per-variant stock / price / cost price / compare-at price / weight / kode varian
7. Merchant can upload product images
8. Merchant can assign multiple images to a variant
9. Merchant can add specs/metafields
10. Merchant can save draft and active products
11. If store mode is single_product, merchant can mark the product as homepage main product
12. Tests exist for:
   - product create/update
   - 3-group variant builder generation
   - variant row preservation during regeneration
   - product/variant image handling logic
   - single-product main-product assignment

---

## Screen Contract — Products List

### Route
Suggested:
- `/admin/products`

### Purpose
Show merchant products and provide entry point to create/edit them.

### Layout
- Desktop-first admin page
- Standard resource list/table layout
- Header
- Search
- Filters
- Primary CTA
- Products table/list

### Header
- Title: `Products`
- Subtitle: `Manage your catalog and product variants.`

### Primary CTA
- `Add product`

### Search
Search by:
- product title
- SKU later if practical

### Filters
At minimum:
- Status:
  - Draft
  - Active
- Stock:
  - In stock
  - Out of stock
- Product type:
  - Fashion
  - Skincare
  - Other

### Table/List columns
1. image thumbnail
2. product title
3. status
4. inventory summary
5. variants count
6. price / price range
7. updated at

### Empty state
If no products exist:
- Title: `No products yet`
- Message: `Add your first product to start building your store.`
- CTA: `Add product`

### Row behavior
- Click row to open edit page
- Optional row actions if consistent with repo:
  - Edit
  - Duplicate
  - Archive later (optional; not required now)

### Responsive behavior
- Table may collapse into cards on smaller screens
- Search/filters can stack vertically
- Add product CTA should remain obvious

---

## Screen Contract — Create / Edit Product Page

### Route
Suggested:
- `/admin/products/create`
- `/admin/products/{product}/edit`

### Purpose
Create and edit real catalog products.

### Layout
Desktop-first split layout.

#### Left/main column
1. Basic info
2. Media
3. Pricing
4. Inventory / shipping basics
5. Product type
6. Variants
7. Specs / Metafields

#### Right/sidebar
1. Status
2. Single-product mode box (if relevant)
3. Save actions

---

### Section 1 — Basic info

#### Product title
- Required
- Helper text: `Shown on your storefront and product pages.`

#### Description
- Light rich editor
- Optional

---

### Section 2 — Media

#### Product images
- Upload multiple images
- Reorder support if practical
- Set main image if practical

#### Helper text
`These images are used as default product images. Variant and option images can override them.`

---

### Section 3 — Pricing

#### Fields
1. Price
2. Cost price
3. Compare-at price (optional)

#### Helper text
- Price: `Current selling price`
- Cost price: `Required internal cost for this product`
- Compare-at price: `Optional reference price for sale display`

---

### Section 4 — Inventory / shipping basics

#### Fields
1. Track inventory (toggle, default ON)
2. Stock quantity (for non-variant product)
3. Weight (required)

#### Helper text
Weight:
`Required for shipping calculation.`

Do not overbuild dimensions in M3.

---

### Section 5 — Product type

#### Field
`Product type`

Options:
- Fashion
- Skincare
- Other

#### Behavior
Product type affects:
- suggested variant labels
- suggested specs fields

---

### Section 6 — Variants

#### Toggle
`This product has variants`

Default:
- OFF

If OFF:
- product uses simple stock quantity field

If ON:
- show variant builder

#### Variant builder rules
- Show `Add variant` button
- Clicking it opens a popup with selectable types:
  - `Warna`
  - `Ukuran`
  - `Lainnya`
- Popup includes a confirm button
- Each applied type appears as a tab
- Tabs stay connected to generate final combinations

#### `Warna` tab layout
- Choose color
- Text field
- Optional photo
- Delete row
- `Add more`

#### `Ukuran` tab layout
- Select preset size option
- Optional photo
- Delete row
- `Add more`

#### `Lainnya` tab layout
- `Nama varian`
- `Pilihan`
- Optional photo
- Delete row
- `Add more`

#### Generate button
- Label: `Generate variants`

#### Variant table columns
1. Variant label
2. Kode varian
3. Price
4. Cost price
5. Compare-at price
6. Weight
7. Stock
8. Manage images

---

### Section 7 — Specs / Metafields

#### Fashion fields
- Material
- Fit / Model
- Length
- Care instructions

#### Skincare fields
- Ingredients
- How to use
- Notes / Warnings

#### Important rule
These are not variants.

If generic custom fields are easier in current repo, keep implementation simple but preserve purpose.

---

### Right sidebar — Status / Save

#### Status field
Options:
- Draft
- Active

Default:
- Draft

#### Single-product mode box
Show only when store mode = `single_product`

Control:
- `Set as homepage main product`

Behavior:
- updates `hero_product_id`

#### Save actions
Buttons:
- `Save draft`
- `Save active`

If current architecture prefers one submit + status selection, keep the UI meaning clear.

---

### Validation behavior
- field-level validation under each field
- weight error under weight field
- cost price errors under pricing fields
- per-variant validation where needed

---

### Success behavior
After save:
- remain on edit page
- show success message:
  - `Product saved`
  - or `Product updated`

---

### Responsive behavior
- stack sections vertically on smaller screens
- sidebar can move below main content
- variant rows can stack if needed
- save actions remain visible

---

## Screen Contract — Variant Image Assignment

### Purpose
Assign multiple images to a specific variant.

### Trigger
From a variant row:
- `Manage images`

### UI type
Drawer or modal is acceptable.

### Contents
1. Variant name
2. Current images
3. Add/select/upload images
4. Reorder images if practical
5. Primary image marker if practical

### Rules
- Multiple images allowed per variant
- If no images assigned, storefront uses product image fallback

### CTA
- `Save images`

---

## Agent Workflow Requirement

Use the 3-agent workflow:

1. `design-ui-designer`
   - restates/produces exact screen contract for M3 screens

2. `engineering-senior-developer`
   - reviews screen contract against:
     - LOCKED_UX_SPEC_v1
     - ERD v2
     - MVP_Build_Plan_v2

3. `engineering-frontend-developer`
   - implements approved M3 UI

4. `engineering-senior-developer`
   - final review for:
     - milestone boundary compliance
     - UI/UX compliance
     - no M4+ scope creep
     - no architecture drift
     - tests still passing

---

## Implementation Rules

- Do not implement collections yet
- Do not implement theme editor yet
- Do not implement storefront product rendering yet
- Do not implement cart, checkout, payments, shipping flows, billing, notifications, staff UI, or platform admin features
- Do not invent new schema/business rules unless absolutely necessary
- Keep implementation minimal and safe
- Respect max 2 option dimensions rule
- Keep existing milestones working

---

## Expected Codex Output

At the end of implementation, Codex should return:
1. screen contract restated by `design-ui-designer`
2. review notes from `engineering-senior-developer`
3. files changed by `engineering-frontend-developer`
4. final review from `engineering-senior-developer`
5. tests run and results
6. TODOs
7. assumptions made
