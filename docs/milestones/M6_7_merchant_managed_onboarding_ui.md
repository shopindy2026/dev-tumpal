# M6.7 Merchant Managed Onboarding UI

## Goal
Implement the full merchant-facing onboarding UI required to support Managed sub-account onboarding and verification continuation on the platform side.

This milestone sits on top of:
- M6A payment core
- M6B Xendit adapter
- M6.5 merchant payments settings + domains UI
- M6C wallet / payout / finance
- M6.6 managed sub-account verification & activation readiness foundation

This milestone must use the new M6.6 data/lifecycle model and make it actionable for merchants through clear, truthful, structured UI flows.

It must not:
- collapse back into a 2-field onboarding form
- imply that account creation means payment readiness
- redesign unrelated finance/storefront/admin areas
- overstate readiness before provider-confirmed activation

---

## Why this milestone exists

Before M6.7, the system already has:
- merchant Payments Settings page
- initial provider-account provisioning trigger
- structured onboarding tables and lifecycle fields from M6.6
- readiness gating before checkout
- lifecycle logs and missing-requirements structure

But the merchant still does **not** have the full UI flow to:
- complete legal/business onboarding data
- complete address details
- complete representative / PIC data
- upload required verification documents
- understand exactly what is missing
- understand what stage the provider lifecycle is currently in
- resubmit or continue setup safely after needs-action feedback

This milestone provides that UI layer.

---

## Official provider reality this milestone must respect

This milestone must reflect the following Xendit provider realities:

1. Create Account is asynchronous and the docs say it is mandatory to wait for `account.created` before attempting transactions. :contentReference[oaicite:3]{index=3}

2. The current Create Account API requires:
- `email`
- `type`
- `public_profile.business_name`
and supports `MANAGED` or `OWNED`, with `OWNED` restricted in Indonesia. :contentReference[oaicite:4]{index=4}

3. Xendit’s Create sub-accounts guide says API-based creation requires:
- `business_name`
- `business_email`
and says Managed sub-accounts send invitation email by default. :contentReference[oaicite:5]{index=5}

4. Xendit’s Verify sub-accounts guide says Managed Accounts are for 3rd-party merchants and verification is required. :contentReference[oaicite:6]{index=6}

5. Managed lifecycle is not just “created” or “active”; the provider status model includes states like:
- `INVITED`
- `REGISTERED`
- `AWAITING_DOCS`
- `PENDING_VERIFICATION`
- `LIVE`
- `SUSPENDED` :contentReference[oaicite:7]{index=7}

6. Managed sub-account events are operationally important for truth, and the sub-account guide notes Managed events go to the sub-account’s webhook configuration. :contentReference[oaicite:8]{index=8}

This milestone must not contradict those realities.

---

## In Scope

### Merchant-facing onboarding UI
- onboarding overview / progress page
- business profile step
- business address step
- representative / PIC step
- document upload step
- review & submit step
- onboarding status/detail page
- missing requirements / needs-action page or section
- truthful readiness state presentation
- continue setup / resubmit flow

### Merchant-facing status logic
- separate draft / submitted / pending verification / needs action / active states
- separate provider lifecycle detail from merchant-friendly summary
- explain why checkout is blocked if payment readiness is not yet complete

### Controlled integration with provider lifecycle
- initial account creation trigger remains available
- lifecycle state must be read from internal M6.6 structure
- merchant UI must update based on internal projected truth, not raw provider strings dumped directly

---

## Out of Scope

Do not implement:
- storefront redesign
- wallet/finance redesign
- payout UI redesign
- billing redesign
- advanced platform-admin review dashboard
- advanced risk/review dashboard
- unrelated merchant settings redesign
- full multi-provider onboarding abstraction
- deep document-verification operations console beyond what merchant needs

---

## Locked Principles

### 1. Do not overstate readiness
Submitting onboarding data does not mean the merchant is immediately ready to accept payments.

### 2. Do not compress lifecycle truth
The merchant-facing UI must be driven from the structured M6.6 state model:
- onboarding status
- provider status
- verification status
- payments_enabled / capability truth

### 3. Do not dump raw provider internals blindly
Merchant UI should use merchant-friendly labels, but must remain truthful.

### 4. Do not require the merchant to understand provider jargon
The merchant should understand:
- what is complete
- what is missing
- what step comes next
- whether checkout is blocked
- what they need to fix

### 5. Do not drift from Xendit managed-account requirements
This milestone exists specifically to close the gap between:
- minimal account creation
and
- real Managed sub-account verification/activation readiness

