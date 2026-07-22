# Text ERD Data Blueprint v2 — Full Milestone-Aligned Version (M1–M12)

## Purpose
This document is the consolidated **milestone-aligned ERD/data blueprint** for the Shopindy roadmap from **M1 through M12**.

It is designed to:
- stay aligned with the original **MVP_Build_Plan_v2** style milestone progression
- incorporate all locked decisions discussed so far
- distinguish clearly between:
  - already-implemented data domains
  - later-planned data domains
  - projection fields vs source-of-truth fields
  - merchant admin, storefront customer, and platform-owner concerns
- reduce roadmap/schema drift by showing **which entities belong to which milestone family**

This document is intentionally detailed and not simplified.

---

# Reading Guide

## How this document is organized
This document is organized in four layers:

1. **Milestone-Aligned Entity Map (M1–M12)**  
   Shows which entities belong to which milestone and what each milestone is responsible for.

2. **Consolidated Entity Dictionary**  
   Gives the full detailed description of each entity, important fields, relationships, and locked rules.

3. **Cross-Milestone Relationship Summary**  
   Provides a quicker dependency map between major entity families.

4. **Locked Data Rules and Production Guardrails**  
   Captures rules that must remain true across milestones and implementations.

---

## Important scope note
Up to the current state of the project, earlier milestones through **M6.5** have been discussed and shaped in much more detail than later milestones.

So for **M7–M12**, this ERD includes:
- the entities and data responsibilities already discussed in our roadmap conversations
- the locked product rules already agreed
- the natural continuation of the architecture
- clearly marked assumptions where the exact milestone label may not have been restated line-by-line in the latest conversation

This means the later sections are still deliberate and specific, but some exact milestone naming/grouping for M7–M12 is inferred from the roadmap themes already agreed:
- shipping
- discounts
- order operations / fulfillment
- returns / refunds completion
- staff / permissions
- billing / platform admin / analytics / risk / support

---

# Milestone-Aligned Entity Map

## M1 — Tenant / Domain Resolution

### Primary entities
- `stores`
- `store_domains`

### Responsibilities
- define the tenant/store as the root unit
- map domains/hostnames to stores
- preserve provider identity domain
- support primary custom domain and aliases
- enforce storefront visibility status

### Locked rules
- identity domain always exists
- one primary active domain per store
- aliases redirect to primary
- storefront visibility derives from store status
- `/admin` remains central/admin-safe and is not resolved through storefront domain logic

---

## M2 — Create Store / Onboarding / Store Settings Foundation

### Primary entities
- `stores`
- `store_domains`
- store-level basic settings fields on `stores`
- optional later support note/settings entities if needed

### Responsibilities
- create the store
- create provider identity domain
- set onboarding/setup baseline
- maintain basic store identity/settings state

### Locked rules
- store exists before products, themes, payments, or storefront publishing
- onboarding may begin with partial/default placeholder state
- provider identity domain is not removable

---

## M2.5 — Merchant Auth / Registration

### Primary entities
- `users`
- `store_users`

### Responsibilities
- admin-side authentication
- store ownership and staff membership
- merchant vs staff relationship to stores
- later platform-owner/admin reuse of the same `users` table

### Locked rules
- `users` are admin-side identities only
- storefront customers do not authenticate through `users`
- merchant/platform auth remains on `users`
- store access is granted through `store_users`

---

## M3 — Products / Variants / Images / Specs

### Primary entities
- `products`
- `product_variants`
- `product_images`
- `variant_images`
- `product_attributes`

### Responsibilities
- merchant product catalog
- variant inventory structure
- product/variant image structure
- specs/metafields outside 2-option variant limit

### Locked rules
- max 2 variant dimensions in MVP
- extra details belong in attributes/specs, not more variants
- variant image fallback to product images exists
- product weight is required for shipping-ready products
- product status controls storefront availability

---

## M4A — Collections

### Primary entities
- `collections`
- `collection_products`

### Responsibilities
- manual product grouping
- collection ordering
- future-proof optional rules field for automated collections later

### Locked rules
- manual collections only in current MVP
- collection membership is explicit

---

## M4B — Navigation / Menus

### Primary entities
- `menus`
- `menu_items`
- `store_pages`

### Responsibilities
- main/footer menu structure
- page targets for menus
- policy/content pages foundation

### Locked rules
- fixed menu keys in MVP: `main`, `footer`
- page links can target `store_pages`
- nested menu UI is deferred even if `parent_id` exists

---

## M4C — Theme Homepage Editor

### Primary entities
- `store_themes`

### Responsibilities
- homepage section draft/publish structure
- global theme settings
- preset/theme key selection

### Locked rules
- `draft_settings_json` and `published_settings_json` are separate
- `global_settings_json` remains shared current global theme settings for MVP
- section-based editor, not a freeform page builder

