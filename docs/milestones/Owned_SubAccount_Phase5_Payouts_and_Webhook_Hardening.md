# Owned_SubAccount_Phase5_Payouts_and_Webhook_Hardening.md

Implement Owned Sub-Account migration Phase 5 only.

This is a focused payout and webhook hardening phase.
Do not rename it.
Do not drift into unrelated platform ops redesign, analytics, risk, CMS, storefront redesign, or broader accounting-system work.
Do not partially implement payout execution while leaving merchant entitlement truth, payout authority, or final event-driven state handling inconsistent.

## First
1. Read AGENTS.md
2. Read /docs/agents/role-usage.md
3. Read:
   - /docs/architecture/LOCKED_UX_SPEC_v1.docx
   - /docs/architecture/LOCKED_UX_to_ERD_Coverage_Matrix_v1.docx
   - /docs/architecture/Text_ERD_Data_Blueprint_v2.docx
   - /docs/architecture/Routes_and_Screens_v1.docx
   - /docs/planning/MVP_Build_Plan_v2.md
   - /docs/milestones/Owned_SubAccount_Phase1_Foundation.md
   - /docs/milestones/Owned_SubAccount_Phase2_Checkout_and_PaymentFlow.md
   - /docs/milestones/Owned_SubAccount_Phase3_Ledger_and_Merchant_Entitlement.md
   - /docs/milestones/Owned_SubAccount_Phase4_Refunds.md
   - current payout, wallet, transaction, merchant finance, platform store profile, webhook, and Xendit integration files
   - current payout request UI/flow and any existing payout approval/execution logic

## Task
Implement **Phase 5 — payout execution and webhook hardening** only.

This phase completes the Owned migration by establishing:
- platform-triggered payout execution
- payout truth based on merchant entitlement / wallet logic
- no second platform-fee deduction during payout
- final bounded webhook hardening for Owned money-flow events
- end-to-end coherence across payment → refund → payout state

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
9. Refund commercial policy: merchant entitlement reverses with the refunded amount; non-recoverable processor/split side-effects are absorbed by Shopindy unless explicitly stated otherwise
10. Payout model: platform-triggered from merchant balance / merchant entitlement logic, with no second platform-fee deduction
11. Payout authority policy: platform-triggered only
12. Channel policy: only expose payment channels currently supported for Owned Sub-Accounts in Indonesia
13. Webhook policy: all Owned events come through the platform/master webhook endpoints
14. Display-name policy: some customer payment surfaces may show the platform/master legal name rather than the merchant business name
15. Currency policy: IDR only for phase 1/2/3/4/5
16. Ledger policy: Shopindy must persist and be able to report per transaction:
    - gross_paid_amount
    - merchant_entitlement_amount
    - platform_gross_fee_amount
    - processor_fee_amount
    - platform_net_revenue_amount
17. Wallet policy: merchant payout UI / finance truth must show merchant withdrawable / entitled amount truthfully, not simply gross paid sales
18. Verification expansion: later phase unless required immediately

## PRIMARY GOAL
- Complete the Owned migration by making payout execution truthful and platform-controlled.
- Ensure payout amount derives from merchant entitlement / wallet truth, not raw gross sales or a second fee deduction.
- Harden remaining Owned event handling so payment, refund, and payout status transitions remain coherent and supportable.
- Keep merchant/platform surfaces aligned to the final money-flow truth.

## CRITICAL RULES
- Stay inside Phase 5 only.
- Do not redesign the entire wallet or finance module.
- Do not build a general accounting engine.
- Do not introduce merchant self-operated payout execution outside the platform-controlled model.
- Do not deduct the Shopindy 5% fee again during payout.
- Do not let payout UI imply gross paid sales are the same as withdrawable merchant funds.
- Do not overbuild webhook architecture beyond the bounded Owned payout/payment/refund truth needed here.
- If a detail is unclear, implement the safest minimal behavior and add a TODO instead of guessing.

## IN SCOPE
1. platform-triggered payout execution
2. payout persistence and payout status handling
3. payout amount derivation from merchant entitlement / wallet truth
4. no-second-fee-deduction enforcement
5. bounded webhook hardening for Owned payment/refund/payout event truth
6. merchant/platform payout read-model truth
7. final end-to-end regression hardening for Owned money flows
8. tests proving payout and final event truth

## OUT OF SCOPE
- full accounting/reconciliation engine
- advanced payout batching workflows
- merchant self-service Xendit dashboard payout model
- broader risk workflow redesign
- broad platform ops console redesign
- analytics dashboards
- unsupported channel expansion
- non-IDR support
- deep verification/capability expansion

## REQUIRED PAYOUT MODEL

### 1. Payout authority
Payouts are **platform-triggered only**.

Required behavior:
- payout execution is initiated through Shopindy/platform-controlled flow
- merchant does not directly execute payout in Xendit under this product model
- all payout execution paths use the correct merchant sub-account context

### 2. Payout amount source of truth
Payout amount must derive from merchant entitlement / wallet truth.

Required behavior:
- payout available amount is based on merchant entitled funds after payment success and refund reversal truth
- payout amount must not be computed as naive gross sales
- payout amount must not deduct Shopindy 5% a second time
- payout amount must stay coherent with existing wallet/transaction/finance data

### 3. Payout persistence
At minimum, persist fields sufficient to support payout execution and supportability:

- `xendit_payout_id` or equivalent payout/disbursement identifier
- `xendit_for_user_id`
- payout amount
- payout status
- failure code / failure message if available
- requested_at
- processed_at / completed_at
- source merchant/store linkage
- any reference id needed for reconciliation/support

