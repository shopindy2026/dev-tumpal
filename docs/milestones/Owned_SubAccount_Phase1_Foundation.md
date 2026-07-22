# Owned_SubAccount_Phase1_Foundation.md

Implement Owned Sub-Account migration Phase 1 only.

This is a focused payment-foundation migration phase.
Do not rename it.
Do not drift into checkout flow migration, refund migration, payout migration, ledger math migration, or webhook hardening beyond what is strictly required for Owned account identity/storage truth.
Do not partially change merchant UI wording without also correcting the underlying sub-account model.
Do not touch server/staging infrastructure in this phase.

## First
1. Read AGENTS.md
2. Read /docs/agents/role-usage.md
3. Read:
   - /docs/architecture/LOCKED_UX_SPEC_v1.docx
   - /docs/architecture/LOCKED_UX_to_ERD_Coverage_Matrix_v1.docx
   - /docs/architecture/Text_ERD_Data_Blueprint_v2.docx
   - /docs/architecture/Routes_and_Screens_v1.docx
   - /docs/planning/MVP_Build_Plan_v2.docx
   - current Xendit integration files
   - current merchant payments onboarding/settings files
   - current platform store profile/payment diagnostics files
   - current store payment model/migration files
   - any Managed Sub-Account creation/provisioning logic

## You must use these agents
1. engineering-backend-architect
2. engineering-senior-developer

## Task
Implement **Phase 1 — Owned sub-account foundation** only.

This phase establishes the correct payment-account model and payment-account truth for Shopindy:
- replace Managed creation/provisioning assumptions with Owned
- persist Owned account identity/status fields
- update merchant/platform payment-account truth
- remove Managed invitation/API-key assumptions from active flows

## LOCKED BUSINESS / PRODUCT RULES FOR THIS PHASE
These are already locked and must be respected:

1. Sub-account type: Owned
2. Billing mode: Indirect Billing
3. Default checkout flow: Session
4. Secondary flow: Payment Request where needed
5. Fee routing: Merchant → Master, 5%
6. Merchant commercial entitlement: full 95% of gross paid amount
7. Processor fee policy: platform absorbs processor fees
8. Refund model: refund by payment_request_id
9. Payout model: platform-triggered from merchant balance / merchant entitlement logic, with no second platform-fee deduction
10. Channel policy: only expose payment channels currently supported for Owned Sub-Accounts in Indonesia
11. Webhook policy: all Owned events come through the platform/master webhook endpoints
12. Display-name policy: some customer payment surfaces may show the platform/master legal name rather than the merchant business name
13. Currency policy: IDR only for phase 1
14. Verification expansion: later phase unless required immediately

## PRIMARY GOAL
- Replace Managed Sub-Account identity/provisioning with Owned Sub-Account identity/provisioning.
- Make the app’s stored payment-account truth align with Owned.
- Update merchant-facing and platform-facing payment-account status surfaces so they no longer imply Managed invitation or merchant API-key ownership.
- Leave checkout/refund/payout mechanics for later phases.

## CRITICAL RULES
- Stay inside Phase 1 only.
- Do not migrate checkout flow in this phase.
- Do not migrate refund behavior in this phase.
- Do not migrate payout behavior in this phase.
- Do not implement ledger/commercial entitlement math in this phase beyond storing the Owned account model fields that later phases will use.
- Do not build verification/capability expansion workflows unless strictly required for safe Owned account creation baseline.
- Do not leave active code paths or UI text that still imply:
  - Managed invitation acceptance flow
  - merchant-owned Xendit API keys
  - merchant self-operated API calls
- If a detail is unclear, implement the safest minimal behavior and add a TODO instead of guessing.

## IN SCOPE
1. Owned sub-account provisioning/create-account path
2. store/store-payment persistence for Owned account identity and status
3. merchant payment onboarding/settings truth
4. platform store profile/payment diagnostics truth
5. replacement/removal of Managed-specific active assumptions
6. bounded compatibility for already-existing local/staging Managed-like data if needed
7. tests proving Owned creation/storage/truth

## OUT OF SCOPE
- Session checkout implementation changes
- Payment Request runtime migration
- split-rule runtime application
- refund implementation
- payout implementation
- merchant finance ledger redesign
- webhook routing redesign beyond identity/status truth
- KYC/capability submission workflows
- unsupported channel checkout hiding at runtime if that requires deeper phase-2 payment-flow work; however settings truth must not falsely promise unsupported Owned channels

## REQUIRED DATA MODEL / PERSISTENCE

Persist and use fields sufficient for Owned account foundation. At minimum, the active store payment model must be able to represent:

- `xendit_subaccount_id`
- `xendit_subaccount_type = OWNED`
- `xendit_subaccount_status`
- `xendit_business_name`
- `xendit_business_email`
- `xendit_capabilities_status` or safest equivalent field
- `xendit_verification_status` or safest equivalent field
- `xendit_last_status_payload` or safest equivalent trace/debug field if compatible with current model

