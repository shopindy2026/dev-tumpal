# Shopindy Managed DNS Editor Design

## Goal

Add a Shopify-like DNS editor for Shopindy-managed domains so merchants who buy domains through Shopindy can manage DNS records inside merchant admin without leaving the platform.

This editor applies only to domains that Shopindy manages through Aksara.

It must support:

- viewing current DNS records from Aksara
- creating DNS records
- editing DNS records
- deleting DNS records
- protecting storefront-critical records with warnings
- resetting Shopindy storefront defaults
- triggering readiness reconciliation after storefront-impacting changes

This slice extends the existing managed-domain lifecycle, infrastructure, and readiness work already shipped on `domainsystem`.

## Product boundary

### Included

Only for `Purchased through Shopindy` domains:

- DNS editor UI inside the existing managed-domain detail page
- record support for:
  - `A`
  - `AAAA`
  - `CNAME`
  - `MX`
  - `TXT`
  - `SRV`
- add/edit/delete record actions
- warning flow for storefront-critical edits
- `Reset storefront defaults`
- readiness recheck integration
- audit trail through `managed_domain_events`

### Excluded

- BYO domain DNS editing
- identity-domain DNS editing
- nameserver changes
- DNSSEC editing
- bulk zone import/export
- wildcard/advanced DNS beyond the allowed record types
- custom SSL provider settings

## Provider reality: Aksara DNS API

Aksara’s public docs show DNS Manager operations for:

- list/get DNS records
- create DNS record
- update DNS record
- delete DNS record

The docs also show update/delete keyed by provider-side `line`, which should be treated as the remote record identity for Shopindy UI actions.

References:

- <https://api.aksaradata.id/>
- <https://docs.aksaradata.id/>

## Ownership model

DNS editing is only available when:

- domain source is Shopindy-managed
- `managed_domains.registrar_provider = aksara`
- Shopindy has registrar/DNS authority

DNS editing must never be shown for:

- BYO domains
- identity domains

## Runtime and data model

Aksara remains the DNS source of truth.

Shopindy should not create a full authoritative zone table as the primary DNS database in this slice.

Instead:

- fetch current DNS records live from Aksara for the editor
- submit DNS mutations back to Aksara
- store operational events in `managed_domain_events`
- use existing readiness services/jobs to determine storefront health after changes

### Record identity

Each DNS record row in UI should carry normalized provider metadata such as:

- `line`
- `name`
- `type`
- `ttl`
- normalized value payload

That provider `line` is what Shopindy should use for update/delete operations.

## Storefront defaults

Shopindy storefront defaults are computed from platform domain infrastructure settings:

- apex `@` `A` and `AAAA` records pointing to configured apex targets
- `www` `CNAME` pointing to configured storefront hostname

These defaults should be detected dynamically by comparing the current Aksara zone to the expected Shopindy storefront DNS contract.

They should be labeled in the UI as:

- `Shopindy storefront default`
- `Drifted from default` when they no longer match the expected target

## UX

### Placement

The editor lives on the existing managed-domain detail page under a new section:

- `DNS records`

The existing managed-domain page keeps lifecycle, ownership, readiness, and DNS operations together.

### Sections

1. `DNS health`
- readiness state
- last checked
- storefront hostname target
- `Recheck readiness`
- `Reset storefront defaults`

2. `Storefront defaults`
- expected apex records
- expected `www` record
- badges showing satisfied vs drifted

3. `DNS records`
- table with:
  - host/name
  - type
  - value
  - TTL
  - source badge
- row actions:
  - `Edit`
  - `Delete`

4. `Add DNS record`
- modal or inline form
- limited to supported record types

### Source badges

- `Shopindy storefront default`
- `Custom record`
- `Drifted from default`

### Readiness/status badges

- `Ready`
- `Pending DNS`
- `Pending SSL`
- `Failed`

## Safety rules

### Rule 1: Storefront-critical records are editable but protected

