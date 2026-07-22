# M6.8 Provider-Side Verification Submission & Requirements Mapping

## Goal
Implement the provider-side verification continuation layer for Managed sub-accounts, so that the platform can move from:

- local structured onboarding data
- local merchant document state
- local lifecycle truth

to:

- provider-side verification submission truth
- provider-side document attachment/submission truth
- provider-derived missing requirements mapping
- provider lifecycle / capability sync
- truthful merchant and platform-admin next-step messaging

This milestone sits on top of:
- M6A payment core
- M6B Xendit adapter
- M6.5 merchant payments settings + domains
- M6C wallet / payout / finance
- M6.6 managed sub-account verification & activation readiness
- M6.7 merchant managed onboarding UI

It must not redesign them.
It must extend them.

---

## Why this milestone exists

After M6.7, the platform now has:
- structured onboarding profile data
- structured representative/PIC data
- structured document metadata
- separated lifecycle/readiness fields
- checkout gating before order creation
- a full merchant-facing onboarding wizard

But one major gap still remains:

the current system is still primarily **local-truth complete**, not fully **provider-submission complete**.

That means:
- merchants can fill in the data
- merchants can upload local document records
- the platform can understand readiness and missing items structurally

But the system still needs to fully support:
- provider-side verification submission/attachment where supported
- richer provider-driven missing-requirements mapping
- provider lifecycle synchronization around verification and activation
- operational truth about whether the provider has actually received and accepted the required information
- fallback truth if your Xendit setup still requires invitation- or dashboard-assisted steps for some managed-account cases

This milestone closes that gap.

---

## Official provider realities this milestone must respect

The current Xendit docs establish the following realities:

### 1. Account creation is asynchronous
The Create Account API is asynchronous and Xendit explicitly says it is mandatory to wait for the `account.created` callback before attempting to create transactions. :contentReference[oaicite:4]{index=4}

### 2. Managed sub-accounts require verification
Xendit’s Verify sub-accounts docs say Managed Accounts are for third-party merchants and verification is required before they can start accepting payments. :contentReference[oaicite:5]{index=5}

### 3. Managed creation docs still mention invitation flow
The Create sub-accounts guide says Managed sub-accounts send an invitation email by default in the documented managed creation flow. :contentReference[oaicite:6]{index=6}

### 4. Managed lifecycle is richer than created/active
The Create Account docs expose provider lifecycle states such as:
- `INVITED`
- `REGISTERED`
- `AWAITING_DOCS`
- `PENDING_VERIFICATION`
- `LIVE`
- `SUSPENDED` :contentReference[oaicite:7]{index=7}

### 5. Managed events/webhooks matter
The Managed account status webhook docs show webhook events like:
- `account.registered`
- `account.activated`
and include `payments_enabled` in the account info payload. :contentReference[oaicite:8]{index=8}

### 6. Managed webhook configuration matters
The Accept payments for sub-accounts guide says Managed sub-account events require webhook URLs to be set on the sub-account, and the Master account can set those webhook URLs via API using `for-user-id`. :contentReference[oaicite:9]{index=9}

This milestone must not contradict those realities.

---

## In Scope

### A. Provider-side verification submission flow
- define and implement the explicit boundary between local onboarding data and provider-submitted verification data
- where provider APIs/support allow it, submit or attach verification-related data/documents to the provider
- record whether each onboarding requirement is:
  - local draft only
  - locally submitted
  - provider-submitted
  - provider-accepted
  - provider-rejected
  - still missing

### B. Provider-side document attachment/submission truth
- move beyond local document metadata only
- support provider-side document reference/attachment linkage where possible
- persist provider file/reference IDs when available
- preserve rejection reasons and status updates

### C. Richer provider-specific missing-requirements mapping
- translate provider lifecycle and verification responses into:
  - missing requirements
  - needs-action reasons
  - merchant next-step instructions
- stop relying only on generic `needs_action` text

### D. Provider lifecycle sync and callback truth
- sync provider verification/activation states
- sync `payments_enabled` and relevant capabilities
- recover truth if callbacks are missed
- preserve auditable status logs

### E. Managed webhook readiness
- ensure the system models whether sub-account webhook configuration is actually ready
- support provider-side webhook configuration per managed sub-account if that is required in your integration design

### F. Truthful fallback/handoff behavior
If the provider/account setup still requires a merchant-facing invitation or dashboard-side completion step in practice, the platform must:
- state that honestly
- expose the correct next action
- avoid pretending the platform-side verification flow is fully API-complete when it is not

---

## Out of Scope

