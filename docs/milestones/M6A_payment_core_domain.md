# M6A Payment Core Domain

## Goal
Implement the payment core domain and order-payment lifecycle for the platform.

This milestone does not require live Xendit integration yet.
It prepares the core domain model, state model, order/payment flow, wallet posting foundations, refund/payout workflow foundations, and webhook inbox so provider integration can plug in later.

This is not a UI-first milestone.
It is a backend/domain milestone with the minimum projection support needed to keep existing storefront, customer account, guest tracking, and merchant flows working.

---

## In Scope

### Checkout payment lifecycle
- checkout submit creates order
- stock is reserved immediately
- payment intent is created immediately
- payment attempt is created immediately

### Retry lifecycle
- same order
- same payment intent
- new payment attempt
- previous active visible attempt is superseded

### Payment core domain entities
- `payment_provider_accounts`
- `store_payment_fee_profiles`
- `store_wallet_policies`
- `payment_intents`
- `payment_attempts`
- `transactions`
- `refunds`
- `merchant_wallets`
- `wallet_ledger_entries`
- `payout_requests`
- `webhook_events`

### Projection / continuity
- `orders.payment_status` remains projection only
- storefront/customer order status pages can read projected statuses correctly
- storefront shows latest active visible payment attempt only
- guest tracking and customer account order views continue to work

### Reliability foundations
- webhook inbox first
- idempotent processing
- transaction / ledger immutability discipline
- stale callback / manual review readiness

---

## Out of Scope

Do not implement:
- live Xendit API integration
- provider onboarding UI
- final payout execution integration
- full merchant wallet/finance UI
- unrelated storefront redesign
- unrelated customer account redesign
- M6B provider adapter scope
- M6C wallet/payout/finance UI scope
- theme work

---

## Locked Rules

## MVP Cut Clarification

The current payment MVP architecture explicitly assumes:

- 1 provider only: Xendit
- 1 fee profile per store
- webhook inbox + idempotent processing
- internal wallet with pending / available / withdrawn as minimum visible operational buckets
- `on_hold` exists in schema for risk/manual-review handling even if not yet fully surfaced in merchant UI
- payout requests with manual approval
- refunds with provider-confirmed finalization / webhook finalization

### Fee visibility
- merchant sees platform fee only
- customer sees no fee breakdown
- old transactions continue to display their snapped fee values

### Checkout / payment timing
On checkout submit:
1. create order
2. reserve stock immediately
3. create payment intent immediately
4. create payment attempt immediately

### Retry
- same order
- same payment intent
- new payment attempt

### Customer-visible payment instruction rule
- storefront shows only latest customer-visible active attempt
- expired attempts may appear as passive history/context
- superseded attempts are never shown to customers

### Approval actors
- merchant/store admin can request payout
- merchant/store admin can request refund
- platform admin is final approver and executor in MVP

### Paid vs settled
- paid confirmation posts to pending balance
- settlement is separate metadata/reconciliation state
- release to available balance uses wallet policy rule, not settlement-only trigger

### Projection rule
- `orders.payment_status` is projection only
- payment source of truth lives in payment core tables

### Ledger rule
- `wallet_ledger_entries` is immutable source of truth
- `merchant_wallets` is snapshot/cache only

---

## Required Domain Entities

## payment_provider_accounts
Implement per-store provider account records.

Required role:
- prepare for provider adapter/sub-account integration later
- separate provider account identity from order/payment domain

Minimum fields to support:
- store relation
- provider code
- provider account id/reference
- status
- metadata
- timestamps

---

## store_payment_fee_profiles
Implement store-level fee profile configuration.

Required role:
- support fee calculation
- support snapped fee values on transactions
- support one active fee profile per store in MVP

Minimum fields to support:
- provider code
- fee configuration values
- minimum / maximum / absorb-provider-fee options where applicable
- version
- effective_from
- timestamps

---

## store_wallet_policies
Implement store-level wallet policy table.

Required exact MVP policy shape:
- `release_mode` (`delay_days`, `manual_review`)
- `release_delay_days` nullable integer
- `payout_mode` (`manual` in MVP, later auto)
- `risk_level` (`low`, `medium`, `high`)
- `requires_manual_review_on_stale_paid_attempt` boolean
- `is_active` boolean
- `notes` nullable
- timestamps

Required role:
- current effective wallet/release behavior
- current payout policy behavior
- current risk/manual review policy behavior

Important rule:
- historical release behavior must still come from transaction snapshot fields, not only from current live policy

---

## payment_intents
Implement payment intent domain object.

Required fields:
- store relation
- order relation
- optional customer relation
- intent number
- amount
- currency
- status
- expires_at
- paid_at
- canceled_at
- metadata_json
- timestamps

Required role:
- one primary business intent to collect payment for one order
- parent object for attempts
- stable anchor across retries

---

## payment_attempts
Implement payment attempt domain object.

Required fields:
- payment_intent relation
- payment_provider_account relation
- attempt number
- provider code
- payment_method_code
- provider_reference_id
- provider_payment_request_id
- provider_checkout_url
- status
- requested_amount
- currency
- expires_at
- paid_at
- expired_at
- failed_at
- request_payload_json
- raw_response_json
- timestamps

