# Shopindy Domain Infrastructure Completion Design

## Goal

Complete the domain infrastructure layer so both:

- `Purchased through Shopindy`
- `Connected external domain`

can support production-safe apex-first storefront domains with:

- apex `@` via configured `A` / `AAAA` targets
- `www` via configured `CNAME`
- identity-domain fallback continuity
- SSL treated as platform-managed readiness, not merchant-configurable settings

This design extends the shipped managed-domain V1 and V2 work without changing the core separation:

- `managed_domains` = registrar ownership and lifecycle for Shopindy-managed domains
- `store_domains` = storefront runtime truth for every live or connectable hostname

## Summary

The current system supports:

- identity domain
- Shopindy-managed domain purchase
- BYO domain connection
- renewal, restore, transfer, and lifecycle operations

The remaining product gap is infrastructure completion:

- platform-owned domain target settings
- apex + `www` DNS contract
- BYO verification against that contract
- Shopindy-managed DNS provisioning against that contract
- dual-host activation into `store_domains`
- identity-domain fallback continuity
- readiness gating that includes SSL before activation

## Canonical domain rules

The storefront canonical rule for this slice is locked:

- apex is the default primary storefront host
- `www` is the companion active host
- `www` redirects to apex when both are healthy

For a custom domain pair:

- `brand.com` is the primary storefront host
- `www.brand.com` is active but non-primary

The identity domain remains the permanent continuity domain for the store.

## Identity fallback rule

Every store always has one Shopindy identity subdomain created during onboarding.

That identity domain is the fallback live storefront whenever a custom domain is not truly ready.

Rules:

- before any custom domain is ready, identity domain remains the live storefront
- when a custom domain becomes fully ready, it may take over as primary
- once a custom domain is primary, the identity domain redirects to that custom primary
- if a custom domain later becomes invalid, the system may fall back to the identity domain again

This prevents storefront downtime during:

- DNS propagation
- BYO verification
- SSL issuance delays
- purchased-domain provisioning
- later domain lifecycle failures

## Core architecture

One `managed_domains` row may now map to multiple live storefront hostnames.

Example:

- `managed_domains.domain_name = brand.com`
- related `store_domains` rows:
  - `brand.com`
  - `www.brand.com`

This means the system must support:

- one managed domain
- multiple linked storefront hostnames

while preserving `store_domains` as the only storefront runtime source of truth.

### Responsibilities

`managed_domains` owns:

- registrar provider and registrar identifiers
- registration, renewal, restore, transfer lifecycle
- infrastructure readiness summary
- failure metadata

`store_domains` owns:

- hostname-to-store runtime mapping
- primary-domain behavior
- redirect behavior
- per-host storefront serving status

### Required refactor

The current code still assumes:

- one managed domain activates one live hostname
- linked `store_domains.hostname` must equal `managed_domains.domain_name`

That assumption must be removed.

New safe rule:

- if `store_domains.managed_domain_id` is set:
  - `store_id` must match the managed domain’s store
  - `hostname` must remain independently writable

This is required to safely support both:

- `brand.com`
- `www.brand.com`

under one managed domain.

## Platform infrastructure settings

Add a new platform-managed settings source for domain infrastructure.

These settings must not be hardcoded in application code.

### Required settings

- `domain_infra.storefront_hostname`
  - example: `stores.shopindy.com`
  - used as the `www` CNAME target

- `domain_infra.apex_ipv4_targets`
  - list of IPv4 addresses
  - used to generate apex `A` records

- `domain_infra.apex_ipv6_targets`
  - optional list of IPv6 addresses
  - used to generate apex `AAAA` records

- `domain_infra.default_primary_host`
  - locked to `apex` for this slice

### Why list-based apex targets

The apex IP target must support future load balancer use.

So the model should support:

- one IPv4 target today
- multiple IPv4 targets later
- optional IPv6 targets later

without redesigning the data model or provisioning logic.

