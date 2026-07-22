# Production To Check

Use this file as a short production readiness checklist when a feature adds operational requirements outside normal Laravel web requests.

## Customer CSV Exports

Added by M13 Customers CRM.

Filament table exports use queued jobs and database notifications. In production, verify:

- `php artisan migrate --force` has run after deploying the Filament action support migrations: `notifications`, `imports`, `exports`, and `failed_import_rows`.
- `QUEUE_CONNECTION=redis` is enabled in production. Redis is required for production queue processing.
- A queue worker is managed by Supervisor, systemd, Horizon, or the hosting platform.
- The queue worker processes the queue used by Filament exports.
- `job_batches`, `jobs`, and `failed_jobs` tables exist from the Laravel jobs migration.
- `FILESYSTEM_DISK=s3` points to Cloudflare R2 in production.
- Export files are private, not public web assets.
- Customer exports have a `store_id` on the `exports` row so old download links stay bound to the original store permission.
- Customer export download links expire after 7 days through server-side authorization.
- Laravel scheduler runs every minute in production so `customer-exports:prune-expired` can delete expired customer export files and rows.
- A merchant can export a filtered Customers table and later receive the Filament completion notification with a download action.
- Failed jobs are monitored, especially `Filament\Actions\Exports\Jobs\PrepareCsvExport`, `ExportCsv`, and `ExportCompletion`.

Required production environment direction:

```env
QUEUE_CONNECTION=redis
FILESYSTEM_DISK=s3
```

## Redis Production Requirement

Production must use Redis from day 1 for queue/cache/session-capable infrastructure.

Verify:

- Redis service is provisioned and reachable from the app servers.
- `QUEUE_CONNECTION=redis` is set for production workers.
- `REDIS_HOST`, `REDIS_PASSWORD`, and `REDIS_PORT` match the production Redis provider.
- Queue workers restart after deploys and after `.env` changes.
- Redis persistence/retention is acceptable for queues and cache usage.

## Cloudflare R2 Production Storage Requirement

Production must use Cloudflare R2 through Laravel's S3-compatible disk.

Verify:

- `FILESYSTEM_DISK=s3` is set in production.
- `MEDIA_DISK=s3` is set so Enterprise courier labels and merchant media do not remain on an app server's local/public disk.
- R2 bucket exists and is private.
- R2 API token/access keys are scoped to the production bucket only.
- Export files and other private app files are not stored on a single app server.
- Public assets, if needed, use explicit public storage/CDN rules instead of making all app storage public.

Typical R2-style env shape:

```env
FILESYSTEM_DISK=s3
MEDIA_DISK=s3
AWS_ACCESS_KEY_ID=YOUR_R2_ACCESS_KEY_ID
AWS_SECRET_ACCESS_KEY=YOUR_R2_SECRET_ACCESS_KEY
AWS_DEFAULT_REGION=auto
AWS_BUCKET=YOUR_R2_BUCKET
AWS_ENDPOINT=https://YOUR_ACCOUNT_ID.r2.cloudflarestorage.com
AWS_USE_PATH_STYLE_ENDPOINT=true
```

Example worker command if not using Horizon:

```bash
php artisan queue:work redis --sleep=3 --tries=3 --timeout=540
```

Keep the Redis queue retry window longer than the worker timeout:

```env
REDIS_QUEUE_RETRY_AFTER=600
```

Example scheduler cron:

```bash
* * * * * cd /path-to-app && php artisan schedule:run >> /dev/null 2>&1
```

