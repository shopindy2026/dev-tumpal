# M11B_platform_admin_core_ops.md

Implement M11B only.

This is M11B Platform Admin Core Ops only.
Do not rename it.
Do not drift into M11C impersonation / billing override control actions, or M12 risk / system settings / analytics / CMS / landing site work.
Do not redesign merchant admin, customer storefront, checkout, billing lifecycle, notifications, or shipping flows beyond what is strictly required to expose truthful platform-side operational visibility.

## First
1. Read AGENTS.md
2. Read /docs/agents/role-usage.md
3. Read:
   - /docs/architecture/LOCKED_UX_SPEC_v1.docx
   - /docs/architecture/LOCKED_UX_to_ERD_Coverage_Matrix_v1.docx
   - /docs/architecture/Routes_and_Screens_v1.docx
   - /docs/architecture/Tenant_Domain_Spec_v1.docx
   - /docs/architecture/Text_ERD_Data_Blueprint_v2.md
   - /docs/planning/MVP_Build_Plan_v2.md
   - current platform-auth, platform-route, platform-admin, audit, support-note, billing, payments, domains, orders, shipping, notifications, and merchant-store-resolution files
   - current auth/domain split correction files and recorded platform route normalization TODO context

## You must use these agents
1. design-ui-designer
2. engineering-backend-architect
3. engineering-senior-developer
4. engineering-frontend-developer
5. engineering-senior-developer final review

## Task
Implement M11B Platform Admin Core Ops only.

This milestone must include:
1. platform route normalization to the locked `/platform/*` route family
2. separate central-only platform Filament panel
3. platform login surface
4. global search
5. store profile / store operations detail surface
6. support notes
7. merchant audit logs and platform audit logs visibility
8. truthful read/inspect visibility into earlier milestone state from M1–M10

## PRIMARY GOAL
- Create the real platform operator surface for running the SaaS.
- Normalize platform admin into its own central-only Filament panel under `/platform/*`, not nested under merchant admin.
- Give platform operators a truthful read/inspect layer over stores and key store operational status from M1–M10.
- Expose global search, store profile, support notes, and audit visibility without drifting into impersonation or broader control actions.

## CRITICAL RULES
- This remains inside M11B only.
- Platform admin must be its own central-only Filament panel.
- Platform admin must not remain under `/admin/platform/*` after this milestone.
- Normalize to the locked `/platform/*` route family.
- Do not implement impersonation in this milestone.
- Do not implement billing override action flows in this milestone.
- Do not implement risk scoring UI, suspensions workflow UI, system settings UI, analytics dashboards, or CMS/landing management UI here.
- Do not redesign merchant auth or merchant admin.
- Do not redesign customer/storefront flows.
- Do not expose unsafe cross-tenant write actions.
- Platform surfaces in M11B are primarily read/inspect/operate context surfaces, not broad mutation consoles.
- Merchant-facing truths must remain honest when viewed from platform admin:
  - if payments are pending, show pending
  - if billing is blocked, show blocked
  - if shipping is incomplete, show incomplete
  - if notifications are only queued, do not pretend delivered
- Do not invent derived statuses that conflict with locked source-of-truth fields.
- If a detail is unclear, implement the safest minimal behavior and add a TODO instead of guessing.

## LOCKED ROUTE NORMALIZATION REQUIREMENT
The current temporary `/admin/platform/*` shape must be normalized in this milestone.

### Required final platform route family
- /platform/login
- /platform
- /platform/search
- /platform/stores
- /platform/stores/{store}
- /platform/support
- /platform/audit

Additional nested platform store routes are allowed if needed, but all platform routes must live under `/platform/*`.

### Route rules
- platform routes are central-only
- platform routes must not be served from storefront tenant hostnames
- platform routes must not be nested under merchant `/admin/*`
- central auth/domain split rules must remain intact

## PLATFORM PANEL REQUIREMENTS
Use a separate Filament platform panel.

### Required panel behavior
- central-only
- separate from merchant panel
- separate navigation
- separate auth handling for platform operators
- use `platform_admin_users` or current compatible platform-operator source of truth
- do not make platform a merchant role inside merchant panel

### Required platform login behavior
- `/platform/login` is the real platform login surface
- it must not just alias to merchant login
- platform operator auth must be separated from merchant login flow
- wrong-host access on tenant/storefront domains must 404 or fail in the same safe central-only way established by the auth/domain split work

## REQUIRED PLATFORM SCREENS / SURFACES

