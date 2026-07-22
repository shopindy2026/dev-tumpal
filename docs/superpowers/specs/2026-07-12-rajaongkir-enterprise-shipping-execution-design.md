# Shopindy RajaOngkir Enterprise Shipping Execution Design

## Goal

Upgrade Shopindy shipping from rate calculation plus manual fulfillment into a managed delivery workflow backed by RajaOngkir/Komerce Enterprise Shipping Delivery.

The completed merchant experience should be:

1. the customer enters a provider-resolved delivery destination;
2. checkout shows only approved, currently available Enterprise regular services;
3. the customer pays for the selected service;
4. the merchant packs one Shopindy order as one shipment;
5. the merchant generates an AWB and requests pickup through one Shopindy action;
6. Shopindy creates the provider delivery order and pickup request behind the scenes;
7. Shopindy stores the provider AWB and official courier label;
8. provider events and reconciliation jobs update tracking automatically;
9. the merchant and customer see the same durable shipment truth.

This design extends the accepted M7 shipping and fulfillment foundation. It does not replace order, payment, inventory, or snapshot architecture.

## Locked product decisions

### Managed courier allowlist

Only these Enterprise Delivery couriers may be shown at checkout:

- JNE
- IDExpress
- SiCepat
- J&T Express
- Ninja Express

Provider codes must be normalized from actual Enterprise sandbox responses before production. UI labels must not be used as API identifiers.

### Service scope

- regular domestic delivery only;
- no GoSend;
- no cargo;
- no instant or same-day delivery;
- no international delivery;
- no SAP Express;
- no Lion Parcel;
- no courier merely supported by the separate Shipping Cost API.

### Shipment cardinality

- one Shopindy order has one shipment;
- one shipment has at most one provider delivery order;
- one shipment has at most one AWB;
- bulk AWB generation means one AWB per selected order;
- one pickup request may contain many shipments;
- multiple AWBs for one order and partial fulfillment remain out of scope.

### Merchant interaction

The merchant-facing primary action is `Generate AWB & request pickup`.

Create-order, pickup, label, and reconciliation calls remain separate internally so partial failures can be recovered without duplicating successful provider work.

### Customer selection truth

The merchant must fulfill the courier and service selected and paid for by the customer. Changing courier after payment is not part of this release.

### Fulfillment and delivery are separate state machines

Existing fulfillment status remains warehouse truth:

- `unfulfilled`
- `packed`
- `shipped`

Provider booking, pickup, and delivery status must not be collapsed into that three-state field.

### Manual fallback

Manual tracking and the internal address label remain available for legacy orders and explicitly manual shipments. They must not silently overwrite provider-owned AWB or label data.

## Terminology

### Shopindy order

The commercial customer order containing products, totals, payment, inventory, and immutable checkout snapshots.

### Shipping quote

A short-lived server-side record of rates returned by Enterprise Delivery Calculate for a specific store, cart fingerprint, origin, destination, weight, item value, and provider environment.

### Order shipping line

The immutable customer-selected courier/service/price snapshot written when checkout creates the Shopindy order.

### Shipment

Shopindy's operational one-to-one fulfillment record for an order.

### Provider delivery order

The external order created in RajaOngkir/Komerce so a courier can accept and transport the package.

### Pickup request

A request for the courier network to collect one or more booked provider delivery orders from the configured merchant origin.

### AWB

The provider-issued airway bill used for the official courier label and tracking.

## Scope boundary

### In scope

- Enterprise destination resolution for origin and checkout;
- Enterprise Delivery Calculate rates;
- approved-courier and regular-service filtering;
- durable, expiring checkout quote snapshots;
- create provider delivery order;
- single-order and bulk pickup requests;
- one provider AWB per Shopindy order;
- official courier PDF label generation and durable storage;
- single and bulk label printing;
- provider detail reconciliation;
- AWB tracking history;
- delivery webhooks when they can be authenticated safely;
- scheduled polling as the required recovery path;
- provider delivery cancellation before handoff;
- merchant and customer delivery timelines;
- operational audit and failure visibility.

### Out of scope

- multiple shipments or AWBs per order;
- splitting items between packages;
- merchant courier switching after checkout;
- cargo, instant, same-day, or international services;
- GoSend, SAP, Lion, and rate-only couriers;
- cash on delivery;
- return pickup and reverse logistics;
- provider balance top-up automation;
- platform shipping subsidy or shipping margin rules;
- warehouse picking waves;
- automatic package optimization;
- courier SLA guarantees.

## Architecture overview

