# Payment Gateway Blueprint v2

## Purpose
This document defines the payment architecture for the Shopindy multi-tenant commerce platform.

It is the source of truth for:
- provider-agnostic payment core design
- multi-tenant merchant payment handling
- payment retries and idempotent provider event processing
- refund and payout workflows
- merchant wallet snapshot and immutable wallet ledger
- customer-facing payment status mapping
- M6A / M6B / M6C implementation sequencing

This blueprint replaces earlier simpler “order directly to provider payment link” assumptions.

---

## MVP Cut (Explicit)

The MVP payment scope is explicitly:

- 1 provider only: Xendit
- 1 fee profile per store
- webhook inbox + idempotent processing
- internal wallet with pending / available / withdrawn as minimum visible operational buckets
- `on_hold` exists in schema and release state model for risk/manual-review handling
- payout requests with manual approval
- refunds with provider-confirmed finalization / webhook finalization

These points are part of the intended MVP architecture and should not be simplified away.

---

## Core Architecture Principle

The system must not directly couple checkout/order logic to one provider’s raw API shape.

The architecture must be layered like this:

1. Commerce domain
   - stores
   - customers
   - orders
   - order snapshots
   - storefront/account UX projections

2. Payment Core
   - payment provider accounts
   - fee engine / fee profiles
   - payment intents
   - payment attempts
   - transactions
   - refunds
   - merchant wallet snapshot
   - immutable wallet ledger
   - payout requests
   - webhook inbox
   - wallet policy / release rules

3. Provider Adapter
   - Xendit adapter
   - future provider adapters if ever needed

4. Background Jobs
   - process webhooks
   - release pending balance
   - reconcile pending payments
   - sync refund status
   - sync payout status

5. Operational / Admin Tools
   - reprocess webhook
   - manual adjustment
   - ledger inspection
   - payout recovery

The provider must plug into the payment core, not the other way around.

---

## Core Domain Objects

## payment_provider_accounts
Represents the provider-facing merchant/sub-account configuration per store.

Purpose:
- support provider “on behalf of” / sub-account flow
- separate store/provider identity from orders and attempts
- prepare for future multi-provider support

Important characteristics:
- belongs to store
- has many payment attempts
- stores provider-specific account identifiers and status

---

## store_payment_fee_profiles
Represents the active payment fee configuration per store.

Purpose:
- define how platform fee is computed
- support fee versioning/snapshots
- support historical correctness in transactions

Recommended fields:
- `id`
- `store_id`
- `provider_code`
- `platform_fee_mode`
- `percentage_fee_bps`
- `fixed_fee`
- `minimum_fee`
- `maximum_fee`
- `absorbs_provider_fee`
- `currency`
- `version`
- `effective_from`
- timestamps

Important rules:
- merchant sees only platform fee
- customer sees no fee breakdown
- old transactions must continue to display snapped fee values from their own transaction time

---

## payment_intents
Represents the business intent to collect money for one order.

Characteristics:
- belongs to store
- belongs to order
- may belong to customer
- has many payment attempts
- amount/currency captured here as intent-level business payable value

Recommended fields:
- `id`
- `store_id`
- `order_id`
- `customer_id` nullable
- `intent_number`
- `amount`
- `currency`
- `status`
- `expires_at`
- `paid_at`
- `canceled_at`
- `metadata_json`
- timestamps

Important rules:
- one order typically has one payment intent
- retry does not create a new order or a new intent
- retry creates a new payment attempt under the same intent

---

## payment_attempts
Represents one provider-facing payable attempt.

Characteristics:
- belongs to payment intent
- belongs to payment provider account
- one invoice / checkout URL / hosted payment request equivalent
- one expiry
- one lifecycle
- one customer-visible active attempt at a time per intent

Recommended fields:
- `id`
- `payment_intent_id`
- `payment_provider_account_id`
- `attempt_number`
- `provider_code`
- `payment_method_code`
- `provider_reference_id`
- `provider_payment_request_id`
- `provider_checkout_url`
- `status`
- `requested_amount`
- `currency`
- `expires_at`
- `paid_at`
- `expired_at`
- `failed_at`
- `request_payload_json`
- `raw_response_json`
- timestamps

Locked product rules:
- one `payment_intent` may have only one active payable attempt at a time
- generating a new payment link automatically supersedes the previous active payable attempt
- if a superseded old attempt later reports success, it must go to manual review / controlled ops handling
- storefront must show only the latest customer-visible active attempt
- expired attempts may appear as passive history/context
- superseded attempts must never be shown to customers as current instructions

Important edge-case note:
- an expired provider payment request should no longer accept a new payment in normal conditions
- however, race conditions and delayed callbacks can still happen, so stale success handling is still required

---