---

## M5 — Storefront Shell

### Primary entities already used
- `stores`
- `products`
- `collections`
- `menus`
- `store_pages`
- `store_themes`

### Responsibilities
- live storefront rendering
- homepage
- collections/list page
- product page
- cart
- checkout shell
- page route rendering

### Locked rules
- Minimal is the baseline storefront theme
- storefront rendering reads published theme state
- storefront performance/lightweight behavior is important

---

## M5.5 — Customer Accounts + Guest Tracking + Order Status UX

### Primary entities
- `customers`
- `orders`
- `order_items`
- `order_addresses`
- `order_shipping_lines`
- `order_shipments`

### Responsibilities
- storefront customer identity
- customer order history/detail
- guest order tracking
- customer-facing order status UX

### Locked rules
- storefront customers are separate from admin-side `users`
- guest tracking uses order snapshots
- customer pages are storefront-themed, not Filament
- shared customer account/order UX foundation with light theme adaptation

---

## M5.6 — Customer Auth Separation Refactor

### Primary entities reinforced
- `customers`
- `users`
- `store_users`

### Responsibilities
- split admin-side auth and storefront customer auth cleanly
- preserve merchant/platform auth on `users`
- keep storefront customer auth on `customers`

### Locked rules
- `users` = platform owner/staff + merchant owner/staff
- `customers` = storefront shoppers
- storefront auth must not depend on `users`

---

## M5.x — Storefront Theme Architecture Refactor

### Primary data effect
No major new entity family required.

### Responsibilities
- theme-aware rendering architecture
- theme resolver + fallback to Minimal
- clean separation between shared storefront layer and theme-specific templates

### Locked rules
- data model remains largely unchanged
- rendering architecture changes do not rework the storefront domain

---

## M6A — Payment Core Domain

### Primary entities
- `payment_provider_accounts`
- `store_payment_fee_profiles`
- `store_wallet_policies`
- `payment_intents`
- `payment_attempts`
- `transactions`
- `refunds`
- `merchant_wallets`
- `wallet_ledger_entries`
- `payout_requests`
- `webhook_events`

### Responsibilities
- checkout payment lifecycle core
- order -> stock reservation -> intent -> attempt
- retry flow
- transaction snapshots
- pending balance posting
- refund/payout request foundations
- webhook inbox
- internal source of truth for payment state

### Locked rules
- `orders.payment_status` is projection only
- retry uses same order + same intent + new attempt
- one active customer-visible attempt at a time
- successful payment posts to `pending_balance`
- settlement is metadata/reconciliation only
- wallet ledger is source of truth
- wallet snapshot is cache only

---

## M6B — Xendit Adapter Integration

### Primary entities already introduced in M6A and now provider-backed
- `payment_provider_accounts`
- `payment_attempts`
- `refunds`
- `payout_requests`
- `webhook_events`
- `transactions`

### Responsibilities
- real Xendit-backed payment attempt creation
- webhook validation and translation
- refund adapter foundation
- payout/transfer adapter foundation
- provider account identity/provisioning foundations

### Locked rules
- payment core remains source of truth
- Xendit behavior maps into the core, not around it
- real sub-account/provider provisioning must not happen from generic bootstrap anymore
- provider provisioning trigger belongs to merchant-facing payments onboarding flow

---

## M6.5 — Merchant Payments Settings + Merchant Domains UI

### Primary data surfaces
- `payment_provider_accounts`
- `store_payment_fee_profiles`
- `store_wallet_policies`
- `store_domains`
- `stores`

### Responsibilities
- merchant-facing payment onboarding / provider setup trigger
- merchant-facing payment account status
- payment-method availability UI
- checkout readiness explanation
- merchant domains management UI
- correct trigger for real Xendit provisioning

### Locked rules
- generic defaults/bootstrap must not auto-provision real provider accounts
- merchant Payments Settings is the correct onboarding trigger
- identity domain always exists
- only active domains may become primary
- aliases redirect to primary

---

## M7 — Shipping Settings / Shipping Readiness / Shipping Rate Foundation

### Primary entities
- `store_shipping_settings`
- `store_shipping_origins`
- `shipping_providers` (optional config table if needed)
- `shipping_rate_cache` or `shipping_quote_snapshots` (optional implementation choice)
- existing `order_shipping_lines`
- existing `order_shipments`

### Responsibilities
- merchant shipping origin settings
- domestic shipping setup
- shipping rate readiness
- shipping calculation inputs
- courier/service selection persistence at checkout
- shipping configuration per store

### Locked rules already discussed
- domestic Indonesia shipping is in scope
- store-specific shipping origin city is needed
- optional subdistrict support should be future-proofed
- weight required, dimensions optional
- test-rates flow expected
- order shipping line remains snapshot of chosen shipping at checkout

