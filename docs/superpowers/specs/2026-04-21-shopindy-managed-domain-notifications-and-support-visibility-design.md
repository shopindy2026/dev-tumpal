# Shopindy Managed Domain Notifications and Support Visibility Design

## Goal

Add the next operational layer on top of the completed managed-domain system:

- merchant-facing domain notifications
- platform support visibility for stuck or risky domain states
- clear surfacing of domain problems without widening the DNS/registrar control surface again

This slice should make the domain product feel reliable after activation, especially when domains:

- stay pending too long
- drift from storefront DNS defaults
- approach expiry
- fail renewal
- enter grace or redemption
- lose storefront readiness after previously going live

## Why this slice is next

The current branch already supports:

- `Buy from Shopindy`
- `Connect existing domain`
- identity-domain fallback
- managed lifecycle operations
- apex + `www` readiness
- managed DNS operations and reconciliation
- managed DNS editor for Shopindy-managed domains

The next product gap is not more control. It is visibility.

Merchants and support now need clearer answers to:

- what is wrong with my domain right now?
- what do I need to do next?
- who gets notified when a domain is at risk?
- how does platform support see domains that are stuck?

## Product boundary

### Included

- merchant notifications for managed-domain lifecycle and readiness issues
- merchant-visible warning surfaces inside existing domain pages
- platform support/admin visibility for managed and BYO domain operational problems
- domain-specific dashboard and list filters for “needs attention” cases
- reuse of existing notification settings and notification outbox patterns where appropriate

### Excluded

- new registrar controls
- new DNS editing capabilities
- nameserver management
- DNSSEC settings
- new external notification providers
- customer-facing notifications about store domains

This is an operational visibility slice, not a new control plane.

## Core principle

Use existing systems first.

This slice should reuse:

- `notification_outbox`
- store notification settings
- existing merchant notifications page
- existing managed-domain detail page
- existing platform `Domain operations` page
- existing `managed_domain_events`

Do not create a second notification framework just for domains.

## Notification audiences

### Merchant audience

Merchants need notifications for domains they own through Shopindy or have connected to Shopindy.

Relevant domain situations:

- domain pending documents
- domain pending manual review
- domain active
- domain expiring soon
- renewal due
- renewal failed
- grace period entered
- redemption entered
- restore required
- storefront readiness failed
- storefront DNS drift detected
- custom domain lost readiness and identity fallback was restored

### Platform/support audience

Platform operators need support visibility and optional internal alerting for:

- managed domains pending review too long
- managed domains pending DNS or SSL too long
- failed readiness checks
- managed domains stuck in renewal failure
- domains in grace/redemption
- repeated DNS drift or repeated failed rechecks
- BYO domains that never finish verification

This audience is primarily internal UI visibility first.
If internal notifications are added later, they should still follow the same event source.

## Domain event groups

To keep this coherent, group domain notifications into four operational families.

### 1. Acquisition and provisioning

- `managed_domain_pending_documents`
- `managed_domain_pending_review`
- `managed_domain_active`
- `managed_domain_activation_failed`

### 2. Storefront readiness and DNS health

- `managed_domain_pending_dns`
- `managed_domain_pending_ssl`
- `managed_domain_dns_drift_detected`
- `managed_domain_readiness_failed`
- `managed_domain_identity_fallback_restored`
- `external_domain_verification_failed`
- `external_domain_verified`

### 3. Renewal and expiry lifecycle

- `managed_domain_expiring_soon`
- `managed_domain_renewal_due`
- `managed_domain_renewal_failed`
- `managed_domain_grace_period_started`
- `managed_domain_redemption_started`
- `managed_domain_restore_completed`
- `managed_domain_expired`

### 4. Ownership and transfer operations

- `managed_domain_transfer_requested`
- `managed_domain_transfer_completed`
- `managed_domain_transfer_lock_changed`

Not every one of these must produce outbox rows in phase 1, but the event vocabulary should be defined now.

## Merchant notification policy

Merchant notifications should be conservative and useful.

### Notify merchants when action is needed

The first priority set is:

- pending documents
- pending review longer than expected
- expiring soon
- renewal failed
- grace period
- redemption
- DNS drift that affects storefront defaults
- readiness failure that prevents go-live
- identity fallback restored after a custom domain lost readiness

### Informational notifications can be phase-limited

These can be lower priority or initially UI-only:

- domain active
- external domain verified
- transfer lock changed

### Channels

For the first version:

- merchant email via existing notification outbox
- merchant admin UI visibility inside Domains

Do not expand to WhatsApp for domain events unless there is a clear product decision later.

## Store notification settings integration

Domain notifications should plug into the existing merchant notification settings model.

Recommended new store-level toggles:

- `merchant_domain_lifecycle_email_enabled`
- `merchant_domain_dns_email_enabled`

If the existing settings structure prefers grouped keys, keep the existing convention and add the minimum needed keys.

The intent is:

- merchants can opt into/out of domain issue emails
- the system still shows important warnings in admin UI even if email is disabled