## transactions
Represents finalized payment accounting events for reporting and wallet posting.

Characteristics:
- finalized accounting/event object
- not a generic raw provider-event log
- source for fee display, payment amount truth, release snapshots, and merchant finance reporting

Recommended fields:
- `id`
- `store_id`
- `order_id`
- `payment_intent_id`
- `payment_attempt_id`
- `transaction_number`
- `provider_code`
- `provider_reference_id`
- `provider_payment_request_id`
- `payment_method_code`
- `gross_amount`
- `provider_fee_amount`
- `platform_fee_amount`
- `net_amount`
- `currency`
- `fee_rule_version`
- `status`
- `release_mode_snapshot`
- `release_delay_days_snapshot`
- `requires_manual_review_snapshot`
- `release_status`
- `expected_release_at`
- `released_to_available_at`
- `paid_at`
- `settled_at`
- `metadata_json`
- timestamps

Locked rules:
- successful payment is first posted to `pending_balance`, never directly to `available_balance`
- `paid_at` is operational money-confirmation timing
- `settled_at` is metadata/reconciliation timing only
- release to `available_balance` follows policy rule, not settlement-only trigger
- snapshot fields preserve historical release behavior even if policy changes later

---

## store_wallet_policies
Represents the effective wallet and release policy configuration per store.

Purpose:
- centralize release and payout rules per store
- avoid hidden conditionals scattered in code
- support platform override for risky/trusted stores
- support queryable/auditable policy state

Recommended fields:
- `id`
- `store_id`
- `release_mode` (`delay_days`, `manual_review`)
- `release_delay_days` nullable integer
- `payout_mode` (`manual` for MVP, later auto)
- `risk_level` (`low`, `medium`, `high`)
- `requires_manual_review_on_stale_paid_attempt` boolean
- `is_active` boolean
- `notes` nullable text
- timestamps

Important rules:
- this table defines current active policy only
- it must not be the sole source for historical release behavior
- policy values must be snapshotted into transactions when payment is posted
- policy changes must be audit logged
- manual hold/release actions must be audit logged

---

## refunds
Represents refund requests and final refund outcomes.

Recommended fields:
- `id`
- `store_id`
- `transaction_id`
- `payment_attempt_id`
- `refund_number`
- `provider_code`
- `provider_refund_id`
- `requested_amount`
- `approved_amount`
- `succeeded_amount`
- `currency`
- `status`
- `reason`
- `notes`
- `requested_at`
- `processed_at`
- `failed_at`
- `request_payload_json`
- `raw_response_json`
- timestamps

Locked rules:
- merchant/store admin can request refund
- platform admin is final approver and executor in MVP
- refund finalization should follow provider final confirmation/webhook, not optimistic immediate completion

Important edge-case note:
- provider-confirmed refund success does not always mean the customer’s bank/account statement has already updated at that exact moment
- internal state should reflect provider-confirmed success, while customer-facing messaging should remain clear and calm

---

## merchant_wallets
Represents current wallet balances as a snapshot/cache.

Recommended fields:
- `id`
- `store_id`
- `pending_balance`
- `available_balance`
- `on_hold_balance`
- `withdrawn_balance`
- `net_balance`
- timestamps

Important rule:
- `merchant_wallets` is snapshot/cache only
- `wallet_ledger_entries` is the immutable source of truth

Clarification:
- MVP-visible operational buckets may focus on pending / available / withdrawn
- `on_hold_balance` still exists in schema for risk/manual-review handling and should not be removed from the model

---

## wallet_ledger_entries
Represents immutable wallet/accounting movements.

Recommended fields:
- `id`
- `store_id`
- `merchant_wallet_id`
- `entry_number`
- `type`
- `direction`
- `from_bucket`
- `to_bucket`
- `amount`
- polymorphic `reference`
- `provider_reference_id`
- `notes`
- `metadata_json`
- timestamps

Examples:
- payment received
- release pending → available
- move to hold
- hold release
- refund deduction
- payout deduction
- admin adjustment

Important rule:
- immutable source of truth
- snapshot table must be rebuildable from ledger if needed

---

## payout_requests
Represents merchant payout workflow.

Recommended fields:
- `id`
- `store_id`
- `merchant_wallet_id`
- `payout_number`
- `provider_code`
- `provider_payout_id`
- `amount`
- `currency`
- `reserved_amount`
- `status`
- `bank_code`
- `bank_account_name`
- `bank_account_number`
- `requested_at`
- `approved_at`
- `processing_at`
- `completed_at`
- `failed_at`
- `failure_reason`
- `request_payload_json`
- `raw_response_json`
- timestamps

Locked rules:
- merchant/store admin can request payout
- platform admin is final approver and executor in MVP
- MVP payouts are manual approval only for all merchants