After changing production env/config:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
```

## RajaOngkir Enterprise Delivery Production Activation

Enterprise Delivery uses one Shopindy-controlled RajaOngkir Enterprise account. Merchants configure their sender identity, pickup origin, and catalog measurements, but they must never receive or enter the platform API key.

The production workflow covers:

- Enterprise destination search and regular-delivery calculation;
- delivery-order creation;
- pickup request;
- provider AWB assignment;
- official courier PDF label generation;
- tracking reconciliation;
- pre-handoff cancellation.

The execution courier allowlist is currently fixed to:

- JNE;
- IDExpress;
- SiCepat;
- J&T Express;
- Ninja Express.

GoSend, cargo, instant, same-day, COD, multi-parcel, and split-shipment execution are outside the current scope.

### Ownership and access

Merchant-managed setup:

- enable domestic shipping;
- enable Enterprise managed delivery after Shopindy makes it available;
- sender name, phone, and email;
- complete pickup address and Enterprise pickup destination;
- product weight, length, width, and height;
- successful Enterprise rate test;
- packing the paid order before AWB and pickup execution.

Shopindy platform-managed setup:

- RajaOngkir Enterprise production API key and provider balance;
- sandbox and production environment selection;
- courier allowlist and certification;
- queue workers and scheduler;
- label storage;
- webhook authentication, when supported;
- failed-job monitoring and provider incident response.

Merchants must not be allowed to set `enterprise_certified_at`. Certification authorizes real, potentially billable provider operations and remains a platform operations control.

### Required production environment

`RAJAONGKIR_DELIVERY_API_KEY` is the Enterprise Delivery credential. It is separate from the legacy `RAJAONGKIR_API_KEY` used by the Shipping Cost API.

```env
RAJAONGKIR_DELIVERY_ENVIRONMENT=production
RAJAONGKIR_DELIVERY_PRODUCTION_BASE_URL=https://api.collaborator.komerce.id
RAJAONGKIR_DELIVERY_API_KEY=YOUR_PRODUCTION_ENTERPRISE_KEY
RAJAONGKIR_DELIVERY_ENABLED=true
RAJAONGKIR_DELIVERY_QUOTE_TTL_MINUTES=10
RAJAONGKIR_DELIVERY_CONNECT_TIMEOUT_SECONDS=5
RAJAONGKIR_DELIVERY_TIMEOUT_SECONDS=20
RAJAONGKIR_DELIVERY_MAX_LABEL_BYTES=10485760

