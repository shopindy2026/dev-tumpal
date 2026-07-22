# M11C — Platform System Settings

## Milestone name

**M11C — Platform System Settings**

---

# 1. Milestone intent

M11C introduces a **central-only platform settings surface** for platform operators under the existing `/platform/*` panel.

This milestone exists to give the platform owner/operator a controlled way to manage **global platform defaults and operational policies** that are genuinely intended to be platform-configurable.

This milestone is **not** a general “owner super-admin everything” milestone.  
It is specifically about **system settings**, with clear separation between:

- **editable platform-controlled settings**, and
- **read-only policy summaries / locked product rules**

The milestone must preserve all boundaries established in M11B:

- platform panel remains central-only
- merchant panel remains under `/admin/*`
- storefront/tenant hosts do not serve platform pages
- platform auth remains separate from merchant auth
- auditability remains explicit
- no collapse of platform concerns back into merchant concerns

---

# 2. Primary objective

Create a **single canonical platform page** at:

```text
/platform/settings
```

inside the **platform Filament panel**, where a platform operator can:

- inspect current global settings
- update allowed platform defaults
- see which policies are read-only vs editable
- save validated settings
- generate platform audit entries for changes
- avoid any false UI implication that non-configurable product rules are configurable

---

# 3. Canonical route and panel placement

## Canonical path
```text
/platform/settings
```

## Required placement
- central-only platform panel
- same platform auth boundary as M11B
- not mounted under merchant admin
- not duplicated under any `/admin/*` route family
- not exposed through tenant/storefront host routing

## Forbidden route forms
These must **not** exist as active platform settings entrypoints:

```text
/admin/platform/settings
/admin/settings/platform
/settings/platform
/platform/system-settings   (unless this is a deliberate internal class name but not the canonical URL)
```

Only one canonical user-facing route is allowed:

```text
/platform/settings
```

If legacy redirects are ever introduced later, that must be a separate decision.  
For M11C, do **not** introduce legacy route clutter.

---

# 4. Exact screen contract

## Route
```text
/platform/settings
```

## Title
**System settings**

## Subtitle
**Manage global platform defaults and operational rules.**

## Audience
- central-only
- platform-operator-only
- no merchant-facing copy
- no store-owner-oriented wording
- no storefront language

## Sections in exact order
1. billing defaults
2. platform limits and store rules
3. checkout and publish rules
4. notification defaults
5. change summary and save actions
6. audit and last updated context

Do not reorder these sections without an explicit design decision.

---

# 5. Section 1 — Billing defaults

## Purpose
This section manages the platform-wide defaults and policy values for subscription billing behavior.

These values are **platform authority values**, not merchant-editable values.

## Required fields

### A. Trial period days
- label: `Trial period days`
- type: integer input
- unit: days
- editable: yes

### B. Intro price amount
- label: `Intro price amount`
- type: currency / numeric input
- currency context: IDR
- editable: yes

### C. Intro pricing duration months
- label: `Intro pricing duration`
- type: integer input
- unit: months
- editable: yes

### D. Standard monthly price amount
- label: `Standard monthly price`
- type: currency / numeric input
- currency context: IDR
- editable: yes

### E. Prepay 3 months enabled
- label: `Allow 3-month prepay`
- type: boolean toggle / switch
- editable: yes

### F. Prepay 6 months enabled
- label: `Allow 6-month prepay`
- type: boolean toggle / switch
- editable: yes

### G. Prepay 6 months discount percent
- label: `6-month prepay discount`
- type: numeric input
- unit: percent
- editable: yes

### H. Prepay 12 months enabled
- label: `Allow 12-month prepay`
- type: boolean toggle / switch
- editable: yes

### I. Prepay 12 months discount percent
- label: `12-month prepay discount`
- type: numeric input
- unit: percent
- editable: yes

### J. Grace period days after due date
- label: `Grace period days`
- type: integer input
- unit: days
- editable: yes

### K. Billing reminder schedule defaults
This can be represented one of two safe ways in M11C:

