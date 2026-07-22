# Owned_SubAccount_Phase2_Checkout_and_PaymentFlow.md

Implement Owned Sub-Account migration Phase 2 only.

This is a focused checkout/payment runtime migration phase.
Do not rename it.
Do not drift into refund migration, payout migration, full ledger math migration, or broader webhook hardening beyond what is strictly required for payment/session/runtime truth.
Do not partially migrate checkout to Owned while leaving old Managed runtime assumptions active in the same flow.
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
   - /docs/milestones/Owned_SubAccount_Phase1_Foundation.md
   - current checkout, payment, payment-attempt, Session, Payment Request, merchant payment settings, and Xendit adapter files
   - current webhook and payment finalization files only as needed to keep payment runtime truth coherent

## Task
Implement **Phase 2 — checkout/payment flow migration** only.

This phase establishes the correct Owned runtime payment path for Shopindy:
- Session becomes the default hosted checkout flow
- Payment Request remains available only where intentionally needed
- payment runtime uses merchant sub-account context
- split rule is attached
- Owned-supported Indonesia channel policy is enforced in runtime/payment-facing surfaces
- payment/session identifiers are persisted for later refund/payout phases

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
13. Currency policy: IDR only for phase 1/2
14. Verification expansion: later phase unless required immediately

## PRIMARY GOAL
- Move active checkout/payment runtime to Owned-compatible payment creation.
- Make Session the truthful default hosted checkout flow.
- Attach merchant sub-account context and split rule correctly.
- Persist payment/session/request identifiers needed for later refund/payout phases.
- Stop active checkout/runtime from behaving like the old Managed or invoice-style assumptions.

## CRITICAL RULES
- Stay inside Phase 2 only.
- Do not implement refund execution in this phase.
- Do not implement payout execution in this phase.
- Do not implement the full merchant-entitlement/platform-net ledger math in this phase beyond storing the identifiers/amount fields needed for later phases.
- Do not overbuild unsupported channels or speculative capability flows.
- Do not expose channels not currently intended for the Owned-ID runtime in Shopindy.
- Do not leave checkout using one path while merchant/payment status implies another.
- If a detail is unclear, implement the safest minimal behavior and add a TODO instead of guessing.

## IN SCOPE
1. Session as default checkout runtime
2. Payment Request support where intentionally needed
3. `for-user-id` / merchant sub-account runtime context
4. split rule attachment
5. payment/session/request identifier persistence
6. checkout/channel/runtime truth for Owned Indonesia
7. read-model and UI adjustments needed to keep payment runtime honest
8. tests proving checkout/payment runtime now uses Owned-compatible flow

## OUT OF SCOPE
- refund execution/state machine
- payout execution/state machine
- full ledger/commercial entitlement math implementation
- merchant/platform wallet redesign
- deep verification/capability expansion
- broad webhook hardening beyond payment-flow integrity
- unsupported channel enablement
- broader finance page redesign

## REQUIRED RUNTIME PAYMENT MODEL

### 1. Default flow = Session
Session must become the standard Shopindy hosted checkout payment path.

Required behavior:
- checkout creates a Session through the platform/master account
- request is made in the merchant sub-account context
- return/cancel/success paths remain coherent
- order/payment state is not finalized only by redirect; webhook/finalization truth remains source-of-truth-driven

### 2. Secondary flow = Payment Request where needed
Payment Request may still exist, but only as a bounded secondary path.
It must not remain the unqualified general checkout default if Session is the locked default.

### 3. Merchant sub-account context
Every money-in request in this phase must carry the correct merchant sub-account context.
This means the runtime path must be clearly sub-account-aware and not fall back to platform-only/Managed assumptions.

### 4. Split rule attachment
Every relevant payment creation path in this phase must attach the configured split rule for the locked 5% Merchant → Master fee model.
Do not wait until later phases to attach the split rule if payment creation is being migrated now.

## REQUIRED DATA / PERSISTENCE

Per order/payment attempt, persist at minimum enough fields to support later phases:

- `xendit_for_user_id`
- `xendit_split_rule_id`
- `xendit_session_id` where Session is used
- `xendit_payment_request_id` where Payment Request is used
- `xendit_latest_payment_id` if available
- `xendit_channel_code`
- `xendit_capture_method` if relevant
- `gross_paid_amount` or the safest existing amount field aligned with payment creation
- any existing reference IDs needed for later webhook/refund linkage