---

## webhook_events
Represents the provider webhook inbox table.

Recommended fields:
- `id`
- `provider_code`
- `event_type`
- `event_key`
- `status` (`received`, `processing`, `processed`, `failed`, `ignored`)
- `headers_json`
- `payload_json`
- `failure_reason`
- `received_at`
- `processed_at`
- timestamps

Important rules:
- webhook events are inboxed first
- processing must be idempotent
- duplicate provider events must not double-post business state or ledger effects
- webhooks should be processed in jobs/queues, not only inline

---

## Locked Product Rules

1. `orders.payment_status` is projection only; payment source of truth lives in payment tables.
2. One `payment_intent` may have only one active payable attempt at a time.
3. Generating a new payment link automatically supersedes the previous active payable attempt.
4. If a superseded old attempt later reports a successful payment, it goes to `MANUAL_REVIEW` for ops handling.
5. Successful payment is first posted to `pending_balance`, never directly to `available_balance`.
6. Default release rule is configurable from platform admin, but every store must resolve to one effective release policy at transaction-posting time.
7. MVP payouts are manual approval only for all merchants.
8. Storefront/customer-facing order status pages read internal projected statuses only, never raw provider statuses.

---

## Customer-Facing Payment Status Mapping

Internal → storefront labels:
- `UNPAID` → `Unpaid`
- `PAYMENT_PENDING` → `Awaiting Payment`
- `UNPAID_EXPIRED` → `Payment Expired`
- `PAID` → `Paid`
- `PARTIALLY_REFUNDED` → `Partially Refunded`
- `REFUNDED` → `Refunded`

Storefront source rules:
- primary label comes from `orders.payment_status`
- if still unpaid, latest visible attempt can provide payment instructions / countdown / new-link CTA
- paid and refund messaging comes from internal transactions and refunds
- never expose raw provider states directly to customers

---

## Paid vs Settled Rule

This is locked:

- paid confirmation → post to `pending_balance`
- settlement is separate metadata/reconciliation state
- release to `available_balance` uses wallet policy rule
- settlement is not the only release trigger

This must be reflected in:
- transaction fields
- ledger posting
- wallet release jobs
- merchant finance messaging

---

## Implementation Order

Recommended first implementation order:
1. create DB schema
2. build state enums/constants
3. build fee calculation service
4. build webhook inbox + queue processor
5. build payment intent + attempt creation
6. build Xendit adapter create payment
7. build payment success finalization + wallet posting
8. build expiry handler + retry flow
9. build refund flow
10. build payout flow
11. add reconciliation jobs
12. add admin recovery tools

For Shopindy milestone sequencing:
- M6A = payment core domain and non-live provider scaffolding
- M6B = Xendit adapter integration
- M6C = wallet / payout / finance UI and operations

---

## Recommended Service Classes

- `CreateSubAccountService`
- `CreatePaymentIntentService`
- `CreatePaymentAttemptService`
- `XenditCreatePaymentService`
- `XenditCreateTransferService`
- `XenditGetPaymentStatusService`
- `XenditCreateRefundService`
- `XenditCreatePayoutService`
- `XenditWebhookVerifier`
- `XenditWebhookTranslator`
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

---

## Production-Ready Engineering Checklist

### A. Data & domain design
- separate `payment_intents` from `payment_attempts`
- use immutable `wallet_ledger_entries`
- keep `merchant_wallets` as snapshot/cache only
- store provider references on every provider-facing row
- version fee rules or persist fee amounts at transaction time
- support multiple attempts per intent
- support partial refunds
- support negative wallet adjustments after payout

### B. Concurrency / correctness
- use DB transactions for payment success posting
- row-lock critical records during finalization if needed
- duplicate webhooks must not double-post ledger entries
- stale callbacks must not become current customer-visible instructions

### C. Webhooks / recovery
- verify webhook authenticity/signature when live provider integration is added
- inbox first, process later
- support replay/reprocessing
- handle out-of-order events safely
- use provider sync jobs in addition to webhooks for recovery

### D. Expiry / retry
- mark only attempt as expired where appropriate
- keep intent payable unless order/business rules require terminal failure
- retry creates new attempt, not new order/intent

### E. Wallet discipline
- payment posting goes to pending first
- release reads snapshot fields, not mutable current live policy
- wallet snapshot must be rebuildable from ledger

### F. Operational edge cases
- late success on superseded/expired attempts needs explicit business rule and manual-review path
- refund webhook success may mean provider processing succeeded even if customer’s bank/account view lags
- reconciliation tooling is needed later

---

## Final Rule
Do not implement payments as a thin direct order-to-provider shortcut.

Implement:
- payment core first
- provider adapter second
- wallet / payout / finance layer on top
