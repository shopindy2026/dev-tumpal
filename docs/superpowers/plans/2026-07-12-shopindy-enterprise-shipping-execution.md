# Shopindy RajaOngkir Enterprise Shipping Execution Implementation Plan

> Execute one task at a time. Before each Laravel or Filament implementation task, use the repository-required version-specific documentation search and inspect sibling conventions. Do not implement a later task while an earlier persistence or lifecycle contract is failing.

**Goal:** Replace managed checkout use of the rate-only RajaOngkir flow with an Enterprise Delivery workflow for JNE, IDExpress, SiCepat, J&T Express, and Ninja Express regular services, then add one-order/one-AWB booking, bulk pickup, official labels, and automatic tracking.

**Architecture:** Preserve immutable checkout snapshots and the existing one-shipment-per-order rule. Introduce short-lived Enterprise quote snapshots, provider execution state on `order_shipments`, auditable operation attempts, aggregate pickup requests, durable label documents, and tracking events. Keep warehouse fulfillment separate from provider delivery state. Treat every state-changing provider call as fallible and never automatically repeat an ambiguously accepted create-order request.

**Tech stack:** Laravel 12, Filament v5, Livewire v4, Inertia React TypeScript storefront, queued jobs, scheduler, Laravel HTTP client, S3-compatible storage, PHPUnit, RajaOngkir/Komerce Enterprise Shipping Delivery API.

**Design source:** `docs/superpowers/specs/2026-07-12-rajaongkir-enterprise-shipping-execution-design.md`

---

## Planned file structure

### Configuration and provider boundary

- Modify `config/services.php`
- Modify `.env.example`
- Create `app/Contracts/ManagedShippingGateway.php`
- Create `app/Data/ManagedShipping/*` value objects only if consistent with repository conventions; otherwise use documented array shapes
- Create `app/Services/RajaOngkirEnterpriseApiClient.php`
- Create `app/Services/RajaOngkirEnterpriseShippingGateway.php`
- Create `app/Services/EnterpriseCourierCapabilityService.php`
- Create `app/Services/EnterpriseShippingInsurancePolicyService.php`
- Create `app/Services/EnterpriseShippingStatusTranslator.php`

### Persistence

- Create `database/migrations/2026_07_12_000100_add_enterprise_fields_to_store_shipping_settings.php`
- Create `database/migrations/2026_07_12_000200_create_shipping_quote_snapshots_table.php`
- Create `database/migrations/2026_07_12_000300_add_enterprise_fields_to_order_shipping_lines.php`
- Create `database/migrations/2026_07_12_000400_add_shipping_snapshots_to_order_items.php`
- Create `database/migrations/2026_07_12_000500_add_enterprise_execution_fields_to_order_shipments.php`
- Create `database/migrations/2026_07_12_000600_create_shipment_provider_attempts_table.php`
- Create `database/migrations/2026_07_12_000700_create_shipping_pickup_requests_tables.php`
- Create `database/migrations/2026_07_12_000800_create_shipment_label_documents_tables.php`
- Create `database/migrations/2026_07_12_000900_create_shipment_tracking_events_table.php`
- Create `app/Models/ShippingQuoteSnapshot.php`
- Create `app/Models/ShipmentProviderAttempt.php`
- Create `app/Models/ShippingPickupRequest.php`
- Create `app/Models/ShippingPickupRequestItem.php`
- Create `app/Models/ShipmentLabelDocument.php`
- Create `app/Models/ShipmentTrackingEvent.php`
- Modify `app/Models/StoreShippingSetting.php`
- Modify `app/Models/OrderShippingLine.php`
- Modify `app/Models/OrderItem.php`
- Modify `app/Models/OrderShipment.php`
- Modify `app/Models/Order.php`

### Enterprise origin, destination, and checkout