```text
Merchant shipping origin
        |
        v
Enterprise destination identity + coordinates
        |
Customer cart + destination + item value
        |
        v
Enterprise Delivery Calculate
        |
        v
Server-side quote snapshot
        |
Customer selects approved rate
        |
Final server validation/recalculation
        |
        v
Shopindy order + shipping/address snapshots
        |
Payment confirmed -> merchant packs
        |
        v
Provider delivery order -> pickup request -> AWB -> official label
        |
        v
Webhook + detail polling + AWB history polling
        |
        v
Merchant Delivery UI + customer tracking UI
```

## Provider integration boundary

### Separate provider services

The existing Shipping Cost integration and the new Enterprise Shipping Delivery integration use different credentials, base URLs, destination identities, request shapes, and commercial behavior.

Create a provider-neutral contract for managed delivery execution. RajaOngkir/Komerce is the first implementation.

Suggested contract responsibilities:

- search Enterprise destinations;
- calculate Enterprise delivery quotes;
- create delivery order;
- retrieve delivery order detail;
- cancel delivery order;
- request pickup;
- generate label;
- retrieve AWB history.

Controllers, Filament pages, jobs, and checkout services must depend on the contract or application services, not raw HTTP endpoints.

### Credentials and environments

Use separate configuration from the current `services.rajaongkir` Shipping Cost configuration:

- sandbox base URL;
- production base URL;
- Enterprise Shipping Delivery API key;
- environment selector;
- approved courier codes;
- quote TTL;
- request timeout;
- reconciliation cadence;
- label storage disk;
- optional webhook verification secret or documented verification configuration.

The Enterprise key is platform infrastructure and must never be sent to merchants or storefront clients.

### Required Enterprise endpoints

- destination search;
- delivery calculate;
- store/create order;
- order detail;
- cancel order;
- pickup request;
- print label;
- AWB history.

Endpoint paths must be isolated inside the provider gateway because provider documentation and naming may change.

## Courier capability policy

Shopindy must use both an allowlist and a live result check.

A checkout service is selectable only when all are true:

1. it is returned by Enterprise Delivery Calculate for the current request;
2. its normalized courier code is in the five-courier allowlist;
3. its normalized category is `regular`;
4. it has the fields required to create the provider delivery order;
5. its shipping cost is positive and its currency is IDR;
6. it is not marked unavailable by provider data;
7. the current provider environment has passed Shopindy certification for that courier.

The allowlist must be configuration-backed, but production enablement must be controlled by a code-owned capability map tested in sandbox. Merchant input cannot expand it.

## Destination and origin identity

### Why the current identity is insufficient

The current M7 flow uses Shipping Cost API destination IDs. Enterprise Delivery uses its own tariff destination search and may require origin/destination pinpoints. IDs from the two APIs must not be assumed interchangeable.

### Store origin additions

Extend `store_shipping_settings` with:

- `delivery_provider_code` default `rajaongkir_delivery`;
- `origin_email` nullable until Enterprise setup is completed;
- `delivery_origin_destination_id` nullable;
- `delivery_origin_label` nullable;
- `delivery_origin_latitude` nullable decimal;
- `delivery_origin_longitude` nullable decimal;
- `delivery_origin_payload_json` nullable;
- `enterprise_delivery_enabled` default false;
- `enterprise_certified_at` nullable;

Existing structured province/city/district/subdistrict fields remain useful for display and legacy data, but Enterprise readiness requires the Enterprise destination identity and coordinates required by the provider workflow.

### Customer destination snapshot

The normalized checkout destination must preserve:

- provider code;
- Enterprise receiver destination ID;
- display label;
- province/city/district/subdistrict names when returned;
- postal code;
- latitude and longitude or normalized pinpoint;
- raw provider result snapshot.

The free-form street address remains customer input. The provider destination identity must come from a server-returned search result.

Destination search results should be stored in Redis under an unguessable token scoped to store and storefront session, with a short TTL. The browser receives only the token and display-safe label. A missing, expired, wrong-store, or wrong-session token is rejected and must be resolved again.

### Server trust boundary

Hidden browser JSON is not authoritative. The storefront submits an opaque destination token. The server resolves the token to a cached or persisted destination snapshot owned by the current store/session and rejects arbitrary destination payloads.

## Shipping quote lifecycle

### New table: `shipping_quote_snapshots`

Purpose:

- bind displayed rates to a store, cart, destination, and provider environment;
- prevent browser price or capability manipulation;
- preserve enough context for checkout validation and debugging;
- make quote expiration explicit.

Recommended fields:

- `id`
- `store_id`
- `quote_key` UUID, globally unique
- `provider_code`
- `provider_environment`
- `cart_fingerprint`
- `origin_payload_json`
- `destination_payload_json`
- `package_payload_json`
- `item_value_amount`
- `currency`
- `rates_payload_json`
- `provider_request_json`
- `provider_response_json`
- `quoted_at`
- `expires_at`
- `consumed_at` nullable
- timestamps

