# Shopindy Managed Domains V2 Design

## Goal

Extend the V1 managed-domain product so Shopindy can operate domains after activation, with full lifecycle controls for Shopindy-managed domains and source-aware post-activation controls for BYO domains.

## V2 summary

V1 ended at:

- buy domain in Shopindy
- connect BYO domain
- activate a live storefront hostname safely through `store_domains`

V2 begins after that activation point.

The product boundary is:

- V2 = lifecycle operations after activation

V2 does not replace the V1 architecture. It extends it while preserving the same separation:

- `managed_domains` = registrar ownership and lifecycle for Shopindy-managed domains
- `store_domains` = storefront runtime truth for every active or connectable hostname

## V2 boundary

V2 must stay source-aware.

### Applies to Shopindy-managed domains

- manual renewal
- auto-renew controls
- renewal reminders
- renewal payment and retry handling
- expiry lifecycle tracking
- grace period handling
- redemption and restore flow
- transfer-out request flow
- transfer lock and unlock controls
- EPP code retrieval
- post-purchase contact updates
- managed-domain operational history

### Applies to BYO domains

- primary-domain switching
- storefront active or inactive status
- verification status and history
- reconnect or reverify flow
- source-aware detail page and support messaging

### Does not apply to BYO domains

- Shopindy renewal billing
- Shopindy-led transfer-out
- registrar lock and unlock
- EPP retrieval
- redemption and restore through Shopindy

This prevents Shopindy from pretending it owns registrar-side operations for domains it does not manage.

## Capability map

V2 should be implemented and communicated in four capability areas.

### 1. Renewal operations

For Shopindy-managed domains:

- manual renewal
- auto-renew toggle
- renewal reminder schedule
- renewal order creation
- renewal payment flow
- renewal success and failure handling
- expiry-date sync back from Aksara

This is the highest-priority V2 capability because it protects active merchant storefronts from accidental expiry.

### 2. Expiry lifecycle management

For Shopindy-managed domains:

- `expiring_soon`
- `renewal_due`
- `renewal_failed`
- `grace_period`
- `redemption`
- `restoring`
- `expired`

This capability owns:

- merchant warnings
- recovery CTAs
- admin visibility
- recovery rules after failed renewals
- restore behavior after missed renewal windows

### 3. Registrar control operations

These controls only apply to Shopindy-managed domains:

- transfer-out request
- lock and unlock
- EPP code retrieval
- post-purchase contact updates
- registrar-side operational audit history

### 4. Post-activation domain operations

This area keeps the merchant experience unified after activation.

For Shopindy-managed domains:

- source-aware detail page
- primary-domain action
- lifecycle timeline
- ownership controls
- support escalation path

For BYO domains:

- source-aware detail page
- verification status and history
- reconnect or reverify action
- primary-domain switching
- remove or reconnect flow

## V2 data model changes

V2 extends the V1 model instead of replacing it.

### Changes to `managed_domains`

Add lifecycle and ownership fields:

- `auto_renew_enabled`
- `transfer_lock_enabled`
- `privacy_enabled`
- `expiry_status`
- `expiring_soon_at`
- `grace_period_ends_at`
- `redemption_ends_at`
- `last_renewed_at`
- `last_renewal_failed_at`
- `last_restored_at`

This table should answer:

- what is the current registrar lifecycle state?
- when does the domain expire?
- is auto-renew enabled?
- is the domain under transfer lock?
- is it in grace, redemption, restoring, or expired state?

### Changes to `managed_domain_orders`

V1 only covered initial purchase. V2 expands this table to cover domain money flows after activation.

Required additions:

- `order_type`
  - `initial_purchase`
  - `renewal`
  - `restore`
- `due_at`
- `completed_at`
- `provider_invoice_reference`

This keeps one commercial table for domain purchase, renewal, and restore actions.

### New table: `managed_domain_billing_cycles`

Purpose:

- renewal schedule
- reminder schedule
- retry tracking
- billing state per renewal cycle

Recommended fields:

- `id`
- `store_id`
- `managed_domain_id`
- `cycle_type`
- `period_start_at`
- `period_end_at`
- `renewal_due_at`
- `reminder_status`
- `billing_status`
- `retry_count`
- `last_retry_at`
- `next_retry_at`
- `closed_at`
- timestamps

This table prevents renewal logic from being hidden inside a few timestamps on `managed_domains`.

### New table: `managed_domain_transfer_requests`

Purpose:

