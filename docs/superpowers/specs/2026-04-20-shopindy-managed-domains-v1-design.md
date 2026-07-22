# Shopindy Managed Domains V1 Design

## Goal

Introduce a new merchant-facing domain product inside Shopindy that lets a merchant:

- use the default Shopindy identity domain
- buy a domain from Shopindy
- connect a domain they already own

V1 ends when a merchant can complete one of those paths and get a live storefront domain activated safely through the existing hostname-based tenant system.

## V1 summary

This design adds a new managed-domain application layer for Shopindy-sold domains while keeping the existing `store_domains` table as the only storefront routing source of truth.

The product boundary is:

- V1 = paid acquisition and activation
- V2 = lifecycle operations after activation

V1 includes both:

- Shopindy-managed purchased domains through Aksara
- BYO external domains connected through DNS verification

V1 does not include renewals, transfer-out, or full self-serve DNS management.

## Merchant domain entry paths

Merchant admin must support three domain paths:

1. `Identity domain`
   - every store always has one Shopindy identity domain
   - it is the permanent system identity domain for the store
   - it can be the live storefront domain if the merchant has no other active primary domain

2. `Purchased through Shopindy`
   - merchant searches for and buys a domain inside Shopindy
   - Shopindy manages registrar-side purchase and activation through Aksara
   - once ready, the live hostname is synced into `store_domains`

3. `Connected external domain`
   - merchant already owns the domain elsewhere
   - Shopindy verifies DNS setup and activates it into `store_domains`

Important rule:

- the Shopindy identity domain remains part of the store model even after a custom domain becomes primary
- the identity domain is not required to remain the active customer-facing storefront domain once another domain is primary

## Core architecture

The key separation is:

- `managed_domains` = registrar ownership and lifecycle for Shopindy-sold domains only
- `store_domains` = live storefront hostname registry for all active or connectable storefront domains

`store_domains` must continue to power:

- hostname resolution
- primary-domain selection
- alias redirect behavior
- storefront activation checks

`store_domains` must not become the registrar source of truth.

### Domain model responsibilities

`managed_domains` owns:

- registrar provider and registrar domain identifiers
- purchase and activation lifecycle state
- registration readiness
- expiry metadata captured during registrar sync
- linkage to contact snapshot, order history, documents, and event history

`store_domains` owns:

- store-to-hostname mapping
- identity/custom classification used by storefront runtime
- active/inactive availability for storefront serving
- primary-domain designation
- redirect-to-primary behavior

### Relationship between managed and live domains

Recommended shape:

- `store_domains.managed_domain_id` is nullable

Meaning:

- `managed_domain_id != null` means this live storefront domain came from a Shopindy-managed purchase
- `managed_domain_id = null` means this domain is either:
  - the Shopindy identity domain
  - a BYO external domain

This keeps one runtime domain table and one runtime resolution model.

## V1 data model

V1 should introduce these new tables:

### `managed_domains`

One row per Shopindy-managed purchased domain.

Recommended fields:

- `id`
- `store_id`
- `domain_name`
- `registrar_provider`
- `registrar_domain_id`
- `lifecycle_status`
- `is_storefront_ready`
- `activated_at`
- `registration_expires_at`
- `last_synced_at`
- `failure_reason`
- timestamps

### `managed_domain_orders`

One row per commercial action in V1, starting with initial purchase only.

Recommended fields:

- `id`
- `store_id`
- `managed_domain_id`
- `domain_name`
- `order_type`
- `currency`
- `amount`
- `payment_status`
- `order_status`
- `payment_reference`
- `registrar_invoice_reference`
- `paid_at`
- `failed_at`
- `failure_reason`
- timestamps

### `managed_domain_contacts`

Snapshot of registrant/contact information used for the domain purchase flow.

Recommended fields:

- `id`
- `store_id`
- `managed_domain_id`
- `contact_type`
- `full_name`
- `email`
- `phone`
- `company_name`
- `address_line_1`
- `address_line_2`
- `city`
- `province`
- `postal_code`
- `country_code`
- `identity_document_type`
- `identity_document_number`
- `metadata`
- timestamps

V1 should store a snapshot even if Aksara also supports separate contact objects, because the order and support history need a stable local record.

### `managed_domain_documents`

Uploaded support documents for restricted Indonesian TLDs.

Recommended fields:

- `id`
- `store_id`
- `managed_domain_id`
- `managed_domain_contact_id`
- `document_type`
- `storage_path`
- `review_status`
- `review_notes`
- `uploaded_at`
- timestamps

### `managed_domain_events`

Append-only operational audit trail.