Do not implement:
- wallet redesign
- finance ledger redesign
- unrelated storefront changes
- broad platform-ops redesign
- generic multi-provider onboarding abstraction
- polished advanced admin-review console beyond what this milestone strictly needs
- unrelated billing work
- advanced analytics/export work

This is not a finance milestone and not a general admin redesign milestone.
It is a provider-side verification submission and requirements-truth milestone.

---

## Locked Principles

### 1. Do not drift from M6.6/M6.7
The lifecycle model and onboarding wizard added in M6.6/M6.7 remain valid.
This milestone extends them.

### 2. Do not pretend local document upload equals provider submission
A document uploaded locally is not the same thing as a document accepted by the provider.

### 3. Do not pretend provider verification is fully API-controlled unless proven
If your Xendit account setup still requires invitation or provider/dashboard-assisted steps for Managed verification, the platform must model that honestly.

### 4. Do not lose the distinction between:
- local onboarding completeness
- provider registration completeness
- provider verification completeness
- provider payment capability completeness

### 5. Do not over-compress provider deficiencies
Missing provider requirements must be captured in structured form wherever possible, not just as generic string errors.

### 6. Do not allow checkout readiness to ignore provider-side truth
The checkout readiness gate introduced in M6.6 must now become more accurate, not less.

---

# Core Data Model Requirements

## 1) Extend onboarding documents truth
The existing document table must now support provider-side progression explicitly.

Ensure document metadata can capture:
- local upload state
- provider submission state
- provider file/reference ID
- provider verification state
- rejection reason
- last submission/sync time

Suggested additional fields if not already present:
- `provider_submission_status`
- `provider_file_id`
- `provider_document_reference`
- `provider_rejection_reason`
- `provider_last_synced_at`
- `submitted_to_provider_at`
- `accepted_by_provider_at`
- `rejected_by_provider_at`

### Important rule
Local storage state and provider submission state must not be collapsed into one field.

---

## 2) Add requirement mapping structure
Create a structured table or equivalent normalized representation such as:

`payment_provider_account_requirements`

Suggested fields:
- `id`
- `payment_provider_account_id`
- `scope` (business / address / representative / document / capability / webhook / other)
- `requirement_code`
- `merchant_label`
- `description`
- `status`
- `source` (local / provider / inferred)
- `provider_payload_json`
- `resolved_at`
- timestamps

### Purpose
This table exists so the platform can truthfully show:
- what is missing
- what is pending provider review
- what was rejected
- what is already satisfied

### Important rule
Do not keep requirements only inside one opaque `missing_requirements_json` forever once provider-side mapping becomes real.

`missing_requirements_json` may still remain as a cache/summary layer, but structured requirement rows are preferred for richer flows.

---

## 3) Extend provider account lifecycle detail
The `payment_provider_accounts` model added in M6.6 should now explicitly support provider-side submission and capability truth.

Ensure it can capture:
- provider account type (`managed`)
- provider lifecycle status
- verification status
- payments-enabled truth
- payouts-enabled truth if relevant
- last provider sync payload
- webhook/configuration readiness fields if required
- invitation/handoff requirement if that remains part of the real provider path

Suggested additional fields if needed:
- `webhook_configured_at`
- `provider_verification_method`
- `requires_provider_handoff`
- `handoff_url` nullable
- `provider_next_action`
- `provider_next_action_payload_json`

---

## 4) Keep status logs auditable
The status log table from M6.6 must continue to record:
- onboarding state changes
- provider lifecycle changes
- verification changes
- payments_enabled changes
- reason/source/payload details

This milestone should extend its use, not bypass it.

---

# Provider-Side Verification Submission Rules

## 1. Initial account creation remains only the first step
The platform may create the account using:
- business email
- business/public business name
- `type = MANAGED`

But this milestone is about what comes after that.

## 2. Provider submission must be modeled explicitly
For each onboarding requirement, the system must know whether it has:
- not been collected locally
- been collected locally
- been submitted to provider
- been accepted by provider
- been rejected by provider
- been superseded / replaced

## 3. Document workflow must be truthful
Merchant document UI from M6.7 must now be able to map toward provider truth.

Document rows must not stop at:
- uploaded locally

They must meaningfully support:
- submitted to provider
- verified by provider
- rejected by provider

## 4. Needs-action must become concrete
If provider returns a verification issue, the merchant should see:
- which requirement is failing
- what needs to be corrected
- whether re-upload / re-entry / provider-side completion is required

Do not rely only on generic “needs action.”

## 5. Handoff truth must be explicit if unavoidable
If your current Xendit configuration still requires invitation/dashboard steps for some Managed verification actions, the UI must state that clearly.

This milestone must not fake a full API-only managed onboarding experience if the provider flow still requires merchant/provider interaction outside your platform.