- Create `app/Services/EnterpriseShippingDestinationService.php`
- Create `app/Services/EnterpriseShippingQuoteService.php`
- Create `app/Services/EnterpriseShippingQuoteSelectionService.php`
- Modify `app/Services/StoreShippingReadinessService.php`
- Modify `app/Services/StoreShippingSettingsService.php`
- Modify `app/Http/Controllers/Admin/ShippingSettingsController.php`
- Modify `app/Http/Controllers/Storefront/CheckoutShippingController.php`
- Modify `app/Services/CheckoutShippingSelectionService.php`
- Modify `app/Services/CheckoutSubmitService.php`
- Modify `app/Support/StorefrontCart.php` if item-value/package fingerprint support is needed
- Modify `app/Http/Controllers/Storefront/CheckoutController.php`
- Modify `resources/js/storefront/shared/types/checkout.ts`
- Modify `resources/js/storefront/shared/components/checkout/CheckoutPage.tsx`
- Modify relevant shipping-origin and shipping-test Filament pages/views

### Shipment execution

- Create `app/Services/EnterpriseShipmentBookingService.php`
- Create `app/Services/EnterprisePickupService.php`
- Create `app/Services/EnterpriseShipmentLabelService.php`
- Create `app/Services/EnterpriseShipmentTrackingService.php`
- Create `app/Services/EnterpriseShipmentCancellationService.php`
- Create `app/Services/EnterpriseShipmentReconciliationService.php`
- Create `app/Jobs/BookEnterpriseShipmentJob.php`
- Create `app/Jobs/CoordinateEnterprisePickupRequestJob.php`
- Create `app/Jobs/RequestEnterprisePickupJob.php`
- Create `app/Jobs/GenerateEnterpriseShippingLabelJob.php`
- Create `app/Jobs/SyncEnterpriseShipmentDetailJob.php`
- Create `app/Jobs/SyncEnterpriseShipmentTrackingJob.php`
- Create `app/Jobs/CancelEnterpriseShipmentJob.php`

### Webhook and scheduling

- Create `app/Http/Controllers/RajaOngkirEnterpriseWebhookController.php`
- Create `app/Jobs/ProcessEnterpriseShippingWebhookJob.php`
- Create `app/Services/ReceiveEnterpriseShippingWebhookService.php`
- Create `app/Services/ProcessEnterpriseShippingWebhookService.php`
- Modify `routes/web.php`
- Modify `routes/console.php`
- Modify webhook event processing only where reuse is clean; do not couple shipping events to payment translators

### Merchant and customer UI

- Modify `app/Filament/Pages/Deliveries.php`
- Modify `app/Filament/Pages/DeliveryDetail.php`
- Modify `app/Filament/Widgets/DeliveryOverviewStats.php`
- Modify `resources/views/filament/pages/deliveries.blade.php`
- Modify `resources/views/filament/pages/delivery-detail.blade.php`
- Modify `app/Http/Controllers/Admin/OrderOperationsController.php`
- Modify `app/Http/Controllers/Storefront/StorefrontController.php`
- Modify `resources/js/storefront/shared/types/order.ts`
- Modify customer order/tracking React components
- Modify `app/Services/MerchantDeliveryOperationsService.php`
- Modify `app/Services/MerchantFulfillmentService.php` only to coordinate managed shipment truth without breaking manual fulfillment

### Tests

- Create `tests/Feature/RajaOngkirEnterpriseGatewayTest.php`
- Create `tests/Feature/EnterpriseShippingPersistenceTest.php`
- Create `tests/Feature/EnterpriseShippingCheckoutTest.php`
- Create `tests/Feature/EnterpriseShipmentBookingTest.php`
- Create `tests/Feature/EnterprisePickupAndAwbTest.php`
- Create `tests/Feature/EnterpriseShippingLabelTest.php`
- Create `tests/Feature/EnterpriseShipmentTrackingTest.php`
- Create `tests/Feature/EnterpriseShippingWebhookTest.php`
- Create `tests/Feature/EnterpriseShippingCancellationTest.php`
- Create `tests/Feature/EnterpriseDeliveryUiTest.php`
- Update existing M7 checkout, delivery, printing, customer tracking, authorization, and notification tests

---

## Task 1: Lock provider configuration, courier capabilities, and normalized contracts