Indexes:

- unique `quote_key`;
- `store_id, expires_at`;
- `store_id, cart_fingerprint`.

### Quote rules

- quote TTL should default to 10 minutes and be configurable;
- rate search returns an opaque `quote_key` and opaque `rate_key` per normalized rate;
- raw provider payload is never accepted back from the browser as truth;
- final checkout recalculates or revalidates when the quote is expired or materially changed;
- cart fingerprint includes variant IDs, quantities, unit prices, weights, subtotal after discounts relevant to item value, destination identity, and origin identity;
- a quote cannot be consumed by another store;
- a changed cart invalidates the quote;
- a quote can produce at most one Shopindy order;
- checkout order creation and quote consumption occur in the same database transaction;
- provider errors before order creation do not consume the quote.

### Order shipping line additions

Extend the snapshot with the Enterprise fields required later for booking:

- `quote_key` nullable for legacy compatibility;
- `rate_key` nullable;
- `provider_environment` nullable;
- `provider_destination_id` nullable;
- `service_category` nullable;
- `shipping_cost_gross_amount` nullable;
- `shipping_cashback_amount` default 0;
- `shipping_cost_net_amount` nullable;
- `service_fee_amount` default 0;
- `additional_cost_amount` default 0;
- `provider_rate_snapshot_json` nullable.

`orders.shipping_amount` remains the amount charged to the customer. Provider execution costs are stored separately and must not rewrite historical checkout totals.

### Insurance and customer shipping amount

Optional customer-selected insurance is out of scope, but courier-mandatory insurance cannot be ignored.

- normalize a single `customer_shipping_amount` from the confirmed Enterprise calculate contract;
- include any provider-mandatory insurance that Shopindy intends to charge the customer before the rate is shown and before payment;
- calculate mandatory insurance only through a versioned, tested provider policy or an authoritative provider response;
- snapshot the policy/version and amount used;
- if an insurance requirement or amount cannot be determined safely, filter that service out rather than risk booking rejection or a post-payment surcharge;
- provider cashback is never silently subtracted from the customer total unless a later explicit pricing policy says so.

### Order item shipping snapshots

Provider booking happens after payment and packing, so mutable catalog records cannot supply package truth at that time.

Extend `order_items` with:

- `sku_snapshot` nullable;
- `weight_grams_snapshot`;
- `length_mm_snapshot` nullable;
- `width_mm_snapshot` nullable;
- `height_mm_snapshot` nullable.

Snapshot rules:

- resolved unit weight uses a positive variant weight when present, otherwise the product weight;
- current product dimensions remain the fallback until variant-level dimensions exist;
- checkout multiplies unit weight by quantity for quote totals;
- provider order details use the immutable per-unit snapshots plus quantity;
- missing required weight blocks checkout before order creation;
- if Enterprise create-order requires positive per-item dimensions, managed-delivery readiness and checkout also require them; store package defaults must not be fabricated as item dimensions;
- existing historical order items remain nullable/legacy and cannot be automatically booked without an audited backfill or manual fulfillment.

### Units and commercial payload mapping

Shopindy's canonical units remain integer grams, integer millimetres, and integer IDR minor units.

- convert total grams to the provider's calculate kilograms using a decimal string, never binary-float business logic;
- submit create-order item weight in the unit confirmed by the endpoint contract;
- convert millimetres to provider dimension units through one tested mapper with an explicit rounding rule;
- preserve both canonical Shopindy values and submitted provider values in the quote/order snapshots;
- compute one `provider_item_value_amount` consistently for calculate and create-order;
- lock whether discounts reduce provider item value through sandbox contract tests;
- map product price, subtotal, shipping cost, insurance, and provider grand total through one payload builder;
- never independently rebuild provider totals in booking code using mutable catalog or discount data.

## Shipment persistence

### Extend `order_shipments`

Keep the existing unique `order_id`, preserving one shipment per order.

Add:

- `provider_code` nullable;
- `provider_environment` nullable;
- `provider_order_id` nullable;
- `provider_order_number` nullable;
- `booking_status` default `not_booked`;
- `pickup_status` default `not_requested`;
- `delivery_status` default `pending`;
- `tracking_source` default `manual`;
- `awb_number` nullable;
- `provider_live_tracking_url` nullable;
- `provider_booking_id` nullable;
- `provider_shipping_cost_amount` nullable;
- `provider_shipping_cashback_amount` default 0;
- `provider_service_fee_amount` default 0;
- `provider_additional_cost_amount` default 0;
- `provider_insurance_amount` default 0;
- `booking_requested_at` nullable;
- `booked_at` nullable;
- `pickup_requested_at` nullable;
- `pickup_scheduled_at` nullable;
- `picked_up_at` nullable;
- `delivered_at` nullable;
- `canceled_at` nullable;
- `last_provider_sync_at` nullable;
- `last_provider_error` nullable;
- `provider_payload_json` nullable;
- timestamps must be added because managed execution is auditable.