#### Safe version preferred
Read/write structured values:
- `Send invoice on creation`: boolean
- `Reminder X days before due`: integer or null
- `Reminder on due date`: boolean
- `Reminder X days after due`: integer or null
- `Final reminder before checkout block`: integer or null

#### Simpler MVP version acceptable
Read/write JSON-backed controlled preset represented in UI as:
- invoice created reminder enabled
- due-date reminder enabled
- overdue reminder enabled
- final reminder enabled

Pick one implementation style and stay consistent.

## Validation rules

### Trial period days
- required
- integer
- minimum: 0
- maximum: 90

### Intro price amount
- required
- numeric/integer
- minimum: 0
- must not be negative

### Intro pricing duration months
- required
- integer
- minimum: 0
- maximum: 24

### Standard monthly price amount
- required
- numeric/integer
- minimum: 0

### Prepay toggles
- boolean only

### Prepay discount values
- if corresponding prepay mode is disabled, discount may be:
  - either forced to `0`, or
  - retained but ignored
- choose one rule and enforce it consistently
- recommended: allow value storage but require enabled toggle for effect
- minimum: 0
- maximum: 100
- should realistically be bounded lower if you want business safety, e.g. 0–50

### Grace period days
- required
- integer
- minimum: 0
- maximum: 30

### Reminder values
- integer or null depending on design
- cannot be negative
- must not produce impossible scheduling contradictions if relative offsets are used

## Behavioral rules
- changing these values updates **future behavior**, not retroactive invoice mutation, unless explicitly designed otherwise
- M11C must **not silently recalculate historical invoices**
- if some values only affect new stores / new billing cycles, that must be stated in helper text or behavior rules
- avoid UI that implies existing issued merchant invoices are rewritten retroactively

## Required helper truthfulness
If a value affects only future invoices or future subscriptions, say so clearly.

Do not imply:
- “all stores are instantly re-priced retroactively”
- “all old invoices are rewritten”
unless that is genuinely implemented, which it should not be in M11C

---

# 6. Section 2 — Platform limits and store rules

## Purpose
This section manages global store/platform limits and immutable-or-editable policy settings, with honest distinction between what is configurable and what is locked by product architecture.

## Required fields

### A. Maximum custom domains per store
- label: `Maximum custom domains per store`
- type: integer input
- editable: yes

### B. Provider identity domain required
- label: `Provider identity domain is always required`
- type: boolean / status display
- editable: **read-only summary unless you truly support disabling it**
- recommended for M11C: read-only

Because your locked product rule says each store has a permanent provider identity domain, this should not be casually editable unless architecture truly supports disabling it.

### C. Alias domains allowed
- label: `Allow alias domains`
- type: boolean toggle or read-only
- editable: yes only if backend truly supports platform-level disabling
- otherwise read-only summary

### D. Primary custom domain required for publish
- label: `Require a primary custom domain before publish`
- type: boolean summary/toggle
- editable: likely **read-only false** unless product supports this configurable policy
- recommended: read-only summary

### E. Publish requires at least one product
- label: `Publish requires at least one product`
- type: boolean summary/toggle
- editable: **read-only summary** unless you intentionally want to make this configurable
- recommended: read-only

### F. Maximum active staff members per store
- label: `Maximum active staff per store`
- type: integer input or nullable
- editable: yes only if you want a platform limit
- if MVP is “effectively unlimited,” either:
  - omit this field, or
  - show read-only `No enforced limit`
- do not invent monetization logic unless already intended

### G. Reserved provider subdomain namespace enforcement
- label: `Reserved provider subdomain names enforced`
- type: status / boolean summary
- editable: read-only unless configurable in architecture
- recommended: read-only

## Validation rules

### Maximum custom domains per store
- required
- integer
- minimum: 1
- maximum: 100
- recommended business bound for MVP: 1–10
- if current product rule is 3, initial stored value should be 3

### Alias domains allowed
- boolean if editable

### Maximum active staff per store
- if editable:
  - nullable or integer
  - minimum: 1
  - maximum: sensible bound
- if unlimited allowed:
  - null can mean unlimited, but UI must state this clearly