### Important data note
If live courier/provider integration is not fully active yet, the model should still support:
- quote request context
- quote selection snapshot
- later provider response persistence if needed

---

## M8 — Discounts / Coupons / Pricing Rules

### Primary entities
- `discounts`
- `discount_redemptions`
- optional `discount_product_scopes`
- optional `discount_collection_scopes`

### Responsibilities
- coupon/discount definitions
- min spend
- usage limits
- start/end scheduling
- subtotal-only application
- redemption tracking

### Locked rules already discussed
- coupon field on checkout only
- support percent-off and fixed-amount codes
- discount applies to items subtotal only, not shipping
- validation states include invalid / expired / min spend / usage limit / not applicable
- revalidate/remove if cart changes

---

## M9 — Merchant Orders / Fulfillment / Operational Order Management

### Primary entities
- `orders`
- `order_items`
- `order_shipments`
- `inventory_reservations`
- optional `order_status_logs`
- optional `payment_attempt_logs` / timeline structures if implemented later
- existing `transactions`

### Responsibilities
- merchant-side order list and detail
- fulfillment progression
- packed/shipped operational states
- print packing slip / address label
- invoice expiry handling
- payment-link regeneration on existing order
- inventory release on expiry / cancel
- stock deduction on successful payment

### Locked rules already discussed
- hold/reserve stock when order is created
- release stock on invoice expiry/cancel
- deduct stock_on_hand when payment is confirmed paid
- single shipment per order in MVP
- packed/in-progress optional step before shipped
- regenerate payment link reuses order, checks stock, reactivates reservation if possible
- if insufficient stock after expiry, recreate cart/update order flow is needed rather than silently overcommitting

### Important data entities to include
- `inventory_reservations`
- optional `stock_movements` planned later if you want full inventory history
- fulfillment timeline/logging entity if operational audit trail is needed

---

## M10 — Returns / Refunds Completion

### Primary entities
- `returns`
- `return_items`
- existing `refunds`
- optional `refund_allocations`
- optional `restock_events`

### Responsibilities
- merchant-side return record
- item/qty/reason/status
- restock toggle
- refund linkage and completion
- later provider-confirmed refund accounting integration

### Locked rules already discussed
- MVP-lite returns
- return record with items, quantity, reason, status
- restock toggle
- automated refunds only for supported methods later
- manual fallback for other methods
- customer-side returns initiation is not full self-service in MVP

### Important relationship rule
A return may exist without immediate final refund completion.
Refund finalization still follows provider-confirmed refund outcome.

---

## M11 — Staff / Permissions / Admin Operations

### Primary entities
- existing `users`
- existing `store_users`
- optional `permissions`
- optional `store_user_permissions`
- optional `roles` if generalized later
- audit logs if already introduced or planned

### Responsibilities
- merchant staff management
- admin vs staff differentiation
- module-level permission toggles
- admin-only modules
- operational security boundaries

### Locked rules already discussed
- two merchant-facing user types in UI: Store Admin and Staff
- underlying model should be future-proof for broader RBAC
- sensitive modules are admin-only
- staff permissions are configured per staff member via module toggles
- sidebar and blocked routes reflect permissions

### Optional related entities
- `merchant_audit_logs`
- `platform_audit_logs`
- `admin_impersonation_logs`

These may begin in M11 or M12 depending on platform/admin scope packaging.

---

## M12 — Billing / Platform Admin / Risk / Analytics / Support

### Primary entities
- `subscription_plans`
- `subscriptions`
- `subscription_invoices`
- `billing_overrides`
- `store_support_notes`
- `store_suspensions`
- `notification_templates`
- `store_notification_settings`
- `platform_audit_logs`
- `merchant_audit_logs`
- `admin_impersonation_logs`
- `risk_flags`
- `risk_events`
- optional `system_settings`
- optional `platform_analytics_snapshots`

### Responsibilities
- platform-side billing and subscription state
- trial / intro pricing / standard pricing
- invoice/payment-link-based billing
- overdue/grace logic
- platform-admin search/support notes
- billing override for checkout enablement
- risk/fraud signals
- platform notifications
- platform auditability
- platform analytics

### Locked rules already discussed
- subscription billing is separate from customer order payments
- anniversary billing model
- 7-day due/grace window
- intro pricing ladder
- stable payment link per subscription invoice where possible
- platform admin can manually send reminders
- billing overdue can block checkout while storefront browsing may remain allowed
- support notes exist per store
- billing override can temporarily re-enable checkout
- impersonation exists for platform admin with clear logging
- risk signals should be explainable and points-based
- notification templates/settings support email + WhatsApp system messaging

---

# Consolidated Entity Dictionary

