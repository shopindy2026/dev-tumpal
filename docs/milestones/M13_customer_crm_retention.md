# M13_customer_crm_retention.md

Future milestone proposal.

Implement M13 only when this milestone is explicitly selected.
Do not jump ahead from the currently active milestone.
Do not blend this work into notifications, discounts, orders, or platform analytics unless the selected task says so.

## Current Status - 2026-05-13

M13A Customers CRM Foundation is the closed/current slice.

Retention automation is intentionally deferred. Email-first retention is not the preferred next investment for the Indonesian merchant audience because WhatsApp is the stronger practical retention channel, and a reliable multi-tenant WhatsApp provider has not been selected yet.

Do not implement M13B, M13C, or M13D until explicitly selected again.

When retention is reopened, reassess the channel strategy first:

- WhatsApp provider and compliance path
- email provider readiness
- unsubscribe/suppression requirements
- send caps and anti-spam rules
- automation history and dedupe rules

This milestone adds a merchant-facing Commerce CRM under the existing Filament `Sales` menu.
It is not a generic enterprise CRM.
It is a sales and retention tool for merchants to understand customers and automate repeat-purchase email follow-up.


1. Read current implementation files for:
   - customers
   - orders
   - discounts
   - notification templates
   - notification outbox
   - merchant staff permissions
   - Filament Sales navigation

---

## Primary Goal

Create a merchant CRM and retention automation foundation that helps stores:

- understand customers
- identify useful customer segments
- follow up by email after purchase
- win back inactive customers
- review automation send history

The first version must be email-first.
WhatsApp is intentionally out of scope for this milestone because bulk WhatsApp delivery is not yet a reliable configured channel.

---

## Product Positioning

This feature should be called `Customers` and `Retention` in the merchant admin.

Use this Sales menu order:

1. Orders
2. Delivery
3. Customers
4. Retention
5. Discounts
6. Returns

`Customers` is the CRM database.
`Retention` is the automation engine.

---

## Architecture Rule

Reuse delivery infrastructure, but keep retention as a separate product domain.

Existing notification infrastructure may be reused for:

- queueing
- template rendering
- email transport
- retry handling
- send status tracking

Retention must not reuse merchant/platform notification semantics directly.

Keep these domains separate:

- merchant transactional notifications
- customer transactional notifications
- customer retention emails

Retention emails require their own:

- settings
- templates
- suppression behavior
- unsubscribe behavior
- automation run records
- send-safety rules
- reporting counts

---

## Prerequisites

Before M13 implementation begins:

- production email provider must be configured
- a verified platform sending domain must exist
- transactional email sending must work through queue processing
- failed email sends must be observable

Merchant custom sending domains are not required for M13.

For V1, retention emails may be sent from the platform sending domain with merchant-friendly sender naming and merchant `reply-to` behavior where supported by the configured provider.

---

## In Scope

### M13A - Customers CRM Foundation

Add:

- `Sales > Customers`
- customer list
- customer detail page
- customer metrics derived from orders
- automatic customer segment badges
- email eligibility display
- suppression display
- retention history placeholder or read-only section
- current-store CSV export from the customer list, respecting search/filter state and excluding sensitive authentication fields

Customer metrics:

- order count
- paid order count
- total spent
- average order value
- first order date
- last order date
- days since last paid order
- last discount code used where available

Automatic segment badges:

- New
- First-time buyer
- Repeat buyer
- VIP
- Inactive 30 days
- Inactive 60 days
- Email unavailable
- Email suppressed

Use computed segments in M13A unless performance requires a materialized table.

### M13B - Retention Automation Foundation

Add:

- `Sales > Retention`
- fixed automation list
- automation detail page
- email template editor or template selection path
- automation run history
- send result summary

V1 automations:

- First purchase thank-you
- Post-purchase follow-up
- Win-back after 30 days
- Win-back after 60 days

Each automation supports:

- enabled / disabled state
- delay timing
- subject
- body
- preview variables
- recent run status
- sent count
- skipped count
- failed count

### M13C - Email Suppression and Unsubscribe Safety

Add:

- customer email suppression records
- unsubscribe handling for retention emails
- skip logic for suppressed or opted-out customers
- send dedupe per automation/customer/order where applicable
- daily send cap per store
- recent-contact skip rule

### M13D - Abandoned Checkout Recovery Later

Abandoned checkout recovery is valuable, but it requires checkout lead capture before final checkout submission.

Do not implement abandoned checkout recovery until `checkout_leads` or equivalent lead capture is explicitly added.

When selected later, abandoned checkout must include:

