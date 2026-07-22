# Owned_SubAccount_Phase4_Refunds.md

Implement Owned Sub-Account migration Phase 4 only.

This is a focused refund migration phase.
Do not rename it.
Do not drift into payout execution, broader webhook hardening beyond refund truth, broader finance redesign, or unrelated platform/merchant UX work.
Do not partially implement refund execution while leaving refund state, refund persistence, or refund commercial truth inconsistent.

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
   - /docs/milestones/Owned_SubAccount_Phase2_Checkout_and_PaymentFlow.md
   - /docs/milestones/Owned_SubAccount_Phase3_Ledger_and_Merchant_Entitlement.md
   - current refund, order detail, merchant finance, payment attempt, transaction, webhook, and Xendit integration files
   - current refund request UI and any existing auto/manual refund logic


## Task
Implement **Phase 4 — refund migration** only.

This phase establishes the correct Owned refund model for Shopindy:
- refunds are created by `payment_request_id`
- refunds use the merchant sub-account context
- refunds are modeled as asynchronous-capable
- refund persistence/status truth becomes explicit
- refund commercial policy aligns with the locked Owned model

## LOCKED BUSINESS / PRODUCT RULES FOR THIS PHASE
These are already locked and must be respected:

1. Sub-account type: Owned
2. Billing mode: Indirect Billing
3. Default checkout flow: Session
4. Secondary flow: Payment Request where needed
5. Fee routing: Merchant → Master, 5%
6. Merchant commercial entitlement: full 95% of gross paid amount
7. Processor fee policy: platform absorbs processor fees
8. Refund model: refund by `payment_request_id`
9. Refund commercial policy: merchant entitlement reverses with the refunded amount; non-recoverable processor/split side-effects are absorbed by Shopindy unless explicitly stated otherwise
10. Payout model: platform-triggered from merchant balance / merchant entitlement logic, with no second platform-fee deduction
11. Payout authority policy: platform-triggered only
12. Channel policy: only expose payment channels currently supported for Owned Sub-Accounts in Indonesia
13. Webhook policy: all Owned events come through the platform/master webhook endpoints
14. Display-name policy: some customer payment surfaces may show the platform/master legal name rather than the merchant business name
15. Currency policy: IDR only for phase 1/2/3/4
16. Ledger policy: Shopindy must persist and be able to report per transaction:
    - gross_paid_amount
    - merchant_entitlement_amount
    - platform_gross_fee_amount
    - processor_fee_amount
    - platform_net_revenue_amount
17. Wallet policy: merchant payout UI / finance truth must show merchant withdrawable / entitled amount truthfully, not simply gross paid sales
18. Verification expansion: later phase unless required immediately

## PRIMARY GOAL
- Migrate Shopindy refund execution and refund state handling to the Owned model.
- Make refund creation depend on the original `payment_request_id`.
- Keep merchant/platform refund truth honest and asynchronous-capable.
- Reverse merchant entitlement correctly on refunds without pulling payout execution into this phase.

## CRITICAL RULES
- Stay inside Phase 4 only.
- Do not implement payout execution in this phase.
- Do not redesign the entire returns/refunds feature.
- Do not invent a broader accounting engine.
- Do not assume refunds are instantly final.
- Do not assume split-related fee effects are automatically reversed.
- Do not reduce merchant below the locked refund commercial policy due to provider fee assumptions.
- If a detail is unclear, implement the safest minimal behavior and add a TODO instead of guessing.

## IN SCOPE
1. refund execution by `payment_request_id`
2. refund request creation in merchant/platform-owned app flow
3. refund persistence
4. asynchronous refund status handling
5. refund webhook/status mapping as needed for refund truth
6. refund commercial reversal of merchant entitlement
7. merchant/platform refund read-model truth
8. tests proving Owned refund behavior

## OUT OF SCOPE
- payout execution
- payout UI redesign
- broad wallet redesign
- broad webhook architecture redesign beyond refund truth
- unsupported channel expansion
- complete fee-recovery accounting engine
- tax/accounting expansion
- broader returns workflow redesign

## REQUIRED REFUND MODEL

### 1. Refund identity / creation
Every refund execution path in this phase must be based on the original `payment_request_id`.

Required behavior:
- refund creation uses `payment_request_id`
- refund request uses the correct merchant sub-account context (`for-user-id`)
- refund stores `xendit_refund_id`
- refund stores reference/reason/amount/state
- partial refunds remain supported if current product already supports partial refund amounts

### 2. Refund lifecycle
Refunds must be modeled as asynchronous-capable.
At minimum, the app must support a truthful equivalent of:
- pending
- succeeded
- failed

Do not force every refund into immediate success if provider/runtime truth is asynchronous.