Constraints/indexes:

- unique nullable `provider_order_number` scoped by `provider_code` and environment;
- unique nullable `awb_number` scoped by `provider_code`;
- indexes on booking, pickup, delivery status, and last sync time.

The legacy `tracking_number` remains for compatibility. For managed shipments it mirrors `awb_number` for existing views, but `awb_number` is provider-owned and cannot be manually edited.

### Booking status values

- `not_booked`
- `booking`
- `booked`
- `unknown`
- `failed`
- `cancel_pending`
- `canceled`

### Pickup status values

- `not_requested`
- `waiting_for_booking`
- `requesting`
- `scheduled`
- `partially_failed` for aggregate display only
- `failed`
- `picked_up`
- `canceled`

### Delivery status values

- `pending`
- `pickup_scheduled`
- `picked_up`
- `in_transit`
- `out_for_delivery`
- `delivered`
- `delivery_failed`
- `returning`
- `returned`
- `canceled`
- `unknown`

Unknown provider statuses must be retained verbatim and mapped to `unknown`, not guessed.

## Provider operation attempts

### New table: `shipment_provider_attempts`

Purpose:

- audit every state-changing or reconciliation call;
- distinguish definite rejection from ambiguous network failure;
- provide safe manual retry context;
- prevent duplicate balance deductions and duplicate pickup requests.

Recommended fields:

- `id`
- `store_id`
- `order_shipment_id`
- `pickup_request_id` nullable
- `operation` (`create_order`, `detail`, `cancel`, `pickup`, `label`, `tracking`)
- `attempt_key` UUID unique
- `status` (`pending`, `processing`, `succeeded`, `rejected`, `ambiguous`, `failed`)
- `request_json`
- `response_json`
- `http_status` nullable
- `provider_error_code` nullable
- `failure_reason` nullable
- `started_at`
- `finished_at` nullable
- timestamps

Sensitive headers and the API key must never be recorded.

## Pickup persistence and bulk behavior

### New table: `shipping_pickup_requests`

Recommended fields:

- `id`
- `store_id`
- `provider_code`
- `provider_environment`
- `status`
- `pickup_date`
- `pickup_time`
- `pickup_timezone` default store timezone or platform-defined Indonesia timezone
- `pickup_vehicle`
- `origin_snapshot_json`
- `requested_by_user_id`
- `requested_at` nullable
- `completed_at` nullable
- `failure_reason` nullable
- `provider_request_json` nullable
- `provider_response_json` nullable
- timestamps

### New table: `shipping_pickup_request_items`

Recommended fields:

- `id`
- `shipping_pickup_request_id`
- `order_shipment_id`
- `status`
- `provider_order_number` nullable
- `awb_number` nullable
- `failure_reason` nullable
- timestamps

Constraints:

- unique pickup request plus shipment;
- a shipment cannot have two active pickup requests;
- all shipments in a pickup request must belong to the same store, origin, provider, and environment.

### Bulk semantics

Bulk processing is not an all-or-nothing database transaction across provider calls.

- each Shopindy order is booked independently;
- booking successes are retained if another order fails;
- only successfully booked eligible items are submitted for pickup;
- provider per-item pickup results are persisted independently;
- failed items remain retryable without repeating successful booking or pickup;
- the aggregate request becomes `completed`, `partially_failed`, or `failed`.

## Label persistence

### New table: `shipment_label_documents`

Purpose:

- retain the official provider-generated PDF independently of a temporary provider URL;
- support one-order and bulk documents;
- avoid duplicate provider label generation.

Recommended fields:

- `id`
- `store_id`
- `shipping_pickup_request_id` nullable
- `provider_code`
- `provider_environment`
- `page_format`
- `status`
- `storage_disk` nullable
- `storage_path` nullable
- `content_sha256` nullable
- `provider_path` nullable
- `provider_order_numbers_json`
- `generated_at` nullable
- `failure_reason` nullable
- `provider_response_json` nullable
- timestamps

### New table: `shipment_label_document_items`

- `shipment_label_document_id`
- `order_shipment_id`
- unique pair

### Label rules