## Truthfulness rules
This section must not fake flexibility.

If the system is not truly built to support a setting as a live policy, then show it as:

- read-only status
- read-only policy summary
- locked product rule

Do not show a toggle that saves but does nothing.

That is forbidden.

---

# 7. Section 3 — Checkout and publish rules

## Purpose
This section clarifies and, where appropriate, controls global publish/checkout policy behavior.

This section is high risk because some rules in your product are **hard business invariants**.  
Therefore M11C must clearly separate:

- configurable policy
- locked invariant

## Required policy items to display

### A. Checkout requires active payment status
- label: `Checkout requires active payment status`
- recommended behavior: read-only summary
- based on locked platform rule: checkout enabled only if payments status is active
- editable only if you actually support changing this platform-wide safely

### B. Browsing allowed when payment status is not active
- label: `Browsing remains available when payments are not active`
- recommended: read-only summary
- reflects current locked rule

### C. Checkout blocked after overdue grace window
- label: `Checkout is blocked after billing grace window ends`
- recommended: read-only summary or linked to grace rule in billing defaults
- should reflect real business logic

### D. Browsing allowed while billing blocks checkout
- label: `Browsing remains available when billing blocks checkout`
- recommended: read-only summary
- reflects existing locked behavior

### E. Publish requires minimum product count
- label: `Minimum products required to publish`
- type: integer summary or editable integer
- recommended: read-only summary if current invariant is fixed at 1

### F. Publish allowed while payments are pending
- label: `Publish is allowed while payments onboarding is pending`
- recommended: read-only summary
- reflects your current product rule

### G. Checkout disabled when store not published
- label: `Checkout disabled unless store is published`
- recommended: read-only summary

## Absolute rule for this section
Do not create editable controls for rules that the rest of the application is not actually built to read dynamically.

For example, if your application logic currently hardcodes:

- publish requires at least 1 product
- checkout requires active payment status
- browsing allowed while checkout disabled

and those are enforced across multiple services, middleware, and pages, then M11C should expose them as **policy summary cards**, not fake editable toggles.

## Acceptable implementation pattern
This section can be a **read-only policy summary block** with badges like:

- Editable in this milestone
- Locked product rule
- Derived from billing defaults
- Informational only

That is acceptable and preferred if backend configurability is not yet designed.

---

# 8. Section 4 — Notification defaults

## Purpose
Manage platform-level notification defaults that new stores can inherit, without expanding into full platform-wide template-content CMS unless intentionally in scope.

## Required fields

### A. Default customer email notifications enabled
- type: boolean
- editable: yes

### B. Default customer WhatsApp notifications enabled
- type: boolean
- editable: yes

### C. Default merchant email notifications enabled
- type: boolean
- editable: yes

### D. Default merchant WhatsApp notifications enabled
- type: boolean
- editable: yes

### E. Default language
- type: enum/select
- values:
  - `id`
  - `en`
- editable: yes

### F. New stores inherit notification defaults automatically
- type: boolean
- editable: yes

### G. Existing stores automatically sync future default changes
- type: boolean or read-only policy summary
- editable: only if truly implemented
- recommended: read-only or omitted unless you intentionally support inheritance resync behavior

## Validation
- booleans for toggles
- default language must be allowed enum only
- no null invalid state unless explicitly allowed

## Behavioral rule
M11C should clearly define whether these defaults apply to:

- new stores only, or
- all stores without overrides, or
- all stores retroactively

Recommended M11C behavior:
- settings are **defaults for new stores**
- existing stores with their own settings are not silently overwritten
- existing stores without explicit overrides may continue to inherit only if your current architecture supports it cleanly

This must be explicit in both code behavior and UI copy.

Do not leave this ambiguous.

---

# 9. Section 5 — Change summary and save actions

## Purpose
Make setting changes explicit, reviewable, and safe.

## Required behaviors

### A. Save settings action
- validates all editable inputs
- persists only allowed editable settings
- does not mutate read-only policy fields
- writes audit entries
- returns visible success feedback

### B. Reset unsaved changes action
- restores current persisted values into the form
- does not touch database
- clears dirty-state safely

