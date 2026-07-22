# M6.6 Managed Sub-Account Verification & Activation Readiness

## Goal
Implement the missing backend/data/lifecycle layer required to support **truthful, explicit, and operationally safe Managed sub-account onboarding** for Xendit.

This milestone exists because the current M6 stack already has:
- M6A payment core
- M6B Xendit adapter integration
- M6.5 merchant payment settings trigger
- M6C wallet / payout / finance

But the current implementation is only sufficient for:
- initial managed sub-account creation

and is **not yet sufficient** for:
- full managed sub-account verification lifecycle
- provider lifecycle truth
- capability/payment-readiness truth
- structured KYC/business/PIC/document data
- honest checkout gating based on real payment readiness

This milestone fills that gap.

---

## Why this milestone exists

Current accepted M6 work is structurally correct for:
- payment core
- payment attempts
- webhooks
- wallet/ledger
- merchant payment settings
- merchant finance

However, the current managed sub-account onboarding implementation is only **partial**.

Today, the system can:
- collect business name + email
- create a Xendit managed account
- store a provider account ID
- trigger payments onboarding from merchant settings

But today, the system does **not yet** fully support:
- structured verification/KYC data
- clear provider lifecycle states such as invited / registered / awaiting docs / pending verification / live / suspended
- capability/payment-enabled tracking
- account lifecycle callbacks and sync
- truthful checkout blocking before order creation
- a real “missing requirements / needs action / revision” workflow
- platform-admin operational review/support surfaces for payment onboarding state

This milestone is required if the platform wants to honestly claim:

> “Managed sub-account onboarding and activation readiness are handled in our platform.”

---

## In Scope

### A. Managed sub-account lifecycle truth
- separate local onboarding state from provider lifecycle state
- separate provider lifecycle state from verification state
- separate verification state from payment capability/readiness state
- model account creation, registered state, awaiting docs, pending verification, live, suspended, and readiness-related states correctly

### B. Structured onboarding data model
- structured merchant payment onboarding profile
- structured legal/business profile
- structured authorized representative / PIC data
- structured onboarding document metadata
- structured missing-requirements / needs-action state
- structured provider-linkage and lifecycle fields

### C. Provider lifecycle handling
- explicit handling of account creation callback / account lifecycle updates / provider sync
- account registration truth
- verification truth
- activation/live truth
- capability/payment-enabled truth
- status log/audit trail

### D. Honest checkout/payment readiness enforcement
- storefront checkout must not proceed into real order creation if merchant payments are not truly ready
- payment methods must remain disabled until real provider readiness is confirmed
- provider-created account alone must not be treated as payment-ready

### E. Merchant/admin operational truth
- merchant status must show the real next step
- platform admin must be able to inspect onboarding state and provider linkage
- missing requirements must be represented structurally
- “needs action” must be concrete, not generic

---

## Out of Scope

Do not implement in this milestone:
- full visual redesign of merchant admin
- wallet/ledger redesign
- advanced risk operations dashboard
- subscription billing redesign
- customer-facing payment onboarding UI
- unrelated storefront redesign
- multi-provider onboarding support beyond keeping the model extensible
- final analytics/reporting dashboards
- deep export/reporting tooling
- broad RBAC redesign
- unrelated KYC beyond what is necessary for managed sub-account readiness

This milestone is not a finance milestone and not a storefront milestone.
It is a **managed onboarding truth / readiness milestone**.

---

## Locked Principles

### 1. Do not drift from the existing payment architecture
This milestone must sit on top of:
- M6A payment core
- M6B Xendit adapter
- M6.5 payment settings
- M6C finance layer

It must not redesign them unnecessarily.

### 2. Do not collapse truth into one status field
A single coarse `status` field is not sufficient anymore.

At minimum, the system must distinguish:
- local onboarding status
- provider account lifecycle status
- verification status
- capability/payment readiness status

### 3. Do not pretend account creation = payment readiness
Creating the managed account is not the same as:
- registered
- verified
- live
- payments enabled

