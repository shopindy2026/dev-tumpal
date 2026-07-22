# ResellerCamp Managed Domain Migration Design

**Date:** 2026-04-22

## Goal

Replace the current Aksara-backed Shopindy managed-domain provider with ResellerCamp/Liquid for all future Shopindy-managed domain purchases, while fully removing Aksara from the runtime codepath.

## Product Scope

- `managed domain` continues to mean a domain purchased through Shopindy.
- BYO domains remain a separate concept and are not part of this migration.
- No live registrar transfer of existing customer domains is in scope because there are no production domains currently registered through Shopindy.
- Aksara must be fully removed from the active managed-domain product.
- Merchant self-service transfer-out must be removed from the product.

## Confirmed Product Decisions

- Shopindy-managed domains are registrar-backed and will be backed only by ResellerCamp/Liquid after migration.
- Full registrant capture happens during domain purchase, not in a later step.
- Low-balance visibility and alerts belong in platform admin only, not merchant admin.
- TTL can be removed from the merchant DNS editor and service layer.
- Merchant transfer controls are removed entirely for Shopindy-managed domains.

## External Provider Constraints

### ResellerCamp / Liquid

- Uses reseller balance / deposit model.
- Requires sufficient reseller funds before customer purchases can be provisioned.
- Supports REST API over HTTPS with reseller id + API key via Basic Auth.
- Public docs expose customer, contact, billing, domains, DNS, reseller, and account resources.
- Public docs warn against heavy live website availability checking and rate-limit at approximately 100 API calls per 15 minutes per reseller.

### Provider Surface Confirmed From Public Docs

- Search / availability:
  - `GET /domains/availability`
  - `GET /domains/suggestion`
- Registration:
  - `POST /domains`
- Renewal / restore:
  - `POST /domains/{domain_id}/renew`
  - `POST /domains/{domain_id}/restore`
- Domain info / sync:
  - `GET /domains/{domain_id}`
  - `GET /domains/details-by-name`
- Customer and contact management:
  - `POST /customers`
  - `POST /customers/{customer_id}/contacts`
- DNS CRUD:
  - A, AAAA, CNAME, MX, NS, SRV, TXT under `/domains/{domain_id}/dns/...`
- Platform balance / pricing:
  - `GET /account/balance`
  - `GET /account/prices`

### Open Verification Items

- Exact `invoice_option` to use for Shopindy’s prepaid merchant checkout model.
- Exact live API behavior for restricted-domain document upload in non-WHMCS integrations.
- Exact response shapes for DNS list/create/update/delete across all record types.
- Exact payload requirements for `.id`-family and restricted TLD registration.

## Current Codebase Problem

The codebase already has a `registrar_provider` column, but managed-domain services are directly wired to Aksara-specific classes and Aksara-specific runtime checks. New managed domains are created with `registrar_provider = aksara`, and the service graph depends on `AksaraRegistrarGateway` directly.

This means the data model anticipated multi-provider support, but the implementation did not complete the abstraction.

## Target Architecture

### Registrar Boundary

Introduce a provider-neutral contract:

- `App\Contracts\RegistrarGateway`

Responsibilities:

- search candidates
- check exact availability
- create or resolve provider customer
- create or resolve provider contacts
- register domain
- renew domain
- restore domain
- fetch domain info / lifecycle
- DNS CRUD

This contract exists to prevent another provider-hardcoded implementation. Runtime support after migration still uses only ResellerCamp.

### Concrete Provider

Add:

- `App\Services\ResellerCampApiClient`
- `App\Services\ResellerCampRegistrarGateway`

The API client owns:

- Basic Auth
- request encoding / headers
- JSON parsing
- provider error normalization

The gateway owns:

- mapping Shopindy domain lifecycle operations into Liquid resources
- customer/contact/domain provisioning sequence
- provider response normalization into Shopindy-friendly data structures

### Service Consumers To Rebind

These services should depend on `RegistrarGateway`, not an Aksara concrete:

- `ManagedDomainSearchService`
- `ManagedDomainRegistrationService`
- `ManagedDomainRenewalService`
- `ManagedDomainDnsService`
- `ManagedDomainDnsProvisioningService`
- `ManagedDomainStatusSyncService`
- `ManagedDomainLifecycleSyncService`