### C. Change summary block
Must show one of:
- dirty fields list before save, or
- changed count and field names, or
- grouped summary of changed keys

This is required because system settings are high impact.

## Save behavior rules
- no silent partial success
- if validation fails, nothing should be persisted
- if one field fails validation, the save should be atomic for the settings submission
- success message should indicate whether changes were saved successfully
- if no fields changed, either:
  - disable save action, or
  - show “No changes to save”
- do not create noisy audit entries on no-op save

---

# 10. Section 6 — Audit and last updated context

## Purpose
Show platform operators who last changed settings and when.

## Required display items

### A. Last updated at
- timestamp
- visible on page

### B. Last updated by
- operator identity if known
- visible on page

### C. Recent change context
One of:
- short recent changed keys summary, or
- link to platform audit logs filtered to system settings changes

Recommended:
- show last updated at / by inline
- provide link to `/platform/audit` filtered to settings-related entries

## Rule
This context must reflect actual persisted state and audit state.  
Do not fabricate it from session or cache-only info.

---

# 11. Data model contract

## Recommended model
Use a dedicated persistent store for system settings.

### Recommended table
`system_settings`

## Recommended columns

### key
- string
- unique
- example: `billing.trial_days`

### value
- text / json / string depending on storage design

### value_type
- string enum-ish metadata
- examples:
  - `integer`
  - `boolean`
  - `string`
  - `json`
  - `enum`

### group
- string
- examples:
  - `billing`
  - `platform_limits`
  - `checkout_rules`
  - `notifications`

### updated_by
- nullable foreign key to users
- stores last updater identity

### created_at / updated_at
- required

## Key naming guidance
Use stable dotted keys. Example set:

### Billing
- `billing.trial_days`
- `billing.intro_price_amount`
- `billing.intro_duration_months`
- `billing.standard_monthly_price_amount`
- `billing.prepay_3m_enabled`
- `billing.prepay_6m_enabled`
- `billing.prepay_6m_discount_percent`
- `billing.prepay_12m_enabled`
- `billing.prepay_12m_discount_percent`
- `billing.grace_period_days`
- `billing.reminder_schedule`

### Platform limits
- `platform_limits.max_custom_domains_per_store`
- `platform_limits.alias_domains_allowed`
- `platform_limits.max_active_staff_per_store`

### Notification defaults
- `notifications.default_customer_email_enabled`
- `notifications.default_customer_whatsapp_enabled`
- `notifications.default_merchant_email_enabled`
- `notifications.default_merchant_whatsapp_enabled`
- `notifications.default_language`
- `notifications.auto_apply_to_new_stores`

## Read-only policy summary values
Do **not** store fake settings for rules you are not ready to make configurable.

For those, derive from:
- existing configuration/constants
- existing business rules
- existing locked platform behavior

Do not create keys just to make UI look configurable.

---

# 12. Service-layer contract

Implement a dedicated service to manage read/write settings access.

## Recommended service
`SystemSettingsService`

## Responsibilities
- read settings by key/group
- provide default fallback values
- coerce stored values to expected types
- validate editable settings payload
- persist changes atomically
- expose read-only policy summaries
- return diff of old vs new values for auditing

## Forbidden patterns
- scattered direct `SystemSetting::where(...)->update(...)` calls from pages/controllers
- multiple sources of truth for same setting
- page class manually coercing everything without service abstraction
- read-only policy summaries stored as editable settings if not truly configurable

## Required service capabilities
At minimum:

### getEditableSettings()
Returns grouped current editable values.

### getReadonlyPolicySummary()
Returns grouped read-only policy states.

### updateSettings(array $payload, User $actor)
- validates
- coerces
- persists atomically
- returns diff
- writes updater info

### getLastUpdatedContext()
Returns:
- last updated timestamp
- last updated by

---

# 13. Source-of-truth honesty rule

This is one of the most important rules in M11C.

For every displayed item, engineering must classify it into exactly one of these categories:

## Category A — Editable source of truth
The value is stored in system settings and application logic is expected to read it as an actual governing setting.

