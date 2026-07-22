# Owned_SubAccount_Phase3_Ledger_and_Merchant_Entitlement.md

Implement Owned Sub-Account migration Phase 3 only.

This is a focused ledger / finance truth migration phase.
Do not rename it.
Do not drift into refund execution, payout execution, broader webhook hardening, or unrelated finance redesign outside the locked merchant-entitlement / platform-fee model.
Do not partially implement finance math in one surface while leaving other merchant/platform payment views misleading.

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
   - current payment, finance, order detail, ledger, billing, platform store profile, and Xendit runtime files
   - current payment finalization / webhook reconciliation files
   - any current wallet / payout-preparation / finance summary code that already derives merchant net values


## Task
Implement **Phase 3 — ledger and merchant entitlement** only.

This phase establishes the correct commercial and reporting truth for Shopindy’s Owned model:
- merchant commercial entitlement is full 95% of gross paid amount
- processor fees are platform cost
- platform gross fee, processor fee, and platform net revenue are persisted / derived truthfully
- merchant/platform finance views stop implying the wrong economic outcome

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
15. Currency policy: IDR only for phase 1/2/3
16. Ledger policy: Shopindy must persist and be able to report per transaction:
    - gross_paid_amount
    - merchant_entitlement_amount
    - platform_gross_fee_amount
    - processor_fee_amount
    - platform_net_revenue_amount
17. Wallet policy: merchant payout UI / finance truth must show merchant withdrawable / entitled amount truthfully, not simply gross paid sales
18. Verification expansion: later phase unless required immediately

## PRIMARY GOAL
- Make Shopindy’s finance truth match the locked business model.
- Ensure merchant-facing and platform-facing financial surfaces stop implying that processor fees reduce merchant below the promised 95%.
- Persist or derive a bounded set of ledger fields that later payout and refund phases can rely on.
- Keep this phase focused on commercial entitlement and finance truth, not payout execution or refund execution.

## CRITICAL RULES
- Stay inside Phase 3 only.
- Do not execute refunds in this phase.
- Do not execute payouts in this phase.
- Do not redesign the entire finance module or invent a full accounting system.
- Do not leave merchant finance/order pages showing “net” in a way that violates the 95% commercial entitlement policy.
- Do not assume processor fee is merchant cost.
- Do not deduct the platform fee again in any merchant-withdrawable derivation.
- Keep the implementation bounded and practical.
- If a detail is unclear, implement the safest minimal behavior and add a TODO instead of guessing.

## IN SCOPE
1. merchant commercial entitlement calculation/persistence
2. processor fee as platform cost calculation/persistence
3. platform gross fee / platform net revenue truth
4. finance/order detail/payment ledger read-model updates
5. platform store profile/payment-finance truth updates where relevant
6. payment finalization persistence needed to support the above
7. tests proving the 95% merchant entitlement model

## OUT OF SCOPE
- refund execution / refund reversal logic
- payout execution / payout request completion
- broader accounting engine
- tax engine
- complete revenue recognition framework
- full balance reconciliation with every external statement
- broad analytics redesign
- unsupported channel expansion
- deeper verification/capability flows

## REQUIRED COMMERCIAL / LEDGER MODEL

For each successful payment in this phase, Shopindy must be able to persist or truthfully derive:

- `gross_paid_amount`
- `merchant_entitlement_amount`
- `platform_gross_fee_amount`
- `processor_fee_amount`
- `platform_net_revenue_amount`

### Definitions
- `gross_paid_amount`
  - amount paid by customer for the order payment event
- `merchant_entitlement_amount`
  - full 95% of gross paid amount
- `platform_gross_fee_amount`
  - 5% of gross paid amount
- `processor_fee_amount`
  - Xendit processing fee / provider fee amount treated as platform cost
- `platform_net_revenue_amount`
  - platform gross fee minus processor fee and any other bounded phase-3 platform-side cost explicitly modeled

Do not collapse these into one ambiguous “net” field without preserving the separate meanings.

## REQUIRED PERSISTENCE / DATA RULES
Use the least disruptive path, but ensure the app can persist and/or read these truths reliably.
If current schema lacks fields, add bounded additive migration(s).

At minimum, the relevant payment/order/ledger model must support:
- gross paid amount
- merchant entitlement amount
- platform gross fee amount
- processor fee amount
- platform net revenue amount

If you choose to persist them directly on payment attempts, payment ledger entries, order payment records, or a bounded dedicated ledger table, keep it consistent and reviewable.
Prefer the least disruptive structure that still keeps truth explicit.

## REQUIRED FORMULAS / ECONOMIC BEHAVIOR

### Merchant entitlement
For every successful payment:
- `merchant_entitlement_amount = gross_paid_amount * 95%`

### Platform gross fee
For every successful payment:
- `platform_gross_fee_amount = gross_paid_amount * 5%`