Recommended fields:

- `id`
- `store_id`
- `managed_domain_id`
- `event_type`
- `event_source`
- `status_before`
- `status_after`
- `payload`
- `occurred_at`
- timestamps

## Deferred tables for V2

These are intentionally out of V1 and belong in the V2 spec unless implementation proves one is unavoidable:

- `managed_domain_dns_records`
- `managed_domain_billing_cycles`
- `managed_domain_transfer_requests`

Reason:

- V1 only needs opinionated activation, not a full DNS self-service product
- V1 only needs initial purchase payment, not the renewal engine
- V1 does not include transfer operations

## Activation and routing model

All customer-facing storefront routing must continue to use `store_domains`.

Activation flow for a Shopindy-managed domain:

1. merchant pays for the selected domain
2. Shopindy records the commercial order in `managed_domain_orders`
3. Shopindy creates or updates `managed_domains`
4. Shopindy submits the registration to Aksara asynchronously
5. Shopindy polls Aksara until the domain is ready for storefront use
6. only then Shopindy creates or activates the linked `store_domains` row
7. merchant may set that domain as primary if it is active

Activation flow for a BYO domain:

1. merchant enters the existing domain
2. Shopindy provides DNS instructions
3. Shopindy verifies the DNS setup
4. only after verification does Shopindy create or activate the `store_domains` row
5. merchant may set that domain as primary if it is active

Shared activation rules:

- only active domains may become primary
- aliases redirect to the active primary domain
- tenant resolution continues to look up `store_domains.hostname`
- the identity domain remains attached to the store even after another domain becomes primary

## V1 status model

V1 needs separate commercial and operational statuses.

### `managed_domain_orders` statuses

Recommended order statuses:

- `draft`
- `awaiting_payment`
- `paid`
- `submitting`
- `submitted`
- `failed`
- `refunded`

These answer the commercial question: what happened to the purchase order?

### `managed_domains` statuses

Recommended lifecycle statuses:

- `draft`
- `pending_payment`
- `pending_documents`
- `pending_review`
- `pending_registration`
- `provisioning`
- `active`
- `failed`
- `cancelled`

These answer the operational question: what happened to the domain itself?

### Merchant-facing status labels

Merchant UI should collapse internal states into a smaller set of readable labels:

- `Active`
- `Awaiting payment`
- `Needs documents`
- `Pending review`
- `Provisioning`
- `Verification required`
- `Failed`

Merchant UI must stay short and avoid exposing registrar jargon unless needed for support guidance.

## Aksara integration boundary

V1 assumes Aksara as the registrar backend for Shopindy-sold domains.

Based on current public Aksara API docs, the integration boundary can cover:

- OAuth2 client credentials authentication
- domain availability search
- domain information lookup
- domain registration
- renewal capability for V2
- contact create and update
- document upload for domain terms
- lock and unlock for V2
- EPP retrieval for V2
- nameserver and DNS manager APIs

V1 must isolate Aksara behind a Shopindy registrar gateway abstraction so tenant/domain runtime logic does not depend directly on vendor payload formats.

### Polling assumption

Public Aksara API docs show the main domain operations clearly, but V1 should assume polling as the state-sync mechanism unless webhook support is confirmed during implementation.

## Service boundaries

The system should separate runtime storefront logic from registrar lifecycle logic.

### Runtime storefront domain layer

Existing runtime domain services continue to own:

- hostname resolution
- redirect-to-primary behavior
- storefront accessibility
- primary-domain enforcement

This layer must remain registrar-agnostic.

### Managed domain services

Recommended V1 service responsibilities:

- `ManagedDomainSearchService`
  - search availability and pricing through the registrar gateway

- `ManagedDomainCheckoutService`
  - create the purchase/order intent from the selected domain

- `ManagedDomainRegistrationService`
  - submit the registration request after payment confirmation

- `ManagedDomainStatusSyncService`
  - poll registrar state and reconcile local lifecycle state

- `ManagedDomainActivationService`
  - create or update the linked `store_domains` record once the domain is storefront-ready

- `ExternalDomainConnectionService`
  - handle BYO setup instructions, verification, and activation

- `StorefrontPrimaryDomainService`
  - centralize active-domain-to-primary rules if current domain logic is fragmented

## Background jobs

Recommended V1 jobs:

- `SubmitManagedDomainRegistrationJob`
  - triggered after payment success
  - sends the registration request to Aksara

- `SyncManagedDomainStatusJob`
  - polls Aksara for domains in non-final states
  - updates local lifecycle state and events