## stores
Represents one merchant storefront/tenant.

Important fields:
- `id`
- `name`
- `handle`
- `status` (`coming_soon`, `published`, `suspended`)
- `storefront_mode`
- `hero_product_id` nullable
- basic identity/contact fields as needed
- timestamps

Relationships:
- has many `store_domains`
- has many `store_users`
- has many `customers`
- has many `products`
- has many `collections`
- has many `menus`
- has many `store_pages`
- has one `store_theme`
- has many `orders`
- has one `merchant_wallet`
- has many `payment_provider_accounts`
- has one `store_payment_fee_profile`
- has one `store_wallet_policy`
- has one `store_shipping_settings`
- has many `subscriptions` / or one active subscription state depending on final billing model
- has many `store_support_notes`
- has many `risk_flags`
- has many `store_notification_settings`/overrides depending on final notification schema

Core rules:
- identity domain always exists
- one primary active domain per store
- checkout enablement depends on store status + payment readiness + billing rules

---

## store_domains
Maps domains/hostnames to stores.

Important fields:
- `id`
- `store_id`
- `hostname`
- `type` (`identity`, `custom`)
- `status`
- `is_primary`
- `verified_at` nullable if needed
- timestamps

Core rules:
- only active domains may become primary
- aliases redirect to primary
- provider identity domain remains part of the store model
- custom domains may be pending verification/setup before activation

---

## users
Admin-side identities only.

Includes:
- platform owner
- platform staff
- merchant owner
- merchant staff

Important fields:
- `id`
- `name`
- `email`
- `password`
- `remember_token`
- timestamps
- platform role / admin flags if used

Core rules:
- storefront customers do not authenticate through `users`

---

## store_users
Links admin-side users to stores.

Important fields:
- `id`
- `store_id`
- `user_id`
- `role`
- `is_owner` or equivalent if needed
- permissions payload or later related permission rows
- timestamps

Core rules:
- merchant/store access is scoped here
- store admin vs staff logic lives here plus permissions structure

---

## customers
Storefront shopper identities.

Important fields:
- `id`
- `store_id`
- `user_id` nullable transitional compatibility only if still present
- `name`
- `email`
- `email_verified_at` nullable
- `phone`
- `phone_normalized`
- `password`
- `remember_token`
- timestamps

Core rules:
- storefront auth uses `customers`
- email uniqueness per store where present
- normalized phone uniqueness per store where present
- `customers.user_id` is transitional compatibility only, not auth dependency

---

## products
Important fields:
- `id`
- `store_id`
- `title`
- `handle`
- `description`
- `status`
- `product_type`
- `has_variants`
- `price`
- `compare_at_price`
- `track_inventory`
- `weight`
- timestamps

Core rules:
- product status controls storefront visibility
- weight required for shipping-ready products

---

## product_variants
Important fields:
- `id`
- `product_id`
- `sku`
- option/value columns
- `price_override`
- `stock_on_hand`
- optional cached `reserved_quantity` later if used
- timestamps

Core rules:
- max 2 variant dimensions in MVP

---

## product_images
Important fields:
- `id`
- `product_id`
- `image_url` or media pointer
- `position`
- `is_primary`
- timestamps

---

## variant_images
Important fields:
- `id`
- `variant_id`
- `image_url` or media pointer
- `position`
- `is_primary`
- timestamps

---

## product_attributes
Important fields:
- `id`
- `product_id`
- `key`
- `value`
- grouping/category fields if needed
- timestamps

Purpose:
- specs/metafields beyond variant combinations

---

## collections
Important fields:
- `id`
- `store_id`
- `name`
- `handle`
- `description`
- `status`
- `image_url`
- `rules_json` nullable
- timestamps

Core rules:
- manual collections only in current MVP UI
- future automated rules may use `rules_json`

---

## collection_products
Important fields:
- `id`
- `collection_id`
- `product_id`
- `position`

---

## menus
Important fields:
- `id`
- `store_id`
- `key` (`main`, `footer`)
- timestamps

---

## menu_items
Important fields:
- `id`
- `menu_id`
- `parent_id` nullable
- `position`
- `label`
- `link_type` (`home`, `collection`, `product`, `page`, `custom_url`)
- `link_ref_id` nullable
- `url` nullable
- `open_new_tab`
- timestamps optional per implementation

Core rules:
- single-level merchant UI in MVP even if `parent_id` exists

---

## store_pages
Important fields:
- `id`
- `store_id`
- `type`
- `title`
- `content_html`
- `is_enabled`
- `updated_at`

Used for:
- policy pages
- menu page targets
- storefront `/pages/{slug}` rendering

---

## store_themes
Important fields:
- `id`
- `store_id`
- `preset_key`
- `draft_settings_json`
- `published_settings_json`
- `global_settings_json`
- timestamps