Required role:
- one provider-facing payable attempt
- supports expiry and retry
- supports customer-visible latest active attempt rule

Locked behavior:
- one active payable attempt per intent at a time
- new retry/new-link attempt supersedes prior active attempt
- stale success on superseded attempt must not silently become the active customer path

---

## transactions
Implement transaction records as finalized accounting objects.

Required fields:
- store relation
- order relation
- payment_intent relation
- payment_attempt relation
- transaction number
- provider code
- provider_reference_id
- provider_payment_request_id
- payment_method_code
- gross_amount
- provider_fee_amount
- platform_fee_amount
- net_amount
- currency
- fee_rule_version
- status
- release_mode_snapshot
- release_delay_days_snapshot
- requires_manual_review_snapshot
- release_status (`pending_release`, `available`, `on_hold`, `manual_review`)
- expected_release_at
- released_to_available_at
- paid_at
- settled_at
- metadata_json
- timestamps

Required role:
- finalized accounting/reporting record
- source for fee snapshots
- source for release snapshot values
- source for wallet posting

Locked behavior:
- payment success posts merchant net amount to pending balance
- settlement remains reconciliation metadata only
- release later uses the snapshotted fields

---

## refunds
Implement refund request/finalization foundation.

Required fields:
- store relation
- transaction relation
- payment_attempt relation
- refund number
- provider code
- provider_refund_id
- requested_amount
- approved_amount
- succeeded_amount
- currency
- status
- reason
- notes
- requested_at
- processed_at
- failed_at
- request_payload_json
- raw_response_json
- timestamps

Required role:
- merchant/store admin can request
- platform admin final approver/executor in MVP
- provider final confirmation/webhook will complete the accounting later

---

## merchant_wallets
Implement wallet snapshot/cache.

Required fields:
- store relation
- pending_balance
- available_balance
- on_hold_balance
- withdrawn_balance
- net_balance
- timestamps

Required role:
- current fast-read wallet state for merchant finance flows later

Important rule:
- snapshot/cache only
- not source of truth over ledger

---

## wallet_ledger_entries
Implement immutable wallet ledger.

Required fields:
- store relation
- merchant_wallet relation
- entry_number
- type
- direction
- from_bucket
- to_bucket
- amount
- polymorphic reference
- provider_reference_id
- notes
- metadata_json
- timestamps

Required role:
- authoritative history of wallet/accounting movements
- rebuild source for merchant_wallets if needed

Examples:
- payment received to pending
- pending released to available
- move to hold
- hold release
- refund deduction
- payout deduction
- adjustment

---

## payout_requests
Implement payout request workflow foundation.

Required fields:
- store relation
- merchant_wallet relation
- payout number
- provider code
- provider_payout_id
- amount
- currency
- reserved_amount
- status
- bank_code
- bank_account_name
- bank_account_number
- requested_at
- approved_at
- processing_at
- completed_at
- failed_at
- failure_reason
- request_payload_json
- raw_response_json
- timestamps

Required role:
- merchant/store admin can request payout
- platform admin final approver/executor in MVP
- wallet/ledger integration path exists for later completion

---

## webhook_events
Implement provider webhook inbox.

Required fields:
- provider_code
- event_type
- event_key
- status (`received`, `processing`, `processed`, `failed`, `ignored`)
- headers_json
- payload_json
- failure_reason
- received_at
- processed_at
- timestamps

Required role:
- inbox first
- idempotent processing
- replay/debug/audit
- async queue processing foundation

---

## State / Projection Rules

## orders.payment_status
Must remain projection only.

Projected customer-facing mapping:
- `UNPAID` → `Unpaid`
- `PAYMENT_PENDING` → `Awaiting Payment`
- `UNPAID_EXPIRED` → `Payment Expired`
- `PAID` → `Paid`
- `PARTIALLY_REFUNDED` → `Partially Refunded`
- `REFUNDED` → `Refunded`

Storefront source rules:
- primary label comes from `orders.payment_status`
- if still unpaid, latest visible attempt provides payment instructions/countdown/new-link CTA
- paid and refund messaging comes from transactions/refunds
- never expose raw provider states directly to customers

---

## Checkout / Retry Flow Rules

### Checkout submit flow
Must perform:
1. validate checkout
2. create order
3. reserve stock immediately
4. create payment intent
5. create payment attempt
6. update projection status appropriately
7. return/redirect using latest active visible attempt as customer payment source

### Retry flow
Must perform:
1. load existing order
2. load same payment intent
3. create new payment attempt
4. supersede previous active attempt
5. keep storefront/customer status pages pointed to latest active visible attempt only

---

## Wallet Posting Rules

### On successful payment confirmation
- finalize/create transaction
- snapshot release policy values onto transaction
- post merchant net amount to `pending_balance`
- create immutable wallet ledger entry / entries
- update wallet snapshot/cache

### Settlement
- store as `settled_at` metadata/reconciliation timing
- do not use as the sole release trigger

