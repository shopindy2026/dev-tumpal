# Xendit Adapter Blueprint v1

## Purpose
This document defines how the Shopindy payment core integrates with Xendit in M6B.

This adapter layer sits below the payment core and must not replace the payment core as the source of truth.

Layering:

Storefront/Admin -> Payment Core -> Xendit Adapter -> Xendit xenPlatform

Not:

Storefront/Admin -> Xendit directly

---

## Goals of M6B

M6B connects the already-built payment core to real Xendit capabilities.

The adapter must support:
- creating and syncing Xendit sub-accounts / account identities used for stores
- creating provider-facing payment attempts through Xendit on behalf of the merchant sub-account
- receiving and validating Xendit webhooks
- reconciling payment status from Xendit into payment_intents / payment_attempts / transactions
- integrating refund requests with Xendit
- integrating transfer creation if required by the Xendit payout flow or sub-account flow
- integrating payout requests with Xendit later in the same adapter direction, even if full payout UX remains for M6C

M6B must not redesign the payment core.
It must map Xendit behavior into the payment core that was introduced in M6A.

---

## Official Xendit Model This Integration Assumes

### xenPlatform and sub-accounts
Xendit xenPlatform supports sub-accounts that represent merchants.
The Master account can create payments on behalf of sub-accounts using the `for-user-id` header.

Important practical assumption for Shopindy:
- treat merchants as Xendit sub-accounts
- Shopindy platform acts as Master account
- Shopindy system creates provider-side payment actions on behalf of merchant sub-accounts

### Sub-account type assumption
Xendit has two sub-account types:
- Owned
- Managed

For Shopindy’s SaaS model, the safe MVP assumption is:
- use Managed sub-accounts unless your Xendit account setup explicitly supports and prefers another structure

### Webhook authenticity
Xendit sends webhook authenticity information via `x-callback-token`.
Webhook verification must be implemented before business mutation is trusted.

### Webhook handling model
Webhooks must be:
- received server-side
- acknowledged quickly with 2xx
- processed asynchronously / inbox-first
- replay-safe and idempotent

### Settlement
A payment can be successful while settlement is still pending.
This aligns with Shopindy’s locked rule:
- paid → pending balance
- settlement = metadata / reconciliation

---

## Adapter Boundary

The adapter must translate Xendit concepts into Shopindy payment core concepts.

### Payment core remains source of truth for:
- payment intent lifecycle
- payment attempt lifecycle
- order payment projection
- transaction records
- refund workflow state
- payout workflow state
- merchant wallet snapshot + immutable ledger

### Xendit adapter is responsible for:
- provider request creation
- provider response capture
- provider references
- webhook translation
- provider state polling/reconciliation
- provider-specific error and retry interpretation

---

## Core Xendit Adapter Responsibilities

## 1. Sub-account identity support
The adapter must support the Xendit side of merchant payment identity.

This includes:
- storing provider account identifiers
- mapping Shopindy store -> Xendit sub-account/account identity
- preparing account verification / account-holder workflows for later phases if needed

M6B does not need to build the full merchant-facing onboarding UX if not required yet, but the adapter/domain linkage must be real.

---

## 2. Create payment on behalf of sub-account
The adapter must create payment attempts with Xendit using the Master account while acting on behalf of the merchant’s sub-account.

Mapping rule:
- Shopindy payment_attempt -> Xendit payment request / hosted payment / invoice equivalent
- sub-account routing uses `for-user-id`

The adapter must return and persist:
- provider code
- provider reference id
- provider payment request id if available
- provider checkout/payment URL if available
- raw provider payload snapshot

---

## 3. Payment status sync
The adapter must support:
- webhook-driven payment updates
- optional provider reconciliation/polling jobs for recovery
- correct mapping from Xendit status to Shopindy internal state

It must not leak raw provider statuses directly to storefront/customer UX.

---

## 4. Expiry handling
The adapter must support:
- provider expiry events / expired payment request handling
- mapping expired provider attempts into internal expired/superseded attempt states
- preserving the locked customer-visible rule:
  only the latest active visible attempt can be shown to the customer

Important edge-case note:
- expired requests should not normally accept new payments
- however, delayed callbacks and race conditions can still happen and must be handled safely

---

## 5. Refund integration
The adapter must support:
- sending refund requests to Xendit
- storing provider refund IDs and raw request/response data
- consuming refund webhook/final status updates
- finalizing internal refund state only after provider-confirmed outcome

Refunds remain asynchronous.

Important edge-case note:
- provider-confirmed refund success does not always mean the end customer immediately sees the money reflected in their bank/account statement

---

## 6. Transfer integration
The adapter must support create-transfer capability where required by Xendit payout/sub-account flow design.
This must be designed cleanly even if full payout UX remains for M6C.