**Files:**

- Modify `config/services.php`
- Modify `.env.example`
- Create `app/Contracts/ManagedShippingGateway.php`
- Create `app/Services/RajaOngkirEnterpriseApiClient.php`
- Create `app/Services/RajaOngkirEnterpriseShippingGateway.php`
- Create `app/Services/EnterpriseCourierCapabilityService.php`
- Create `app/Services/EnterpriseShippingInsurancePolicyService.php`
- Create `app/Services/EnterpriseShippingStatusTranslator.php`
- Create `tests/Feature/RajaOngkirEnterpriseGatewayTest.php`

- [ ] Search Laravel HTTP client, retry, timeout, fake, and container binding documentation for the installed versions.
- [ ] Write failing contract tests using `Http::fake()` for destination, calculate, create order, detail, cancel, pickup, label, and AWB history.
- [ ] Add separate Enterprise sandbox/production URL and API key configuration; retain the existing Shipping Cost configuration temporarily for legacy compatibility.
- [ ] Normalize the five couriers using actual sandbox payload codes. Keep UI labels separate from provider codes.
- [ ] Normalize rate categories and reject everything except regular services.
- [ ] Lock the provider customer-payable amount and mandatory-insurance rules from confirmed sandbox/API behavior; filter a service when required insurance cannot be calculated safely.
- [ ] Implement and test one canonical mapper for grams/kilograms, millimetres/provider dimensions, prepaid item value, discounts, insurance, and provider grand total.
- [ ] Implement one API client that attaches `x-api-key`, JSON/form behavior required per endpoint, bounded connect/request timeouts, and sanitized exceptions.
- [ ] Do not add generic automatic retries to state-changing methods.
- [ ] Implement gateway methods with complete PHPDoc array shapes or value objects.
- [ ] Implement status translation that retains unknown provider values.
- [ ] Bind the contract in an existing application service provider.
- [ ] Run the gateway test.

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/RajaOngkirEnterpriseGatewayTest.php
```

Acceptance:

- no provider secret appears in logs, exceptions, or responses;
- only the five approved courier codes can pass capability filtering;
- all endpoint responses normalize into stable application contracts;
- state-changing calls have no blind retry.

## Task 2: Add Enterprise shipping persistence and state helpers

**Files:**

- Create migrations `000100` through `000900` listed above
- Create new models and factories
- Modify `StoreShippingSetting`, `OrderShippingLine`, `OrderItem`, `OrderShipment`, and `Order`
- Create `tests/Feature/EnterpriseShippingPersistenceTest.php`

- [ ] Write failing schema, cast, relationship, uniqueness, and store-scope tests.
- [ ] Add Enterprise origin fields without deleting legacy origin data.
- [ ] Create `shipping_quote_snapshots` with UUID quote key, expiry, cart fingerprint, request/response snapshots, and consume timestamp.
- [ ] Extend order shipping snapshots with quote/rate and Enterprise financial fields.
- [ ] Add immutable order-item SKU, unit weight, and dimension snapshots required for post-payment provider booking.
- [ ] Resolve positive variant weight before product weight and retain product dimensions until variant dimensions exist.
- [ ] Keep canonical values as integer grams, millimetres, and IDR amounts; store submitted provider unit snapshots separately where necessary.
- [ ] Extend the existing one-to-one shipment table with booking, pickup, AWB, delivery, financial, provider, and sync fields.
- [ ] Add timestamps to `order_shipments` conservatively while preserving existing rows.
- [ ] Create provider attempts, pickup aggregate/item, label document/item, and tracking event tables.
- [ ] Add composite unique keys for provider order numbers, AWBs, tracking events, and document memberships.
- [ ] Add model constants/helpers for allowed statuses and terminal states.
- [ ] Add relationships without changing the existing unique shipment-to-order relationship.
- [ ] Run migrations against the test database and the persistence test.

Run:

```bash
vendor/bin/sail artisan test --compact tests/Feature/EnterpriseShippingPersistenceTest.php
```

Acceptance:

- one order still cannot have multiple shipments;
- one shipment cannot acquire duplicate provider order numbers or AWBs;
- bulk pickup is represented as one aggregate with per-shipment results;
- legacy shipment rows remain readable and manual.

## Task 3: Replace managed origin and destination identity with Enterprise-ready resolution

**Files:**

- Create `app/Services/EnterpriseShippingDestinationService.php`
- Modify shipping settings services/controller/pages/views
- Modify `StoreShippingReadinessService.php`
- Update `tests/Feature/ShippingSettingsAndCheckoutTest.php`
- Add Enterprise-specific readiness cases to `EnterpriseShippingCheckoutTest.php`

- [ ] Write failing tests for Enterprise origin destination ID, coordinates, raw snapshot, hierarchical display fields, and tamper rejection.
- [ ] Add Enterprise origin search/selection UI inside the existing Filament shipping settings shell.
- [ ] Preserve merchant contact and street-address fields.
- [ ] Add and validate the shipper email required by Enterprise create-order.
- [ ] Require coordinates only according to the confirmed Enterprise contract, but store them in normalized columns.
- [ ] Replace browser-trusted origin names/IDs with server-resolved provider data.
- [ ] Reset successful rate readiness when origin/provider environment changes.
- [ ] Make readiness require a successful Enterprise test that returns at least one approved regular service.
- [ ] Ensure an empty successful provider response is not recorded as shipping-ready.
- [ ] Keep legacy origin display during rollout, but mark it insufficient for Enterprise execution.
- [ ] Run shipping settings/readiness tests.

Acceptance:

- a merchant cannot forge a mismatched location hierarchy;
- Enterprise checkout remains disabled until Enterprise origin identity is valid;
- readiness is false without an approved live rate.

## Task 4: Implement secure Enterprise quote snapshots and customer checkout

**Files:**

- Create quote services
- Modify checkout controllers/services/cart support
- Modify checkout TypeScript types and UI
- Create `tests/Feature/EnterpriseShippingCheckoutTest.php`
- Update `tests/Feature/ShippingSettingsAndCheckoutTest.php`
- Update checkout/payment regression tests that fake the old rate endpoint

- [ ] Write failing tests for approved courier filtering, category filtering, route-specific absence, quote expiry, cart changes, cross-store quote use, forged rate keys, and provider outage.
- [ ] Change storefront destination search to Enterprise destination search and return opaque destination tokens.
- [ ] Store destination resolutions in Redis using unguessable store-and-session-scoped tokens with a short TTL.
- [ ] Calculate weight and item value only from server cart truth.
- [ ] Block managed delivery when the confirmed create-order contract requires item measurements that the cart cannot snapshot truthfully.
- [ ] Build a deterministic cart fingerprint including destination and origin identities.
- [ ] Call Enterprise Calculate and reject nonregular/unapproved/malformed rates.
- [ ] Persist quote snapshots and return display-safe `quote_key` plus `rate_key` values.
- [ ] Snapshot the normalized customer-payable shipping amount and any mandatory insurance policy/version; never apply provider cashback implicitly.
- [ ] Update checkout UI to clear rate selection after destination/cart changes and show truthful empty/error/loading states.
- [ ] Change final checkout validation to accept quote/rate keys rather than courier/service/raw destination payload as authority.
- [ ] Revalidate or recalculate expired/materially changed quotes.
- [ ] Consume quote and create order/shipping/address snapshots in one DB transaction.
- [ ] Write resolved SKU, unit weight, and dimension snapshots on every new order item.
- [ ] Preserve customer shipping total and all provider financial fields separately.
- [ ] Confirm no old Shipping Cost courier can appear in managed checkout.
- [ ] Run Enterprise checkout and affected payment/discount tests.

Acceptance:

- checkout shows only live regular services from JNE, IDExpress, SiCepat, J&T, and Ninja;
- customer cannot forge destination, service, or shipping price;
- final order contains enough immutable data for later provider booking;
- checkout blocks rather than fabricating rates when provider calculation fails.

## Task 5: Implement single-order provider booking with ambiguous-failure protection

**Files:**

- Create `EnterpriseShipmentBookingService.php`
- Create `BookEnterpriseShipmentJob.php`
- Modify merchant fulfillment coordination as needed
- Create `tests/Feature/EnterpriseShipmentBookingTest.php`

- [ ] Write failing eligibility tests: paid, open, packed, managed snapshot, approved courier, no existing booking, valid origin/destination/package.
- [ ] Write payload tests proving order/item/address/shipping snapshots are used instead of mutable product/customer data.
- [ ] Persist a provider attempt before the HTTP call.
- [ ] Configure state-changing booking jobs for no blind framework retry; all retries must be explicitly classified by the application service.
- [ ] Use locks/compare-and-set transitions to prevent concurrent duplicate booking.
- [ ] Persist provider order ID/number and provider financial results on success.
- [ ] Persist structured rejection on definite provider errors.
- [ ] Mark timeout/connection-after-send outcomes `unknown` and prevent automatic redispatch.
- [ ] Add read-only reconciliation when a provider reference exists.
- [ ] Ensure insufficient provider balance produces a safe merchant message and an operationally specific attempt record.
- [ ] Verify managed AWB cannot be manually overwritten.
- [ ] Run booking tests.

Acceptance:

- repeated clicks/jobs create at most one provider delivery order;
- ambiguous create-order outcomes cannot silently cause a second balance deduction;
- booking success does not prematurely mark the Shopindy order shipped.

## Task 6: Implement single and bulk pickup orchestration with one AWB per order

**Files:**

- Create `EnterprisePickupService.php`
- Create pickup coordinator/request jobs
- Modify admin controller/routes for pickup request creation
- Create `tests/Feature/EnterprisePickupAndAwbTest.php`

- [ ] Write failing tests for one order, many orders, mixed eligibility, partial booking failure, partial pickup failure, duplicate request, schedule cutoff, vehicle validation, and tenant tampering.
- [ ] Create pickup aggregate/items from a fully revalidated merchant selection.
- [ ] Require one store, provider environment, and origin per aggregate.
- [ ] Book each shipment independently through the booking service/job.
- [ ] Dispatch pickup only after item bookings reach terminal states.
- [ ] Group by courier if sandbox certification shows mixed-courier pickup is unsupported.
- [ ] Persist every per-order pickup result.
- [ ] Save provider AWB to `awb_number` and mirror it to legacy tracking display fields.
- [ ] Never request pickup twice for a successful item.
- [ ] Make failed items retryable without repeating successful items.
- [ ] Compute aggregate `completed`, `partially_failed`, or `failed` status.
- [ ] Run pickup/AWB tests.

Acceptance:

- selecting ten orders can yield up to ten shipments and ten AWBs, never multiple AWBs for one order;
- successful orders survive failures of other selected orders;
- provider responses are matched to the correct store shipment.

## Task 7: Generate, validate, store, and print official courier labels

**Files:**

- Create `EnterpriseShipmentLabelService.php`
- Create label job
- Extend storage service or create a narrowly scoped shipping document storage service
- Add authorized label download/print route
- Create `tests/Feature/EnterpriseShippingLabelTest.php`
- Update `MerchantFulfillmentPrintingTest.php`

- [ ] Write failing tests for eligibility, single label, bulk label, invalid Base64, non-PDF payload, oversized payload, storage failure, cross-store access, and re-download without provider call.
- [ ] Generate labels only for provider-eligible pickup/AWB items.
- [ ] Use a provider bulk label request for compatible batches.
- [ ] Strictly decode and validate PDF content.
- [ ] Store under `s/{store_id}/shipping/labels/...` on configured durable storage.
- [ ] Persist hash, provider path, page format, included provider order numbers, and shipment associations.
- [ ] Never expose raw storage or provider paths without authorization.
- [ ] Re-download stored content instead of regenerating.
- [ ] Preserve and rename the existing internal address label action clearly.
- [ ] Run label and existing printing tests.

Acceptance:

- official label is distinguishable from internal address label;
- a merchant can print one or a batch securely;
- a provider label is not regenerated on every download.

## Task 8: Add provider detail reconciliation, AWB history, delivery states, and cancellation

**Files:**

- Create tracking, reconciliation, and cancellation services/jobs
- Modify shipment status helpers
- Modify `routes/console.php`
- Create tracking and cancellation tests

- [ ] Write failing tests for detail sync, AWB discovery, tracking deduplication, out-of-order history, unknown provider statuses, delivered/returned states, and stale jobs.
- [ ] Implement normalized provider status mapping while retaining raw status.
- [ ] Import AWB history idempotently.
- [ ] Project provider pickup/in-transit truth to existing fulfillment `shipped` only at physical handoff or later.
- [ ] Do not mutate payment or order totals during tracking sync.
- [ ] Add safe detail and tracking dispatchers with overlap protection and terminal-state stopping rules.
- [ ] Write cancellation tests for eligible, ineligible, successful, rejected, and ambiguous cancellation.
- [ ] Keep provider cancellation distinct from Shopindy commerce-order cancellation.
- [ ] Record provider refund/cost metadata without inventing local merchant financial settlement.
- [ ] Run tracking/cancellation and order regression tests.

Acceptance:

- customer/merchant state is recoverable without webhooks;
- duplicate polling never duplicates tracking events;
- provider terminal state cannot be regressed by stale data.

## Task 9: Add a durable, authenticated shipping webhook inbox

**Files:**

- Create webhook controller, receiver, processor, and job
- Modify `routes/web.php`
- Reuse `WebhookEvent` where appropriate
- Create `tests/Feature/EnterpriseShippingWebhookTest.php`

- [ ] Confirm the provider's production webhook authentication contract before enabling state changes.
- [ ] If no strong authenticity mechanism is available, implement the endpoint behind a disabled flag and rely on polling; document the blocker in configuration and tests.
- [ ] Write failing tests for invalid authentication, valid receipt, duplicate payload, unknown shipment, cross-environment reference, out-of-order status, queue dispatch, and processing failure.
- [ ] Store inbox event before processing and return quickly.
- [ ] Add a narrowly scoped CSRF exemption and webhook-specific throttle consistent with existing payment/Resend webhook routes.
- [ ] Generate stable deduplication keys from confirmed provider fields.
- [ ] Resolve shipment only by environment plus provider order number/AWB.
- [ ] Process through the same status translator and transition services used by polling.
- [ ] Preserve unknown statuses without destructive projection.
- [ ] Keep shipping webhook processing separate from Xendit payment translation.
- [ ] Run webhook tests.

Acceptance:

- unauthenticated payloads cannot change shipment state;
- duplicate/out-of-order events are harmless;
- polling remains authoritative recovery.

## Task 10: Build merchant Delivery UI for single and bulk execution

**Files:**

- Modify Delivery Filament pages/widget/views
- Modify merchant delivery service and admin order operations controller/routes
- Create `tests/Feature/EnterpriseDeliveryUiTest.php`
- Update `MerchantDeliveryModuleTest.php`

- [ ] Read the Filament consistency standard and search installed Filament documentation for table bulk actions, action modals/wizards, polling, notifications, and file responses.
- [ ] Write UI contract tests before changing the page.
- [ ] Add managed booking, pickup, AWB, label, delivery, and last-sync columns/badges without removing existing fulfillment truth.
- [ ] Add Ready to book, Booking issue, Pickup issue, Label ready, In transit, and Delivered quick views.
- [ ] Build the single-order action with pickup schedule and server-computed eligibility.
- [ ] Build bulk selection with included/excluded preview and exact reasons.
- [ ] Show asynchronous per-order progress and partial failures.
- [ ] Add authorized print/download, refresh, and provider-cancel actions.
- [ ] Keep manual tracking/internal label visually secondary for managed shipments and available for legacy/manual shipments.
- [ ] Re-resolve every Livewire/public ID through current store scope.
- [ ] Run delivery UI, tenant-tampering, and existing fulfillment tests.

Acceptance:

- merchant sees only actions valid for the current state;
- one action hides create-order/pickup complexity without hiding partial failures;
- bulk execution never broadens access or loses per-order truth.

## Task 11: Add customer shipment tracking and notifications

**Files:**

- Modify storefront order serializers/types/components
- Modify customer account and guest tracking controllers as needed
- Modify notification enqueue/service/templates only for approved event copy
- Update customer tracking and notification tests

- [ ] Write failing tests for AWB visibility, delivery state, ordered timeline, terminal state, guest authorization, and hidden internal data.
- [ ] Serialize selected courier/service, AWB, normalized status, safe live tracking URL, events, and last update.
- [ ] Render a compact chronological delivery timeline on authenticated and guest order status pages.
- [ ] Keep provider payloads, platform balance, internal errors, and merchant notes private.
- [ ] Enqueue idempotent notifications for selected material transitions.
- [ ] Ensure notification outbox retries cannot duplicate a transition notification.
- [ ] Run customer account, guest tracking, and notification tests.

Acceptance:

- customer and merchant derive status from the same shipment/tracking records;
- no tenant/customer data leaks through order number or AWB enumeration.

## Task 12: Certification, rollout controls, regression, and operational handoff

**Files:**

- Add/modify feature flag configuration
- Update production readiness documentation only if explicitly included in the implementation task
- Update all affected tests

- [ ] Add global, environment, per-store, per-courier, webhook, and bulk feature controls.
- [ ] Build a sandbox certification checklist for each of JNE, IDExpress, SiCepat, J&T, and Ninja.
- [ ] For each courier, verify destination, calculate, create, pickup, AWB, label, detail, tracking, and cancellation behavior.
- [ ] Confirm whether mixed-courier pickup batches work; configure automatic grouping if not.
- [ ] Confirm exact webhook authentication, rate limits, status dictionary, and ambiguous booking recovery with provider support.
- [ ] Add operational metrics/logging and stuck-shipment queries.
- [ ] Test low provider balance, provider outage, queue retry, storage outage, stale webhook, duplicate merchant click, and partial bulk failure.
- [ ] Verify legacy Shipping Cost orders, manual tracking, internal labels, order detail, payment, discounts, returns, and notifications remain functional.
- [ ] Run focused tests, then request approval before running the full suite if repository workflow still requires that distinction.
- [ ] Run Pint on changed PHP files.
- [ ] Roll out to one internal/test store, then one production pilot, then enable certified couriers incrementally.

Focused verification set:

```bash
vendor/bin/sail artisan test --compact \
  tests/Feature/RajaOngkirEnterpriseGatewayTest.php \
  tests/Feature/EnterpriseShippingPersistenceTest.php \
  tests/Feature/EnterpriseShippingCheckoutTest.php \
  tests/Feature/EnterpriseShipmentBookingTest.php \
  tests/Feature/EnterprisePickupAndAwbTest.php \
  tests/Feature/EnterpriseShippingLabelTest.php \
  tests/Feature/EnterpriseShipmentTrackingTest.php \
  tests/Feature/EnterpriseShippingWebhookTest.php \
  tests/Feature/EnterpriseShippingCancellationTest.php \
  tests/Feature/EnterpriseDeliveryUiTest.php \
  tests/Feature/ShippingSettingsAndCheckoutTest.php \
  tests/Feature/MerchantDeliveryModuleTest.php \
  tests/Feature/MerchantFulfillmentPrintingTest.php \
  tests/Feature/CustomerAccountGuestTrackingTest.php
```

Formatting:

```bash
vendor/bin/sail bin pint --dirty --format agent
```

Final acceptance:

- all locked scope decisions in the design are implemented;
- the five couriers are enabled only after end-to-end sandbox certification;
- no create-order ambiguity can automatically produce a duplicate booking;
- one order remains one shipment and one AWB;
- bulk operations preserve per-order recovery;
- customer checkout, merchant execution, label printing, and tracking agree on the same immutable snapshots and provider state;
- unsupported couriers and service categories never appear in managed checkout.