Critical records are:

- apex `A` / `AAAA`
- `www` `CNAME`

They can be edited or deleted, but Shopindy must show an explicit warning before mutation:

- changing this record can interrupt storefront access
- Shopindy can restore storefront defaults later

### Rule 2: Reset is surgical

`Reset storefront defaults` should:

- restore expected apex and `www` records
- keep unrelated custom records like `MX`, `TXT`, and `SRV` if they do not conflict
- remove or overwrite only conflicting storefront records when needed

Reset must not wipe the entire zone.

### Rule 3: Storefront-impacting changes trigger readiness recheck

Any mutation touching storefront-critical records should queue readiness reconciliation automatically.

This keeps the DNS editor integrated with:

- `ManagedDomainReadinessService`
- `ManagedDomainActivationService`
- identity fallback rules

### Rule 4: Audit every DNS mutation

Each DNS mutation should create a `managed_domain_events` row, such as:

- `dns_record_created`
- `dns_record_updated`
- `dns_record_deleted`
- `dns_storefront_defaults_reset`
- `dns_readiness_recheck_requested`

## Service layer

### `AksaraRegistrarGateway`
Expand DNS support to normalize and mutate records via Aksara:

- list DNS records
- create DNS record
- update DNS record
- delete DNS record

### `ManagedDomainDnsService`
Main DNS editor orchestration service.

Responsibilities:

- fetch and normalize current zone records from Aksara
- create/update/delete DNS records
- log DNS mutation events
- trigger readiness recheck when required

### `ManagedDomainStorefrontDnsDefaultsService`
Focused storefront-default comparison service.

Responsibilities:

- compute expected storefront DNS records from platform settings
- compare expected vs actual zone records
- mark defaults as satisfied, missing, drifted, or conflicting

### `ManagedDomainDnsMutationGuardService`
Safety-policy service.

Responsibilities:

- detect whether a record is storefront-critical
- enforce warning/confirmation rules
- prevent obviously invalid or unsafe mutations if needed

## Mutation behavior

### Create

- validate type-specific payload
- send create to Aksara
- log event
- trigger readiness recheck if storefront-impacting

### Update

- resolve provider record by `line`
- validate payload
- send update to Aksara
- log event
- trigger readiness recheck if storefront-impacting

### Delete

- resolve provider record by `line`
- require stronger confirmation for storefront-critical rows
- send delete to Aksara
- log event
- trigger readiness recheck if storefront-impacting

### Reset storefront defaults

- compute expected storefront records from platform settings
- inspect current zone
- reapply missing or drifted apex / `www` records
- preserve unrelated records
- log event
- queue readiness recheck

## Validation rules

Allowed record types:

- `A`
- `AAAA`
- `CNAME`
- `MX`
- `TXT`
- `SRV`

Type expectations:

- `A` => IPv4
- `AAAA` => IPv6
- `CNAME` => hostname target
- `MX` => hostname target + priority
- `TXT` => text value
- `SRV` => service payload supported by Aksara

The exact serialized payload should follow Aksara’s accepted request shape.

## Testing requirements

Add or update feature coverage for:

- managed-domain DNS records list
- add supported record types
- update by provider `line`
- delete by provider `line`
- storefront-critical record warning flow
- reset storefront defaults restores apex + `www` without wiping unrelated records
- readiness recheck is queued after storefront-impacting changes
- BYO domains do not show DNS editing controls
- identity domains do not show DNS editing controls

## Implementation order

1. extend Aksara DNS gateway for full record list/create/update/delete
2. add DNS normalization/default-comparison services
3. add managed-domain DNS records UI section
4. add add/edit/delete flows
5. add storefront-critical warning flow
6. add reset storefront defaults
7. add regression coverage for DNS editor safety rules

## Final boundary

This slice is a full DNS editor for Shopindy-managed domains only.

It should feel Shopify-like, but still operate as a storefront-safe DNS editor rather than a generic registrar control panel.