### Processor fee
- derive from actual provider payment data if available
- if exact provider fee amount is not yet surfaced everywhere, use the safest bounded persistence/read seam already available from current Xendit runtime and note any TODO clearly
- do not guess a fake fee if actual provider fee data is unavailable in the path being finalized

### Platform net revenue
- `platform_net_revenue_amount = platform_gross_fee_amount - processor_fee_amount`
- if additional explicitly-modeled platform-side payment costs exist in current code, include them only if they are real and bounded
- do not overbuild speculative cost models

## REQUIRED SURFACES / READ MODELS TO CORRECT

### 1. Merchant order detail
Update order detail / payment summary so merchant-facing finance truth reflects:
- gross paid amount
- Shopindy fee (5%)
- merchant entitlement amount
Do not present processor fee as reducing merchant below the promised 95% in merchant-facing commercial summaries.

### 2. Merchant finance / payment ledger
Update merchant finance/payment ledger summaries and detail views so:
- merchant commercial entitlement is clear
- ambiguous “net” language is corrected if it conflicts with the locked policy
- the ledger reflects merchant-relevant finance truth without leaking raw platform-internal jargon unnecessarily

### 3. Platform store profile / platform finance context
Where platform store profile or platform diagnostics show payment finance context, ensure platform-facing truth can distinguish:
- gross payment
- merchant entitlement
- platform fee
- processor fee
- platform net revenue
This can be more technical than merchant-facing UI, but must stay truthful and bounded.

### 4. Payment finalization path
Review the successful payment finalization path so the required amounts are persisted when payment becomes successfully paid.
Do not wait for later payout/refund phases to record the core commercial truth for a completed payment.

## UX / COPY CONTRACT

### Merchant-facing wording
Use merchant-safe wording such as:
- Amount paid
- Shopindy fee
- Your amount
- Withdrawable amount / entitled amount (only if truthful in current surface)

Avoid wording that implies:
- merchant bears processor fee
- merchant receives less than 95% because of Xendit fee
- platform fee will be charged again during payout

### Platform/operator wording
Platform-facing surfaces may show:
- gross payment
- merchant entitlement
- platform fee
- processor fee
- platform net revenue
This is allowed because platform ops is more technical.

## IMPLEMENTATION REQUIREMENTS

### A. Payment finalization seam
Review and correct the bounded finalization seam so that on successful payment:
- required commercial amounts are computed and persisted
- read models have a stable source of truth

### B. Finance read-model seam
Review and correct the bounded finance read-model seam so merchant and platform pages are aligned to the locked commercial model.
Do not recompute contradictory numbers independently in each page/view if a shared service can be introduced cleanly.

### C. Merchant withdrawable truth
Without implementing payout execution yet, Phase 3 must at least make merchant-withdrawable / entitled figures coherent with the 95% policy.
Do not implement payout processing, but do ensure that any merchant-facing “available / net / withdrawable” labels used now do not contradict the entitlement model.

### D. Processor fee derivation
Use the safest actual fee seam available from current Xendit runtime data.
If exact fee fields are not yet consistently available in all cases, implement the bounded best-available source and document remaining TODOs explicitly rather than faking precision.

## TESTING REQUIREMENTS
Add targeted tests for at least:

### Commercial math
1. successful payment persists gross paid amount
2. successful payment persists merchant entitlement = 95% of gross
3. successful payment persists platform gross fee = 5% of gross
4. successful payment persists processor fee amount from the runtime/provider seam
5. successful payment persists platform net revenue = platform fee - processor fee

### Merchant finance truth
6. merchant order detail reflects the 95% entitlement model truthfully
7. merchant finance/payment ledger reflects the entitlement model truthfully
8. merchant-facing views do not reduce merchant below 95% due to processor fee display

### Platform finance truth
9. platform store profile or equivalent platform finance context can distinguish gross / entitlement / fee / processor fee / platform net
10. platform-facing payment finance summary remains truthful after the new persistence/read-model changes

### Regression
11. checkout/payment success flow still finalizes correctly
12. payment status pages still behave correctly
13. store publish/storefront behavior remains unaffected
14. merchant/platform auth remains unaffected
15. no second platform-fee deduction appears in read models touched by this phase

Run at least:
- php artisan view:clear
- php artisan view:cache
- targeted finance/ledger/payment-finalization tests
- directly affected merchant finance/order tests
- directly affected platform finance/store profile tests
- directly affected Xendit runtime/payment tests

## EXPECTED OUTPUT FORMAT

4. final review 
5. tests run and results
6. TODOs
7. assumptions made

## IMPORTANT REMINDERS
- Be extremely specific and operational.
- Do not simplify or partially reinterpret the locked business rules.
- Merchant must still get full 95% commercial entitlement.
- Processor fees are platform cost.
- This phase establishes finance truth and persistence, not refund/payout execution.
- Do not miss merchant/platform read-model alignment.
