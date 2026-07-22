# M1 Tenant / Domain Resolution

## Scope
Build the minimum multi-tenant foundation so the app can:

1. Resolve a store by hostname
2. Show storefront state by store status:
   - coming_soon
   - published
   - suspended
3. Support identity/custom domains in the data model
4. Redirect non-primary domains to the active primary domain with 301
5. Keep Filament admin working on the main host

## Definition of Done
M1 is complete when:

1. A request to tokoku.localhost resolves to the correct store
2. If the current host is not the active primary host, the app 301 redirects to the primary host
3. coming_soon store shows Coming Soon page
4. suspended store shows Store Unavailable page
5. published store shows simple Published placeholder page
6. /admin still works on the main host
7. Tests exist for hostname resolution and redirect/status behavior

## Tables in Scope
### stores
- id
- name
- handle (unique)
- category_primary enum: fashion, skincare, other
- storefront_mode enum: catalog, single_product
- status enum: coming_soon, published, suspended
- contact_email nullable
- contact_phone nullable
- hero_product_id nullable
- timestamps

### store_domains
- id
- store_id FK
- hostname unique
- type enum: identity, custom
- is_primary boolean
- status enum: pending_dns, pending_ssl, active, failed
- is_apex boolean
- timestamps
- index: store_id + is_primary

### store_users
- id
- store_id FK
- user_id FK
- role enum: admin, staff
- permissions_json nullable
- timestamps
- unique: store_id + user_id

## Models / Relationships
### Store
- hasMany domains
- hasMany storeUsers

### StoreDomain
- belongsTo store

### StoreUser
- belongsTo store
- belongsTo user

## Required Support Class
Create:
- App\Support\CurrentStore

Responsibilities:
- hold current resolved store for the request lifecycle
- expose:
  - set(?Store $store): void
  - get(): ?Store
  - id(): ?int
  - hasStore(): bool

## Required Middleware
### ResolveStoreFromHost
Purpose:
- read request host
- resolve store_domains.hostname
- eager load store
- store current store in CurrentStore
- allow central/admin routes without storefront tenant resolution
- unknown storefront hostname returns 404

### RedirectToPrimaryDomain
Purpose:
- if current request host is not active primary host and store has active primary host, redirect 301
- preserve path and query string
- storefront only
- do not affect admin/central routes

### EnsureStorefrontAccessible
Purpose:
- suspended -> unavailable page
- coming_soon -> coming soon page
- published -> continue to controller

## Storefront Routes in Scope
Only implement the minimum storefront route for M1:
- GET /

Behavior:
- coming_soon -> storefront/coming-soon.blade.php
- suspended -> storefront/unavailable.blade.php
- published -> storefront/home.blade.php

## UI / UX for M1
### Coming Soon page
- clean centered layout
- show store name
- simple text: store is coming soon
- no navigation, no cart, no product UI

### Unavailable page
- generic wording only
- do not reveal suspension reason

### Published placeholder page
- show store name
- simple placeholder message only

## Seeder
Create one sample store:
- name: Tokoku
- handle: tokoku
- status: coming_soon
- category_primary: fashion
- storefront_mode: catalog

Create one domain:
- hostname: tokoku.localhost
- type: identity
- is_primary: true
- status: active

Create one merchant user and attach via store_users with role admin.

## Local Hosts File
Add:
127.0.0.1 tokoku.localhost

## Tests Required
1. Hostname resolves correct store
2. Coming Soon page shown for coming_soon store
3. Published placeholder page shown for published store
4. Unavailable page shown for suspended store
5. Non-primary domain redirects 301 to primary domain preserving path/query
6. Unknown storefront hostname returns 404
7. /admin still works on main host

## Non-Goals
Do not implement:
- products
- collections
- themes
- cart
- checkout
- payments
- shipping
- billing
- notifications
- staff UI
- platform admin ops
