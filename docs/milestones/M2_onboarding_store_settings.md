# M2 Onboarding + Store Settings Foundation

## Goal
Build the next layer after M1 so a merchant can:

1. Log in
2. Be asked for store name immediately if they do not yet belong to a store
3. Choose/confirm a unique store handle
4. See the future live URL
5. Get handle suggestions if the chosen handle is taken
6. Create the store + identity domain automatically
7. Land in a simple onboarding shell/checklist page
8. Edit basic store profile settings

This milestone is still foundation work.
Do not build products, checkout, payments, shipping, billing, notifications, theme editor, or platform admin features here.

---

## Locked UX / Business Rules

### Onboarding flow
- After register/login, ask **store name immediately**
- Use a **single-step create-store screen**
- Fields on that screen:
  - Store name
  - Store handle
- Show live URL preview:
  - local dev: `https://{handle}.localhost`
  - production later: `https://{handle}.yourplatform.com`
- If handle is taken, show suggestions
- On success, create:
  - `stores` row
  - `store_domains` row for identity domain
  - `store_users` row linking current user as `admin`
- Redirect to an onboarding shell page after success

### Demo data rule
- Do **not** create a demo product by default
- Do **not** create storefront product/content records here
- Theme/preset actual application is later

### Store name vs handle
- `name` = display/storefront name
- `handle` = unique URL-safe slug

### Identity domain
Create the first domain as:
- `type = identity`
- `is_primary = true`
- `status = active`

For local dev hostname format:
- `{handle}.localhost`

### Merchant role
When store is created, current authenticated user must become:
- `store_users.role = admin`

---

## Definition of Done

M2 is complete when all of these are true:

1. Authenticated user without a store is redirected to a create-store screen
2. Create-store screen is single-step and contains:
   - store name
   - store handle
   - live URL preview
3. Handle is normalized and uniqueness-checked
4. Suggestions are shown if handle is taken
5. On successful submit:
   - a `stores` record exists
   - a `store_domains` identity primary record exists
   - a `store_users` admin record exists
6. User is redirected to a simple onboarding shell page
7. A basic store settings page exists and can update:
   - store name
   - contact email
   - contact phone / WhatsApp
   - optional logo placeholder field
8. Existing users who already belong to a store are not redirected to create-store
9. Tests exist for all critical M2 behaviors

---

## Existing Tables to Use

Use existing M1 tables if they already exist:

### stores
Expected important fields:
- id
- name
- handle
- category_primary
- storefront_mode
- status
- contact_email nullable
- contact_phone nullable
- hero_product_id nullable
- timestamps

### store_domains
Expected important fields:
- id
- store_id
- hostname
- type (`identity`, `custom`)
- is_primary
- status (`pending_dns`, `pending_ssl`, `active`, `failed`)
- is_apex
- timestamps

### store_users
Expected important fields:
- id
- store_id
- user_id
- role (`admin`, `staff`)
- permissions_json nullable
- timestamps

---

## Allowed Small Schema Additions (Only If Really Needed)

Only add these if needed and keep them minimal:

### stores
Optional fields:
- `logo_path` nullable
- `onboarding_completed_at` nullable

Do not add lots of onboarding tables yet.
Keep this milestone minimal.

---

## Routes in Scope

Suggested routes:

### Create store
- `/admin/create-store`
or
- `/onboarding/store`

### Onboarding shell
- `/admin/onboarding`

### Store settings
- `/admin/settings/store`

Use repo conventions if Filament pages already fit better.

---

## Access Rules

### Authenticated user without a store
- If user is logged in
- and has no `store_users` row
- and accesses merchant admin area
- redirect them to create-store screen

### Authenticated user with a store
- Allow normal admin access
- Do not redirect them back to create-store

### Non-authenticated user
- Standard Filament/Laravel auth behavior

---

## UX / UI Requirements

## 1) Create Store Screen

### Layout
- Clean centered card/page
- No complex multi-step wizard yet
- Single-step only

### Fields

#### Store name
- Label: `Store name`
- Required
- Helper text:
  - `This is shown on your storefront.`

#### Store handle
- Label: `Store URL`
- Required
- Helper text:
  - `Used for your store link. Must be unique.`

### Live URL preview
Show a preview under the handle field:
- `https://{handle}.localhost`

### Handle behavior
As user types:
- normalize suggested handle from store name
- lowercase
- spaces become dashes
- remove invalid characters
- collapse repeated dashes

### States

#### Available
Show small success text:
- `Available`

#### Taken
Show small error text:
- `Already taken`

Also show suggestion chips/buttons like:
- `{handle}-id`
- `{handle}-shop`
- `{handle}-official`
- `{handle}-store`
- `{handle}123`

Clicking a suggestion fills the handle field.

### CTA
- Primary button: `Create store`

---

## 2) Onboarding Shell Page

This is only a shell/checklist placeholder in M2.

After successful store creation, redirect user here.

### Show:
- success message:
  - `Your store has been created`
- identity domain
- simple checklist cards:
  - Add first product
  - Choose theme preset
  - Setup shipping
  - Activate payments
  - Publish store

These checklist cards can be static placeholders in M2.
Do not implement the actual flows yet.

---

## 3) Store Settings Page

Minimal basic page only.

### Fields
- Store name
- Contact email
- Contact phone / WhatsApp
- Optional logo placeholder field

### Rules
- Only store admin can edit
- Save updates to `stores`
- Keep it simple

Do not implement:
- policy pages editor
- trust badges editor
- domain management
- billing settings
- shipping settings
- notifications settings

Those come later.

---

## Suggested Implementation Approach

You may use:
- Filament custom pages
- or controllers/views if simpler

Preferred if it matches repo style:
- `CreateStore` page
- `Onboarding` page
- `StoreSettings` page

Suggested support services:
- `HandleSuggestionService`
- `CreateStoreService`

---

## Required Logic

## 1) Handle normalization
Input example:
- `Toko Ku Official`

Normalized handle:
- `toko-ku-official`

Rules:
- lowercase
- trim spaces
- replace spaces and underscores with `-`
- keep only letters, numbers, and dashes
- collapse duplicate dashes

## 2) Handle uniqueness
Check against:
- `stores.handle`
- and/or generated hostname collisions in `store_domains.hostname`

## 3) Store creation transaction
Use one DB transaction to create:
1. `stores`
2. `store_domains`
3. `store_users`

If any step fails, rollback everything.

---

## Required Tests

Add feature/unit tests for:

1. Authenticated user without a store is redirected to create-store screen
2. Authenticated user with a store is not redirected
3. Valid create-store request creates:
   - store
   - identity domain
   - store_user with role admin
4. Duplicate handle is rejected
5. Suggestions are generated for taken handle
6. Handle normalization works
7. Store settings update works

---

## Non-Goals for M2

Do not implement:
- products CRUD
- collections
- theme editor
- storefront rendering from theme JSON
- checkout
- payments
- shipping
- billing
- notifications
- domains management UI
- staff management UI
- customer-side features
- platform admin features

---

## Expected Summary from Codex
At the end of implementation, Codex should summarize:

1. files changed
2. tests added
3. TODOs
4. assumptions made