Core rules:
- draft and published homepage settings are separate
- global settings remain shared current state for MVP

---

## orders
Important fields:
- `id`
- `store_id`
- `customer_id` nullable or present depending on flow
- `order_number`
- `status`
- `payment_status` projection only
- currency/totals/discount snapshot fields
- order email snapshot
- order phone snapshot
- timestamps

Core rules:
- `orders.payment_status` is projection only
- historical order display and guest tracking rely on snapshots

Relationships:
- belongs to `store`
- belongs to `customer`
- has many `order_items`
- has many `transactions`
- has one `payment_intent`
- has shipping/address snapshots

---

## order_items
Important fields:
- `id`
- `order_id`
- `product_id` nullable snapshot link
- `variant_id` nullable snapshot link
- `title_snapshot`
- `variant_snapshot`
- `sku_snapshot`
- `quantity`
- `unit_price_snapshot`
- `line_total_snapshot`
- timestamps

---

## order_addresses
Important fields:
- `id`
- `order_id`
- `type`
- contact/address snapshot columns
- timestamps

---

## order_shipping_lines
Important fields:
- `id`
- `order_id`
- method/service/cost snapshot fields
- estimated delivery snapshot if needed
- timestamps

---

## order_shipments
Important fields:
- `id`
- `order_id`
- `status`
- `courier_name`
- `tracking_number`
- `shipped_at`
- timestamps

---

## inventory_reservations
Important fields:
- `id`
- `order_id`
- `order_item_id`
- `variant_id`
- `qty`
- `status`
- `expires_at`
- timestamps

Core rules:
- reserve stock when order is created
- release on invoice expiry/cancel
- consume/deduct stock_on_hand on successful payment

---

## stock_movements` (planned / optional deeper inventory history)
Important fields:
- `id`
- `store_id`
- `variant_id`
- `type`
- `qty_change`
- `reference_type`
- `reference_id`
- `notes`
- timestamps

Purpose:
- later full inventory audit history if implemented

---

## discounts
Important fields:
- `id`
- `store_id`
- `code`
- `type` (`percent`, `fixed`)
- `value`
- `applies_to`
- `min_spend`
- `usage_limit`
- `starts_at`
- `ends_at`
- `status`
- timestamps

Core rules:
- subtotal-only application in MVP
- checkout-field-only UX

---

## discount_redemptions
Important fields:
- `id`
- `discount_id`
- `order_id`
- `customer_id` nullable
- `code_snapshot`
- `discount_amount_snapshot`
- timestamps

---

## discount_product_scopes` (optional)
Important fields:
- `id`
- `discount_id`
- `product_id`

---

## discount_collection_scopes` (optional)
Important fields:
- `id`
- `discount_id`
- `collection_id`

---

# Payment Core Domain

## payment_provider_accounts
Important fields:
- `id`
- `store_id`
- `provider_code`
- `provider_account_id`
- `status`
- `email` / business email snapshot if needed
- `business_name` snapshot if needed
- metadata JSON
- timestamps

Relationships:
- belongs to store
- has many payment attempts

Core rules:
- may exist locally in placeholder state before real provider onboarding
- real provider provisioning is triggered from merchant Payments Settings flow, not generic bootstrap

---

## store_payment_fee_profiles
Important fields:
- `id`
- `store_id`
- `provider_code`
- `platform_fee_mode`
- `percentage_fee_bps`
- `fixed_fee`
- `minimum_fee`
- `maximum_fee`
- `absorbs_provider_fee`
- `currency`
- `version`
- `effective_from`
- timestamps

Core rules:
- one fee profile per store in MVP
- configuration only; transactions keep snapped fee values
- merchant sees platform fee only

---

## store_wallet_policies
Important fields:
- `id`
- `store_id`
- `release_mode` (`delay_days`, `manual_review`)
- `release_delay_days` nullable integer
- `payout_mode` (`manual` in MVP, later `auto`)
- `risk_level` (`low`, `medium`, `high`)
- `requires_manual_review_on_stale_paid_attempt` boolean
- `is_active` boolean
- `notes` nullable text
- timestamps

Core rules:
- stores current active wallet/release policy
- historical release behavior is preserved by transaction snapshot fields

---

## payment_intents
Important fields:
- `id`
- `store_id`
- `order_id`
- `customer_id` nullable
- `intent_number`
- `amount`
- `currency`
- `status`
- `expires_at`
- `paid_at`
- `canceled_at`
- `metadata_json`
- timestamps

Core rules:
- one order usually has one primary payment intent
- retry does not create new order or intent
- retry creates new payment attempt under same intent

---