### 1. /platform/login
**Title:** Platform login  
**Subtitle:** Sign in to manage the platform.

Requirements:
- platform-operator-only login
- central-only
- wrong host on tenant storefront domains must not serve this page
- do not mix merchant login copy here
- keep UI minimal and operational
- no redesign beyond what is needed for a truthful platform auth surface

### 2. /platform
**Title:** Platform  
**Subtitle:** Review stores and core platform operations.

Sections in exact order:
1. quick platform summary
2. recent store activity
3. pending operational attention
4. shortcuts

#### 1. quick platform summary
Show compact KPIs or summary rows for:
- total stores
- published stores
- stores with payments pending / not active
- stores with billing blocked
- stores needing shipping setup attention
Do not overbuild analytics here; this is an operational snapshot, not M12 analytics.

#### 2. recent store activity
Show recent operational items such as:
- recently created stores
- recently published stores
- recently paid stores if safely derivable
- recently blocked billing states if safely derivable
Keep this operational and simple.

#### 3. pending operational attention
Show concise operational buckets such as:
- stores with payment setup pending
- stores with overdue billing / checkout blocked
- stores missing shipping readiness
- stores with recent failed notifications if a safe and minimal summary is already available
Do not build a notification ops console here.

#### 4. shortcuts
Provide clear links to:
- Global Search
- Stores
- Support Notes
- Audit Logs

### 3. /platform/search
**Title:** Global search  
**Subtitle:** Find stores and orders across the platform.

Sections in exact order:
1. search input and filters
2. results summary
3. stores results
4. order results
5. empty/help state

#### 1. search input and filters
Search input must support searching across:
- store handle
- domain / hostname
- owner email if available in current data model
- order number

Filters:
- result type: all / stores / orders
- store status: all / coming soon / published / suspended
- payments status if safely available: all / not connected / pending / active / rejected
- billing state if safely available: all / active / past due / blocked

#### 2. results summary
Show:
- query
- total results
- result grouping counts

#### 3. stores results
Columns required:
- Store
- Handle
- Primary domain
- Store status
- Payments
- Billing
- Updated
- Action

Action:
- View store profile

#### 4. order results
Columns required:
- Order number
- Store
- Customer
- Payment status
- Fulfillment status
- Created
- Action

Action:
- View store profile with order context entry point, or direct order context page if safely added inside platform panel
Do not create broad platform order-management actions here.

#### 5. empty/help state
Merchant-friendly operator copy explaining supported search keys.

### 4. /platform/stores
**Title:** Stores  
**Subtitle:** Review stores and their operational status.

Sections in exact order:
1. filters
2. stores table
3. empty/help state

#### 1. filters
Filters required:
- Store status: all / coming soon / published / suspended
- Payments status: all / not connected / pending / active / rejected
- Billing state: all / active / past due / blocked
- Shipping readiness: all / ready / needs attention
- Domain state: all / identity only / custom pending / custom active
- Notifications health optional only if safely derivable, otherwise omit
Search:
- store name
- handle
- hostname/domain
- owner email if available

#### 2. stores table
Columns required:
- Store
- Owner / Primary contact
- Store status
- Primary domain
- Payments
- Billing
- Shipping
- Created
- Action

Column behavior:
- Store shows name + handle
- Owner / Primary contact uses the best truthful available central ownership/contact field; if ownership is not explicitly modeled, use safest available merchant/admin contact and label it accurately
- Payments shows not connected / pending / active / rejected
- Billing shows active / past due / blocked based on subscription truth
- Shipping shows ready / needs attention based on current readiness truth
- Action:
  - View store profile

#### 3. empty/help state
Short operator-focused copy only.

### 5. /platform/stores/{store}
**Title:** Store {name}
**Subtitle:** Review this store’s profile, status, and operational context.

Sections in exact order:
1. store identity summary
2. operational status summary
3. domains
4. payments
5. billing
6. shipping
7. notifications
8. recent orders snapshot
9. support notes
10. audit summary
11. actions / operator note

#### 1. store identity summary
Show:
- store name
- handle
- store status
- storefront mode if safely available
- created date
- primary domain if active
- provider identity domain

#### 2. operational status summary
Show concise status cards or rows for:
- storefront status
- payments status
- billing state
- shipping readiness
- notifications summary if safely available
This section must summarize current operational truth from existing systems, not guessed composite labels.