- label generation starts only after pickup/AWB eligibility is confirmed;
- provider Base64 must be decoded with strict validation;
- decoded content must be a PDF and remain below a configured size limit;
- save the PDF to the configured S3-compatible media disk under a store-scoped path;
- merchants receive a short-lived authorized download response, never a public unscoped provider path;
- if a label call times out after submission, mark the attempt ambiguous and do not automatically generate again;
- re-download uses the stored Shopindy copy;
- the existing internal address label remains a separately named fallback.

## Tracking events

### New table: `shipment_tracking_events`

Recommended fields:

- `id`
- `store_id`
- `order_shipment_id`
- `provider_code`
- `provider_event_key`
- `provider_status_code` nullable
- `provider_status` nullable
- `normalized_status`
- `description` nullable
- `occurred_at` nullable
- `payload_json`
- timestamps

Constraints/indexes:

- unique `order_shipment_id, provider_event_key`;
- index `store_id, occurred_at`;
- index `normalized_status, occurred_at`.

Tracking import must be idempotent. Build `provider_event_key` from stable provider fields; if no event ID exists, hash AWB, provider status code, status, description, and timestamp.

## API lifecycle

### 1. Origin readiness

1. Merchant resolves origin using Enterprise destination search.
2. Merchant supplies the complete pickup street address and contact.
3. Merchant selects or confirms a map pinpoint when required.
4. Shopindy stores provider destination ID, label, coordinates, and raw snapshot.
5. Enterprise readiness remains false until a successful Enterprise Calculate test returns at least one approved regular rate.

### 2. Customer checkout quote

1. Customer searches destination through Shopindy.
2. Shopindy calls Enterprise destination search and returns opaque destination tokens.
3. Customer selects a result and supplies street address/contact fields.
4. Shopindy calculates cart weight and item value server-side.
5. Shopindy calls Enterprise Delivery Calculate.
6. Shopindy filters to the five approved couriers and regular services.
7. Shopindy stores the quote snapshot.
8. Storefront receives display-safe rates with quote and rate keys.
9. Customer selects one rate.
10. Final checkout validates the quote, cart fingerprint, destination, and rate.
11. Shopindy recalculates when required, creates the order, and snapshots the exact selected Enterprise rate.

### 3. Booking eligibility

`Generate AWB & request pickup` is allowed only when:

- order belongs to the current merchant store;
- order is open;
- payment is paid or partially refunded according to existing fulfillment rules;
- fulfillment status is packed;
- order has an Enterprise shipping snapshot from an approved courier and regular service;
- shipping destination and origin contain required Enterprise IDs and coordinates;
- shipment is not already booked, canceled, picked up, or delivered;
- no active booking attempt exists;
- product snapshot information is sufficient for the provider payload;
- mandatory insurance is already resolved and snapshotted;
- pickup schedule and vehicle pass validation.

Legacy orders without Enterprise shipping snapshots remain manual-only.

### 4. Create provider delivery order

1. Lock the order and shipment.
2. Recheck eligibility.
3. Create a durable provider attempt before HTTP I/O.
4. Build the request exclusively from order, shipping, address, origin, and item snapshots.
5. Never read mutable customer or product records as primary provider truth.
6. Submit the provider create-order call.
7. On success, persist provider order ID/number, costs, status, payload, and timestamps.
8. On definite rejection, persist the rejection and actionable message.
9. On ambiguous network failure, set booking status `unknown`; do not automatically submit create-order again.

### 5. Request pickup

1. Wait until every pickup item has a terminal booking result.
2. Submit only booked, non-picked-up provider order numbers.
3. Persist every per-order result.
4. Save returned AWBs on the matching shipment and mirror into legacy tracking fields.
5. Do not repeat pickup for successful items.
6. Failed items can be retried in a new request after validation.

### 6. Generate label

1. Generate labels only for pickup-success/AWB-assigned items.
2. Prefer one provider bulk label request for a pickup batch when supported.
3. Persist the returned PDF immediately in Shopindy storage.
4. Associate the document with all included shipments.
5. Display print action only after durable storage succeeds.

### 7. Tracking and detail reconciliation

1. Provider webhook creates an inbox event and returns quickly.
2. Queue processing resolves the shipment by provider order number/AWB.
3. Apply only forward-compatible state transitions.
4. Poll order detail for all nonterminal booked shipments.
5. Poll AWB history after AWB assignment.
6. Upsert tracking events idempotently.
7. Update latest shipment state and timestamps.
8. Mark existing fulfillment status `shipped` when provider truth confirms physical pickup or transit, not merely when booking succeeds.
9. Mark delivery status `delivered` without closing or mutating payment truth.

### 8. Cancellation

Provider cancellation is available only before provider handoff and only when the provider indicates eligibility.