## payment_attempts
Important fields:
- `id`
- `payment_intent_id`
- `payment_provider_account_id`
- `attempt_number`
- `provider_code`
- `payment_method_code`
- `provider_reference_id`
- `provider_payment_request_id`
- `provider_checkout_url`
- `status`
- `requested_amount`
- `currency`
- `expires_at`
- `paid_at`
- `expired_at`
- `failed_at`
- `request_payload_json`
- `raw_response_json`
- timestamps

Core rules:
- one active payable attempt at a time per intent
- new payment link supersedes previous active attempt
- stale success on superseded attempt goes to manual review
- storefront shows latest customer-visible active attempt only

---

## transactions
Important fields:
- `id`
- `store_id`
- `order_id`
- `payment_intent_id`
- `payment_attempt_id`
- `transaction_number`
- `provider_code`
- `provider_reference_id`
- `provider_payment_request_id`
- `payment_method_code`
- `gross_amount`
- `provider_fee_amount`
- `platform_fee_amount`
- `net_amount`
- `currency`
- `fee_rule_version`
- `status`
- `release_mode_snapshot`
- `release_delay_days_snapshot`
- `requires_manual_review_snapshot`
- `release_status` (`pending_release`, `available`, `on_hold`, `manual_review`)
- `expected_release_at`
- `released_to_available_at`
- `paid_at`
- `settled_at`
- `metadata_json`
- timestamps

Core rules:
- finalized accounting object
- paid confirmation posts merchant net amount to pending balance
- settlement is metadata/reconciliation only
- old transactions keep snapped fee values
- release behavior is determined from snapshot fields, not current live policy

---

## refunds
Important fields:
- `id`
- `store_id`
- `transaction_id`
- `payment_attempt_id`
- `refund_number`
- `provider_code`
- `provider_refund_id`
- `requested_amount`
- `approved_amount`
- `succeeded_amount`
- `currency`
- `status`
- `reason`
- `notes`
- `requested_at`
- `processed_at`
- `failed_at`
- `request_payload_json`
- `raw_response_json`
- timestamps

Core rules:
- merchant/store admin can request
- platform admin final approver/executor in MVP
- provider-confirmed finalization determines final outcome

---

## merchant_wallets
Important fields:
- `id`
- `store_id`
- `pending_balance`
- `available_balance`
- `on_hold_balance`
- `withdrawn_balance`
- `net_balance`
- timestamps

Core rules:
- snapshot/cache only
- `net_balance` can go negative after refund/adjustment
- minimum visible operational buckets in MVP may focus on pending / available / withdrawn, while `on_hold` exists in schema for risk/manual-review handling

---

## wallet_ledger_entries
Important fields:
- `id`
- `store_id`
- `merchant_wallet_id`
- `entry_number`
- `type`
- `direction`
- `from_bucket`
- `to_bucket`
- `amount`
- polymorphic reference
- `provider_reference_id`
- `notes`
- `metadata_json`
- timestamps

Core rules:
- immutable source of truth
- wallet snapshot must be rebuildable from ledger

---

## payout_requests
Important fields:
- `id`
- `store_id`
- `merchant_wallet_id`
- `payout_number`
- `provider_code`
- `provider_payout_id`
- `amount`
- `currency`
- `reserved_amount`
- `status`
- `bank_code`
- `bank_account_name`
- `bank_account_number`
- `requested_at`
- `approved_at`
- `processing_at`
- `completed_at`
- `failed_at`
- `failure_reason`
- `request_payload_json`
- `raw_response_json`
- timestamps

Core rules:
- merchant/store admin can request
- platform admin final approver/executor in MVP
- payout requests exist with manual approval in MVP

---

## webhook_events
Important fields:
- `id`
- `provider_code`
- `event_type`
- `event_key`
- `status`
- `headers_json`
- `payload_json`
- `failure_reason`
- `received_at`
- `processed_at`
- timestamps

Core rules:
- webhook inbox + idempotent processing is required
- inbox first, process later
- supports replay/recovery later

---

# Shipping Domain

## store_shipping_settings
Important fields:
- `id`
- `store_id`
- `default_origin_city_id`
- `default_origin_subdistrict_id` nullable
- `weight_unit`
- `dimensions_enabled`
- `domestic_shipping_enabled`
- timestamps

Core rules:
- domestic Indonesia shipping primary
- weight required
- dimensions optional
- origin city required
- subdistrict future-proofed

---

## store_shipping_origins` (if split from main settings)
Important fields:
- `id`
- `store_id`
- `label`
- city/subdistrict/address fields
- `is_default`
- timestamps

---

## shipping_quote_snapshots` or `shipping_rate_cache`
Important fields:
- `id`
- `store_id`
- quote request context fields
- cart/order context
- provider/service/cost data
- expiration/cached timestamps

Purpose:
- optional implementation support for rate retrieval/caching
- not necessarily merchant-facing entity