- transfer-out workflow state
- EPP reveal tracking
- support and audit visibility

Recommended fields:

- `id`
- `store_id`
- `managed_domain_id`
- `status`
- `requested_at`
- `approved_at`
- `completed_at`
- `rejected_at`
- `epp_code_revealed_at`
- `notes`
- `payload`
- timestamps

### Deferred table: `managed_domain_dns_records`

Keep this out of early V2 unless merchant-facing DNS editing becomes an explicit requirement.

The current product direction remains storefront-first and opinionated, not a full DNS-management product.

## Lifecycle status model

V2 expands `managed_domains.lifecycle_status` to include:

- `active`
- `expiring_soon`
- `renewal_due`
- `renewal_failed`
- `grace_period`
- `redemption`
- `restoring`
- `transfer_pending`
- `transferred_out`
- `expired`

These states must be written through domain lifecycle services or explicit transition logic, not ad hoc from controllers or views.

## Renewal and expiry flow

Renewal is a scheduled commercial action, not just a button.

### Renewal flow

1. Shopindy detects an upcoming renewal window.
2. Shopindy creates or updates the current `managed_domain_billing_cycles` row.
3. Shopindy notifies the merchant.
4. If auto-renew is enabled, Shopindy attempts renewal billing automatically.
5. If manual renewal is required, the merchant pays inside Shopindy.
6. Shopindy submits renewal to Aksara asynchronously.
7. Shopindy syncs updated expiry data back into `managed_domains`.
8. Shopindy closes the billing cycle.

### Manual renewal flow

1. The merchant sees `expiring_soon` or `renewal_due`.
2. The merchant clicks `Renew now`.
3. Shopindy creates a `managed_domain_orders` row with `order_type = renewal`.
4. Shopindy creates a payment link.
5. After payment succeeds, Shopindy submits renewal to Aksara asynchronously.
6. On success, Shopindy updates:
   - `registration_expires_at`
   - `last_renewed_at`
   - `lifecycle_status = active`
7. On failure, Shopindy updates:
   - `lifecycle_status = renewal_failed`
   - the billing cycle retry state

### Auto-renew flow

1. The merchant enables `auto_renew_enabled`.
2. Before expiry, Shopindy prepares the renewal cycle and attempts billing automatically.
3. If billing succeeds, Shopindy renews the domain with Aksara.
4. If billing fails, Shopindy keeps the merchant informed and moves the domain into `renewal_failed` or `renewal_due`.

Important rule:

- auto-renew means Shopindy will attempt renewal automatically
- auto-renew does not mean renewal is guaranteed

### Grace and redemption behavior

If Aksara exposes grace and redemption states:

- Shopindy must sync them into `managed_domains`
- merchant UI must explain whether the domain is still recoverable
- restore must be treated as a distinct paid action, not merged into normal renewal

### Storefront fallback rule

If a Shopindy-managed primary domain becomes registrar-invalid:

- Shopindy must not keep treating it as a healthy primary forever
- the system should perform a controlled fallback to the identity domain or another valid active domain

This fallback should be driven by lifecycle reconciliation, not by ad hoc UI actions.

## Transfer-out, lock, and EPP flow

These flows apply to Shopindy-managed domains only.

### Transfer-out flow

Transfer-out should be a request workflow, not a one-click action.

Recommended flow:

1. The merchant opens the managed-domain detail page.
2. The merchant requests transfer-out.
3. Shopindy checks transfer eligibility.
4. If eligible, Shopindy creates `managed_domain_transfer_requests`.
5. Shopindy reveals or fetches the EPP code.
6. Shopindy logs the request in `managed_domain_events`.
7. The domain may move into `transfer_pending`.
8. Once transfer is confirmed, `lifecycle_status = transferred_out`.

### Transfer eligibility rules

- the domain must be Shopindy-managed
- the domain must not already be transferred out
- the domain should not be in unresolved renewal failure, grace, or redemption conflict
- transfer lock must be disabled first
- registry restrictions such as recent registration windows must be enforced

### Lock and unlock

Transfer lock should be explicit and default to enabled.

V2 should provide:

- visible lock state on the managed-domain detail page
- unlock action for eligible domains
- re-lock action when appropriate
- event logging in `managed_domain_events`
- sync between Aksara and `managed_domains.transfer_lock_enabled`

### EPP retrieval

EPP code retrieval should be tied to transfer intent.

Recommended flow:

1. The merchant opens the transfer section.
2. The merchant requests transfer-out.
3. If eligible and unlocked, Shopindy fetches the EPP code from Aksara.
4. Shopindy records `epp_code_revealed_at`.
5. Shopindy logs the reveal in `managed_domain_events`.

Preferred UX:

- require an explicit `Reveal code` step after transfer-out intent is confirmed

### Runtime effect of transfer completion

Once transfer-out completes:

- Shopindy should no longer treat the domain as registrar-managed
- the domain should no longer be treated as a trusted managed primary automatically
- storefront fallback behavior should become explicit and controlled

## Merchant admin UX

V2 extends the existing Domains area from V1 instead of creating a second product surface.

The page remains source-aware:

- `Identity domain`
- `Purchased through Shopindy`
- `Connected external domain`

### Domains overview

The overview page should gain lifecycle visibility.

Add:

- expiry summary for Shopindy-managed domains
- warning cards for:
  - `expiring soon`
  - `renewal due`
  - `renewal failed`
  - `grace period`
  - `redemption`
- quick actions:
  - `Renew now`
  - `View issue`
  - `Open managed domain`

### Managed domain detail page

This becomes the main V2 screen for Shopindy-managed domains.

Recommended sections:

- domain identity and source
- current lifecycle status
- expiry and renewal summary
- auto-renew setting
- latest billing and order information
- ownership controls
- support and event history

Expected controls:

- `Renew now`
- `Turn on auto-renew`
- `Retry renewal`
- `Restore domain`
- `Request transfer-out`
- `Reveal EPP code`

### BYO domain detail page

BYO detail stays deliberately lighter.

Show:

- source label
- verification status
- storefront status
- primary-domain action
- reconnect or reverify action
- note that registrar ownership is external

Do not show fake lifecycle controls for BYO domains.

## Background jobs, schedulers, and state transitions

Merchant UI must reflect lifecycle state. It must not be the mechanism that discovers lifecycle state.

### Required scheduled capabilities

- renewal scheduler
- renewal execution jobs
- lifecycle reconciliation job
- reminder scheduler
- transfer and ownership sync jobs where needed

### Suggested job and service shape

- `ScheduleManagedDomainRenewals`
- `SubmitManagedDomainRenewalJob`
- `SyncManagedDomainRenewalStatusJob`
- `SyncManagedDomainLifecycleJob`
- `ManagedDomainLifecycleSyncService`
- `SyncManagedDomainTransferStatusJob`

### Required transition rules

Allowed transitions should include:

- `active -> expiring_soon`
- `expiring_soon -> renewal_due`
- `renewal_due -> active`
- `renewal_due -> renewal_failed`
- `renewal_failed -> grace_period`
- `grace_period -> active`
- `grace_period -> redemption`
- `redemption -> restoring`
- `restoring -> active`
- `redemption -> expired`
- `active -> transfer_pending`
- `transfer_pending -> transferred_out`

Application code should not update lifecycle states freely outside these controlled transitions.

## V2 implementation phases

V2 should remain one design spec and one implementation plan, but it should be executed in phases.

### Phase 1: renewals and expiry lifecycle

Include:

- renewal order types
- renewal billing cycles
- manual `Renew now`
- auto-renew toggle
- renewal scheduler
- renewal submission to Aksara
- expiry sync
- lifecycle states through `expired`
- managed-domain detail renewal UX

### Phase 2: recovery flows

Include:

- restore and redemption recovery
- stronger fallback behavior when a managed primary becomes invalid
- support and admin visibility for recovery states
- clearer merchant warnings and recovery CTAs

### Phase 3: ownership controls

Include:

- transfer-out requests
- lock and unlock
- EPP retrieval
- transfer status sync
- ownership controls in the managed-domain detail page

## Explicit non-goals

V2 does not turn Shopindy into a general DNS platform.

Unless a later spec changes the product boundary, V2 still excludes:

- broad DNS zone editing for all record types
- registrar operations for BYO domains
- domain marketplace expansion beyond the current managed-domain model
- collapsing runtime storefront routing into the registrar lifecycle layer

## Success criteria

V2 is complete when:

- Shopindy-managed domains can be renewed manually or automatically
- expiry and recovery lifecycle states are visible and actionable
- transfer-out, lock, and EPP flows are available for eligible managed domains
- BYO domains remain source-aware without exposing fake registrar controls
- invalid managed primary domains can trigger a controlled storefront fallback
- merchant admin presents one coherent Domains area with source-aware lifecycle controls