#### 3. domains
Show:
- identity domain
- custom domains list
- domain type
- status
- primary vs alias
- verification method if stored
- last updated if available
Do not add domain mutation controls here.

#### 4. payments
Show:
- provider
- payments status
- provider account/sub-account ID if platform-safe to display
- enabled methods summary
- last status note / action-required note if available
Do not add edit controls or manual provider actions here.

#### 5. billing
Show:
- subscription plan
- stage: trial / intro / standard
- active until
- past due days
- current unpaid invoice if any
- checkout blocked or not
- billing override active state if one exists, but do not add override action controls in M11B
- stable payment link visibility only if platform-safe and already part of current ops needs
Do not add manual override buttons here in M11B.

#### 6. shipping
Show:
- origin setup summary
- selected couriers summary
- shipping readiness status
- high-level missing-data note if product weights/readiness are incomplete and that truth is already surfaced by current services
Do not build a shipping ops console here.

#### 7. notifications
Show:
- channel toggles summary
- whether templates are default or store-overridden at a high level if safely derivable
- recent outbox snapshot summary:
  - queued count
  - sent count
  - failed count
Keep this high-level. Do not build a full notification console in M11B.

#### 8. recent orders snapshot
Show a concise recent orders table.
Columns:
- Order
- Customer
- Payment
- Fulfillment
- Total
- Created
Limit to a small recent slice only.
This is context, not a full platform order-management module.

#### 9. support notes
Embedded support-notes section with:
- notes list
- add note action/form
Fields for add note:
- note body
- optional tags if current schema supports them
Behavior:
- platform admin can add internal note for this store
- notes remain internal only
- newest first

#### 10. audit summary
Show two grouped summaries or tabs:
- merchant audit log snapshot
- platform audit log snapshot
At minimum include:
- timestamp
- actor
- action
- entity
- short metadata preview if safely available
Provide link to broader audit view if implemented.

#### 11. actions / operator note
Read-only note block or minimal actions block.
Allowed actions in M11B:
- add support note
- navigate to audit logs
- navigate to search
Do not add impersonation or billing override actions here yet.

### 6. /platform/support
**Title:** Support notes  
**Subtitle:** Review and add internal store support notes.

Sections in exact order:
1. filters
2. support notes table
3. add note entry point or contextual guidance

#### 1. filters
Filters:
- store
- tag if supported
- recent timeframe
Search:
- store name
- handle
- note text

#### 2. support notes table
Columns required:
- Store
- Tag(s)
- Note preview
- Added by
- Created
- Action

Action:
- View store profile

#### 3. add note entry point or contextual guidance
If notes are only added from store profile, explain that clearly and link to store search/profile.
If add-from-index is safely supported, keep it simple and store-linked.

### 7. /platform/audit
**Title:** Audit logs  
**Subtitle:** Review merchant and platform actions across the platform.

Sections in exact order:
1. filters
2. audit table
3. help note

#### 1. filters
Filters required:
- log type: all / merchant / platform
- store
- actor
- action
- timeframe
Search:
- action
- entity type
- entity id if safely supported

#### 2. audit table
Columns required:
- Time
- Log type
- Store
- Actor
- Action
- Entity
- Details

Behavior:
- merchant logs and platform logs must remain clearly distinguishable
- actor labeling should be accurate:
  - merchant staff/admin actor for merchant logs
  - platform operator for platform logs

#### 3. help note
Explain:
- merchant logs come from store-side actions
- platform logs come from platform operator actions
Do not expose internal implementation jargon.

## REQUIRED DATA / BACKEND REQUIREMENTS

Use and expose the locked data model and earlier milestone truth already built:

### Platform/operator identity
- platform_admin_users

### Support notes / audit
- store_support_notes
- merchant_audit_logs
- platform_audit_logs

### Core store identity and status
- stores
- store_domains
- store_users where needed for ownership/contact context

### Payments
- store_payments

### Billing
- subscription_plans
- store_subscriptions
- subscription_invoices
- billing_overrides (read-only visibility in M11B)

### Shipping
- shipping_profiles
- order_shipping_lines
- order_shipments
- any existing readiness services

### Notifications
- store_notification_settings
- notification_templates
- notification_outbox

### Orders context
- orders
- order_items
- payment_attempts
- payment_ledger_entries where relevant for read-only context

## REQUIRED BEHAVIORAL RULES

### Global search behavior
- search across store handle/domain/owner email/order number as locked
- results must not leak data outside platform admin
- do not add destructive actions from search results