### 6. Do not redesign unrelated screens
This milestone should focus on onboarding/verification UI only.

---

# Full Screen Contract — 1) Merchant Managed Onboarding Overview

## Route
- `/admin/settings/payments/onboarding`

## Purpose
Provide a single merchant-facing home for onboarding progress, current status, next step, and verification readiness.

This page should answer:
- Have I started setup?
- What stage am I in?
- What is still missing?
- What should I do next?
- Can my store accept payments yet?

## Page type
- Filament admin page
- merchant admin shell
- Filament-aligned sections/cards/badges/actions
- not storefront
- not a custom standalone microsite

## Heading
- Title: Payment onboarding
- Subtitle: Complete your payment account setup so your store can accept customer payments.

## Required section order
1. onboarding summary / status card
2. progress steps section
3. missing requirements section
4. checkout readiness section
5. actions / next steps section

## Onboarding summary / status card
Show:
- merchant-friendly payment onboarding status
- merchant-friendly checkout status
- provider name
- connected provider account summary if available
- last updated time if useful

### Merchant-facing status labels
Support at minimum:
- Not started
- Draft
- Submitted
- Pending review
- Pending verification
- Needs action
- Active
- Suspended
- Rejected

These labels must be projected from internal truth, not hardcoded independently.

## Progress steps section
Show a clear staged checklist or stepper with these major steps:

1. Business profile
2. Business address
3. Representative details
4. Documents
5. Review & submit
6. Verification status

Each step must visually indicate:
- not started
- in progress
- complete
- needs action

## Missing requirements section
Show concrete missing items based on structured missing-requirements data.

Examples:
- business address missing
- registration number missing
- representative ID details missing
- required document not uploaded
- verification pending
- provider review in progress

Do not show only vague text such as:
- “Setup incomplete”
without itemization.

## Checkout readiness section
Clearly explain:
- whether the store is payment-ready
- whether checkout is blocked
- why checkout is blocked if blocked

Examples:
- `Checkout is disabled until your payment account is fully verified and active.`
- `Your payment account is active and your store can accept payments.`
- `Your account still needs action before payments can be enabled.`

## Actions / next steps
Possible actions:
- Start setup
- Continue setup
- Review submitted information
- Upload missing documents
- Refresh status
- Resubmit
- Contact support

The page must never imply that “Submitted” equals “Active.”

---

# Full Screen Contract — 2) Business Profile Step

## Route
- `/admin/settings/payments/onboarding/business`

## Purpose
Collect and edit the structured business/legal profile data needed for managed onboarding.

## Heading
- Title: Business profile
- Subtitle: Enter your business details for payment account verification.

## Required fields
At minimum:
- Business name
- Legal business name
- Business email
- Business phone
- Business description
- Industry category
- Entity type
- Country of incorporation / operation
- Registration date
- Registration / license number
- Tax identification number

## Field rules
- each field must have clear helper text
- validation must be merchant-friendly
- required vs optional must be clear
- do not bury legally relevant fields in generic textareas

## Save behavior
- support save draft
- support continue to next step

## Actions
- Save draft
- Save & continue
- Back

---

# Full Screen Contract — 3) Business Address Step

## Route
- `/admin/settings/payments/onboarding/address`

## Purpose
Collect the structured business address needed for verification.

## Heading
- Title: Business address
- Subtitle: Enter the registered or operating address for your business.

## Required fields
- Address line 1
- Address line 2 (optional)
- City
- Province / state
- Postal code
- Country

## Save behavior
- save draft
- continue to next step

## Actions
- Save draft
- Save & continue
- Back

---

# Full Screen Contract — 4) Representative / PIC Step

## Route
- `/admin/settings/payments/onboarding/representative`

## Purpose
Collect authorized representative / person-in-charge details needed for managed onboarding.

## Heading
- Title: Representative details
- Subtitle: Enter the details of the person responsible for payment account verification.

## Required fields
- Full name
- Email
- Phone
- Role / title
- Date of birth
- Nationality
- ID document type
- ID document number

## Important rule
This step must not assume the merchant admin user automatically equals the verified representative.
It may prefill safely from merchant user data if helpful, but merchant must review/edit explicit onboarding-owned representative data.

## Save behavior
- save draft
- continue to next step

## Actions
- Save draft
- Save & continue
- Back

---

# Full Screen Contract — 5) Documents Step

## Route
- `/admin/settings/payments/onboarding/documents`

## Purpose
Allow the merchant to provide the required verification documents.

