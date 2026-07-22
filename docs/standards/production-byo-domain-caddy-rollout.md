# Production Domains with Caddy

Date: 2026-04-24

## Goal

Use Caddy as the public edge for:

- Shopindy-owned identity storefront hosts
- BYO custom domains

while keeping the existing nginx/Laravel split behind it.

## Final Architecture

Public edge:

- Caddy listens on `:80` and `:443`
- Caddy handles automatic HTTPS
- Caddy handles on-demand TLS for:
  - Shopindy identity storefront hosts such as `tokoku.app.shopindy.id`
  - BYO custom domains such as `example.com` and `www.example.com`
- Caddy asks Laravel for certificate permission over an internal localhost hop, not over the public app hostname

Internal services:

- nginx platform web on `127.0.0.1:8081`
- nginx central app on `127.0.0.1:8082`
- nginx tenant storefront on `127.0.0.1:8083`

Suggested production host split:

- `shopindy.id` -> platform web
- `app.shopindy.id` -> central app/admin
- `stores.shopindy.id` -> shared storefront edge hostname for merchant `www` CNAME records
- `*.app.shopindy.id` -> wildcard DNS pointing to the same Caddy edge for Shopindy identity storefront hosts

Laravel identity-domain generation:

- set `IDENTITY_DOMAIN_SUFFIX=app.shopindy.id`
- new stores then receive identity hosts like `tokoku.app.shopindy.id`
- the app only serves identity hosts that exist in `store_domains`
- wildcard DNS does not make random subdomains valid; it only routes them to Caddy so the app can decide

BYO merchant DNS:

- apex/root: `A @ -> <storefront edge IPv4>`
- `www`: `CNAME www -> stores.shopindy.id`

Do not point merchant `www` to `app.shopindy.id`.

Shopindy identity DNS:

- `A app.shopindy.id -> <storefront edge IPv4>`
- `A *.app.shopindy.id -> <storefront edge IPv4>`

Keep these records DNS-only if Caddy is your public edge.

## nginx Layout

Move existing nginx sites off public `80/443` and onto localhost ports.

Example tenant config:

```nginx
server {
    listen 127.0.0.1:8083;
    server_name _;

    root /var/www/shopindy/backend/public;
    index index.php index.html;
    client_max_body_size 20M;

    access_log /var/log/nginx/shopindy-tenant-access.log;
    error_log /var/log/nginx/shopindy-tenant-error.log;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

Example platform web config:

```nginx
server {
    listen 127.0.0.1:8081;
    server_name shopindy.id;

    location / {
        proxy_pass http://127.0.0.1:3000;
        proxy_http_version 1.1;

        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $http_x_forwarded_for;
        proxy_set_header X-Forwarded-For $http_x_forwarded_for;
        proxy_set_header X-Forwarded-Host $http_x_forwarded_host;
        proxy_set_header X-Forwarded-Proto $http_x_forwarded_proto;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_cache_bypass $http_upgrade;
    }
}
```

Example central app config:

```nginx
server {
    listen 127.0.0.1:8082;
    server_name app.shopindy.id;

    root /var/www/shopindy/backend/public;
    index index.php index.html;
    client_max_body_size 20M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

Validate and reload nginx:

```bash
sudo nginx -t
sudo systemctl reload nginx
```

## Caddy Install

Install from the official package repository.

```bash
sudo apt install -y debian-keyring debian-archive-keyring apt-transport-https curl
curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/gpg.key' | sudo gpg --dearmor -o /usr/share/keyrings/caddy-stable-archive-keyring.gpg
curl -1sLf 'https://dl.cloudsmith.io/public/caddy/stable/debian.deb.txt' | sudo tee /etc/apt/sources.list.d/caddy-stable.list
sudo chmod o+r /usr/share/keyrings/caddy-stable-archive-keyring.gpg
sudo chmod o+r /etc/apt/sources.list.d/caddy-stable.list
sudo apt update
sudo apt install caddy
```

## systemd Setup

Yes, Caddy should be managed by systemd and enabled on boot.

Check status:

```bash
sudo systemctl status caddy
```

Enable automatic startup after reboots:

```bash
sudo systemctl enable --now caddy
```

Confirm:

```bash
sudo systemctl is-enabled caddy
```

Expected:

```text
enabled
```

If you set or change environment variables for the service, reload systemd and restart Caddy:

```bash
sudo systemctl daemon-reload
sudo systemctl restart caddy
```

## CADDY_ASK_TOKEN

Generate a long random token:

```bash
openssl rand -hex 32
```

Add it to Laravel `.env`:

```env
CADDY_ASK_TOKEN=YOUR_LONG_RANDOM_TOKEN
```

Add the same token to the Caddy systemd override:

Path:

`/etc/systemd/system/caddy.service.d/override.conf`

```ini
[Service]
Environment="CADDY_ASK_TOKEN=YOUR_LONG_RANDOM_TOKEN"
```

Then:

```bash
sudo systemctl daemon-reload
sudo systemctl restart caddy
sudo systemctl show caddy --property=Environment
```

## Laravel Environment

At minimum, production should include:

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

After changing these values:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
```

Notes:

- `IDENTITY_DOMAIN_SUFFIX` controls newly created identity storefront domains
- existing stores keep their saved `store_domains.hostname` values until you migrate them
- sessions must remain host-only so central merchant authentication is never sent to tenant storefront hosts
- `__Host-` cookie names require HTTPS, `Secure`, `Path=/`, and no `Domain` attribute
- production web requests fail closed when any required session-cookie or session-encryption setting above is unsafe

## Production Caddyfile

Path:

`/etc/caddy/Caddyfile`

```caddy
{
    email ops@shopindy.id

    on_demand_tls {
        ask http://127.0.0.1:8082/internal/domains/tls-allowed?token={$CADDY_ASK_TOKEN}
    }
}

shopindy.id {
    reverse_proxy 127.0.0.1:8081
}

app.shopindy.id {
    reverse_proxy 127.0.0.1:8082
}

stores.shopindy.id {
    reverse_proxy 127.0.0.1:8083
}

https:// {
    tls {
        on_demand
    }

    reverse_proxy 127.0.0.1:8083
}
```

Validate and load:

```bash
sudo caddy validate --config /etc/caddy/Caddyfile
sudo systemctl restart caddy
```

Do not leave `debug` enabled in production because it can expose sensitive request details in logs.

Why the ask endpoint uses `127.0.0.1`:

- the shared token is still part of the URL, because that is how Caddy's built-in `ask` flow works
- keeping the request on localhost removes public-network exposure for that hop
- it also avoids dependence on the public `app.shopindy.id` hostname just to authorize certificate issuance
- local logging can still expose the token, so keep debug logging off and avoid full-URL logging for this route where practical

How this routes:

- `shopindy.id` -> explicit block -> `127.0.0.1:8081`
- `app.shopindy.id` -> explicit block -> `127.0.0.1:8082`
- `stores.shopindy.id` -> explicit block -> `127.0.0.1:8083`
- `tokoku.app.shopindy.id` -> catch-all `https://` block -> `127.0.0.1:8083`
- `example.com` and `www.example.com` -> catch-all `https://` block -> `127.0.0.1:8083`

You do not need one explicit Caddy block per identity storefront hostname.

## Repo Files Required

### Caddy ask endpoint and config

- `app/Http/Controllers/InternalDomainTlsAllowedController.php`
- `routes/web.php`
- `config/services.php`

### HTTPS/proxy behavior

- `bootstrap/app.php`

### Storefront activation and routing behavior

- `app/Http/Middleware/RedirectToPrimaryDomain.php`
- `app/Http/Middleware/ResolveStoreFromHost.php`
- `app/Support/CentralAppHostResolver.php`
- `app/Services/ExternalDomainReadinessService.php`

### Tests

- `tests/Feature/CaddyTlsDomainAskEndpointTest.php`
- `tests/Feature/TenantDomainResolutionTest.php`
- `tests/Feature/MerchantPaymentsSettingsDomainsTest.php`

## What Each App Change Does

### `InternalDomainTlsAllowedController`

- Accepts Caddy ask requests
- Verifies the shared token
- Allows apex custom domains that are eligible for TLS issuance
- Allows `www.<apex>` for an eligible apex custom domain
- Allows active Shopindy identity storefront domains such as `tokoku.app.shopindy.id`

### `bootstrap/app.php`

- Trusts forwarded headers from localhost
- Keeps redirects and generated URLs on `https` behind Caddy

### `RedirectToPrimaryDomain`

- Lets `pending_ssl` custom domains serve directly during activation
- Prevents readiness checks from being redirected back to the identity domain