### 4. Do not let merchant UI overstate readiness
The merchant UI must not imply:
- connected
- active
- ready for checkout
unless the provider-confirmed lifecycle and capability state support that claim.

### 5. Do not allow checkout to create dead-end orders
If merchant payments are not truly ready, storefront checkout must be blocked **before** creating real order/payment attempt flow.

### 6. Do not hide missing requirements inside generic metadata forever
Metadata may still exist, but the important onboarding fields and lifecycle fields must become structured enough for safe logic and UI.

---

# Managed Sub-Account Lifecycle Model

## Required local state dimensions

The implementation must stop compressing the onboarding lifecycle into one weak status.

At minimum, introduce and use these distinct concerns:

### A. Local onboarding status
Represents where the merchant is in the platform-managed onboarding journey.

Suggested values:
- `not_started`
- `draft`
- `submitted`
- `needs_action`
- `completed`

Meaning:
- this is the **platform onboarding state**
- not the raw provider state

---

### B. Provider account status
Represents the raw or near-raw provider lifecycle state.

Suggested values aligned to provider lifecycle as relevant:
- `invited`
- `registered`
- `awaiting_docs`
- `pending_verification`
- `live`
- `suspended`
- `rejected`
- `unknown`

Meaning:
- this is the **provider account lifecycle truth**
- this should be stored separately from merchant-friendly projected status

---

### C. Verification status
Represents the verification/KYC state specifically.

Suggested values:
- `not_started`
- `awaiting_submission`
- `submitted`
- `awaiting_docs`
- `pending_review`
- `needs_action`
- `verified`
- `rejected`

Meaning:
- this is the **verification truth**
- not the same as provider account creation or activation

---

### D. Capability / payment readiness state
Represents whether the account can truly accept payments.

Suggested values:
- `disabled`
- `pending_capability`
- `payments_disabled`
- `payments_enabled`
- `restricted`

or alternatively:
- booleans + structured capability JSON

Minimum requirement:
- the system must know whether payments are actually enabled
- checkout gating must use this truth, not just “account exists”

---

# Required Data Model Changes

## 1) Extend `payment_provider_accounts`
Keep it as the provider-identity table, but stop using it as only a generic coarse bucket.

Add structured columns such as:

- `provider_account_type`
- `onboarding_status`
- `provider_status`
- `verification_status`
- `payments_enabled`
- `payouts_enabled`
- `account_holder_id` or equivalent provider verification linkage field
- `submitted_at`
- `registered_at`
- `activated_at`
- `disabled_at`
- `last_provider_sync_at`
- `needs_action_reason`
- `rejection_reason`
- `missing_requirements_json`
- `provider_status_payload_json`

### Notes
- `provider_account_type` should explicitly support `managed`
- `payments_enabled` must become a real readiness gate
- `missing_requirements_json` must be used for concrete missing-items UX, not vague error text only
- `provider_status_payload_json` may store safe provider status snapshot data, but must not replace structured fields

---

## 2) Add `merchant_payment_onboarding_profiles`
Create a structured onboarding profile table.

Suggested responsibilities:
- business profile data
- local onboarding draft/submission state
- business identity fields not appropriate to keep only in `payment_provider_accounts.metadata_json`

Suggested fields:
- `id`
- `store_id`
- `payment_provider_account_id`
- `entity_type`
- `business_name`
- `legal_business_name`
- `business_email`
- `business_phone`
- `business_description`
- `industry_category`
- `country_of_incorporation`
- `registration_date`
- `registration_number`
- `tax_identification_number`
- `website_url` nullable
- `status`
- `submitted_at`
- `last_updated_by_user_id`
- timestamps

### Important rule
Business name and business email should not remain only inside freeform metadata once this milestone is complete.

---

## 3) Add onboarding business address structure
You can do this either as:
- columns on `merchant_payment_onboarding_profiles`
or
- a separate `merchant_payment_onboarding_addresses` table

Minimum required fields:
- street line 1
- street line 2 nullable
- city
- province/state
- postal code
- country code

This must be explicit and structured.

---

## 4) Add authorized representative / PIC structure
Create a table such as:

`merchant_payment_onboarding_representatives`

Suggested fields:
- `id`
- `store_id`
- `payment_provider_account_id`
- `merchant_payment_onboarding_profile_id`
- `full_name`
- `email`
- `phone`
- `role_title`
- `date_of_birth`
- `nationality`
- `id_document_type`
- `id_document_number`
- `status`
- timestamps

### Important rule
Do not assume the merchant owner user record is automatically sufficient as provider-verification truth.
Representative data must be explicit and onboarding-owned.

---

## 5) Add onboarding document metadata
Create a table such as:

`merchant_payment_onboarding_documents`

Suggested fields:
- `id`
- `store_id`
- `payment_provider_account_id`
- `merchant_payment_onboarding_profile_id`
- `document_type`
- `storage_disk`
- `storage_path`
- `provider_file_id`
- `status`
- `uploaded_at`
- `submitted_at`
- `verified_at`
- `rejected_at`
- `rejection_reason`
- timestamps

### Important rule
This milestone does not necessarily require the full beautiful upload UX yet unless you decide it does.
But the data model must exist for document-backed verification.

---

## 6) Add provider account status logs
Create a table such as:

`payment_provider_account_status_logs`

Suggested fields:
- `id`
- `payment_provider_account_id`
- `from_onboarding_status`
- `to_onboarding_status`
- `from_provider_status`
- `to_provider_status`
- `from_verification_status`
- `to_verification_status`
- `from_payments_enabled`
- `to_payments_enabled`
- `source`
- `actor_type`
- `actor_id`
- `reason`
- `payload_json`
- timestamps

### Purpose
- auditability
- debugging
- merchant/admin truth
- safe lifecycle tracking

---

# Merchant-Facing Status Truth Rules

The merchant UI must continue using merchant-friendly labels, but those labels must now map from the improved structured state model.

## Recommended merchant-friendly labels
- Not connected
- Draft
- Submitted
- Pending review
- Pending verification
- Needs action
- Active
- Suspended
- Rejected

## Mapping principle
These are not raw provider states.
They are projected from:
- local onboarding status
- provider account status
- verification status
- capability/payment-enabled truth

---

# Provider Lifecycle Handling

## Required provider/account lifecycle support
You must add support for account lifecycle handling beyond payment/refund/payout events.

At minimum, support:

- account created / registered confirmation
- account updated / lifecycle updates
- verification-related status updates
- suspension/disable state updates
- capability/payment-enabled updates

### Important rule
The system must not depend on only synchronous create-account response.

It must support:
- callback/webhook-driven truth
- recovery sync / polling truth
- explicit last sync time

---

## Required jobs / recovery paths

At minimum, add or prepare:

### A. post-submit sub-account confirmation job
After merchant submits onboarding:
- create account if appropriate
- wait for callback or sync
- confirm provider registration before claiming registered state

### B. periodic account status sync for non-final states
For accounts not yet active/live:
- sync provider status
- sync verification state
- sync capability/readiness state

### C. capability/payment-enabled sync
The system must know if payment acceptance is truly enabled.

### D. missed callback recovery
If callback is missed:
- provider sync must recover state safely

### E. webhook/configuration verification path
If managed sub-accounts require explicit webhook readiness/configuration confirmation, the system must model that readiness.

---

# Checkout Gating Rule

This is one of the most important corrections.

## Current unsafe behavior to eliminate
It is not enough to block only provider payment attempt creation while still allowing checkout to create orders.

## Required correction
If the merchant is not truly payment-ready, storefront checkout must be blocked **before** real order creation.

### Required readiness gate
At minimum, checkout must require:
- store is published
- payment provider account is truly ready
- `payments_enabled = true`
- billing/platform blocks are not preventing checkout

### Important rule
A provider account that is merely:
- created
- submitted
- pending verification
- needs action
is **not** enough for checkout to continue.

### Result
This milestone must ensure there are no dead-end order creations caused by false payment readiness.

---

# Merchant/Admin Operational Truth