- checkout identity capture before final order creation
- cart snapshot
- last activity timestamp
- recovery email timing
- conversion detection
- recovered order linkage
- dedupe rules

---

## Out of Scope

Do not implement in M13:

- manual campaign broadcasts
- drag-and-drop automation builder
- custom segment builder
- sales pipeline or deal management
- merchant-to-customer live inbox
- WhatsApp bulk campaigns
- loyalty points
- referrals
- affiliate program
- product recommendation engine
- abandoned checkout recovery unless M13D is explicitly selected
- merchant custom email domains
- third-party CRM integrations
- external marketing platform sync

---

## Locked Rules

- Merchant admin CRM pages must be inside the Filament admin shell.
- Use Filament-native UI components whenever practical.
- Every CRM and retention row must be store-scoped.
- Customers are storefront shopper identities, not merchant admin `users`.
- Do not leak customers across stores.
- Do not allow staff without the correct module permission to access CRM pages.
- Do not send retention emails to customers without a usable email.
- Do not send retention emails to opted-out or suppressed customers.
- Do not treat transactional email opt-in rules and retention email rules as identical.
- Do not send duplicate automation emails for the same customer and trigger.
- Do not let failed retention sends block core order/payment flows.
- Do not make retention sending synchronous inside web requests.
- Do not add WhatsApp sending in this milestone.
- If a rule is unclear, choose the safest minimal version and document the assumption in the milestone implementation summary.

---

## Merchant Access Rule

Add a new merchant module permission:

- `customers`

Recommended label:

- `Customers / CRM`

For M13, `Customers` and `Retention` should use the same permission unless a later milestone explicitly splits them.

Store Admin:

- full access

Staff:

- access only if the `customers` module is enabled

Update staff permission UI only if M13 implementation includes staff access changes.
Do not silently expose customer data to existing staff roles.

---

## Data Model Guidance

Prefer minimal explicit tables.

Suggested tables:

### retention_automations

Purpose:

- per-store automation configuration

Required fields:

- id
- store_id
- automation_key
- name
- status
- delay_value
- delay_unit
- subject
- body
- settings_json
- created_at
- updated_at

Constraints:

- unique store_id + automation_key

### retention_automation_runs

Purpose:

- source of truth for automation evaluation, send, skip, and failure history

Required fields:

- id
- store_id
- retention_automation_id
- automation_key
- customer_id
- order_id nullable
- notification_outbox_id nullable
- status
- skip_reason nullable
- scheduled_for
- evaluated_at nullable
- sent_at nullable
- failed_at nullable
- dedupe_key
- payload_json
- created_at
- updated_at

Constraints:

- unique dedupe_key

### customer_email_suppressions

Purpose:

- block retention email sends to specific customer emails per store

Required fields:

- id
- store_id
- customer_id nullable
- email
- reason
- source
- suppressed_at
- created_at
- updated_at

Constraints:

- unique store_id + email

### checkout_leads

Purpose:

- future abandoned checkout recovery

Only create this table when abandoned checkout recovery is selected.

---

## Services and Jobs Guidance

Recommended service boundaries:

- `CustomerCrmMetricsService`
- `CustomerSegmentResolver`
- `RetentionAutomationCatalog`
- `RetentionAutomationEligibilityService`
- `RetentionAutomationSchedulerService`
- `RetentionAutomationRunService`
- `RetentionEmailSuppressionService`

Recommended jobs:

- `EvaluateRetentionAutomationsJob`
- `ProcessRetentionAutomationRunJob`

Scheduled commands:

- evaluate retention automation candidates
- enqueue eligible retention email sends
- retry failed eligible runs only if safe

All external email sending must continue through queue-based delivery.

---

## Screen Contract - Customers List

Route:

- `/admin/customers`

Navigation:

- group: `Sales`
- label: `Customers`
- icon: customer/user group icon
- sort: after Delivery, before Retention

Title:

- `Customers`

Subtitle:

- `Review customer purchase history, segments, and email eligibility.`

Primary sections in order:

1. customer summary
2. filters
3. customer table
4. CRM note

Customer summary shows:

- Total customers
- Repeat buyers
- VIP customers
- Inactive customers
- Email eligible
- Email suppressed

Filters:

- Search by name, email, or phone
- Segment
- Email status
- Last order range

Table columns:

- Customer
- Contact
- Segment
- Orders
- Total spent
- Last order
- Email status
- Action

Action:

- `View`

Empty state:

- Title: `No customers yet`
- Description: `Customers will appear here after checkout or account registration.`

---

## Screen Contract - Customer Detail