### `ResolveStoreFromHost`

- Resolves a storefront by hostname
- During provisioning, lets `www.<apex>` resolve through the apex custom domain before the dedicated `www` row exists

### `CentralAppHostResolver`

- Avoids treating the temporary provisioning `www` companion host as a central app host in local/testing

### `ExternalDomainReadinessService`

- Promotes domains from `pending_dns` to `pending_ssl` to `active`
- Refreshes `updated_at` even when the status does not change, so "Last checked" stays current
- Creates the active `www` companion row when readiness is complete
- Auto-promotes the newly active custom domain to primary if the store is still using its identity domain as primary

### `VerifyExternalDomainReadinessJob`

- Automatically rechecks external domains in the background while they remain `pending_dns` or `pending_ssl`
- Reduces the need for merchants to click Retry verification repeatedly

## Identity Storefront Flow

1. Merchant creates a store
2. Laravel creates an identity domain such as `tokoku.app.shopindy.id`
3. Wildcard DNS routes `tokoku.app.shopindy.id` to Caddy
4. First HTTPS request reaches Caddy
5. Caddy asks Laravel whether `tokoku.app.shopindy.id` is an allowed storefront hostname
6. Laravel returns `200` only if that identity domain exists and is active
7. Caddy obtains the per-host certificate on demand
8. Request proxies to `127.0.0.1:8083`
9. Laravel resolves the store from `store_domains.hostname`

## BYO Merchant Flow

1. Merchant adds `example.com`
2. App stores it as `pending_dns`
3. Merchant sets DNS:
   - `A @ -> <storefront edge IPv4>`
   - `CNAME www -> stores.shopindy.id`
4. First allowed HTTPS request reaches Caddy
5. Caddy asks Laravel whether the domain is allowed
6. Laravel returns `200`
7. Caddy obtains the certificate
8. Background verification checks:
   - apex DNS
   - `www` DNS
   - apex HTTPS
   - `www` HTTPS
9. Domain becomes `active`
10. If the store is still using its identity domain as primary, the new active custom domain becomes primary automatically

## Current Activation Behavior

The app now performs external-domain readiness checks automatically:

- the first verification job is queued when the merchant adds the domain
- pending domains are rechecked automatically with delay/backoff
- if the custom domain becomes `active` while the identity domain is still primary, it is promoted to primary automatically

Manual **Retry verification** still exists as a safe fallback for support and merchant self-service.

Operational requirement:

- queue workers must be running
- the scheduler must keep dispatching the recurring domain readiness command

## Deploy Checklist

1. Install Caddy
2. Move nginx sites to localhost ports
3. Add the Caddy systemd override with `CADDY_ASK_TOKEN`
4. Run:

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now caddy
```

5. Deploy repo changes
6. Run:

```bash
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
```

7. Confirm queue workers and scheduler are healthy
8. Validate and restart Caddy
9. Verify identity storefront issuance:

```bash
curl -I https://tokoku.app.shopindy.id
```

10. Verify BYO issuance:

```bash
curl -I https://example.com
curl -I https://www.example.com
```

11. Confirm automatic activation or use Retry verification as fallback

## Useful Commands

Check Caddy listeners:

```bash
sudo ss -tulpn | grep -E ':80|:443|:8081|:8082|:8083'
```

Check Caddy logs:

```bash
sudo journalctl -u caddy -n 100 --no-pager -l
```

Check live Caddy logs:

```bash
sudo journalctl -u caddy -f -l
```

Check Caddy service enablement:

```bash
sudo systemctl is-enabled caddy
```

Check Laravel route:

```bash
php artisan route:list | grep tls-allowed
```

Check the Caddy permission endpoint for an identity storefront host:

```bash
curl -i "http://127.0.0.1:8082/internal/domains/tls-allowed?domain=tokoku.app.shopindy.id&token=YOUR_TOKEN"
```

Check the Caddy permission endpoint for a BYO domain:

```bash
curl -i "http://127.0.0.1:8082/internal/domains/tls-allowed?domain=example.com&token=YOUR_TOKEN"
```

Check that identity storefront records were generated correctly:

```bash
php artisan tinker --execute='dump(\App\Models\StoreDomain::query()->where("hostname", "tokoku.app.shopindy.id")->first()?->only(["hostname","type","status","is_primary","store_id"]));'
```