Use the least disruptive path possible.
If current payout table/model already has close equivalents, adapt safely and add only what is missing.

## REQUIRED WALLET / ENTITLEMENT BEHAVIOR

### 1. Merchant withdrawable truth
Merchant-facing wallet / finance views must show withdrawable or entitled funds truthfully.
At minimum:
- do not imply all gross paid sales are withdrawable
- do not imply processor fees reduce merchant below the 95% policy
- do not imply platform fee is taken again at payout time

### 2. Refund interaction
Payout availability must stay coherent after refunds:
- if merchant entitlement was reversed in Phase 4, payout available amount must reflect that
- do not let refunded entitled funds remain available for payout

### 3. Existing wallet posting compatibility
Adapt existing wallet posting/service seams safely.
Do not rewrite the entire wallet subsystem if bounded corrections can keep it truthful.

## REQUIRED WEBHOOK HARDENING FOR THIS PHASE

### 1. Webhook truth boundary
This phase may harden webhook/event handling only as needed so payment/refund/payout states remain coherent for Owned operation.
Do not redesign the entire webhook architecture.

### 2. Required event coherence
Ensure the bounded event-handling seams can support:
- payment success truth already established
- refund async status updates from Phase 4
- payout status updates / reconciliation in this phase
- event routing to correct store/order/payment/refund/payout context

### 3. Identifier mapping
Ensure event mapping remains explicit and supportable using stored identifiers such as:
- xendit_for_user_id
- xendit_session_id
- xendit_payment_request_id
- xendit_refund_id
- xendit_payout_id
- internal reference IDs / metadata

### 4. Truthfulness
Do not mark payouts complete before provider/runtime truth confirms them.
Do not let webhook finalization create duplicate wallet/payout effects on repeated delivery.

## REQUIRED SURFACES / READ MODELS TO CORRECT

### 1. Merchant wallet / finance
Update merchant wallet or equivalent finance surfaces so they truthfully show:
- available / entitled amount
- requested payout amount
- completed payout amount
- pending payout amount if surfaced
- no second fee deduction implication

### 2. Merchant order/finance context
Where payout-related summaries or finance summaries appear, ensure they remain aligned to merchant entitlement truth and refund reversals.

### 3. Platform store profile / platform finance context
Platform store profile or equivalent operator surfaces should be able to show:
- payout status/context
- payout identifier
- requested/completed payout amount
- enough detail for supportability
without drifting into a broad ops console redesign.

## IMPLEMENTATION REQUIREMENTS

### A. Payout execution seam
Implement/adapt a bounded service such as:
- `CreateOwnedPayoutService`
or equivalent
that:
- reads merchant entitlement / wallet truth
- uses the merchant sub-account context
- executes payout through the platform-controlled model
- persists payout identifiers and status safely

### B. Payout state synchronization seam
Implement/adapt the bounded seam needed so payout status can move through truthful states such as:
- pending
- succeeded
- failed
or the cleanest equivalent matching current provider/runtime truth

### C. No-second-fee-deduction enforcement
Review all payout amount calculations and wallet read models touched by this phase.
Ensure:
- Shopindy fee is not deducted again
- payout amount reflects already-established merchant entitlement truth

### D. Webhook hardening seam
Harden the minimal set of event-processing logic needed for payout/payment/refund coherence.
Do not overbuild beyond this bounded need.

## UX / COPY CONTRACT

### Merchant-facing wording
Use merchant-safe wording such as:
- Available to withdraw
- Payout requested
- Payout pending
- Paid out
- Payout failed

Avoid wording that implies:
- gross sales are all withdrawable
- Shopindy fee is charged again during payout
- payout is completed before provider/runtime truth confirms it

### Platform-facing wording
Can be more operational:
- payout id
- payout status
- failure detail
- payout amount
- merchant entitlement context
but must remain truthful and bounded.

## TESTING REQUIREMENTS
Add targeted tests for at least:

### Payout execution / persistence
1. payout execution uses merchant sub-account context
2. payout persists payout identifier and status
3. payout amount derives from merchant entitlement / wallet truth
4. no second platform-fee deduction occurs in payout calculation
5. payout starts in truthful pending/created state if provider/runtime is asynchronous

### Payout lifecycle
6. payout state can move from pending to succeeded
7. payout state can move from pending to failed
8. merchant-facing wallet/finance surfaces reflect pending vs succeeded vs failed truthfully

### Wallet / entitlement integrity
9. refunded merchant entitlement is not still available for payout
10. merchant withdrawable/read-model truth stays aligned to the 95% policy
11. payout execution does not corrupt existing wallet balances or transaction finance truth

### Webhook / event coherence
12. payout-related event mapping resolves to correct store/payout context
13. repeated event handling does not duplicate payout effects
14. payment + refund + payout event paths remain coherent together

### Regression
15. merchant returns/refunds UI remains coherent
16. merchant finance/order detail remains coherent
17. payment runtime from Phase 2 remains unaffected
18. platform store profile payout visibility remains coherent

Run at least:
- php artisan view:clear
- php artisan view:cache
- targeted payout/wallet/webhook tests
- directly affected merchant finance/wallet tests
- directly affected platform store profile tests
- directly affected payment/refund integration tests

## EXPECTED OUTPUT FORMAT
1. final review
5. tests run and results
6. TODOs
7. assumptions made

## IMPORTANT REMINDERS
- Be extremely specific and operational.
- Do not simplify or partially reinterpret the locked business rules.
- Payouts are platform-triggered only.
- No second platform-fee deduction.
- Merchant withdrawable truth must align with entitlement and refund reversal.
- Harden webhook/event truth only as much as needed for final Owned money-flow coherence.