Route:

- `/admin/customers/{customer}`

Title:

- customer name or `Customer`

Subtitle:

- `Review this customer's purchase history and retention eligibility.`

Sections in order:

1. profile summary
2. customer metrics
3. segment badges
4. orders
5. email eligibility
6. retention history

Profile summary:

- name
- email
- phone
- account status
- created date

Customer metrics:

- paid orders
- total spent
- average order value
- first order date
- last order date

Email eligibility:

- email present
- email opt-in
- suppression status
- last retention email sent

Retention history:

- recent automation runs
- status
- sent/skipped/failed reason

No write actions are required in M13A except suppression visibility if implemented.

---

## Screen Contract - Retention Overview

Route:

- `/admin/retention`

Navigation:

- group: `Sales`
- label: `Retention`
- icon: envelope or arrow-path icon
- sort: after Customers, before Discounts

Title:

- `Retention`

Subtitle:

- `Automate email follow-up that brings customers back after purchase.`

Sections in order:

1. retention summary
2. automation list
3. recent activity
4. send-safety note

Retention summary shows:

- Active automations
- Emails sent
- Skipped sends
- Failed sends
- Recent conversions if attribution exists

Automation list rows:

- automation name
- status
- delay
- target segment
- sent count
- last run
- action

Action:

- `Configure`

---

## Screen Contract - Retention Automation Detail

Route:

- `/admin/retention/automations/{automation}`

Title:

- automation name

Subtitle:

- automation-specific description

Sections in order:

1. status and timing
2. email content
3. preview variables
4. send-safety rules
5. recent runs
6. actions

Fields:

1. Enabled
2. Delay value
3. Delay unit
4. Subject
5. Body

Actions:

- `Save automation`
- `Send test email` only if existing email test-send infrastructure exists

Validation:

- subject required
- body required
- delay value must be positive
- delay unit must be allowed

Success state:

- `Retention automation saved.`

---

## Automation Rules

### First purchase thank-you

Eligible when:

- customer has exactly one paid order
- order has not already triggered this automation
- customer is email eligible
- customer is not suppressed

Recommended delay:

- 1 day after paid order

### Post-purchase follow-up

Eligible when:

- customer has a paid order
- order has not already triggered this automation
- customer is email eligible
- customer is not suppressed

Recommended delay:

- 7 days after paid order

### Win-back 30 days

Eligible when:

- customer has at least one paid order
- no paid order in the last 30 days
- no win-back 30 email has been sent for the current inactivity window
- customer is email eligible
- customer is not suppressed

### Win-back 60 days

Eligible when:

- customer has at least one paid order
- no paid order in the last 60 days
- no win-back 60 email has been sent for the current inactivity window
- customer is email eligible
- customer is not suppressed

---

## Required Tests

Add tests for:

- Store Admin can access Customers and Retention pages.
- Staff without Customers / CRM permission cannot access Customers and Retention pages.
- Staff with Customers / CRM permission can access Customers and Retention pages.
- Customer list only shows customers for the current store.
- Customer detail cannot be opened across stores.
- Customer metrics use paid orders only where specified.
- Segment badges are computed correctly.
- Suppressed customers are marked as ineligible.
- Retention automations can be enabled and disabled.
- Automation run dedupe prevents duplicate sends.
- Ineligible customers are skipped with a clear skip reason.
- Eligible automation run creates a customer retention email outbox row.
- Failed retention send does not affect order/payment state.

---

## Definition of Done

M13 is complete when:

1. `Sales > Customers` exists inside the Filament admin shell.
2. Customers list is store-scoped and permission-protected.
3. Customer detail is store-scoped and permission-protected.
4. Customer metrics and segment badges are accurate enough for V1.
5. `Sales > Retention` exists inside the Filament admin shell.
6. Fixed V1 automations can be enabled, disabled, and configured.
7. Retention automation runs are recorded with sent/skipped/failed state.
8. Retention emails respect email presence, opt-in, suppression, dedupe, and send caps.
9. Customer retention emails are clearly separated from transactional notifications.
10. Tests cover core multi-tenant, permission, eligibility, and dedupe rules.
11. UI follows Filament component and layout consistency rules.
12. Implementation summary lists files changed, tests added, assumptions made, and any deferred CRM features.

---

## Deferred Follow-Up Milestones

Recommended later milestones:

- M13E abandoned checkout recovery
- M13F manual email campaigns to segments
- M13G custom segment builder
- M13H WhatsApp retention once provider capacity and compliance are ready
- M13I loyalty and referral foundation
- M13J retention revenue attribution
