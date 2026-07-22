# Platform-Reviewed Payment KYC Design

## Goal

Introduce a platform-reviewed merchant payment KYC flow for the Owned Xendit model where:

- merchant submits a single business/KYC form
- only business name and business email are sent to Xendit
- KTP data stays on Shopindy for platform-admin review
- merchant activation requires both:
  - Xendit approval/live status
  - platform-admin approval

This design replaces the active merchant-facing multi-step verification journey with a single business form while preserving honest payment activation truth.

## Locked product decisions

### Merchant onboarding form

`/admin/settings/payments/onboarding/business` becomes the only active merchant KYC form.

Fields:

- `Business name`
- `Business email`
- `No KTP`
- `Foto KTP`
- `Foto KTP dengan selfie`

Nothing else belongs in the active merchant KYC flow.

### Submission routing

On merchant submit:

- `business_name` and `business_email` are stored locally
- `ktp_number` is stored locally
- `ktp_photo` and `ktp_selfie_photo` are stored locally
- only `business_name` and `business_email` are sent to Xendit

### Merchant-facing statuses

Merchant sees only:

- `Draft`
- `Pending for approval`
- `Needs action`
- `Active`

Merchant UI must not distinguish between:

- pending on Xendit
- pending on platform admin

It should simply show `Pending for approval`.

### Platform-admin review rule

Platform admin can approve a merchant KYC submission only if Xendit is already approved/live.

Platform admin rejection requires a rejection note.

If rejected:

- merchant sees `Needs action`
- rejection note is visible to the merchant
- merchant can edit the same business form and resubmit

### Final activation rule

Merchant becomes `Active` only when both are true:

- Xendit/provider payment account is active/live for payments
- platform-admin review status is `approved`

Checkout remains blocked until both are true.

## Merchant UX

### Active flow

Merchant flow should be:

1. open `/admin/settings/payments/onboarding/business`
2. fill the five required fields
3. save draft or submit
4. see merchant status at `/admin/settings/payments/onboarding/status`

### Status page behavior

Merchant status page should show:

- `Draft` before submission
- `Pending for approval` after submission until both gates are satisfied
- `Needs action` after platform rejection
- `Active` only after final approval

If rejected, show the platform rejection note clearly.

Merchant UI must not expose the old active address / representative / documents journey as part of the payment KYC flow.

## Platform UX

### Dedicated review queue

Add a dedicated platform-admin payment KYC review queue.

List view should show:

- store name / handle
- business name
- business email
- provider account id
- Xendit/provider status
- platform review status
- submitted timestamp

### Review detail

Review detail should show:

- business name
- business email
- KTP number
- KTP photo
- KTP selfie photo
- current Xendit/provider status
- approval action
- rejection action
- required rejection note input

Platform-facing status may be more detailed than merchant-facing status.

## Data model

### Keep and reuse

Reuse existing onboarding storage where it is still appropriate:

- `merchant_payment_onboarding_profiles`
  - keep as source of truth for merchant business identity
- `merchant_payment_onboarding_documents`
  - keep as source of truth for uploaded local KYC files

### Additions

#### Onboarding profile

Add a dedicated `ktp_number` field to `merchant_payment_onboarding_profiles`.

The active flow only needs:

- `business_name`
- `business_email`
- `ktp_number`
- `status`
- `submitted_at`
- `last_updated_by_user_id`

Old extra fields may remain for compatibility, but they are not part of the active merchant KYC flow.

#### Onboarding documents

Add/standardize local document types:

- `ktp_photo`
- `ktp_selfie_photo`

These are local platform-review documents, not provider-submission documents.

#### Platform review table

Add one explicit platform-review table, for example:

- `merchant_payment_platform_reviews`

Recommended fields:

- `id`
- `store_id`
- `payment_provider_account_id`
- `merchant_payment_onboarding_profile_id`
- `status`
  - `draft`
  - `pending`
  - `approved`
  - `rejected`
- `submitted_at`
- `reviewed_at`
- `reviewed_by_user_id`
- `rejection_note`
- timestamps

This table represents the platform decision only. It must not replace provider lifecycle truth.

## Source-of-truth separation

Keep these truths separate:

### Provider truth

Stored on `payment_provider_accounts` and derived from Xendit/webhook/status refresh.

Examples:

- provider account id
- provider status
- verification status
- capabilities status
- payments enabled

### Platform KYC review truth

Stored on the new platform-review table.

Examples:

- pending
- approved
- rejected
- rejection note
- reviewer

### Merchant-facing aggregate status

Derived from both provider truth and platform-review truth.

This aggregate determines what merchant sees and whether checkout is allowed.

## Aggregate status mapping

Recommended merchant aggregate mapping:

- no completed submission yet -> `Draft`
- platform review rejected -> `Needs action`
- platform review approved + provider live/payments enabled -> `Active`
- otherwise after submission -> `Pending for approval`

If provider later falls out of active/live state after a prior approval:

- keep platform review approval history intact
- merchant should no longer appear `Active`
- checkout must be blocked again until provider truth returns to active

This keeps money-flow truth honest.

## Submission behavior

### Save draft

Save draft should:

- save business name
- save business email
- save KTP number
- optionally save already-uploaded KTP files if present
- not create a final pending review state yet

### Submit for approval

Submit should:

- require all five fields
- update/create the onboarding profile
- store or replace local KTP documents
- mark the platform-review record as `pending`
- create or reuse the Xendit Owned sub-account
- send only business name and business email to Xendit

If merchant is resubmitting after rejection:

- update the same local profile/documents
- set platform review back to `pending`
- preserve prior rejection history where practical

## Checkout gating

Checkout should stay blocked unless:

- provider payment account is active/live
- provider payments are enabled
- webhook/platform payment connection truth is operational
- no existing blocking readiness conditions apply
- platform review is approved

The new platform review gate is additive. It does not replace existing provider/payment readiness checks.

## Testing

Add or update tests for:

- merchant business form requires the new five-field submission
- only business name/email are sent to Xendit
- KTP number and files stay local
- platform review record is created as pending on submission
- platform queue renders pending submissions
- platform admin cannot approve before Xendit is approved/live
- platform admin can approve after Xendit is approved/live
- platform admin rejection requires a note
- merchant sees rejection note and can resubmit
- merchant status mapping:
  - draft
  - pending for approval
  - needs action
  - active
- checkout remains blocked until both provider and platform approval are true

## Out of scope

This design does not include:

- refund redesign
- payout redesign
- ledger redesign
- storefront checkout redesign
- broader platform-ops redesign beyond the dedicated payment KYC review queue
- destructive historical-data cleanup

## Recommended implementation approach

Recommended implementation approach is:

1. extend the current onboarding foundation
2. reuse onboarding profile/documents where helpful
3. add one explicit platform-review layer
4. update merchant aggregate status logic to combine provider truth with platform-review truth

This is the smallest safe path that matches the requested business model without rewriting the whole Owned payment runtime.