### Platform UI

Add a new platform-admin page:

- `Domain Infrastructure`

Fields:

- `Storefront hostname`
- `Apex IPv4 targets`
- `Apex IPv6 targets`
- `Default primary host`

This page must stay focused on target infrastructure only.

Out of scope for this page:

- SSL provider selection
- custom certificate uploads
- nameserver settings
- mail-related DNS settings

## DNS target contract

Both acquisition paths must converge on the same target contract.

### Apex target

For `brand.com`:

- create one `A` record per configured IPv4 target
- create one `AAAA` record per configured IPv6 target if present

### WWW target

For `www.brand.com`:

- create one `CNAME` pointing to `domain_infra.storefront_hostname`

This is the shared connectivity contract for both:

- Shopindy-managed purchased domains
- BYO connected domains

## Purchased-domain provisioning flow

For Shopindy-managed domains, Shopindy should manage DNS automatically through Aksara.

Flow:

1. merchant buys domain
2. registrar registration succeeds
3. Shopindy reads platform infrastructure settings
4. Shopindy writes apex `A` / `AAAA` records through Aksara
5. Shopindy writes `www` `CNAME` through Aksara
6. Shopindy verifies readiness
7. Shopindy activates apex + `www` into `store_domains`

The merchant should not have to perform manual DNS actions for purchased domains.

## BYO verification flow

For BYO domains, Shopindy does not write DNS.

Flow:

1. merchant enters `brand.com`
2. Shopindy shows required records:
   - apex `A` / `AAAA` targets
   - `www` `CNAME` target
3. merchant updates DNS at their registrar
4. Shopindy verifies both hosts against the configured targets
5. Shopindy verifies SSL and ingress readiness
6. Shopindy activates apex + `www` into `store_domains`

The BYO flow uses the same target contract as purchased domains.

The only difference is who writes the DNS records.

## Readiness and SSL

SSL does not need a merchant-facing preference in this slice.

For this design:

- Let’s Encrypt is treated as the platform-managed certificate strategy
- SSL is a readiness requirement
- SSL is not a user setting

### Activation rule

A domain must not become live merely because:

- registrar registration succeeded
- DNS records exist
- DNS matches expected targets

A domain may become active only when:

- apex DNS matches the configured platform targets
- `www` DNS matches the configured storefront hostname
- SSL is ready for the hostname pair being activated
- ingress/HTTP health confirms the hostname actually reaches Shopindy

### Infrastructure states

Recommended readiness states:

- `pending_dns`
- `pending_ssl`
- `ready`
- `failed`

Recommended responsibility split:

- `managed_domains` stores the high-level readiness summary
- `store_domains` stores per-host runtime serving status

This avoids overloading registrar lifecycle state with infrastructure truth.

## Storefront activation result

Once a custom domain pair is ready:

### Apex row

- `hostname = brand.com`
- `type = custom`
- `is_primary = true`
- `is_apex = true`
- `status = active`

### WWW row

- `hostname = www.brand.com`
- `type = custom`
- `is_primary = false`
- `is_apex = false`
- `status = active`

### Identity row

- remains attached to the store
- remains available as the continuity domain
- redirects to the primary custom domain once takeover is complete

If the custom domain later becomes invalid, the system may restore the identity domain as primary.

## Service changes

### Existing services that must change

#### `ManagedDomainActivationService`

Must stop assuming a single managed hostname.

New responsibilities:

- create/update apex `store_domains`
- create/update `www` `store_domains`
- set apex as primary
- set `www` as active non-primary
- preserve identity fallback until custom activation completes

#### `StoreDomain`

The managed-domain save hook must be relaxed.

Required behavior:

- enforce matching `store_id`
- do not force `hostname = managed_domain.domain_name`

#### `StoreDomainManagementService`

Must replace old DNS instructions with the new target contract:

- apex = configured `A` / `AAAA` targets
- `www` = configured `CNAME` target