---

## 7. Payout integration
The adapter must be built in a way that later supports:
- create payout on behalf of sub-account
- capture provider payout references
- consume payout webhooks/status sync

Full merchant payout UI/workflow completion may stay in M6C, but the adapter direction must not be designed in a way that blocks it.

---

## 8. Webhook translation
The adapter must translate Xendit webhook events into internal payment core actions.

Important rule:
webhook_events remains the inbox.
The adapter should not bypass the inbox and mutate payment state directly from raw HTTP handlers.

---

## Mapping Rules

## Store -> payment_provider_account
Each store should map to one active Xendit provider account/sub-account identity for MVP.

If not yet provisioned:
- M6B may provide the service/foundation to create it
- but should not invent loose provider identity rules outside the payment core

## payment_attempt -> Xendit payment request
Each internally active payment attempt should map to one provider-facing payable request.

Required persisted provider fields:
- provider_code = `xendit`
- provider_reference_id
- provider_payment_request_id
- provider_checkout_url
- request payload snapshot
- response payload snapshot

## webhook_events -> payment_attempt / refund / payout_request
Webhooks should be correlated through provider IDs, request IDs, and event keys, then mapped into:
- payment_attempt lifecycle updates
- transaction finalization
- refund updates
- payout updates later

---

## State Mapping Rules

### Payment success
Xendit payment success should map to:
- payment_attempt succeeded/paid
- payment_intent succeeded/paid when appropriate
- transaction creation/finalization
- order payment projection update
- pending balance posting

### Expired payment
Xendit expired payment request should map to:
- payment_attempt expired
- order projection updated to payment expired only when latest visible active attempt is now expired and no new active attempt exists

### Settlement
Xendit settlement metadata should map to:
- transaction `settled_at`
- internal reconciliation metadata only
- not direct release to available balance

### Refund success
Xendit refund success should map to:
- refund succeeded
- later refund accounting finalization path
- storefront/merchant projection update where applicable

---

## Security Rules

### Webhook token verification
Every Xendit webhook handler must verify `x-callback-token` before trusting the webhook as authentic.

### Server-side only
Do not handle Xendit webhook logic on the client or expose sensitive adapter behavior to client-side code.

### Verify details, not just token
In addition to webhook token verification, validate that:
- provider request IDs match internal payment_attempt/refund/payout records
- amounts match the original requested amounts
- the event status is plausible for the current internal lifecycle
- stale/superseded attempts are handled safely

### Protect endpoints
Webhook endpoints should not be casually exposed in frontend code or public config.

---

## Reliability Rules

### Inbox first
Every webhook must be stored in `webhook_events` first.

### Quick acknowledgement
Return 2xx quickly after storing/accepting the event.
Do not block Xendit webhook responses on long synchronous business logic.

### Retry-safe
Xendit may retry webhook delivery if 2xx is not returned.
Processing must remain idempotent and safe on duplicates.

### Reconciliation
Provider polling/sync jobs should exist to recover from missed or delayed webhooks.

### Stale callback safety
Late provider success on a superseded attempt must not become the current customer instruction source.
It must route to safe handling / manual review as needed.

---

## Required Adapter Services

Recommended service structure for M6B:

- `XenditCreateSubAccountService`
- `XenditCreatePaymentService`
- `XenditCreateTransferService`
- `XenditGetPaymentStatusService`
- `XenditCreateRefundService`
- `XenditCreatePayoutService`
- `XenditWebhookVerifier`
- `XenditWebhookTranslator`
- `XenditReconcileProviderStateService`

And integration between adapter + payment core services such as:
- `CreatePaymentAttemptService`
- `FinalizeSuccessfulPaymentService`
- `ProcessWebhookEventService`
- `FinalizeRefundService`
- `ProcessPayoutService`

---

## Data to Persist from Xendit

For payment attempts:
- provider account identifier used
- provider reference / payment id
- provider payment request id
- checkout/payment URL
- request payload
- response payload
- timestamps from provider when relevant

For refunds:
- provider refund id
- request payload
- response payload

For transfers:
- provider transfer id / reference as applicable
- request payload
- response payload

For payouts:
- provider payout id
- request payload
- response payload

For webhooks:
- event key/id
- payload
- headers
- processing outcome

---

## M6B Boundary

M6B includes:
- real Xendit adapter integration
- real provider payment creation
- webhook token verification
- webhook translation into payment core
- provider reconciliation/sync foundations
- refund API/webhook integration
- transfer/payout adapter foundations where required

M6B does not need to include:
- full merchant wallet UI
- full merchant finance ledger UI
- release pending -> available jobs completion
- full payout UI workflow completion
- advanced reconciliation dashboard

Those are still M6C or later ops/admin refinements.