- lock shipment;
- set `cancel_pending`;
- submit provider cancellation;
- persist response and provider balance refund metadata when returned;
- reconcile detail after ambiguous failure;
- never mark the Shopindy commerce order canceled solely because provider cancellation succeeded;
- never claim provider cancellation succeeded based only on a local order cancellation.

## Financial truth and provider balance

Enterprise prepaid delivery deducts funds from the platform's provider account. This is operational money separate from customer payment settlement.

Required rules:

- customer shipping charge remains `orders.shipping_amount`;
- provider gross/net cost, cashback, insurance, and fees are snapshotted separately;
- booking must fail visibly when provider balance is insufficient;
- insufficient provider balance must never create duplicate booking retries;
- platform operations need a provider-balance warning outside merchant-sensitive UI;
- merchants should see `Shipment booking temporarily unavailable` rather than platform credential or balance internals;
- reconciliation must detect provider cost differences from checkout snapshots and flag them for platform review;
- this release records differences but does not invent automatic merchant debits or subsidies.

## Failure recovery

### Failure classification

#### Validation failure before provider call

Examples: missing origin, invalid schedule, wrong order status.

- no provider attempt is sent;
- return actionable validation errors;
- safe to correct and retry.

#### Definite provider rejection

Examples: HTTP 4xx with structured rejection, insufficient balance, route no longer eligible.

- store rejected attempt and raw safe response;
- no automatic retry unless the cause is explicitly transient;
- merchant can correct eligible fields or platform operator can resolve configuration.

#### Definite transient failure before request acceptance

Examples: connection refused before upload, provider 503 with documented nonacceptance semantics.

- exponential retry may be allowed only when acceptance is known to be impossible;
- capped attempts and jitter required.

#### Ambiguous failure after request may have been accepted

Examples: timeout waiting for create-order response.

- never automatically repeat create order;
- mark operation and shipment `unknown`;
- attempt read-only reconciliation if a provider reference is known;
- otherwise require platform operations review/provider support;
- block merchant from creating another booking until resolved or explicitly released through an audited action.

### Operation-specific recovery

| Operation | Safe automatic recovery |
|---|---|
| Calculate | Retry with short capped backoff; no side effect |
| Create order | Do not retry ambiguous acceptance |
| Detail | Safe to retry |
| Pickup | Reconcile detail/AWB before retrying ambiguous item |
| Label | Reuse stored file; do not regenerate after ambiguous response without review |
| AWB history | Safe to retry and upsert |
| Cancel | Reconcile detail before retrying ambiguous cancellation |

### Concurrency controls

- database row locks around state transitions;
- unique provider references;
- unique active pickup membership;
- queue uniqueness or overlap prevention per shipment and operation;
- compare-and-set status transitions;
- no network call inside a long database transaction;
- persist intent, commit, call provider, then lock and apply result;
- stale job results must not overwrite later terminal state.

## Customer checkout UI contract

### Destination

- direct Enterprise destination search;
- minimum query length and debouncing;
- display complete provider label;
- retain selected result through an opaque token;
- changing destination clears rates and selection;
- street address remains a separate required field;
- map/pinpoint collection is required when Enterprise Calculate requires it.

### Rate list

Show only approved returned regular services.

Each option displays:

- courier name;
- service name;
- estimated delivery time;
- customer shipping price;
- optional concise provider availability note.

Do not display:

- pickup mechanics;
- provider cashback;
- platform provider balance;
- rate-only couriers;
- unsupported categories.

### Errors

- no approved rates: explain that delivery is unavailable for this route;
- expired quote: refresh rates without discarding customer address fields;
- provider unavailable: block pay-now truthfully;
- changed cart: refresh rates and totals;
- never fall back silently to fabricated or stale rates.

## Merchant Delivery UI contract

### Delivery list

Keep existing quick views and add managed-execution visibility:

- courier/service selected by customer;
- booking status;
- pickup status;
- AWB;
- delivery status;
- label availability;
- last provider sync/error.

Add quick views:

- Ready to book
- Booking issue
- Pickup issue
- Label ready
- In transit
- Delivered

Existing fulfillment filters remain.

### Single delivery detail

Required section order:

1. order/payment/fulfillment summary;
2. customer-selected delivery service;
3. package and address snapshot;
4. provider booking and pickup state;
5. AWB and official label;
6. tracking timeline;
7. exceptions and recovery actions;
8. internal/manual fallback tools.

Primary actions:

- `Mark as packed` when eligible;
- `Generate AWB & request pickup` when packed and managed-delivery eligible;
- `Print courier label` after durable label generation;
- `Refresh delivery status` for booked nonterminal shipments;
- `Cancel courier shipment` only when provider-eligible;
- `Print internal address label` as secondary fallback.