## Merchant side must support
- exact next step
- missing requirements
- needs-action reason
- whether payment acceptance is enabled or not
- whether verification is still pending
- whether documents are missing
- whether merchant must resubmit something

## Platform admin side must support
At minimum, platform admin must be able to:
- inspect merchant payment onboarding profile
- inspect provider account linkage
- inspect current lifecycle state
- inspect missing requirements
- inspect submitted business/representative/document info
- trigger resync / refresh
- block or disable readiness if needed
- mark manual review / override if that is part of your operations model

### Important rule
Current platform payout-only operations are not sufficient for payment onboarding lifecycle management.

---

# UI Scope Rules for This Milestone

## What this milestone should define now
This milestone is primarily backend/data/lifecycle, but it does imply future admin UI needs.

It should define the need for future or immediate UI surfaces such as:

### Merchant-facing
- onboarding draft/profile
- verification step continuation
- missing requirements checklist
- document upload step
- representative/PIC step
- readiness state detail

### Platform-facing
- merchant payment onboarding queue
- merchant payment onboarding detail
- review/resync/override controls

## But this milestone should not drift into
- full visual redesign
- unrelated settings redesign
- storefront changes
- finance ledger redesign
- full platform ops dashboard beyond payment onboarding truth

---

# Exact Missing Data the Current System Does Not Yet Collect

This milestone must explicitly close these missing data gaps.

## Business/legal profile
- entity type
- legal business name
- business phone
- business address
- industry/category
- country of incorporation/operation
- registration date
- registration/license number
- tax ID

## Representative/PIC
- full name
- email
- phone
- role/title
- date of birth
- nationality
- ID document type
- ID document number

## Documents
- document type
- uploaded file reference
- provider file reference
- status
- rejection reason

## Provider linkage/readiness
- account holder/verification linkage ID
- provider lifecycle state
- verification state
- payments-enabled capability
- payouts-enabled capability if needed
- last provider sync time
- missing requirements JSON
- rejection/needs-action reasons

---

# Important Truthfulness Rule

This milestone must make the system honest in what it claims.

## After this milestone:
If the platform UI says:
- Active
- Ready to accept payments
- Checkout enabled

then that must be backed by:
- provider lifecycle truth
- verification truth
- capability/payments-enabled truth
- not just the existence of a provider account ID

---

# Suggested Definition of Done

M6.6 is complete when:

1. the system has structured onboarding profile data
2. the system has structured representative/PIC data
3. the system has structured document metadata
4. payment_provider_accounts lifecycle is no longer compressed into one weak status
5. provider lifecycle state is stored separately from onboarding status
6. verification state is stored separately from provider status
7. capability/payment-enabled truth is stored explicitly
8. account lifecycle callbacks/sync are handled
9. checkout is blocked before order creation unless merchant is truly payment-ready
10. merchant/admin can understand missing requirements and next action
11. merchant UI no longer risks overstating readiness
12. tests pass
13. the milestone does not drift into unrelated redesign

---

# Deferred / Later

These can remain deferred if not required for this milestone:

- fully polished multi-step merchant onboarding UI
- polished document upload UX
- advanced admin review dashboard
- advanced risk operations dashboard
- full export/reporting
- multi-provider onboarding support
- deep automated compliance workflows

The important thing is that the **data model and lifecycle truth** are in place.

---

# Implementation Priority Order

Recommended implementation order for this milestone:

1. add structured lifecycle/status fields to `payment_provider_accounts`
2. add onboarding profile table
3. add representative/PIC table
4. add onboarding documents table
5. add status log table
6. implement provider lifecycle callback/sync handling
7. implement merchant/admin missing-requirements truth
8. hard-block checkout before order creation when `payments_enabled != true`
9. add/update tests
10. only then extend UI surfaces as needed

---

# Non-Negotiable Anti-Drift Rule

Do not treat this milestone as:
- a generic UI enhancement
- a minor patch to M6.5
- a finance milestone
- a billing milestone
- a broad platform-ops redesign

This milestone exists for one reason:

## to make Managed sub-account onboarding, verification, activation readiness, and checkout gating truthful and safe