---

# Returns / Refund Completion Domain

## returns
Important fields:
- `id`
- `store_id`
- `order_id`
- `status`
- `reason_summary`
- `restock_on_receive`
- `requested_at` / `created_at`
- timestamps

Core rules:
- return record can exist before final refund completion
- merchant-driven MVP-lite returns

---

## return_items
Important fields:
- `id`
- `return_id`
- `order_item_id`
- `qty`
- `reason`
- `restock` boolean
- timestamps

---

## refund_allocations` (optional deeper accounting)
Important fields:
- `id`
- `refund_id`
- `return_id` nullable
- `transaction_id`
- allocated amount fields

Purpose:
- deeper refund/return accounting if needed later

---

## restock_events` (optional)
Important fields:
- `id`
- `return_item_id`
- `variant_id`
- `qty`
- `processed_at`
- timestamps

---

# Staff / Permissions Domain

## permissions` (optional normalized model)
Important fields:
- `id`
- `key`
- `label`
- module/category fields

---

## store_user_permissions`
Important fields:
- `id`
- `store_user_id`
- `permission_id`
- `is_allowed`

Core rules:
- store admin may still bypass fine-grained checks
- staff permissions are configured per staff member

---

## merchant_audit_logs
Important fields:
- `id`
- `store_id`
- `user_id`
- `action`
- `entity_type`
- `entity_id`
- `changes_json`
- timestamps

---

## platform_audit_logs
Important fields:
- `id`
- `platform_user_id`
- `action`
- `entity_type`
- `entity_id`
- `changes_json`
- timestamps

---

## admin_impersonation_logs
Important fields:
- `id`
- `platform_user_id`
- `store_id`
- `started_at`
- `ended_at`
- `reason`
- timestamps

---

# Billing / Platform / Risk / Notification Domain

## subscription_plans
Important fields:
- `id`
- `name`
- `price`
- `billing_interval`
- `status`
- feature/limits JSON if used
- timestamps

---

## subscriptions
Important fields:
- `id`
- `store_id`
- `subscription_plan_id`
- `status`
- `started_at`
- `trial_ends_at`
- `current_period_start`
- `current_period_end`
- timestamps

Core rules:
- separate from customer order payment system
- platform billing is distinct from merchant customer payments

---

## subscription_invoices
Important fields:
- `id`
- `store_id`
- `subscription_id`
- `invoice_number`
- `amount`
- `status`
- `payment_link`
- `due_at`
- `paid_at`
- `provider_reference_id` nullable
- timestamps

Core rules:
- stable payment link per invoice where possible
- anniversary billing model
- intro pricing ladder / trial support can be represented via subscription + invoices

---

## billing_overrides
Important fields:
- `id`
- `store_id`
- `enabled_until`
- `reason`
- `created_by_platform_user_id`
- timestamps

Purpose:
- temporary platform override to re-enable checkout

---

## store_support_notes
Important fields:
- `id`
- `store_id`
- `platform_user_id`
- `note`
- timestamps

---

## store_suspensions
Important fields:
- `id`
- `store_id`
- `reason`
- `started_at`
- `ended_at` nullable
- `created_by_platform_user_id`
- timestamps

---

## notification_templates
Important fields:
- `id`
- scope fields for platform default vs store override
- `event_key`
- `channel`
- `language`
- `content`
- `required_variables_json`
- timestamps

Core rules:
- support email + WhatsApp template system
- platform defaults + store overrides

---

## store_notification_settings
Important fields:
- `id`
- `store_id`
- per-event/channel enabled flags or normalized child rows
- timestamps

---

## risk_flags
Important fields:
- `id`
- `store_id`
- `severity`
- `code`
- `status`
- `reason`
- timestamps

---

## risk_events
Important fields:
- `id`
- `store_id`
- `code`
- `score_delta`
- `details_json`
- timestamps

Purpose:
- explainable points-based risk signals

---

## system_settings
Important fields:
- `id`
- `key`
- `value`
- timestamps

Purpose:
- global defaults / platform settings

---

## platform_analytics_snapshots` (optional)
Important fields:
- `id`
- metric/date dimensions
- value fields
- timestamps

Purpose:
- platform reporting snapshots if later denormalization is preferred

---

# Cross-Milestone Relationship Summary

## Core tenancy
- `stores` -> `store_domains`
- `stores` -> `store_users`
- `stores` -> `customers`

## Catalog
- `stores` -> `products`
- `products` -> `product_variants`
- `products` -> `product_images`
- `product_variants` -> `variant_images`
- `products` -> `product_attributes`

## Collections
- `stores` -> `collections`
- `collections` -> `collection_products` -> `products`

## Storefront content/theme
- `stores` -> `menus`
- `menus` -> `menu_items`
- `stores` -> `store_pages`
- `stores` -> `store_themes`