### Bulk action wizard

From Delivery list:

1. select eligible paid, packed orders;
2. show included/excluded orders and exact exclusion reasons;
3. choose pickup date/time;
4. choose or accept recommended vehicle;
5. confirm one origin and selected order count;
6. create pickup batch;
7. process bookings asynchronously;
8. show per-order progress and partial failures;
9. enable bulk label print for successful items.

Mixing the five approved couriers in one provider pickup request is allowed only if the provider sandbox confirms it. Otherwise Shopindy automatically groups selected orders into provider-compatible pickup requests while preserving one merchant action.

## Customer order and tracking UI

Customer-visible order status should include:

- selected courier/service;
- AWB when assigned;
- provider live-tracking link when safe;
- normalized delivery status;
- chronological tracking events;
- last updated time.

Do not expose:

- provider request payloads;
- internal failure stack traces;
- provider account balance;
- merchant operational notes;
- pickup driver contact unless product and privacy policy explicitly allow it.

## Background jobs and schedules

### Jobs

- `BookEnterpriseShipmentJob`
  - creates one provider delivery order;
  - unique per shipment while active;
  - no ambiguous automatic retry.
- `CoordinateEnterprisePickupRequestJob`
  - waits for item booking terminal states and dispatches pickup processing.
- `RequestEnterprisePickupJob`
  - sends eligible provider order numbers and records per-item results.
- `GenerateEnterpriseShippingLabelJob`
  - generates and durably stores label documents.
- `ProcessEnterpriseShippingWebhookJob`
  - consumes inbox events idempotently.
- `SyncEnterpriseShipmentDetailJob`
  - reconciles provider order/AWB/status.
- `SyncEnterpriseShipmentTrackingJob`
  - imports AWB history events.
- `CancelEnterpriseShipmentJob`
  - performs provider cancellation with reconciliation-safe behavior.

### Scheduler

- dispatch detail sync every 15 minutes for recent booked nonterminal shipments;
- dispatch AWB tracking sync every 15 minutes for active transit, with slower cadence for stale shipments;
- reconcile ambiguous pickup/cancel attempts with known provider references;
- stop normal polling for terminal delivered, returned, or canceled shipments;
- run a lower-frequency audit for recently terminal shipments;
- cleanup expired unconsumed quote snapshots daily;
- use `withoutOverlapping` for dispatchers and per-shipment uniqueness for jobs.

## Webhook architecture

### Inbox first

Reuse the `webhook_events` inbox pattern with provider code `rajaongkir_delivery`.

Receipt flow:

1. validate transport/authentication according to a confirmed provider mechanism;
2. normalize a stable event key;
3. `firstOrCreate` the inbox event;
4. return success quickly;
5. queue processing only for newly created events.

### Authentication blocker

The currently reviewed public webhook documentation does not define a strong signature contract. Production webhook activation is blocked until RajaOngkir/Komerce confirms at least one supportable authenticity mechanism such as:

- signed payload with documented secret;
- mutually authenticated transport;
- provider token/header;
- a sufficiently controlled provider verification method.

If authenticity cannot be verified, do not trust the webhook for state transitions. Keep the endpoint disabled and use authenticated detail/AWB polling as source of truth.

### Processing rules

- resolve shipment by environment plus provider order number or AWB;
- reject/ignore ambiguous cross-store matches;
- retain raw payload;
- map known provider statuses through one translator;
- unknown status is stored without destructive transition;
- duplicate and out-of-order events are harmless;
- webhook state is confirmed by polling for sensitive terminal or cancellation transitions when needed.

## Authorization and tenant safety

- all merchant actions require authenticated merchant membership;
- shipping settings continue under the shipping module permission;
- shipment execution and labels require the orders/delivery operational permission;
- every merchant query is scoped by current `store_id` on the server;
- Livewire public IDs are treated as untrusted and re-resolved through current store scope;
- bulk selections are revalidated server-side;
- label download routes verify store ownership for every associated shipment;
- provider order numbers and AWBs are never sufficient authorization;
- public webhook route has no tenant from host; it resolves only after verified provider receipt;
- raw provider payload access is platform-operations-only.

## Observability and support

Record structured logs and metrics for:

- calculate latency/error rate;
- approved-rate empty results;
- booking success/rejection/ambiguous rate;
- insufficient provider balance;
- pickup partial failures;
- label generation/storage failure;
- webhook receipt/verification/processing;
- tracking reconciliation lag;
- shipments stuck in each nonterminal state;
- provider/local status mismatch;
- provider cost mismatch.