If the current schema already has equivalent fields, use the least disruptive path.
If minimal additive migration is required, keep it safe and bounded.

## REQUIRED CHANNEL POLICY FOR THIS PHASE

Phase 2 must make runtime channel truth coherent for Owned-ID.
At minimum, the active checkout/payment runtime and merchant-facing payment surfaces involved in checkout must not treat unsupported Owned-ID methods as if they are normal active runtime options.

You do not need to expose every theoretically supported channel in this phase if current product rollout is intentionally narrower.
But whatever is shown/used must be truthful and Owned-compatible.

If Phase 1 conservatively surfaced QRIS + Virtual Account only, Phase 2 must be internally consistent with that choice unless you intentionally widen it in this phase.
Do not widen silently without updating the relevant UI/read-model truth and tests.

## REQUIRED SURFACES / PATHS TO REVIEW

Review and correct as needed:

### Checkout runtime
- checkout creation flow
- checkout submit flow
- hosted payment redirect/Session creation flow
- payment attempt persistence
- order/payment state linking

### Payment settings / readiness surfaces
- merchant payment settings if checkout-visible runtime options are shown there
- checkout method availability logic
- payment readiness logic where it affects runtime method exposure

### Xendit integration
- Session create adapter/service
- Payment Request create adapter/service
- split rule attachment
- sub-account context handling
- reference/metadata persistence

### Payment finalization / webhook touchpoints
- only as needed so runtime path remains truthful
- do not expand into full later-phase webhook architecture work unless strictly needed for Phase 2 correctness

## UX / COPY CONTRACT

### Merchant-facing truth
Merchant-facing payment/checkout surfaces must reflect:
- Shopindy uses hosted checkout through the platform-managed payment account
- available methods are constrained by the merchant’s payment account status and supported channels
- no merchant API-key or Managed invitation assumptions remain in active checkout paths

### Checkout-facing truth
Customer checkout should continue to behave as a hosted payment handoff flow.
Do not introduce false “paid” optimism before provider/webhook truth confirms payment.

## IMPLEMENTATION REQUIREMENTS

### A. Session runtime path
Implement/adapt a bounded service such as:
- `CreateOwnedCheckoutSessionService`
or equivalent
that:
- reads the store’s Owned sub-account info
- creates Session through the correct Xendit adapter/service
- attaches split rule
- stores identifiers and references
- returns the correct hosted payment URL/redirect data

### B. Payment Request bounded support
If Payment Request is still needed in specific situations:
- keep it bounded and explicit
- persist identifiers the same way
- do not let it remain an accidental default

### C. Readiness/channel alignment
Review `StorePaymentReadinessService` and any checkout-facing channel logic so the user is not shown a runtime option that Phase 2 cannot actually execute truthfully.

### D. Persistence integrity
Ensure payment attempts/orders store enough Xendit IDs and store context for:
- later refunds by `payment_request_id`
- later webhook mapping
- later payout/ledger phases

## TESTING REQUIREMENTS
Add targeted tests for at least:

### Session / checkout runtime
1. default checkout flow creates Session, not the old default path
2. Session runtime uses merchant sub-account context
3. Session runtime attaches split rule
4. Session identifier is persisted
5. checkout redirects/returns hosted payment URL data correctly

### Payment Request bounded path
6. Payment Request path still works where intentionally supported
7. Payment Request stores `payment_request_id`
8. Payment Request path also uses merchant sub-account context
9. Payment Request path also attaches split rule

### Channel/runtime truth
10. unsupported or not-yet-exposed Owned-ID methods are not surfaced as active runtime options
11. merchant/payment readiness logic remains coherent with the runtime methods actually available
12. checkout does not falsely mark payment as final before finalization/webhook truth

### Regression
13. merchant payment settings still render truthfully after runtime migration
14. order/payment attempt persistence does not regress
15. existing payment finalization paths touched by this phase remain coherent
16. platform/merchant auth and storefront publish behavior remain unaffected

Run at least:
- php artisan view:clear
- php artisan view:cache

## EXPECTED OUTPUT FORMAT
1. final review 
2. tests run and results
3. TODOs
4. assumptions made

## IMPORTANT REMINDERS
- Be extremely specific and operational.
- Do not simplify or partially reinterpret the locked business rules.
- Session is the default hosted checkout flow in this phase.
- Payment Request remains secondary where intentionally needed.
- Runtime payment creation must be Owned-compatible.
- Split rule and sub-account context must be attached now.
- Refund/payout/ledger phases come later.