## Heading
- Title: Documents
- Subtitle: Upload the required documents for payment account verification.

## Required behavior
The UI must support a structured document list with statuses such as:
- not uploaded
- uploaded
- submitted
- verified
- rejected

## Required fields/rows
At minimum per row:
- document type
- current status
- uploaded file reference
- rejection reason if rejected
- action to upload/replace

## Important rule
If full polished file-upload UX is not yet in scope, the milestone must still provide a truthful and usable document step, not hide document requirements completely.

## Actions
- Upload
- Replace
- Save & continue
- Back

---

# Full Screen Contract — 6) Review & Submit Step

## Route
- `/admin/settings/payments/onboarding/review`

## Purpose
Allow the merchant to review all onboarding data and submit it for provider verification/continuation.

## Heading
- Title: Review & submit
- Subtitle: Review your payment onboarding details before submission.

## Required sections
1. business profile summary
2. business address summary
3. representative summary
4. documents summary
5. readiness note
6. submit section

## Important behavior
On submit:
- do not mark merchant Active immediately
- move local onboarding to submitted / pending review / pending verification as appropriate
- trigger provider creation or lifecycle continuation only through the intended backend flow
- redirect merchant back to onboarding overview/status page

## Actions
- Submit for review
- Back
- Save draft

---

# Full Screen Contract — 7) Onboarding Status Detail / Needs Action

## Route
- `/admin/settings/payments/onboarding/status`
or integrated into overview with a dedicated section

## Purpose
Show detailed lifecycle truth and concrete next actions.

## Heading
- Title: Onboarding status
- Subtitle: Review your current payment onboarding status and next steps.

## Required information
Show:
- merchant-friendly onboarding status
- provider lifecycle status (translated or secondary detail)
- verification status
- payments enabled / not enabled
- last status update
- missing requirements
- rejection / needs-action reason if any
- recommended next action

## Important rule
The merchant must be able to understand exactly what is blocking activation.

Examples:
- `Your account is waiting for review.`
- `We still need your business registration number.`
- `One required document was rejected and must be uploaded again.`
- `Your payment account is active and ready to accept payments.`

---

# Full Screen Contract — 8) Payment Settings Integration

## Route
- existing `/admin/settings/payments`

## Purpose
The existing Payments page should now integrate with the fuller managed onboarding UI.

## Required behavior
- continue using Payments page as the high-level settings home
- route merchant into the onboarding UI flow when setup/continue action is selected
- show truthful high-level status
- separate payment account status from checkout readiness
- keep methods disabled until real readiness is confirmed

Do not duplicate the whole onboarding experience on the top-level Payments page.
Use it as the entry point and summary surface.

---

# Data / Lifecycle Rules This UI Must Respect

## Merchant onboarding is multi-step
Do not flatten the process into one short form anymore.

## Merchant onboarding can remain draft
Merchant must be able to save progress.

## Merchant onboarding can need revision
The system must support:
- needs action
- missing items
- rejected documents
- resubmission

## Activation is provider-confirmed
Merchant UI must not show Active unless internal lifecycle truth supports it.

## Payments enabled is the final readiness gate
The UI should clearly distinguish:
- account exists
- verification in progress
- payments enabled

Those are not the same.

---

# Platform/Admin Support Expectations for This Milestone

This milestone is primarily merchant-facing UI, but the implementation must preserve admin truth and future admin support.

At minimum, the system should be able to support platform/admin inspection of:
- onboarding profile
- representative data
- documents metadata
- status logs
- missing requirements
- provider linkage

A full polished admin review dashboard may remain later, but the merchant UI must not depend on hidden, unavailable truths.

---

# Definition of Done

M6.7 is complete when:

1. merchant has a real multi-step managed onboarding UI
2. business profile data is collected in structured form
3. business address data is collected in structured form
4. representative/PIC data is collected in structured form
5. document requirements are surfaced and usable in UI
6. review & submit flow exists
7. onboarding overview clearly shows progress and missing requirements
8. onboarding status detail clearly shows what is blocking readiness
9. merchant UI does not overstate readiness
10. payment settings page integrates cleanly with the fuller onboarding flow
11. tests pass
12. no unrelated milestone drift occurs

---

# Deferred / Later

These can remain deferred if not required by this milestone:
- polished admin review dashboard
- advanced document operations tooling
- advanced risk/review workflow
- broad analytics/reporting
- multi-provider onboarding support
- deeply branded onboarding wizard polish

The important thing is that the merchant-facing onboarding UI is now complete enough to support the managed sub-account lifecycle truth added in M6.6.
