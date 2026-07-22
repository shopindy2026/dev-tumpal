# M6B Xendit Adapter Integration

## Goal
Connect the Shopindy payment core to real Xendit capabilities through a provider adapter.

This milestone must use the M6A payment core as the source of truth and integrate Xendit beneath it.

This is not a storefront redesign milestone and not the final wallet/finance UI milestone.

---

## Problem Statement
M6A introduced the internal payment core:
- payment intents
- payment attempts
- transactions
- refunds
- webhook inbox
- wallet snapshot
- wallet ledger
- payout request foundation

But M6A still uses a placeholder/local provider shape.

M6B replaces that placeholder with a real Xendit adapter so the platform can:
- create real provider-side payment attempts
- receive real provider webhooks
- reconcile real provider statuses
- prepare real refunds/payouts

without redesigning the payment core.

---

## In Scope

### Provider account / sub-account integration
- use Xendit xenPlatform sub-account model for stores
- persist provider account identifiers in `payment_provider_accounts`
- support acting on behalf of sub-accounts using Xendit’s `for-user-id` pattern

### Payment creation
- create real Xendit payment requests/hosted payment links for payment attempts
- persist provider references and checkout URLs
- replace `manual_local` as the actual provider path

### Payment webhook integration
- receive Xendit payment webhooks
- verify webhook authenticity using `x-callback-token`
- inbox events first
- process events idempotently
- update payment attempt / intent / transaction state safely

### Expiry integration
- handle provider-expired payment requests
- map expiry into internal payment attempt state correctly
- preserve latest active visible attempt rule for storefront

### Refund integration
- create refund requests via Xendit
- persist refund provider identifiers
- update refund workflow state from provider responses/webhooks

### Reconciliation foundations
- support provider status sync/recovery service
- avoid relying only on webhook delivery

---

## Out of Scope

Do not implement:
- full merchant wallet UI
- full merchant finance ledger UI
- pending -> available release automation completion
- full payout UI workflow
- advanced reconciliation dashboard
- unrelated storefront redesign
- unrelated account page redesign
- multi-provider adapter support in practice beyond keeping the adapter boundary clean

---

## Locked Rules

### Payment core remains source of truth
- payment core tables remain authoritative
- Xendit adapter must map into the payment core, not replace it

### Storefront rule
- storefront order status/payment instructions still use internal projected state and latest active visible attempt only
- never expose raw provider statuses directly to customers

### Webhook rule
- verify `x-callback-token`
- inbox first
- quick 2xx acknowledgement
- process asynchronously / idempotently
- safe duplicate handling

### Status rule
- payment success may still have settlement pending
- settlement remains metadata/reconciliation only
- paid confirmation still posts to pending balance, not directly to available balance

### Retry rule
- same order
- same payment intent
- new payment attempt
- prior active attempt superseded

---

## Definition of Done

M6B is complete when:

1. real Xendit-backed payment attempts can be created
2. payment_provider_accounts store real Xendit account/sub-account identifiers as needed
3. Xendit webhooks are received, verified, stored, and translated safely
4. successful Xendit payment updates internal payment core correctly
5. expired Xendit payment attempts map correctly to internal state
6. refund requests can be created through Xendit adapter foundation
7. provider reconciliation/sync path exists
8. storefront/customer order status still works correctly
9. no M6C wallet/finance UI scope creep occurs
10. tests pass

---

## Official Xendit Integration Assumptions

### xenPlatform
Shopindy uses Xendit xenPlatform-style integration where the platform acts as Master account and performs actions on behalf of merchant sub-accounts.

### Acting on behalf of sub-accounts
Xendit supports creating payments and payouts on behalf of sub-accounts using the `for-user-id` header.

### Sub-account type assumption
For Shopindy’s third-party merchant model, assume Managed sub-accounts unless your activated Xendit configuration explicitly says otherwise.

### Webhooks
- payment webhooks include `x-callback-token`
- webhook authenticity must be verified
- webhooks should be handled server-side
- retries can happen if 2xx is not returned
- quick acknowledgement is required

### Settlement
A payment can be successful while settlement is still pending.
This supports the existing Shopindy rule:
- paid → pending balance
- settlement = metadata/reconciliation

---

## Required Adapter Components

### XenditCreateSubAccountService
Responsibilities:
- provision or persist Xendit sub-account identifiers for stores
- store provider account references in `payment_provider_accounts`
- keep provider metadata safe for later verification/capability handling

### XenditCreatePaymentService
Responsibilities:
- create provider-side payment request / invoice / payment link
- act on behalf of the correct sub-account
- return provider identifiers and checkout URL
- store request/response payload snapshots

### XenditGetPaymentStatusService
Responsibilities:
- fetch provider-side status for recovery/reconciliation
- support non-webhook recovery flow

### XenditCreateRefundService
Responsibilities:
- send refund request to provider
- store provider refund identifiers
- return/update internal refund workflow state as appropriate

### XenditCreatePayoutService
Responsibilities:
- create payout on behalf of sub-account when that phase is reached
- store provider payout identifiers
- prepared now even if full UI/workflow completion is later

