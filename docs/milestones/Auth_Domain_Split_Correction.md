# Auth_Domain_Split_Correction.md

Implement a central-auth / central-admin domain split correction patch only.

This is a focused architecture correction patch.
Do not rename milestones.
Do not drift into M11 feature expansion.
Do not redesign merchant UX, platform UX, storefront UX, or auth flows beyond the host/domain split required here.

## First
1. Read AGENTS.md
2. Read /docs/agents/role-usage.md
3. Read:
   - /docs/architecture/Tenant_Domain_Spec_v1.docx
   - /docs/architecture/Routes_and_Screens_v1.docx
   - /docs/architecture/LOCKED_UX_SPEC_v1.docx
   - /docs/architecture/Text_ERD_Data_Blueprint_v2.docx
   - /docs/planning/MVP_Build_Plan_v2.docx
   - current auth, route, middleware, panel provider, tenant-resolution, and login-related files

## You must use these agents
1. design-ui-designer
2. engineering-backend-architect
3. engineering-senior-developer
4. engineering-frontend-developer
5. engineering-senior-developer final review

## Task
Correct the current auth/domain architecture so merchant and platform authentication/admin are served only from the central app domain, while storefront tenant hostnames serve only storefront/customer surfaces.

## PRIMARY GOAL
- Prevent merchant users from logging in through storefront tenant hostnames.
- Make merchant login central to the SaaS app, not attached to a store hostname.
- Keep customer/storefront flows on tenant hostnames.
- Preserve tenant safety and avoid cross-store confusion.

## PROBLEM TO FIX
Current bad behavior:
- Store A hostname: storea.localhost
- Store B hostname: storeb.localhost
- Merchant user for Store B can hit storea.localhost/merchant/login and authenticate there
This is architecturally wrong even if later authorization limits access.

## TARGET ARCHITECTURE

### Central app domain only
- localhost/merchant/login
- localhost/admin
- localhost/platform/login
- localhost/platform

### Tenant storefront hostnames only
- storea.localhost/
- storea.localhost/products/{handle}
- storea.localhost/cart
- storea.localhost/checkout
- storea.localhost/orders/{order_number}
- storea.localhost/track
- storea.localhost/customer/login
- storea.localhost/account
(and equivalent for other stores)

## CRITICAL RULES
- Merchant authentication must not be served from storefront tenant hostnames.
- Merchant admin must not be served from storefront tenant hostnames.
- Platform admin authentication must not be served from storefront tenant hostnames.
- Platform admin must not be served from storefront tenant hostnames.
- Customer/storefront auth and account pages remain tenant-hostname based.
- Storefront tenant resolution by hostname remains intact for storefront/customer routes.
- Admin routes must remain central and must not be broken by tenant middleware.
- Do not weaken auth or tenant isolation to make this easier.
- Do not introduce a fake “current store by hostname” concept for merchant admin.
- Merchant admin store context must come from authenticated store membership / chosen store context, not storefront hostname.
- Keep changes additive and minimal.

## IN SCOPE
1. Centralize merchant login to central app host only
2. Centralize merchant admin routes/panel to central app host only
3. Centralize platform login/routes/panel to central app host only
4. Restrict storefront tenant hosts to storefront/customer routes only
5. Add explicit middleware/route protection so storefront hosts reject merchant/platform routes
6. Preserve customer login/account on storefront hosts
7. Preserve tenant/storefront hostname resolution for storefront pages
8. Add tests proving the wrong login path no longer works

## OUT OF SCOPE
- M11 staff permissions feature work
- M11 platform ops surfaces beyond what already exists
- multi-store switcher UI redesign
- new merchant onboarding redesign
- new platform auth UX redesign
- customer auth redesign
- marketing site redesign
- domain onboarding redesign

## ROUTE / HOST CONTRACT