Platform operations need searchable visibility by:

- Shopindy order number;
- provider order number;
- AWB;
- store;
- operation attempt key;
- pickup request;
- webhook event.

Merchant errors must be actionable but must not reveal secrets or platform account internals.

## Notifications

Use the existing durable notification outbox.

Potential events:

- AWB assigned and shipment ready for pickup;
- package picked up;
- package in transit;
- out for delivery;
- delivered;
- delivery failed/returning;
- merchant-only booking or pickup issue.

Notification enqueueing must be idempotent per shipment plus normalized event.

## Rollout and compatibility

### Feature flags

- global Enterprise execution enabled;
- per-environment provider readiness;
- per-courier certification flags;
- per-store Enterprise delivery enabled;
- webhook processing enabled only after authentication is confirmed;
- bulk execution enabled after single-order certification.

### Legacy orders

- existing RajaOngkir Shipping Cost orders remain readable;
- they remain manual fulfillment unless explicitly migrated through an approved operational process;
- no historical shipping snapshot is rewritten;
- existing manual tracking and internal print routes continue working.

### Rollout sequence

1. sandbox gateway and contract tests;
2. persistence and read-only detail reconciliation;
3. Enterprise origin and checkout calculation behind a flag;
4. single-order booking, pickup, AWB, and label for internal test store;
5. tracking polling;
6. authenticated webhook if provider contract is confirmed;
7. one production pilot store;
8. five-courier certification;
9. bulk pickup and label rollout;
10. retirement of managed checkout use of the old Shipping Cost calculator.

## Provider confirmations required before production

- exact production courier codes and regular service codes;
- calculate/create-order weight and dimension units, rounding, and requiredness;
- item value, discounted subtotal, shipping cost, insurance, and grand-total validation rules for prepaid orders;
- whether one pickup request may mix the five approved couriers;
- whether pickup always returns AWB for each approved courier;
- pickup cutoff, holiday, reschedule, and cancellation rules;
- label generation order relative to pickup for each courier;
- whether provider create-order supports an idempotency key or merchant reference;
- how ambiguous create-order requests can be searched/reconciled;
- webhook signature/authentication and retry contract;
- status code dictionary and terminal states;
- API rate limits;
- provider balance lookup or warning capability;
- label retention and duplicate-generation behavior;
- personal-data retention requirements.

These confirmations affect rollout configuration, not the core one-order/one-AWB architecture.

## Provider documentation consulted

Reviewed on 2026-07-12:

- RajaOngkir API overview and Enterprise requirement: `https://rajaongkir.com/docs`
- Enterprise 3PL availability: `https://www.rajaongkir.com/docs/delivery-order-api/getting_started/3pl`
- Enterprise endpoint list and environments: `https://www.rajaongkir.com/docs/delivery-order-api/getting_started/base-url`
- Delivery calculate: `https://www.rajaongkir.com/docs/delivery-order-api/calculate`
- Create order: `https://rajaongkir.com/docs/delivery-order-api/Store_order/store_order`
- Pickup request: `https://www.rajaongkir.com/docs/delivery-order-api/pickup_order`
- Label generation: `https://www.rajaongkir.com/docs/delivery-order-api/label_order`
- Order detail: `https://rajaongkir.com/docs/delivery-order-api/detail_order`
- AWB history: `https://www.rajaongkir.com/docs/delivery-order-api/history_awb`
- Cancellation: `https://www.rajaongkir.com/docs/delivery-order-api/cancel_order`
- Webhook: `https://www.rajaongkir.com/docs/delivery-order-api/webhook`

Provider documentation is operationally mutable. Sandbox certification and provider confirmation override remembered examples, while locked Shopindy product boundaries still require an explicit design update to change.

## Definition of done

The upgrade is complete only when:

1. checkout uses Enterprise destination and calculate contracts;
2. only approved available regular services from the five couriers appear;
3. browser payloads cannot forge destination, service, or price;
4. selected rate and destination are snapshotted into the order;
5. one order remains one shipment and one AWB;
6. merchant can generate AWB and request pickup through one action;
7. bulk selection produces one AWB per successful order without duplicate booking;
8. partial booking/pickup failures are recoverable independently;
9. official provider labels are stored durably and print securely;
10. tracking events synchronize through polling and authenticated webhooks when available;
11. customer and merchant see consistent delivery status;
12. provider cancellation remains distinct from Shopindy order cancellation;
13. tenant scope, authorization, idempotency, and audit tests pass;
14. all five couriers pass sandbox certification before being enabled;
15. legacy manual fulfillment remains functional;
16. no COD, cargo, instant, international, or split-shipment behavior is introduced.