### Release
- later release job/process moves pending → available
- must read transaction snapshot fields, not mutable current store policy
- supports `pending_release`, `available`, `on_hold`, `manual_review`

---

## Required Service Structure

Recommended services to create or prepare for:
- `CreateSubAccountService`
- `CreatePaymentIntentService`
- `CreatePaymentAttemptService`
- `ProcessWebhookEventService`
- `FinalizeSuccessfulPaymentService`
- `ExpirePaymentAttemptService`
- `FeeCalculationService`
- `WalletPostingService`
- `ReleasePendingBalanceService`
- `CreateRefundService`
- `FinalizeRefundService`
- `CreatePayoutRequestService`
- `ProcessPayoutService`
- `ReconcileProviderStateService`

For M6A, not all must be fully completed, but the service structure should be compatible with this direction.

---

## Reliability / Engineering Guardrails

### Webhooks
- inbox before mutation
- idempotent dedupe by event key
- queue/job processing preferred
- support replay/reprocessing later
- support out-of-order event handling safely

### Concurrency
- critical payment success posting should use DB transactions
- lock rows appropriately in high-risk transition paths if needed
- duplicate callbacks must not double-post ledger entries

### Expiry / stale events
- mark attempt expired without automatically destroying broader payment intent unless business rules require it
- stale success on superseded attempt must route to controlled handling / manual review path if needed

### Wallet discipline
- `wallet_ledger_entries` is authoritative
- `merchant_wallets` must remain rebuildable from ledger
- support partial refunds
- support negative wallet adjustments after refund-after-payout scenarios

---

## UI / UX Continuity Rule

This milestone is primarily backend/domain.
Do not redesign storefront/customer pages unnecessarily.

The following must continue to work:
- storefront checkout
- customer account order history
- order detail
- guest track order
- order status page

Only minimal projection/data-source changes needed for payment core support should be introduced.

---

## Required Tests

1. checkout submission creates:
   - order
   - payment intent
   - payment attempt

2. retry flow:
   - same order reused
   - same payment intent reused
   - new payment attempt created
   - old active attempt no longer current visible attempt

3. order payment projection:
   - `orders.payment_status` updates correctly from payment core state/events

4. transactions:
   - successful payment path creates finalized transaction with snapped fee values
   - release snapshot fields are populated

5. wallet posting:
   - successful payment confirmation posts to pending balance
   - wallet snapshot updates correctly
   - wallet ledger records authoritative movement

6. refund request foundation:
   - merchant/store admin can request refund
   - refund enters correct workflow state

7. payout request foundation:
   - merchant/store admin can request payout
   - payout enters correct workflow state

8. webhook inbox:
   - webhook event is stored
   - duplicate event processing is idempotent-safe

9. tenant safety:
   - foreign-store payment/order/wallet access is blocked

10. regression:
   - storefront/customer account/order status flows still work

---

## Definition of Done

M6A is complete when:

1. checkout creates order + payment intent + payment attempt
2. retry uses same order + same intent + new attempt
3. payment core entities exist and are wired correctly
4. `orders.payment_status` is projection only
5. transactions snapshot fees and release policy correctly
6. paid confirmation posts to pending balance
7. webhook inbox exists and is used
8. refund/payout request workflow foundations exist
9. storefront/account UX still works
10. no live provider dependency is required yet
11. tests pass
12. no M6B/M6C scope creep is introduced

---
## Production-Ready Guardrails

The following guardrails are required even in M6A foundations:

### A. Data / domain design
- separate `payment_intents` from `payment_attempts`
- keep `transactions` as finalized accounting objects
- keep `wallet_ledger_entries` immutable
- keep `merchant_wallets` as snapshot/cache only
- persist provider references on every provider-facing row
- support multiple attempts per intent
- support partial refunds later without redesign

### B. Concurrency / correctness
- use DB transactions for payment success posting
- duplicate webhook processing must not double-post ledger entries
- stale callbacks must not become the current customer-visible payment source

### C. Webhook / recovery foundation
- webhook inbox first
- processing must be idempotent-safe
- replay/reprocessing path must remain possible later
- provider sync/reconciliation path must remain possible later

### D. Expiry / retry foundation
- mark attempt expired appropriately
- keep retry semantics on same order + same intent + new attempt
- preserve latest-visible-attempt rule for storefront

### E. Wallet discipline
- payment posts to pending first
- release later must read transaction snapshot fields, not mutable current live policy
- wallet snapshot must remain rebuildable from ledger

### F. Operational edge cases
- stale success on superseded/expired attempt must route to controlled handling/manual review if automatic handling is unsafe
- refund provider success may precede customer-visible bank/account updates


## Notes
- This is the payment core milestone, not the live provider milestone.
- It intentionally replaces the earlier thin payment-link shortcut idea.
- Doing this properly now reduces rework later.

---

## Deferred / Later

### M6B
- live Xendit adapter
- provider account onboarding
- provider webhook signature verification against live provider
- live provider payment creation
- live provider refund integration

### M6C
- merchant wallet UI
- merchant finance ledger UI
- payout execution UI/tools
- admin reconciliation/recovery tooling
- release jobs UX/ops visibility