Examples likely safe:
- trial period days
- intro price amount
- intro duration
- grace period days
- prepay enabled/discount defaults
- notification default toggles
- default language

## Category B — Read-only policy summary
The value is displayed to communicate current platform behavior, but is not saved from this page.

Examples likely better as read-only:
- provider identity domain always required
- publish requires at least one product
- checkout requires active payment status
- browsing remains enabled while checkout is blocked
- publish allowed while payments onboarding pending

## Forbidden category
Fake editable field:
- control looks editable
- user can change/save it
- backend accepts it
- app behavior does not actually honor it

This is forbidden in M11C.

---

# 14. Platform auth and access control

## Platform operator source of truth
Use the same current source as M11B:

```text
users.is_platform_admin
```

## Required access rules
- guest user cannot access `/platform/settings`
- merchant user cannot access `/platform/settings`
- platform operator can access `/platform/settings`
- tenant/storefront hosts cannot serve `/platform/settings`
- merchant panel remains untouched

## Required enforcement layers
- panel access
- page access
- any save/mutation action
- audit write path

Do not rely only on hidden navigation.

---

# 15. Audit logging contract

Every persisted settings change must create platform audit records.

## Required audit contents
For each save operation, capture:

- actor user id
- actor identity
- event type / action
- changed keys
- old values
- new values
- timestamp
- route / context if already standard in your audit model

## Preferred action naming
Examples:
- `system_settings.updated`
- `platform.system_settings.updated`

Choose one naming convention and keep it consistent with existing platform audit conventions.

## No-op behavior
If operator clicks save with no effective changes:
- do not create noisy audit entries
- either disable save button or return “No changes detected”

## Failure behavior
If validation fails or persistence fails:
- no partial audit entry claiming success
- no partial setting mutation
- audit only successful committed updates

---

# 16. UI behavior contract

## Dirty-state behavior
The page must be able to distinguish:
- persisted values
- current edited values
- unsaved changes

## Validation feedback
- field-level error messages where applicable
- grouped save error feedback acceptable
- errors must be specific enough to correct the input
- no generic silent failure

## Read-only presentation
Read-only policy items must look meaningfully distinct from editable settings.

Recommended distinctions:
- locked badge
- “Informational only”
- “Derived from current platform rules”
- disabled control with explicit locked explanation
- summary card instead of fake form input

## Success feedback
On successful save:
- clear success message
- form values reflect persisted current values
- last updated context refreshes
- change summary resets

---

# 17. Non-goals / hard exclusions

The following are explicitly out of scope for M11C.  
If they appear in implementation, they are boundary violations.

## Owner/platform features excluded
- fraud scoring engine
- risk thresholds management
- suspension controls redesign
- billing override per store
- merchant impersonation
- platform analytics dashboards
- landing-page CMS / website CMS
- feature flagging framework
- experimentation/A-B testing controls
- operator RBAC redesign
- multi-operator permissions redesign
- per-store system override matrix
- notification delivery status analytics
- queue/scheduler redesign
- payout controls expansion beyond existing normalized behavior
- editable global notification template content, unless explicitly pulled in later

## Merchant features excluded
- merchant billing page redesign
- merchant notification editor redesign
- merchant domain settings redesign
- merchant checkout UX changes
- merchant theme editor changes

## Infra exclusions
- dynamic config bootstrapping across the whole app if not already architected
- refactoring every product rule to be DB-driven
- introducing a new policy engine

M11C should be **controlled and bounded**.

---

# 18. Engineering implementation rules

## Allowed architectural changes
- add `SystemSetting` model
- add migration for `system_settings`
- add `SystemSettingsService`
- add Filament platform page
- add platform audit logging integration for settings changes
- add tests for settings access/persistence/audit

## Caution areas
### A. Do not convert hardcoded business invariants into dynamic settings unless explicitly intended
That is a separate architectural decision.

### B. Do not use `.env` as mutable runtime admin settings storage
Admin-edited platform settings must live in the database, not `.env`.

### C. Do not bypass service layer for writes
All writes should go through a single controlled path.