### Store profile behavior
- truthful operational visibility only
- no fake computed statuses
- use existing service/source-of-truth seams where possible
- if some status is not safely derivable, omit it or label it carefully instead of guessing

### Support notes behavior
- internal only
- platform admin only
- linked to store
- newest first
- add note requires platform-authenticated actor
- use existing tags field if present; do not invent heavy ticketing workflow

### Audit behavior
- keep merchant and platform logs separate in data and clearly distinguishable in UI
- do not merge them into one ambiguous type
- no impersonation log UI yet unless it is already harmlessly part of current platform audit visibility

## PLATFORM PANEL / AUTH REQUIREMENTS
- implement real `/platform/login`
- protect `/platform/*` with platform admin auth only
- central-only host enforcement applies
- tenant storefront hosts must not serve platform panel or login
- remove or migrate temporary `/admin/platform/*` routing so the platform panel’s canonical route family is `/platform/*`
- preserve merchant panel under `/admin/*`
- do not break merchant central auth/admin while normalizing platform panel

## TENANCY / SAFETY RULES
- platform admins can inspect across stores, but this does not mean merchant-side scoping can be bypassed elsewhere
- merchant store context rules remain untouched
- storefront hostname resolution remains untouched
- platform panel must remain central-only
- support notes and platform audit actions must always record platform actor identity

## UX / COPY REQUIREMENTS
Minimal redesign only.
Operational, clear, truthful language.
Use merchant-safe / operator-safe wording.
Avoid raw provider jargon where merchant-safe wording already exists, but platform panel may show more technical context than merchant UI when useful and safe.

Preferred labels:
- Payments
- Billing
- Shipping
- Support notes
- Audit logs
- Platform
- Store profile
- Global search

Do not over-decorate or overbuild dashboards here.

## AUDIT / LOGGING REQUIREMENTS
At minimum:
- adding support note should create/store platform actor attribution correctly
- platform route normalization and login should not break existing platform audit patterns
- do not silently drop actor identity on platform-side create/read flows that should be attributable

## DO NOT IMPLEMENT
- impersonation entry or impersonation execution
- billing override action buttons
- risk scoring UI
- suspension workflows UI
- system settings editor
- analytics dashboards
- CMS / landing site editor
- platform-wide notification console
- platform order-management console
- platform-side store mutation console beyond support notes
- merchant-side RBAC redesign

## TESTING REQUIREMENTS
Add targeted tests for at least:

### Platform auth / routing
1. `/platform/login` is served on central app host
2. `/platform/login` is not served on tenant storefront host
3. `/platform/*` panel routes are central-only
4. old `/admin/platform/*` canonical access is normalized or safely redirected according to the chosen migration strategy
5. merchant `/admin/*` remains unaffected
6. storefront tenant routes remain unaffected

### Platform panel / search
7. authenticated platform admin can access `/platform`
8. platform admin can access global search
9. global search can find stores by handle
10. global search can find stores by hostname/domain
11. global search can find order by order number
12. non-platform user cannot access platform routes

### Stores / store profile
13. platform stores list renders truthful key statuses
14. store profile renders identity, domains, payments, billing, shipping sections
15. store profile support notes section renders
16. store profile audit summary renders
17. read-only visibility into billing override state does not expose action controls

### Support notes
18. platform admin can add support note to store
19. support note is store-linked and actor-linked
20. support notes list/filter works for at least basic store search

### Audit logs
21. merchant audit logs and platform audit logs are distinguishable in audit view
22. audit filters work at least for log type and store

### Regression
23. merchant central auth/admin still works
24. customer storefront auth still works
25. auth/domain split protections still work
26. tenant/storefront domain resolution still works

Run at least:
- php artisan view:clear
- php artisan view:cache
- targeted M11B tests
- directly affected auth/domain tests
- directly affected merchant/platform auth tests
- directly affected billing/search/support-note/audit tests

## EXPECTED OUTPUT FORMAT
1. screen contract restated by design-ui-designer
2. review notes from engineering-senior-developer
3. files changed by engineering-frontend-developer
4. final review from engineering-senior-developer
5. tests run and results
6. TODOs
7. assumptions made

## IMPORTANT REMINDERS
- Be extremely specific and operational.
- Do not simplify or partially reinterpret the locked docs; they are the implementation contract.
- Normalize platform routes and panel structure correctly in this milestone.
- Keep M11B focused on platform core ops visibility, not control actions.
- Read earlier milestone truths; do not re-invent them.