QUEUE_CONNECTION=redis
REDIS_QUEUE_RETRY_AFTER=600
FILESYSTEM_DISK=s3
MEDIA_DISK=s3
```

Before enabling production, confirm that the Enterprise account has permission and sufficient balance for:

- destination search;
- delivery calculate;
- create delivery order;
- order detail;
- cancel order;
- pickup request;
- print label;
- AWB history.

Never expose the API key through Filament, storefront props, JavaScript, logs, exception messages, or Git.

### Deployment and process checks

Run after deploying the Enterprise Delivery migrations and code:

```bash
php artisan migrate --force
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan queue:restart
```

An always-running queue worker is required. Without it, shipments remain in states such as `waiting_for_booking`, `booking`, `requesting`, or `generating`.

Example worker command when Horizon is not used:

```bash
php artisan queue:work redis --sleep=3 --tries=3 --timeout=540
```

Manage the worker with Supervisor, systemd, Horizon, Kubernetes, or the hosting platform. Do not rely on a terminal session.

The worker timeout is intentionally below `REDIS_QUEUE_RETRY_AFTER`. Bulk pickup coordination currently books selected orders sequentially, so load-test the intended maximum batch size before rollout. The application does not yet enforce a hard maximum bulk selection.

The scheduler must run every minute:

```cron
* * * * * cd /path-to-app && php artisan schedule:run >> /dev/null 2>&1
```

Enterprise tracking reconciliation is registered as:

```bash
php artisan shipping:sync-enterprise-shipments
```

Laravel schedules it every 15 minutes with `withoutOverlapping()` and `onOneServer()`. In a multi-server deployment, verify that all app servers share the cache/lock backend used by the scheduler.

The scheduler discovers active shipments; queue workers execute the dispatched synchronization jobs. Both processes are required.

Operational checks:

```bash
php artisan schedule:list
php artisan queue:failed
php artisan shipping:sync-enterprise-shipments
```

Monitor queue age, failed jobs, shipments stuck in transitional states, label storage failures, provider timeouts, and low provider balance.

### Webhook mode

The webhook endpoint is:

```text
https://YOUR-CENTRAL-SHOPINDY-DOMAIN/webhooks/shipping/rajaongkir-enterprise
```

The current receiver expects:

```text
X-Shopindy-Shipping-Webhook-Secret: YOUR_SECRET
```

Enable it only after RajaOngkir confirms that the webhook can send the required authentication header and the expected payload contract:

```env
RAJAONGKIR_DELIVERY_WEBHOOK_ENABLED=true
RAJAONGKIR_DELIVERY_WEBHOOK_SECRET=YOUR_LONG_RANDOM_SECRET
```

Until that contract is confirmed, use:

```env
RAJAONGKIR_DELIVERY_WEBHOOK_ENABLED=false
RAJAONGKIR_DELIVERY_WEBHOOK_SECRET=
```

An empty secret is safe only while the webhook is disabled. Scheduled reconciliation continues to update tracking without the webhook. Keep scheduled reconciliation active even after enabling webhooks so missed or delayed webhook events can recover.

### Courier certification checklist

Run this entire checklist separately for JNE, IDExpress, SiCepat, J&T Express, and Ninja Express in sandbox, then repeat controlled pilot shipments in production.

For each courier, verify:

- [ ] Enterprise destination search returns usable sender and receiver identities.
- [ ] Delivery Calculate returns the courier's regular service with a positive IDR price.
- [ ] Courier and service codes exactly match production provider values.
- [ ] Weight and dimension units and rounding are accepted by Create Order.
- [ ] Discounted item subtotal, shipping cost, insurance, additional cost, and grand total pass provider validation.
- [ ] A customer can complete checkout with the selected service.
- [ ] The order preserves immutable origin, destination, rate, item weight, dimensions, SKU, and price snapshots.
- [ ] A paid order can be marked packed.
- [ ] Create Order produces exactly one provider delivery order.
- [ ] Pickup Request produces exactly one pickup result and AWB.
- [ ] The selected pickup date, time, timezone, and vehicle are honored.
- [ ] Official label generation returns a valid PDF and stores it privately in R2.
- [ ] The merchant can download the label only for their own store and order.
- [ ] Order Detail and AWB History return expected provider data.
- [ ] Picked up, in transit, out for delivery, delivered, failed, returned, and canceled statuses normalize correctly.
- [ ] Cancellation succeeds before handoff and is refused safely after handoff.
- [ ] Duplicate merchant clicks do not create duplicate delivery orders or pickups.
- [ ] A definite provider rejection becomes safely retryable.
- [ ] A timeout or unknown result is locked for reconciliation and is not blindly retried.
- [ ] Low balance, provider outage, queue failure, and storage failure produce actionable merchant states without exposing credentials.

Bulk certification:

- [ ] Multiple orders for one courier work in one pickup request.
- [ ] A mixed JNE/IDExpress/SiCepat/J&T/Ninja pickup request is accepted by the provider.
- [ ] If mixed-courier pickup is unsupported, bulk requests are grouped by courier before enabling bulk production use.
- [ ] Partial booking or pickup failure leaves successful orders intact and failed orders recoverable.
- [ ] The intended maximum bulk size completes before the worker timeout.

Webhook certification, if enabled:

- [ ] Provider authentication is confirmed and rejects invalid secrets.
- [ ] Duplicate events are idempotent.
- [ ] Stale events cannot regress a newer shipment state.
- [ ] Unknown order numbers or AWBs cannot cross tenant boundaries.
- [ ] Scheduled reconciliation repairs missed webhook events.

### Certification flag and current limitation

Production Enterprise readiness requires the store's `enterprise_certified_at` value to be present. Set it only after all five enabled couriers pass the complete lifecycle above.

The current application has one fixed five-courier allowlist and one per-store certification timestamp. It does not yet have environment-specific, per-courier certification flags. Therefore:

- do not set the timestamp after testing only one courier;
- either certify all five couriers before activating a store;
- or add per-environment, per-courier capability records before attempting an incremental rollout.

There is intentionally no merchant-facing certification control. Until a platform-admin certification workflow or deployment command is implemented, updating this flag is a controlled platform operations task and must be auditable.

### Recommended rollout

1. Keep `RAJAONGKIR_DELIVERY_ENABLED=false` in production.
2. Complete gateway and failure-state tests in sandbox.
3. Certify the complete lifecycle for all five couriers using an internal store.
4. Confirm mixed-courier pickup behavior and maximum batch size.
5. Configure production credentials, Redis workers, R2, and the scheduler.
6. Run one real internal production shipment per courier.
7. Set the internal store's certification timestamp through the controlled platform process.
8. Enable one pilot merchant for single-order execution.
9. Enable bulk execution only after single-order and mixed-courier certification.
10. Expand gradually while monitoring provider balance, queue age, failed jobs, and stuck shipments.

### Production smoke test

For a controlled internal order:

- [ ] Customer checkout shows only approved regular Enterprise services.
- [ ] Payment completes before any provider order is created.
- [ ] Merchant marks the order packed.
- [ ] Merchant generates AWB and requests pickup once.
- [ ] Delivery detail shows booking, pickup batch, AWB, and label progress.
- [ ] Official label downloads successfully.
- [ ] The courier receives the pickup request.
- [ ] Tracking advances through pickup and transit.
- [ ] Customer and merchant see status from the same shipment records.
- [ ] Delivered status completes fulfillment exactly once.

Do not use a paid customer order as the first production smoke test.

### Rollback and incident response

To stop new Enterprise checkout selections without destroying existing shipments:

```env
RAJAONGKIR_DELIVERY_ENABLED=false
```

Then run:

```bash
php artisan config:cache
php artisan queue:restart
```

Do not delete provider references, AWBs, pickup batches, attempts, label documents, tracking events, or snapshot data during rollback. Existing managed shipments still require reconciliation and customer support.

For ambiguous Create Order, Pickup, Label, or Cancellation results:

- do not repeat the provider mutation blindly;
- preserve the `unknown`, `ambiguous`, or `cancel_pending` state;
- use provider Order Detail, AWB History, provider dashboard, and support to reconcile the result;
- record the operational resolution before allowing another attempt.

Focused native verification:

```bash
php artisan test --compact \
  tests/Feature/EnterpriseShipmentExecutionTest.php \
  tests/Feature/EnterpriseShippingPersistenceTest.php \
  tests/Feature/EnterpriseShippingWebhookTest.php \
  tests/Feature/RajaOngkirEnterpriseGatewayTest.php \
  tests/Feature/ShippingSettingsAndCheckoutTest.php \
  tests/Feature/MerchantDeliveryModuleTest.php