### XenditWebhookVerifier
Responsibilities:
- validate `x-callback-token`
- reject unauthenticated webhook payloads

### XenditWebhookTranslator
Responsibilities:
- interpret Xendit event types/payloads
- translate them into internal payment-core actions
- correlate payloads to payment attempts / refunds / payouts using stored provider references

### XenditReconcileProviderStateService
Responsibilities:
- pull provider state for missed/delayed events
- recover internal consistency when webhook delivery is delayed or incomplete

---

## Required Flow Rules

## Payment Attempt Creation Flow
When checkout submit or retry creates a payment attempt:
1. internal payment_attempt is created through payment core
2. Xendit adapter creates the real provider-side payment request
3. provider references and checkout URL are persisted back onto the same payment_attempt
4. storefront/customer uses internal payment_attempt as source of truth, now enriched with real provider data

## Payment Success Flow
When provider confirms successful payment:
1. webhook is received
2. webhook authenticity is verified
3. event is stored in webhook_events
4. event is processed idempotently
5. payment_attempt is moved to paid/succeeded
6. payment_intent is updated appropriately
7. transaction is finalized
8. wallet pending posting occurs
9. order payment projection updates

## Payment Expiry Flow
When provider confirms expiry:
1. webhook/status sync updates the payment_attempt as expired
2. if this was the latest active visible attempt and no replacement exists, order payment projection becomes expired
3. storefront shows the correct payment-expired label
4. if a newer active visible attempt already exists, the expired old attempt is passive history only

## Refund Flow
When merchant refund request is created and approved/executed later:
1. refund request is sent to Xendit
2. refund provider identifiers are stored
3. final internal refund completion depends on provider-confirmed success
4. no optimistic final refund accounting without provider confirmation

---

## Data Persistence Requirements

For payment attempts persist:
- provider_code = `xendit`
- provider_reference_id
- provider_payment_request_id
- provider_checkout_url
- request_payload_json
- raw_response_json

For refunds persist:
- provider_code = `xendit`
- provider_refund_id
- request_payload_json
- raw_response_json

For payouts persist:
- provider_code = `xendit`
- provider_payout_id
- request_payload_json
- raw_response_json

For webhook_events persist:
- event_type
- event_key
- headers_json
- payload_json
- processing outcome

---

## Security Rules

### Webhook verification
Every payment/refund/payout webhook must validate `x-callback-token`.

### Payload verification
Do not trust token validation alone.
Also verify:
- request IDs match existing internal records
- amounts match the internal requested amounts
- event status is valid for the internal current state
- stale/superseded attempts are not incorrectly treated as current active customer payment source

### Endpoint protection
Webhook endpoints must remain server-only and not be exposed in frontend/runtime config unnecessarily.

---

## Reliability Rules

### Inbox first
All Xendit events must be stored in `webhook_events` before mutation.

### Quick 2xx
Return 2xx quickly after validation/inboxing.
Do not do long synchronous business logic before acknowledgement.

### Idempotency
Duplicate webhooks must not:
- duplicate transactions
- duplicate wallet postings
- duplicate refund finalization
- duplicate payout finalization

### Reconciliation
Support a provider sync path in addition to webhooks.

### Stale event safety
Late success on superseded attempt must route to controlled handling and must not become the current customer-visible payment instruction source.

---

## Required Tests

1. Xendit-backed payment attempt creation stores:
- provider_code
- provider_reference_id and/or provider_payment_request_id
- provider_checkout_url
- payload snapshots

2. webhook verification rejects invalid `x-callback-token`

3. valid payment webhook:
- stores webhook event
- updates payment attempt
- finalizes transaction only once
- posts wallet pending only once

4. duplicate webhook:
- remains idempotent
- does not double-finalize or double-post ledger entries

5. expiry webhook/status sync:
- marks payment attempt expired correctly
- preserves latest-visible-attempt rule

6. refund adapter foundation:
- sends provider-side refund request shape
- stores provider refund id/payloads
- does not falsely finalize without provider-confirmed outcome

7. tenant safety:
- provider events cannot mutate wrong-store records
- sub-account routing uses the correct store/provider identity

8. regression:
- storefront checkout / order status / customer account / guest tracking still work

---

## Manual QA Expectations

After implementation verify:
- checkout creates real Xendit-backed payment instruction/link
- retry creates a new provider-backed attempt under the same order/intent
- customer sees only the latest active visible payment instruction
- valid payment webhook updates order/payment correctly
- expired provider attempt maps correctly to storefront status
- refund foundation stores provider-side data correctly
- no merchant wallet release to available happens yet unless explicitly implemented later

---

## Notes
- This milestone replaces `manual_local` with real Xendit adapter behavior.
- Payment core remains source of truth.
- M6C still owns the full merchant wallet/finance/payout UI completion.

---

## Deferred / Later

### M6C
- pending -> available release jobs completion
- full merchant wallet UI
- finance ledger/reporting UI
- payout execution UI/workflow completion
- admin reconciliation dashboard / ops tooling

### Later
- broader multi-provider support
- richer automated payout/release policies
- deeper provider capability automation