This affects BYO setup guidance.

#### `ManagedDomainStatusSyncService`

Must stop acting as the only readiness source for activation.

Registrar lifecycle sync should remain here, but infrastructure readiness should move into dedicated services.

### New services

#### `ManagedDomainInfrastructureSettingsService`

Owns the platform settings for:

- storefront hostname
- apex IPv4 targets
- apex IPv6 targets
- default primary host

#### `ManagedDomainDnsProvisioningService`

For Shopindy-managed domains:

- creates apex `A` / `AAAA` records through Aksara
- creates `www` `CNAME` through Aksara
- reconciles records if infrastructure targets change later

#### `ManagedDomainReadinessService`

Checks:

- apex DNS correctness
- `www` DNS correctness
- SSL readiness
- ingress/HTTP reachability

#### `ExternalDomainReadinessService`

Verifies BYO domains against the same infrastructure contract.

This may remain separate or be a BYO-focused entry point into shared readiness logic.

## Data model changes

This slice should stay conservative.

### `store_domains`

No major redesign is required, but the system must safely support:

- multiple rows for one `managed_domain_id`

### `managed_domains`

Add infrastructure-readiness fields or equivalent state support, such as:

- `dns_status`
- `ssl_status`
- `readiness_status`
- `last_readiness_checked_at`

The exact field names may vary, but the design intent is fixed:

- registrar lifecycle state must stay distinct from infrastructure readiness

## Background jobs

### Shopindy-managed domains

After successful registration:

- `ProvisionManagedDomainDnsJob`
  - write apex `A` / `AAAA`
  - write `www` `CNAME`

- `VerifyManagedDomainReadinessJob`
  - verify apex, `www`, SSL, and ingress health

- `ActivateManagedDomainHostsJob`
  - create/update apex + `www`
  - make apex primary
  - preserve identity fallback until activation succeeds

### BYO domains

After submission or retry:

- `VerifyExternalDomainReadinessJob`
  - validate apex, `www`, SSL, and ingress health
  - activate only when ready

## State transitions

### Shopindy-managed domains

1. registrar registration succeeds
2. `pending_dns`
3. DNS provisioning completes
4. readiness verification runs
5. if SSL is not ready: `pending_ssl`
6. when all checks pass: `ready`
7. apex + `www` activate in `store_domains`

### BYO domains

1. merchant submits domain
2. `pending_dns`
3. readiness verification runs
4. if SSL is not ready: `pending_ssl`
5. when all checks pass: `ready`
6. apex + `www` activate in `store_domains`

## Testing requirements

Add or update feature coverage for:

- purchased-domain DNS provisioning
- BYO apex + `www` verification
- identity-domain continuity before custom readiness
- apex becoming primary after readiness
- `www` redirecting to apex
- custom-domain fallback to identity when custom domain is invalid
- platform infrastructure settings validation
- multi-host activation under one managed domain

## Implementation order

Implement in this order:

1. platform domain infrastructure settings page and service
2. `StoreDomain` and activation refactor for multi-host managed domains
3. BYO DNS instruction rewrite for apex + `www`
4. readiness services and verification jobs
5. Shopindy-managed DNS provisioning through Aksara
6. activation and fallback behavior
7. focused feature tests for both acquisition paths

## In scope

- platform domain infrastructure settings
- apex + `www` DNS target contract
- BYO verification against that contract
- Shopindy-managed DNS provisioning against that contract
- identity fallback behavior
- multi-host activation for managed domains
- SSL as readiness gating only

## Out of scope

- merchant-facing DNS editor
- Shopindy nameserver delegation
- custom SSL provider settings
- custom certificate upload
- mail or advanced DNS product behavior

## Final boundary

This slice is not a new domain-commerce milestone.

It is the infrastructure completion layer that makes the existing domain product production-complete for:

- apex-first storefront domains
- BYO verification
- Shopindy-managed zero-touch domain connection
- identity-domain continuity