## Orders/customer
- `stores` -> `orders`
- `customers` -> `orders`
- `orders` -> `order_items`
- `orders` -> `order_addresses`
- `orders` -> `order_shipping_lines`
- `orders` -> `order_shipments`
- `orders` -> `inventory_reservations`

## Payments
- `stores` -> `payment_provider_accounts`
- `stores` -> `store_payment_fee_profiles`
- `stores` -> `store_wallet_policies`
- `orders` -> `payment_intents`
- `payment_intents` -> `payment_attempts`
- `orders` / `payment_intents` / `payment_attempts` -> `transactions`
- `transactions` / `payment_attempts` -> `refunds`
- `stores` -> `merchant_wallets`
- `merchant_wallets` / `stores` -> `wallet_ledger_entries`
- `stores` -> `payout_requests`
- `stores` -> `webhook_events`

## Shipping
- `stores` -> `store_shipping_settings`
- `orders` -> `order_shipping_lines`
- `orders` -> `order_shipments`

## Discounts
- `stores` -> `discounts`
- `discounts` -> `discount_redemptions`
- `discounts` -> optional product/collection scopes

## Returns
- `orders` -> `returns`
- `returns` -> `return_items`
- `refunds` may link to returns/allocations later

## Staff/platform ops
- `users` -> `store_users`
- `store_users` -> optional `store_user_permissions`
- merchant/platform actions -> audit logs
- platform users -> impersonation logs

## Billing/platform
- `stores` -> `subscriptions`
- `subscriptions` -> `subscription_invoices`
- `stores` -> `billing_overrides`
- `stores` -> `store_support_notes`
- `stores` -> `store_suspensions`
- `stores` -> `store_notification_settings`
- `stores` -> `risk_flags`
- `stores` -> `risk_events`

---

# Locked Data Rules Across Milestones

1. `users` are admin-side identities only.
2. `customers` are storefront shopper identities only.
3. `orders.payment_status` is projection only.
4. retry uses same order + same payment intent + new payment attempt.
5. one active customer-visible payment attempt at a time.
6. paid confirmation posts to pending balance.
7. settlement is metadata/reconciliation only.
8. wallet ledger is immutable source of truth.
9. wallet snapshot is cache only.
10. one provider only in current MVP payment architecture: Xendit.
11. one fee profile per store in current MVP.
12. merchant-facing payment onboarding/provisioning trigger belongs to M6.5 merchant admin flow, not generic bootstrap.
13. merchant sees platform fee only.
14. customer sees no fee breakdown.
15. identity domain always exists.
16. aliases redirect to primary.
17. only active domains may become primary.
18. max 2 product variant dimensions in MVP.
19. guest order tracking relies on snapshots, not mutable live product/account data.
20. refund and payout requests are merchant-initiated but platform-approved/executed in MVP.
21. subscription billing remains separate from merchant customer payments.

---

# Production-Ready Checklist Carried Forward

### A. Data / domain design
- separate `payment_intents` from `payment_attempts`
- keep `transactions` finalized accounting objects
- use immutable `wallet_ledger_entries`
- keep `merchant_wallets` snapshot/cache only
- store provider references on provider-facing rows
- support multiple attempts per intent
- support partial refunds later
- support negative wallet adjustments after payout

### B. Concurrency / correctness
- use DB transactions for payment success posting
- duplicate webhooks must not double-post ledger entries
- stale callbacks must not become the current customer-visible instruction source

### C. Webhook / recovery
- inbox first
- idempotent processing
- replay/reprocessing path later
- reconciliation/provider sync later

### D. Expiry / retry
- retry creates new attempt, not new order/intent
- latest-visible-attempt rule preserved
- stale success handling must exist

### E. Wallet discipline
- payment posts to pending first
- release uses snapshotted transaction policy fields later
- wallet snapshot must remain rebuildable from ledger

### F. Shipping / order operations
- inventory reservations must release on expiry/cancel
- paid orders consume held inventory
- shipping quote/selection must be snapshotted at checkout
- fulfillment state should remain auditable

### G. Platform/admin operations
- impersonation must be clearly logged
- billing overrides must be auditable
- risk flags must remain explainable
- support notes must stay internal-only

---

# Assumption Note for M7–M12
The exact milestone labels from M7 to M12 were not restated line-by-line in the latest messages, but the data domains above are based on the roadmap themes and locked product decisions we already agreed in the broader plan:

- shipping settings and shipment workflow
- discounts/coupons
- merchant order operations / fulfillment
- returns/refunds completion
- staff/permissions
- billing/platform admin/risk/analytics/support

This ERD is therefore intended to stay aligned with the roadmap direction while remaining explicit about those later domains.