### D. Do not let page class contain policy truth logic that diverges from service logic
Keep page thin.

---

# 19. View / screen design contract

## General tone
- platform-operator tone
- operational/admin clarity
- not merchant-oriented
- not marketing language

## Section structure expectation
Each major section should clearly separate:
- editable controls
- locked summaries
- helper explanation

## Visual distinction
Recommended badges or labels:
- `Editable`
- `Locked rule`
- `Derived`
- `Defaults for new stores`
- `Affects future billing cycles`

This is not decorative.  
It is functional truthfulness.

---

# 20. Default values contract

Initial seeded or fallback values should align with your already locked product/business decisions.

## Recommended initial values

### Billing
- `billing.trial_days = 7`
- `billing.intro_price_amount = 10000`
- `billing.intro_duration_months = 3`
- `billing.standard_monthly_price_amount = 99000`
- `billing.prepay_3m_enabled = true`
- `billing.prepay_6m_enabled = true`
- `billing.prepay_6m_discount_percent = 5`
- `billing.prepay_12m_enabled = true`
- `billing.prepay_12m_discount_percent = 10`
- `billing.grace_period_days = 7`

### Platform limits
- `platform_limits.max_custom_domains_per_store = 3`
- `platform_limits.alias_domains_allowed = true`

### Notifications
- customer email default = true
- customer WhatsApp default = true
- merchant email default = true
- merchant WhatsApp default = true
- default language = `id`
- auto apply to new stores = true

These should be either seeded on migration or provided as service-level defaults when no row exists yet.

## Rule
Pick one fallback strategy and keep it consistent:
- explicit seeded rows, or
- service defaults inserted lazily, or
- service defaults returned without row creation until first save

Recommended:
- seed explicit rows for editable settings so operational state is concrete

---

# 21. Migration contract

## Recommended migration
Create a migration for `system_settings`.

## Required schema characteristics
- unique index on `key`
- index on `group`
- index on `updated_by` if useful
- timestamps
- nullable foreign key on `updated_by` if user deletion is possible and you want soft decoupling

## Seeder / bootstrap behavior
If you seed defaults:
- do it idempotently
- do not create duplicates
- ensure predictable initial state in fresh environments

---

# 22. Test contract

Create a dedicated feature test file, for example:

```text
tests/Feature/PlatformSystemSettingsTest.php
```

## Required access tests

### Test 1
Guest visiting `/platform/settings`
- expected: redirect to `/platform/login`

### Test 2
Merchant user visiting `/platform/settings`
- expected: forbidden/redirect/denied according to platform access pattern
- expected: no page render

### Test 3
Platform operator visiting `/platform/settings`
- expected: 200
- expected: correct title/subtitle visible

### Test 4
Tenant/storefront host requesting `/platform/settings`
- expected: platform page not served on tenant host
- must respect central/tenant separation

## Required rendering tests

### Test 5
Page shows editable billing defaults
- trial days
- intro amount
- intro duration
- standard monthly price
- grace period
- notification defaults

### Test 6
Page shows read-only policy summaries
- provider identity domain requirement
- publish requires at least one product
- checkout requires active payment status
- browsing allowed when checkout blocked

## Required persistence tests

### Test 7
Valid settings payload saves successfully
- assert DB rows updated
- assert values coerced correctly
- assert response success

### Test 8
Invalid numeric values rejected
Examples:
- negative price
- grace period > max bound
- invalid percent > 100
- invalid language value

### Test 9
No-op save does not create audit entry
- same submitted values
- no extra platform audit log row

### Test 10
Changed save creates correct audit entry
- changed keys listed
- old values captured
- new values captured
- actor is correct

## Required truthfulness tests

### Test 11
Read-only policy fields are not persisted through editable save payloads
If malicious payload includes read-only keys:
- ignore or reject them
- do not mutate system settings for non-editable policy items

### Test 12
Settings page does not break after route/config/view caching
This can be partly manual if needed, but at minimum no route collision or page registration breakage should occur

## Required regression tests

### Test 13
Merchant `/admin/*` panel still unaffected
- platform settings addition must not interfere with merchant auth or merchant routes