If current schema has equivalent fields under different names, use the least disruptive approach.
If minimal migration is required, keep it additive and safe.

## REQUIRED BEHAVIOR

### 1. Owned account provisioning
Replace the current Managed provisioning path with Owned provisioning.

Required behavior:
- create Xendit account as **Owned**
- persist returned sub-account/account ID
- persist type/status/business identity fields
- stop expecting invite acceptance email as the main activation model
- stop depending on merchant-controlled API keys

### 2. Merchant payment onboarding/settings truth
Merchant-facing payment settings/onboarding must become truthful for Owned.

Required truth:
- Shopindy creates/manages the merchant payment account on the platform side
- payment channels/method availability depends on Owned support and store/payment status
- merchant does not need to bring their own Xendit API key
- merchant is not told to accept a Managed invitation as the primary flow
- if verification/capability expansion is not yet implemented, say so truthfully without pretending it is complete

### 3. Platform store profile/payment diagnostics truth
Platform-side payment diagnostics/profile should become truthful for Owned.

At minimum show or align to:
- sub-account type = Owned
- sub-account ID
- payment account status
- business name/email used for payment account
- verification/capability status if available
- no Managed invitation-status assumptions

### 4. Channel truth at settings level
Without implementing the full runtime checkout channel migration yet, Phase 1 must still stop falsely promising unsupported Owned-ID channels in payment settings/help copy.
At minimum, platform/merchant payment account surfaces should not present cards/paylater as normal active Owned-ID channels.

## REQUIRED SCREENS / SURFACES TO REVIEW

Review and correct as needed:

### Merchant surfaces
- merchant payment onboarding page(s)
- merchant payment settings page(s)
- any merchant payment-status banner/card
- any merchant payment setup help text

### Platform/operator surfaces
- platform store profile payment section
- payment diagnostics/status widgets or summaries
- any operator-facing sub-account/payment-account display

### Backend / services
- current Managed creation/provisioning service
- current store payment/account model
- current Xendit account create/status refresh logic
- any services that assume `managed` type or invitation flow
- any payment account readiness service using wrong assumptions

## UX / COPY CONTRACT

### Merchant-facing wording must move away from Managed assumptions
Allowed truthful wording:
- “Shopindy manages your payment account setup.”
- “Your payment account is created and managed through Shopindy.”
- “Available payment methods depend on your payment account status and supported channels.”

Disallowed active wording:
- “Accept your Xendit invitation email” as the primary expected flow
- “Connect your own Xendit API key”
- “Use your Xendit dashboard/API keys to activate checkout” if that is no longer true

### Platform-facing wording
Can be more operational/technical, but still truthful:
- show sub-account type = Owned
- show payment account ID/status
- show verification/capability status if known

## COMPATIBILITY REQUIREMENTS
If current data already contains Managed-like rows or assumptions:
- do not destroy historical data
- adapt active reads/writes safely
- if bounded compatibility is needed, keep it explicit and minimal
- if current staging/local data needs one-time manual correction, note it in TODOs/assumptions rather than hiding it

## IMPLEMENTATION REQUIREMENTS
Review and correct:
1. sub-account creation service/API request body
2. sub-account storage fields on store/store-payment side
3. merchant payment onboarding/settings state resolution
4. platform store payment diagnostics resolution
5. payment account readiness status wording and state derivation
6. any Managed invitation or API-key assumptions still present in active code paths

Implement a clear bounded seam for account type / account truth, such as:
- `OwnedSubAccountProvisioningService`
or
- adapting current payment account service into an Owned-aware source of truth
Keep the logic centralized enough to avoid scattered contradictory assumptions.

## TESTING REQUIREMENTS
Add targeted tests for at least:

### Owned provisioning / storage
1. provisioning creates/stores an Owned-type account model correctly
2. returned sub-account/account ID is persisted
3. business name/email are persisted
4. account status/type fields reflect Owned, not Managed

### Merchant truth
5. merchant payment settings/onboarding reflects Owned truth
6. Managed invitation assumptions are not required in the active flow
7. merchant API-key assumptions are not shown/required in the active flow

### Platform truth
8. platform store payment section shows Owned account truth
9. platform diagnostics/read-model no longer assumes Managed invitation flow

### Regression / compatibility
10. existing store payment/account screens still render
11. existing status refresh/diagnostic paths do not regress
12. old Managed-oriented tests are updated or intentionally replaced to match Owned truth

Run at least:
- php artisan view:clear
- php artisan view:cache

## EXPECTED OUTPUT FORMAT
1. review notes 
2. tests run and results
3. TODOs
4. assumptions made

## IMPORTANT REMINDERS
- Be extremely specific and operational.
- Do not simplify or partially reinterpret the locked business rules.
- This phase is foundation only.
- Replace Managed identity/provisioning assumptions with Owned.
- Keep checkout/refund/payout mechanics for later phases.