`ManagedDomainTransferService` should be removed or reduced to a tombstone because merchant transfer controls are out of scope after the policy change.

## Checkout And Persistence Changes

### Merchant Checkout Flow

Current purchase flow collects only:

- registrant name
- registrant email
- registrant phone

Liquid requires enough information to create:

- a provider customer
- one or more provider contacts

Therefore managed-domain purchase must collect the full registrant profile during purchase:

- full name
- email
- phone country code
- phone number
- company name
- address line 1
- address line 2
- city
- state / province
- country code
- postal code

When required for supported TLDs, purchase must also collect:

- restricted-domain document uploads
- eligibility / extra registration data

### Persistence Changes

Keep:

- `managed_domains.registrar_provider`
- `managed_domains.registrar_domain_id`

Add provider-side tracking fields:

- managed-domain provider customer id
- managed-domain-contact provider contact id

Recommended locations:

- `managed_domains.registrar_customer_id`
- `managed_domain_contacts.registrar_contact_id`

All new managed domains are created with:

- `registrar_provider = resellercamp`

### Registration Sequence

After payment confirmation:

1. create or resolve Liquid customer
2. create or resolve required Liquid contact records
3. upload / attach required documents when supported
4. submit `POST /domains`
5. persist provider ids and transition lifecycle

## Search And Merchant UX

### Search

- Keep explicit submit search.
- Prefer exact-domain availability checks first.
- Use suggestions sparingly and cache them.
- Do not build live typeahead against Liquid.

### Merchant Purchase UX

Merchant sees:

- selected domain
- truthful price
- full registrant form
- required document section when needed

Merchant cannot continue to payment until all required registrant information is complete.

### Purchase Failure UX

Merchant should see truthful operational errors:

- domain unavailable
- registration delayed
- registration failed and needs support follow-up

Merchant should never see raw reseller-balance or provider-auth details.

## DNS Changes

### DNS Editor Scope

Keep record support for:

- A
- AAAA
- CNAME
- MX
- NS
- SRV
- TXT

Remove TTL from:

- DNS editor form
- DNS validation layer
- gateway calls
- tests and helper expectations

### Automatic Provisioning

Preserve current storefront DNS provisioning behavior:

- apex A / AAAA targets
- `www` CNAME to storefront hostname

Switch the provisioning implementation to Liquid DNS endpoints.

## Ownership Policy Change

Shopindy-managed domains are non-transferable through the merchant product.

Remove:

- transfer request flow
- transfer status sync
- lock / unlock actions
- auth / EPP reveal
- ownership-control UI

Keep:

- renew
- restore
- DNS management
- lifecycle sync

## Platform Operations

Platform admin only should show:

- current ResellerCamp/Liquid account balance
- warning threshold
- critical threshold
- recent provider transaction context when available

Merchant admin must not show reseller balance.

Operational safeguards:

- search and purchase can remain available while balance is healthy
- registration submission must fail safely into a supportable state if provider balance is insufficient
- platform operators should receive low-balance visibility before the balance reaches zero

## Cutover Strategy

### Phase 1

- add provider contract
- add ResellerCamp client and gateway
- add ResellerCamp config and env values

### Phase 2

- expand checkout form and persistence
- add provider customer / contact ids
- switch new managed-domain creation to `resellercamp`

### Phase 3

- replace search / registration / renew / restore / sync / DNS flows

### Phase 4

- remove transfer controls and transfer services
- remove TTL from DNS UI and code
- add platform balance visibility

### Phase 5

- remove Aksara runtime code, config, tests, and copy

## Migration Safety Rules

- No existing production managed-domain assets need registrar transfer.
- Existing incomplete local/dev/test Aksara records may be deleted or rewritten only if the migration code handles them safely.
- New code must not hardcode ResellerCamp in every service; use the contract boundary.
- Merchant-facing behavior must remain truthful and Filament-aligned.

## Out Of Scope

- BYO-domain redesign
- live domain transfer between registrars
- introducing multi-provider runtime support
- merchant-visible reseller balance
- preserving transfer-out functionality
