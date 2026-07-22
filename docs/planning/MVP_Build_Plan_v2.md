Complete milestone plan with missing UX and user-journey milestones
inserted and dependencies corrected

Rewritten against locked UX, ERD Blueprint v2, Coverage Matrix, and
saved decisions  
Date: 2026-03-13 (Australia/Sydney)

# 1. Why v2 exists

- v1 covered backend progression reasonably well, but under-specified
  several critical user-journey milestones.

- The biggest gap was merchant self-registration/login not being its own
  milestone.

- Customer account/order-history flow, guest order tracking, merchant
  Payments Settings UX, merchant Domains UX, merchant Finance ledger UI,
  and store profile/policy/badges were also not clearly placed in the
  build sequence.

- v2 corrects the milestone order so coding can proceed without jumping
  around or leaving UX holes.

# 2. Non-negotiable build principles

- Build one milestone at a time. Do not jump ahead.

- Multi-tenant safety and hostname resolution come before merchant
  features.

- Merchant journey must be complete in order: register/login -\> create
  store -\> onboarding -\> products -\> design -\> selling setup -\>
  publish.

- Customer journey must be complete before payments/shipping are
  considered done: browse -\> product -\> cart -\> checkout -\> order
  status -\> track order -\> account order history/detail.

- Production architecture remains: Laravel monolith, Filament admin,
  Blade storefront, MySQL, Redis, S3-compatible storage, stateless app
  containers.

# 3. Milestone sequence (v2)

| Milestone | Name                                                    | What gets built                                                                                                                                                                      | Primary tables                                                                                                             | Notes                                           |
|-----------|---------------------------------------------------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|----------------------------------------------------------------------------------------------------------------------------|-------------------------------------------------|
| M0        | Repo + Environment Foundation                           | Laravel app, Filament, Blade + Tailwind + Alpine, Docker/local env, queue/scheduler baseline, health checks                                                                          | users                                                                                                                      | Foundation only                                 |
| M1        | Tenant / Domain Resolution Core                         | stores, store_domains, store_users, CurrentStore service, tenant middleware, primary redirect, coming-soon/published/suspended placeholder storefront pages                          | stores, store_domains, store_users                                                                                         | Accepted already in current build               |
| M2        | Create-Store Onboarding Foundation                      | post-login create-store screen, handle normalization/suggestions, create store + identity domain + store_user, onboarding shell, basic store settings                                | stores, store_domains, store_users                                                                                         | Accepted already in current build               |
| M2.5      | Merchant Auth & Registration                            | public merchant register/login/forgot-password + Google OAuth; after register ask store name immediately; redirect rules for has-store vs no-store users                             | users, store_users, stores                                                                                                 | Missing from v1 and should come before products |
| M3        | Products / Variants / Images / Specs                    | product CRUD, max 2 option dimensions, variant images, product fallback images, specs/metafields, stock fields, single-product hero assignment                                       | products, product_variants, product_images, variant_images, product_attributes, stock_movements                            | Merchant can now add real catalog               |
| M4        | Collections + Navigation + Theme Homepage Editor        | manual collections, menu editor, homepage section editor, theme presets, draft/publish theme JSON, single-product preset                                                             | collections, collection_products, menus, menu_items, store_themes                                                          | Unlocks storefront look/feel                    |
| M5        | Storefront Browse / Product / Cart / Checkout Shell     | collection page filters + quick add, product page sticky ATC + related products, cart, one-page checkout shell, current-price recalculation notice                                   | products, product_variants, collections, collection_products, store_themes, orders, order_items                            | No live payment integration yet                 |
| M5.5      | Customer Accounts + Guest Tracking + Order Status UX    | customer login/register, email verification banner logic, profile with phone/WhatsApp, order history, order detail, guest track-order, order status page                             | customers, customer_addresses, orders, order_items, order_shipments, payment_attempts                                      | Under-specified in v1                           |
| M6        | Orders + Customer Payments + Webhooks + Finance Ledger  | order creation, inventory reservations, hosted payment redirect, payment attempts, webhook handling, paid/expired logic, payment retry/update-order flow, merchant Finance ledger UI | orders, order_items, payment_attempts, inventory_reservations, stock_movements, payment_ledger_entries                     | Merchant can now truly sell                     |
| M6.5      | Merchant Payments Settings + Merchant Domains UI        | xenPlatform activation UX, verification flow shell, payment method toggles, merchant Domains page/wizard, DNS instructions, primary/alias management                                 | store_payments, store_domains                                                                                              | These UIs were missing from v1 sequence         |
| M7        | Shipping + Fulfillment + Printing                       | shipping settings UI, RajaOngkir Starter integration, rate test, shipping snapshots, fulfillment statuses, manual tracking, printable packing slip/address label                     | shipping_profiles, order_addresses, order_shipping_lines, order_shipments, printable_documents                             | Selling ops become complete                     |
| M8        | Discounts + Returns / Refunds                           | discounts UI, checkout discount engine, returns list/create flow, refund section with auto/manual modes, restock toggle                                                              | discounts, discount_redemptions, returns, return_items, refunds                                                            | Post-purchase ops                               |
| M9        | Merchant Billing (Subscription Ladder)                  | 7-day free trial, intro pricing 3 months, standard pricing, invoice generation, stable links, prepay 3/6/12 with discounts, overdue banners, checkout blocking after grace           | subscription_plans, store_subscriptions, subscription_invoices, subscription_prepay_orders, billing_overrides              | Platform monetization core                      |
| M10       | Notifications + Template Editor                         | store notification toggles, ID/EN template overrides, variable validation, preview/test-send, outbox worker, billing reminders, order notifications                                  | store_notification_settings, notification_templates, notification_outbox                                                   | System messaging becomes operational            |
| M11       | Staff Permissions + Platform Admin Ops                  | staff/admin roles, permissions matrix, platform global search, store profile, impersonation, support notes, separate audit logs, billing overrides UI                                | store_users, platform_admin_users, admin_impersonation_logs, merchant_audit_logs, platform_audit_logs, store_support_notes | Merchant teams + owner support layer            |
| M12       | Risk / System Settings / Analytics / CMS / Landing Site | risk flags, suspensions, system settings UI, analytics funnel/revenue/churn, bilingual landing site CMS, public SaaS landing site implementation                                     | store_risk_flags, store_suspensions, system_settings, analytics_events, cms_pages                                          | Owner-side control + marketing site             |