```

Automated tests verify Shopindy's internal contracts and failure handling. They do not replace real sandbox and controlled production courier certification.

## Caddy Production Domain Setup

Main repo reference:

- `docs/standards/production-byo-domain-caddy-rollout.md`
- `docs/standards/production-byo-domain-caddy-rollout.pdf`

Important app-side files:

- `app/Http/Controllers/InternalDomainTlsAllowedController.php`
- `config/services.php`
- `routes/web.php`
- `tests/Feature/CaddyTlsDomainAskEndpointTest.php`

Important server-side files from the rollout doc:

- `/etc/caddy/Caddyfile`
- `/etc/systemd/system/caddy.service.d/override.conf`

Production env values to verify:

```env
APP_URL=https://app.shopindy.id
IDENTITY_DOMAIN_SUFFIX=app.shopindy.id
SESSION_DOMAIN=null
SESSION_COOKIE=__Host-shopindy-session
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
SESSION_PARTITIONED_COOKIE=false
SESSION_ENCRYPT=true
CADDY_ASK_TOKEN=YOUR_LONG_RANDOM_TOKEN
```

The application rejects production web requests when the required cookie prefix, `Secure`, `HttpOnly`, path, SameSite, partitioning, or session-encryption settings are unsafe.

Caddy checks:

- Caddy listens publicly on `:80` and `:443`.
- nginx/PHP-FPM backend sites listen on localhost ports, not public `80/443`.
- `CADDY_ASK_TOKEN` is set in both Laravel `.env` and the Caddy systemd override.
- Caddy on-demand TLS asks Laravel through the internal localhost URL.
- `app.shopindy.id` and `*.app.shopindy.id` DNS point to the Caddy edge.
- Merchant apex domains use `A @ -> <storefront edge IPv4>`.
- Merchant `www` domains use `CNAME www -> stores.shopindy.id`.
- Merchant `www` records do not point to `app.shopindy.id`.

Useful production commands:

```bash
sudo caddy validate --config /etc/caddy/Caddyfile
sudo systemctl status caddy
sudo systemctl is-enabled caddy
sudo nginx -t
sudo systemctl reload nginx
sudo systemctl restart caddy
```

Laravel Caddy ask endpoint check:

```bash
php artisan test --compact tests/Feature/CaddyTlsDomainAskEndpointTest.php
```