UI warnings should not depend on the email toggle.

## Notification outbox integration

This slice should extend the existing outbox model rather than bypassing it.

Recommended additions:

- new `NotificationOutbox::EVENT_*` constants for merchant domain events
- matching notification event catalog definitions
- domain-specific template defaults and merchant-facing copy

Examples:

- `domain_pending_review`
- `domain_expiring_soon`
- `domain_renewal_failed`
- `domain_dns_drift_detected`
- `domain_identity_fallback_restored`

These should remain merchant-audience events.

Platform support visibility should not require `notification_outbox` for v1 of this slice.

## Merchant admin UI

The domain product already has strong page surfaces. This slice should enhance them rather than adding a new area.

### Domains overview

Add domain-health summary blocks for:

- action needed
- expiring soon
- renewal failed
- DNS drift
- fallback currently serving

These should be high-signal, not a noisy dashboard.

### Managed-domain detail page

Add a new section:

- `Alerts & notifications`

Show:

- current actionable warnings
- last notification sent
- whether merchant email is enabled for domain alerts
- short next-step guidance

This page should remain the source of truth for one domain.

### BYO/custom domain detail

Add clearer visibility for:

- verification failed
- DNS mismatch
- readiness pending too long
- whether identity fallback is still serving

Do not add DNS editing here.

## Platform support visibility

This is the other half of the slice.

### Extend the existing `Domain operations` page

Add filters and grouped visibility for:

- pending review too long
- pending DNS too long
- pending SSL too long
- readiness failed
- DNS drift detected
- renewal failed
- grace period
- redemption
- identity fallback restored

### Recommended support fields

For each domain shown in attention lists:

- store
- domain source
- lifecycle status
- readiness status
- last checked
- last notification sent
- current next action
- whether fallback is active

### Recommended support actions

Keep actions operational, not destructive:

- recheck readiness
- reprovision DNS
- open managed-domain detail
- open store notifications settings

Do not add manual registrar override actions in this slice.

## Detection model

This slice depends on state detection, not just UI rendering.

### Merchant warnings should come from current state

Warnings should be derived from:

- `managed_domains.lifecycle_status`
- `managed_domains.is_storefront_ready`
- `managed_domains.failure_reason`
- current readiness evaluation
- storefront-default drift detection
- whether identity fallback is currently primary

### Notification triggering should be deduplicated

The system must avoid spamming repeated notifications on every scheduler run.

Use one or both:

- outbox dedupe keys
- a lightweight “last notified state” tracking field or event marker

My recommendation:

- prefer `managed_domain_events` plus deterministic outbox dedupe keys
- avoid adding new tables unless they become clearly necessary

## Domain drift and fallback rules

Two situations are especially important for merchant trust.

### DNS drift detected

For Shopindy-managed domains:

- if apex/`www` storefront defaults are changed away from the expected target
- and readiness is affected
- merchant should see a warning immediately
- merchant may receive an email if the relevant toggle is enabled

### Identity fallback restored

If a previously live custom domain loses readiness and the store falls back to the identity domain:

- merchant should see this prominently in admin UI
- merchant should receive an email alert
- platform support should see it in the domain operations attention list

This is one of the highest-priority visibility events in the slice.

## Data model guidance

Keep this lightweight.

### Reuse existing tables where possible

- `managed_domain_events`
- `notification_outbox`
- store notification settings

### Additions allowed if needed

Small schema changes are acceptable for:

- new merchant notification settings keys
- optional timestamp fields like `last_domain_alert_sent_at` only if truly necessary

Do not introduce a new “domain alerts” table unless the existing event and outbox model proves insufficient.

## Implementation phases

### Phase 1: Merchant domain alerts

- define domain notification events
- extend notification catalog and template defaults
- add merchant notification toggles
- enqueue merchant outbox rows for the highest-priority domain events
- surface alert summary on Domains overview and managed-domain detail

### Phase 2: Platform support visibility

- extend `Domain operations` page with grouped stuck/risky states
- show fallback-restored and DNS-drift cases
- add filters and attention blocks

### Phase 3: Refinement and dedupe hardening

- tighten repeated-notification suppression
- improve “last notification sent” visibility
- refine copy and severity ordering

## Initial high-priority event set

If implementation needs a narrower first cut, start with:

- `domain_pending_review`
- `domain_expiring_soon`
- `domain_renewal_failed`
- `domain_dns_drift_detected`
- `domain_identity_fallback_restored`

That first set gives the most value without overextending the slice.

## Non-goals

- no customer-facing domain emails
- no new DNS editor features
- no nameserver management
- no DNSSEC controls
- no domain marketplace expansion
- no generic incident-management system

## Suggested spec-to-plan handoff

After approval, the implementation plan should likely break into:

1. domain notification event catalog + toggles
2. merchant outbox enqueue logic for high-priority domain events
3. merchant UI warning surfaces
4. platform `Domain operations` support visibility upgrades
5. focused regression tests around dedupe and fallback alerts