---

# Merchant-Facing UI Requirements for This Milestone

This milestone is still backend/provider-heavy, but it requires targeted merchant-facing enhancements on top of M6.7.

## Merchant onboarding overview must now also show:
- what has been submitted locally
- what has been submitted to provider
- what provider is still waiting for
- whether provider handoff is required
- whether provider is reviewing documents
- whether payments are blocked because provider verification is incomplete

## Merchant documents step must now support:
- local upload
- provider submission state
- provider rejection state
- re-upload/replace on rejection
- clear next-step guidance

## Merchant status page must now support:
- provider-side verification progress
- provider lifecycle/capability truth
- concrete requirement list
- provider-related next action

### Important rule
The merchant UI must stay clear and calm.
Do not dump raw provider payloads into the UI.

---

# Platform/Admin Support Requirements for This Milestone

This milestone should also make platform-side operational support viable, even if a polished dashboard is still later.

At minimum, platform/admin must be able to:
- inspect provider account linkage
- inspect structured requirement rows
- inspect document/provider submission states
- inspect lifecycle/status logs
- inspect webhook/configuration readiness
- trigger provider sync/resync
- see whether merchant still needs provider handoff
- see whether payments are blocked because of provider verification vs platform reasons

A fully polished platform review dashboard may still be later, but the underlying truth and minimal operational access must now exist.

---

# Managed Webhook / Callback Requirements

Because the docs say Managed sub-account events require webhook URL setup on the sub-account and the Master account can set webhook URLs via API using `for-user-id`, this milestone must explicitly handle managed webhook readiness. :contentReference[oaicite:10]{index=10}

At minimum, implement truth around:
- whether webhook URL has been configured for the managed sub-account
- whether account lifecycle events are being received
- whether missing lifecycle events can be recovered by sync
- whether payment event webhooks for the managed account are ready

### Important rule
If webhook readiness is not confirmed, the system must not quietly pretend the provider integration is fully operational.

---

# Checkout Readiness Refinement

The checkout gating introduced in M6.6 must now become more precise.

Checkout readiness should require, at minimum:
- store published
- provider account exists
- provider account lifecycle not in a blocked state
- verification not incomplete in a way that blocks payments
- `payments_enabled = true`
- webhook/capability readiness not in a known broken state if your integration depends on it
- platform/billing blocks not active

### Important rule
This milestone must not loosen the checkout gating. It should only make it more truthful.

---

# Truthful State Mapping Rules

The system must preserve the distinction between merchant-friendly state and provider/raw state.

## Merchant-facing labels may still include:
- Not started
- Draft
- Submitted
- Pending review
- Pending verification
- Needs action
- Active
- Suspended
- Rejected

But these must now be mapped with provider-side requirement truth as well, not just local onboarding completeness.

## Example
A merchant may have:
- local onboarding complete
- all local docs uploaded
- but provider still awaiting verification result

That merchant must **not** be shown as Active.

---

# Suggested Definition of Done

M6.8 is complete when:

1. provider-side document/verification submission state is modeled explicitly
2. provider requirement mapping is structured enough to show concrete missing items
3. onboarding documents can distinguish local upload from provider submission/review/rejection
4. provider lifecycle sync/callback truth is integrated into verification/requirements flow
5. managed webhook readiness is modeled explicitly
6. merchant-facing status/missing-requirements UI reflects provider-side truth
7. platform/admin can inspect provider verification state and requirement truth sufficiently
8. checkout readiness uses the refined provider truth
9. the platform does not overstate a fully API-complete managed flow if provider handoff is still required in practice
10. tests pass
11. no unrelated milestone drift occurs

---

# Deferred / Later

These can remain later:
- polished platform-admin review dashboard
- richer analytics/reporting on onboarding
- advanced compliance workflow tooling
- deeper multi-provider onboarding abstraction
- highly branded onboarding polish

The important thing here is:
- provider-side submission truth
- requirement truth
- lifecycle truth
- honest readiness

---

# Implementation Priority Order

Recommended implementation order:

1. extend document/provider submission state model
2. add structured provider requirement mapping
3. extend provider account readiness fields if needed
4. implement provider sync/callback enrichment for verification/capability/webhook truth
5. add minimal platform inspection/resync access if needed
6. enhance merchant onboarding/status UI with provider-side truth
7. refine checkout readiness logic if needed
8. add/update tests

---

# Anti-Drift Rule

Do not turn this milestone into:
- a generic redesign
- a wallet milestone
- a billing milestone
- a broad ops dashboard milestone

This milestone exists for one reason:

## to connect the local managed-onboarding foundation to real provider-side verification submission and requirements truth