- `VerifyExternalDomainJob`
  - checks BYO DNS setup and verification status

- `ActivateStoreDomainJob`
  - finalizes the `store_domains` row once the domain is usable

- `UploadManagedDomainDocumentsJob`
  - optional async/retryable document submission for restricted TLDs

## Payment model for V1

V1 must support real initial purchase payment inside Shopindy.

The payment boundary is intentionally narrow:

- one checkout flow for initial domain purchase
- one order record as the commercial source of truth
- payment success unlocks registrar submission
- payment failure blocks registration
- no renewal billing engine in V1

Recommended flow:

1. merchant selects a domain and sees price
2. merchant submits contact details, required documents, and legal acceptance
3. Shopindy creates a `managed_domain_orders` row in `awaiting_payment`
4. merchant pays inside Shopindy
5. payment success marks the order `paid`
6. Shopindy dispatches registrar submission asynchronously
7. polling updates move the domain toward `active`

### Failure handling

V1 must safely handle:

- payment failure
  - no registrar submission happens

- payment success but registrar submission failure
  - order and domain enter a failed or retryable failure path with support visibility

- restricted TLD document requirements
  - domain enters `pending_documents` or `pending_review`

- registrar rejection
  - domain becomes `failed`
  - order enters explicit support or refund handling

- registered but not storefront-ready state
  - domain stays `provisioning`
  - `store_domains` is not activated yet

Conservative V1 rule:

- once payment succeeds, Shopindy owns the responsibility to either complete registration or move the order into explicit failure and support/refund handling

## Merchant admin UX for V1

V1 should extend the existing Filament-based domains area instead of creating a separate domain mini-app.

The merchant mental model should be:

`How do you want customers to reach your store?`

### Domains overview

The overview page should show:

- current primary storefront domain
- Shopindy identity domain
- domain health and status summary
- CTA to connect domain
- three choices:
  - use your Shopindy identity domain
  - buy a domain from Shopindy
  - connect a domain you already own

### Buy domain flow

The purchase flow should include:

- search field
- availability and price results
- select domain
- contact details form
- document upload area when needed
- terms acceptance
- payment CTA
- order and result status

### Connect existing domain flow

The BYO flow should include:

- input hostname
- show DNS instructions
- verification status
- retry verification action
- activate and set primary when ready

### Domain detail and status page

Each domain detail page should show:

- domain source:
  - `Shopindy managed`
  - `BYO`
  - `Identity`
- customer-facing status
- operational notes
- primary-domain action
- redirect explanation
- support and failure guidance

### UX rules

- the identity domain must always be visible and labeled as `Store identity domain`
- the identity domain must not be pushed as the preferred storefront once another active primary domain exists
- only active domains may show `Set as primary`
- purchased and BYO domains should feel similar once active
- merchant should not need to understand registrar internals

## Critical business rules

V1 must preserve and enforce these rules:

- every store always has one identity domain
- one active primary storefront domain per store
- only active domains may become primary
- hostname resolution remains based on `store_domains.hostname`
- registrar state must not leak half-ready domains into storefront routing
- BYO and Shopindy-managed domains converge into the same runtime activation model
- admin routes remain central and must not depend on tenant storefront middleware

## Test-critical scenarios

Critical feature coverage for V1 should include:

- store keeps exactly one identity domain
- Shopindy-managed purchased domain does not create an active `store_domains` row before registrar readiness
- BYO domain does not become active before verification passes
- only active domains can be set primary
- primary change preserves redirect-to-primary behavior
- identity domain remains present after another domain becomes primary
- failed payment blocks registrar submission
- payment success triggers async registration flow
- restricted document states block activation safely
- polling updates can move a managed domain from pending states to active

## Explicit non-goals for V1

V1 does not include:

- renewal purchase flow
- auto-renew settings
- renewal reminders
- failed renewal retry billing
- grace-period lifecycle
- redemption and restore merchant flow
- transfer-in
- transfer-out
- lock and unlock UI
- EPP code UI
- full DNS record manager UI
- advanced contact editing after activation
- abuse or suspension operations tooling

These belong to the separate V2 lifecycle operations spec.

## V2 follow-up boundary

The V2 spec must start immediately after V1 and cover lifecycle operations only.

V2 scope will include:

- renewals
- auto-renew controls
- renewal reminders and retries
- grace and redemption states
- restore flows
- transfer-out requests
- lock and unlock controls
- EPP code retrieval
- richer DNS operations if needed
- post-purchase contact management
- operational and support tooling

V2 must build on the same `managed_domains` plus `store_domains` separation introduced in V1 without redesigning the runtime domain model.