### Test 14
Platform audit log visible / linked context still works
- settings update integrates with existing platform audit visibility model

---

# 23. Manual QA contract

Before marking M11C pass, manually verify:

## A. Central host / operator flow
- `/platform/login`
- `/platform`
- `/platform/settings`
- operator can load page
- save valid values
- see updated values
- see updated-by / updated-at refresh

## B. Negative access
- guest cannot access
- merchant cannot access
- tenant/storefront host cannot serve page

## C. Read-only truthfulness
- locked rules are visibly locked
- cannot be edited through UI
- cannot be mutated by crafted request if possible through page action path

## D. Audit trail
- change one value
- verify audit entry exists
- verify old and new values are correct
- verify actor is correct

## E. No-op behavior
- click save without changes
- no noisy audit entry
- no misleading success claiming updates were made

## F. Cache behavior
Run:
```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```
Then reload:
- `/platform/settings`
- `/platform`
- `/admin`
- one tenant storefront host page

Everything must still behave correctly.

---

# 24. File-level likely impact map

These are likely areas, not mandatory exact names, but implementation should remain approximately this shape.

## Likely new files
- `app/Filament/Platform/Pages/SystemSettings.php`
- `resources/views/filament/platform/pages/system-settings.blade.php`
- `app/Models/SystemSetting.php`
- `app/Services/SystemSettingsService.php`
- `database/migrations/xxxx_xx_xx_xxxxxx_create_system_settings_table.php`
- `tests/Feature/PlatformSystemSettingsTest.php`

## Likely touched existing files
- platform panel provider for page registration
- platform audit logging integration/service
- maybe service provider bindings if used
- maybe routing only if platform page discovery requires explicit registration

## Forbidden cleanup drift
Do not mix unrelated refactors into M11C, such as:
- merchant route cleanups
- payout refactors
- store profile redesign
- notification system rewrite
- billing engine rewrite

---

# 25. Pass / fail definition

## M11C passes only if all are true

### Access and boundary
- `/platform/settings` exists only in central platform panel
- platform operator can access
- merchant cannot access
- guest redirected correctly
- tenant/storefront host does not serve it

### Truthfulness
- editable settings are truly editable source of truth
- locked rules are clearly read-only
- no fake editable controls exist

### Persistence
- valid editable settings save correctly
- invalid settings do not save
- no-op save does not create noise
- changes persist reliably

### Audit
- successful changes create correct platform audit entries
- actor and changed values are correct

### Regression
- merchant panel remains intact
- platform panel remains intact
- cache rebuild does not break the page

## M11C fails if any of these occur
- platform settings accessible from tenant/storefront host
- merchant can access platform settings
- read-only rule presented as editable control
- settings save but app behavior never reads them
- save partially persists on validation failure
- settings changes are unaudited
- milestone grows into fraud, analytics, CMS, or overrides work

---

# 26. Exact milestone wording for engineering handoff

Use this exact wording:

**M11C is limited to a central-only `/platform/settings` surface for platform system settings. It must support editable global defaults for billing and notification defaults, honest read-only summaries for locked product rules, validated atomic saves, and platform audit logging. It must not expand into fraud/risk controls, analytics, landing CMS, impersonation, billing overrides, or store-specific overrides. Any rule not truly supported as dynamic configuration must be displayed as read-only rather than fake-editable.**

---

# 27. Exact milestone wording for final acceptance

Use this exact closeout condition:

**M11C closes only when `/platform/settings` is central-only, operator-only, tenant-safe, truthful about editable vs locked rules, able to persist valid editable settings with correct audit entries, and proven not to disturb merchant admin or existing platform panel behavior after cache rebuild.**

---

# 28. Recommended immediate next step after approving this contract

Send this contract to engineering/design and require the response to be structured as:

1. screen contract confirmation
2. exact editable keys list
3. exact read-only rule list
4. migration plan
5. service-layer plan
6. audit event naming plan
7. tests to be added
8. explicit non-goals confirmation

That prevents implementation drift before coding starts.