### 3. Refund commercial policy
Implement the locked refund commercial rule:
- merchant entitlement reverses with the refunded amount
- non-recoverable processor/split side-effects are absorbed by Shopindy unless explicitly stated otherwise
- do not assume split-related fees return automatically
- do not deduct a second platform fee during refund settlement logic

### 4. Refund persistence
At minimum, persist fields sufficient to support refund execution and later supportability:

- `xendit_refund_id`
- `xendit_payment_request_id`
- `xendit_for_user_id`
- `refund_amount`
- `refund_reason`
- `refund_status`
- `refund_failure_code` / `refund_failure_message` if available
- `requested_at`
- `completed_at`

Use the least disruptive schema path possible.
If current refund table already has close equivalents, adapt safely and add only what is missing.

## REQUIRED SURFACES / READ MODELS TO CORRECT

### 1. Merchant order detail refund section
Update merchant refund execution/state section so it truthfully reflects:
- refund amount
- refund mode
- refund status
- pending vs completed vs failed
- no misleading “done” state when provider result is still pending

### 2. Merchant returns/refunds surfaces
Where refund state is shown on returns/refunds UI:
- align it to the new Owned refund truth
- do not imply immediate finality if async status is still pending

### 3. Merchant finance / order finance truth
Merchant finance/read-models touched by refunds must reverse merchant entitlement correctly.
Do not pull payout execution in, but do keep merchant balance/read-model truth coherent with the locked refund policy.

### 4. Platform store profile / platform finance context
Where platform sees refund context:
- platform can distinguish refund state
- platform can see `payment_request_id`-based refund linkage
- platform can see refund status truthfully

## REQUIRED IMPLEMENTATION REQUIREMENTS

### A. Refund execution seam
Implement/adapt a bounded service such as:
- `CreateOwnedRefundService`
or equivalent
that:
- reads original payment/request context
- uses the store’s Owned sub-account context
- executes refund by `payment_request_id`
- persists refund identifiers and status safely

### B. Refund state synchronization seam
Implement/adapt the bounded seam needed so refund status can move from:
- requested/pending
to
- succeeded/failed
without relying on fake immediate success assumptions

This may use:
- existing webhook processing
- existing provider status sync seam
- bounded refund status updater
Use the least disruptive truthful approach.

### C. Refund commercial reversal seam
Implement/adapt the bounded finance seam so refund-side merchant entitlement reversal is recorded correctly.
Do not overbuild broader payout/wallet execution.
Just ensure the locked refund commercial truth is reflected.

### D. Compatibility behavior
If current refunds still carry pre-Owned assumptions:
- keep the adaptation bounded
- do not destroy historical data
- if historical rows cannot be fully normalized safely, leave explicit TODO notes rather than hiding the mismatch

## UX / COPY CONTRACT

### Merchant-facing wording
Use merchant-safe wording such as:
- Refund requested
- Refund pending
- Refunded
- Refund failed

Avoid wording that implies:
- refund is completed before it really is
- processor fee is deducted from the merchant beyond the locked commercial policy
- platform fee is charged again during refund

### Platform-facing wording
Can be more operational, for example:
- refund id
- payment request id
- refund status
- failure code/message
but must remain truthful and bounded.

## TESTING REQUIREMENTS
Add targeted tests for at least:

### Refund execution / persistence
1. refund execution uses `payment_request_id`
2. refund execution uses merchant sub-account context
3. refund identifier is persisted
4. refund amount and reason are persisted
5. refund starts in truthful pending/created state if provider/runtime is asynchronous

### Refund lifecycle
6. refund state can move from pending to succeeded
7. refund state can move from pending to failed
8. merchant-facing surfaces reflect pending vs succeeded vs failed truthfully

### Refund commercial policy
9. merchant entitlement reverses correctly on refund
10. refund reversal does not charge a second platform fee
11. non-recoverable processor/split side-effects are not falsely pushed onto merchant beyond the locked policy

### Regression
12. returns/refunds UI still works
13. merchant order detail still works
14. merchant finance/order finance views remain coherent
15. payment finalization and checkout runtime remain unaffected
16. platform store profile refund visibility remains coherent

Run at least:
- php artisan view:clear
- php artisan view:cache
- targeted refund tests
- directly affected merchant returns/order/finance tests
- directly affected Xendit adapter/payment-request/webhook tests

## EXPECTED OUTPUT FORMAT
4. final review from engineering-senior-developer
5. tests run and results
6. TODOs
7. assumptions made

## IMPORTANT REMINDERS
- Be extremely specific and operational.
- Do not simplify or partially reinterpret the locked business rules.
- Refunds are keyed by `payment_request_id`.
- Refunds are asynchronous-capable.
- Merchant entitlement reversal must remain truthful.
- Do not bring payout execution into this phase.
- Do not guess split-fee reversals.