### Central app host
Assume central app host is the non-tenant app domain in local/dev, such as localhost.
On this host only, allow:
- /merchant/login
- /merchant/logout if present
- /admin/*
- /platform/login
- /platform/*
- any existing central SaaS auth/app routes that are not storefront-customer routes

### Tenant storefront hosts
On tenant hosts such as storea.localhost, storeb.localhost, allow storefront/customer routes only:
- /
- /collections/{handle}
- /products/{handle}
- /cart
- /checkout
- /orders/{order_number}
- /track
- /customer/login
- /account/*
- policy/content storefront routes

Block or hard-fail:
- /merchant/*
- /admin/*
- /platform/*

## BEHAVIOR RULES
- If a merchant or platform route is requested on a tenant storefront host, return the safest truthful response:
  - preferred: 404
  - acceptable if already consistent in the app: redirect to central app login/admin entry
Choose one behavior and keep it consistent.
Recommended safe behavior: 404 on tenant hosts for merchant/platform routes.
- If a customer/storefront route is requested on the central app domain, do not accidentally resolve it as a tenant storefront request unless you already intentionally support a central marketing site.
- Customer login must remain store-contextual on storefront domains.
- Merchant login must become app-contextual on the central domain.

## AUTH / PANEL REQUIREMENTS
- Merchant panel remains Filament, but central only.
- Platform panel remains separate and central only.
- Do not make platform a role inside the merchant panel.
- Keep or introduce separate auth/provider handling as already appropriate.
- Preserve the route prefixes already established where possible:
  - merchant admin under /admin
  - platform admin under /platform
  - merchant login under /merchant/login
  - customer login under /customer/login
- The key correction is host/domain placement, not path renaming.

## TENANT / STORE CONTEXT RULES
- Storefront request context continues to resolve from hostname via store_domains.
- Merchant admin request context must not rely on storefront hostname.
- Merchant access to stores must come from store_users membership.
- If the current merchant admin area already assumes one current store in session/service, preserve that pattern.
- Do not derive current merchant store from the current HTTP host when on central app domain.
- If a merchant has access to exactly one store, preserve the simplest safe behavior.
- If multiple stores are theoretically possible, do not overbuild a switcher here; just preserve compatibility and avoid bad assumptions.

## IMPLEMENTATION REQUIREMENTS
Review and correct as needed:
- route registration
- route groups by domain/host
- tenant resolution middleware placement
- Filament panel route registration / domain scoping
- merchant login controller/routes
- platform login controller/routes
- customer login controller/routes
- middleware that currently allows merchant/platform paths on tenant hosts
- any redirects that incorrectly point merchant auth to tenant domains

Add clear host-aware middleware or equivalent separation such as:
1. ResolveStoreFromHost
   - only where storefront/customer routes need tenant resolution
2. RedirectToPrimaryDomain
   - storefront only
3. EnsureStorefrontAccessible
   - storefront only
4. EnsureCentralAppHost
   - merchant/platform auth + admin only
5. EnsureTenantStorefrontHost
   - storefront/customer routes only

Do not blindly apply tenant middleware to central app admin/auth routes.

## DESIGN / UX REQUIREMENTS
Minimal UI change only.
No broad redesign.
If needed, update only small labels/help text to reflect the central login model truthfully.

If any login/help copy mentions store-specific merchant login from storefront hostnames, correct it.

## TESTING REQUIREMENTS
Add targeted tests for at least:
1. merchant login route is available on central app host
2. merchant login route is not available on tenant storefront host
3. platform login route is available on central app host
4. platform login route is not available on tenant storefront host
5. customer login route is available on tenant storefront host
6. customer login route is not incorrectly served from merchant/platform central area unless intentionally supported
7. tenant storefront home/product/cart/checkout still resolve correctly by hostname
8. central merchant admin routes are not broken by tenant middleware
9. merchant user from Store B cannot authenticate through storea.localhost/merchant/login because that surface no longer exists there
10. authorized merchant user can still authenticate centrally and reach merchant admin
11. platform routes remain central only
12. no regression in primary domain redirect/storefront accessibility logic

Run at least:
- php artisan view:clear
- php artisan view:cache
- targeted auth/domain tests
- directly affected tenant/storefront tests
- directly affected merchant admin tests

## EXPECTED OUTPUT FORMAT
1. screen contract restated by design-ui-designer
2. review notes from engineering-senior-developer
3. files changed by engineering-frontend-developer
4. final review from engineering-senior-developer
5. tests run and results
6. TODOs
7. assumptions made