# 4. What was missing from v1 and is now fixed

- Merchant registration/login is now a dedicated milestone (M2.5).

- Customer account, order history/detail, and guest order tracking now
  have their own milestone (M5.5).

- Merchant Payments Settings UX and Merchant Domains UX are now
  explicitly placed (M6.5).

- Merchant Finance / Payment Ledger UI is explicitly attached to M6
  instead of being only implied by orders/payments.

- Store profile / policy pages / trust badges now sit naturally with M2
  and later settings milestones instead of being lost in generic
  settings language.

- Platform landing site build is now explicitly tied to M12 instead of
  only saying CMS.

# 5. Stop / Go Gates

| Before you start... | Must be true                                                                                  |
|---------------------|-----------------------------------------------------------------------------------------------|
| M2.5                | M1 and M2 are accepted; create-store flow works; admin route safety is stable                 |
| M3                  | Merchant auth is complete enough that a real merchant can register/login and reach onboarding |
| M5                  | Products + collections + theme homepage draft/publish exist                                   |
| M6                  | Checkout shell + order creation are stable                                                    |
| M7                  | Orders and payment attempts are stable                                                        |
| M9                  | Merchant can activate payments and shipping; notifications foundation exists or is stubbed    |
| M11                 | Merchant admin modules are stable enough to add staff access safely                           |

# 6. What is already done in the current repo

- M1 accepted: tenant/domain resolution core is implemented and
  verified.

- M2 accepted: create-store onboarding foundation and basic store
  settings are implemented and tested.

- Next recommended build step is M2.5 (Merchant Auth & Registration)
  before M3.

# 7. Recommended immediate next step

- Do not jump to products yet.

- Implement M2.5 next so the real merchant journey is complete: register
  -\> login -\> create store -\> onboarding shell.

- Only after M2.5 is accepted should you move to M3 Products.
